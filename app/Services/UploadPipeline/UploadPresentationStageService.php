<?php

namespace App\Services\UploadPipeline;

use App\Models\Upload;
use App\ViewModels\UploadResultViewModel;

class UploadPresentationStageService
{
    public function __construct(
        private readonly UploadFactsStageService $factsStage,
        private readonly UploadRefundDecisionStageService $refundDecisionStage,
    ) {
    }

    /**
     * @param  array<string, mixed>  $estimate
     */
    public function build(Upload $upload, string $accessToken, array $estimate): UploadResultViewModel
    {
        $facts = $this->factsStage->hydrate($upload);
        $refundServices = $this->refundDecisionStage->buildRefundServices($estimate);
        [$analysisInfrastructureFailed, $friendlyFailureReason] = $this->failureState($upload);
        $decision = $this->refundDecisionStage->buildDecision(
            $upload,
            $facts,
            $refundServices,
            $analysisInfrastructureFailed,
            $friendlyFailureReason,
        );

        $contactTelegram = trim((string) config('security.owner.contact_telegram', ''));
        $telegramUrl = $contactTelegram !== ''
            ? (str_starts_with($contactTelegram, 'http') ? $contactTelegram : 'https://t.me/'.ltrim($contactTelegram, '@'))
            : null;
        $refreshUrl = route('upload.show', ['uuid' => $upload->uuid, 'access' => $accessToken]);
        $backServiceKey = match ($refundServices->productType) {
            'mortgage' => 'mortgage_insurance',
            'mfo' => 'mfo_overpayment',
            'credit' => 'credit_insurance',
            default => null,
        };
        $backUrl = $backServiceKey !== null
            ? route('check.index', ['service' => $backServiceKey])
            : route('check.index');

        return new UploadResultViewModel(
            state: $decision->state,
            facts: $facts,
            refundServices: $refundServices,
            decision: $decision,
            backUrl: $backUrl,
            refreshUrl: $refreshUrl,
            writeToMeUrl: $telegramUrl,
            fallbackDiagnosticBaseUrl: $telegramUrl,
            trustItems: [
                'Без предоплаты',
                'Работаю по договору',
                'Оплата после возврата денег',
            ],
        );
    }

    /**
     * @return array{0:bool,1:string}
     */
    private function failureState(Upload $upload): array
    {
        $javaUnavailableMessage = trim((string) config('security.document_analysis.java_api.unavailable_message', ''));
        $rawFailureReason = trim((string) ($upload->reason ?? ''));
        $analysisInfrastructureFailed =
            $upload->status === Upload::STATUS_FAILED
            && $rawFailureReason !== ''
            && (
                ($javaUnavailableMessage !== '' && str_contains(mb_strtolower($rawFailureReason), mb_strtolower($javaUnavailableMessage)))
                || str_contains(mb_strtolower($rawFailureReason), 'сервис анализа временно недоступен')
            );

        $friendlyFailureReason = match (true) {
            $rawFailureReason === '' => 'Попробуйте загрузить более читаемый файл.',
            str_contains(mb_strtolower($rawFailureReason), 'java refund api request failed'),
            str_contains(mb_strtolower($rawFailureReason), 'internal_error'),
            str_contains(mb_strtolower($rawFailureReason), 'for input string'),
            str_contains(mb_strtolower($rawFailureReason), 'numberformatexception')
                => 'Не удалось автоматически разобрать часть полей документа. Попробуйте загрузить более читаемые файлы или добавить дополнительные документы.',
            default => $rawFailureReason,
        };

        return [$analysisInfrastructureFailed, $friendlyFailureReason];
    }
}
