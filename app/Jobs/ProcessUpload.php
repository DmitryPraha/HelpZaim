<?php

namespace App\Jobs;

use App\Models\Upload;
use App\Services\AnalysisConfidenceService;
use App\Services\SecurityAuditService;
use App\Services\UploadCustomerEstimateService;
use App\Services\UploadLifecycleService;
use App\Services\UploadPipeline\UploadExtractionStageService;
use App\Services\UploadPipeline\UploadFactsStageService;
use App\Services\UploadPipeline\UploadRefundDecisionStageService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class ProcessUpload implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $uploadId,
    ) {
        $this->onConnection((string) config('security.queue.connection', config('queue.default')));
        $this->onQueue((string) config('security.queue.analysis_queue', 'document-analysis'));
    }

    public function handle(
        UploadCustomerEstimateService $customerEstimateService,
        AnalysisConfidenceService $analysisConfidenceService,
        UploadLifecycleService $uploadLifecycle,
        SecurityAuditService $audit,
        UploadExtractionStageService $extractionStage,
        UploadFactsStageService $factsStage,
        UploadRefundDecisionStageService $refundDecisionStage,
    ): void {
        $upload = Upload::query()->find($this->uploadId);

        if (! $upload) {
            return;
        }

        if ($upload->status === Upload::STATUS_COMPLETED) {
            return;
        }

        $upload->forceFill([
            'status' => Upload::STATUS_PROCESSING,
            'reason' => null,
        ])->save();
        $uploadLifecycle->markParsing($upload);
        $audit->recordSystem('ocr_analysis_started', 'queued', $upload, [
            'driver' => (string) config('security.document_analysis.driver', 'local'),
            'source_document_count' => count($upload->sourceDocuments()),
        ]);

        $driver = (string) config('security.document_analysis.driver', 'local');
        $extraction = $extractionStage->run($upload);
        $result = $extraction['result'];
        $analysisPayload = $extraction['analysis_payload'];
        $analysisVersion = $extraction['analysis_version'];
        $analysisConfidenceValue = $extraction['analysis_confidence'];

        if ($analysisPayload !== null) {
            $analysisPayload = $factsStage->canonicalize(
                $analysisPayload,
                $upload,
                is_string($result['extracted_text'] ?? null) ? (string) $result['extracted_text'] : null,
            );

            if ($analysisPayload !== null) {
                $analysisPayload['analysis_source'] = $result['analysis_source'] ?? null;
                $analysisPayload['ocr_page_count'] = (int) ($result['ocr_page_count'] ?? 0);
            }
        }

        $status = (string) ($result['status'] ?? Upload::STATUS_FAILED);
        $extractedText = is_string($result['extracted_text'] ?? null)
            ? (string) $result['extracted_text']
            : $upload->extracted_text;
        $reason = is_string($result['reason'] ?? null) && trim((string) ($result['reason'] ?? '')) !== ''
            ? trim((string) $result['reason'])
            : null;

        $upload->forceFill([
            'status' => $status,
            'extracted_text' => $extractedText,
            'reason' => $reason,
            'analysis_payload' => $analysisPayload ?? $upload->analysis_payload,
            'analysis_version' => $analysisVersion ?? $upload->analysis_version,
            'analysis_confidence' => $analysisConfidenceValue ?? $upload->analysis_confidence,
        ])->save();

        if ($status === Upload::STATUS_COMPLETED) {
            $upload->refresh();
            $estimate = $customerEstimateService->estimateWithRecovery($upload);
            $upload->refresh();
            $canShowPublicEstimate = $analysisConfidenceService->canShowPublicEstimate(
                $upload->analysis_confidence,
                $estimate
            );

            if ($canShowPublicEstimate) {
                $uploadLifecycle->markEstimateReady($upload);
            } else {
                $uploadLifecycle->markNothingFound($upload);
            }

            $canonicalPayload = is_array($upload->analysis_payload ?? null) ? $upload->analysis_payload : [];
            $canonicalPayload = $factsStage->canonicalize(
                $canonicalPayload,
                $upload,
                is_string($upload->extracted_text ?? null) ? (string) $upload->extracted_text : null,
            ) ?? [];
            $facts = $factsStage->buildFactsFromPayload($canonicalPayload, $upload);
            $refundServices = $refundDecisionStage->buildRefundServices($estimate);
            $decision = $refundDecisionStage->buildDecision($upload, $facts, $refundServices, false, '');
            $canonicalPayload['document_facts'] = $facts->toArray();
            $canonicalPayload['refund_services'] = $refundServices->toArray();
            $canonicalPayload['refund_decision'] = $decision->toArray();

            $upload->forceFill([
                'analysis_payload' => $canonicalPayload,
            ])->save();

            $audit->recordSystem('ocr_analysis_completed', 'success', $upload, [
                'confidence' => $upload->analysis_confidence,
                'confidence_band' => $analysisConfidenceService->band($upload->analysis_confidence),
                'can_show_public_estimate' => $canShowPublicEstimate,
                'refund_amount_value' => $estimate['refund_amount_value'] ?? null,
                'services_count' => $estimate['services_count'] ?? 0,
            ]);

            return;
        }

        $uploadLifecycle->markAnalysisFailed($upload, $status === Upload::STATUS_FAILED ? 'analysis_failed' : 'analysis_unavailable');
        $audit->recordSystem('ocr_analysis_completed', 'failed', $upload, [
            'driver' => $driver,
            'reason' => $upload->reason,
            'analysis_payload_present' => is_array($upload->analysis_payload ?? null),
            'extracted_text_present' => is_string($upload->extracted_text ?? null) && trim((string) $upload->extracted_text) !== '',
        ]);
    }

    public function failed(Throwable $exception): void
    {
        report($exception);

        $upload = Upload::query()->find($this->uploadId);
        if (! $upload || $upload->status === Upload::STATUS_COMPLETED) {
            return;
        }

        $upload->forceFill([
            'status' => Upload::STATUS_FAILED,
            'reason' => is_string($upload->reason ?? null) && trim((string) $upload->reason) !== ''
                ? $upload->reason
                : 'Внутренняя ошибка анализа. Повторите загрузку или попробуйте другой формат файла.',
        ])->save();

        app(UploadLifecycleService::class)->markAnalysisFailed($upload, 'analysis_exception');
        app(SecurityAuditService::class)->recordSystem('ocr_analysis_completed', 'failed', $upload, [
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
            'analysis_payload_present' => is_array($upload->analysis_payload ?? null),
            'extracted_text_present' => is_string($upload->extracted_text ?? null) && trim((string) $upload->extracted_text) !== '',
        ]);
    }

}
