<?php

namespace App\Services\UploadPipeline;

use App\Data\UploadResult\DocumentFacts;
use App\Models\Upload;
use App\Services\CoolingPeriodCalculator;
use App\Services\RefundableServicesAnalysisService;
use DateTimeImmutable;

class UploadFactsStageService
{
    public function __construct(
        private readonly RefundableServicesAnalysisService $refundableServicesAnalysis,
        private readonly CoolingPeriodCalculator $coolingPeriodCalculator,
    ) {
    }

    /**
     * @param  array<string, mixed>|null  $analysisPayload
     * @return array<string, mixed>|null
     */
    public function canonicalize(?array $analysisPayload, Upload $upload, ?string $rawText): ?array
    {
        if ($analysisPayload === null) {
            return null;
        }

        $contractNumber = is_string($analysisPayload['contract_number'] ?? null)
            ? trim((string) $analysisPayload['contract_number'])
            : '';

        if ($contractNumber === '') {
            foreach ($upload->sourceDocuments() as $document) {
                $fallbackNumber = $this->extractContractNumberFromOriginalName((string) ($document['original_name'] ?? ''));
                if ($fallbackNumber !== null) {
                    $analysisPayload['contract_number'] = $fallbackNumber;
                    break;
                }
            }
        }

        $normalized = $this->refundableServicesAnalysis->enrichAnalysisPayload(
            $analysisPayload,
            $rawText,
            $upload->sourceDocuments(),
        );

        $normalized['document_facts'] = $this->buildFactsFromPayload($normalized, $upload)->toArray();

        return $normalized;
    }

    public function hydrate(Upload $upload): DocumentFacts
    {
        $analysis = is_array($upload->analysis_payload ?? null) ? $upload->analysis_payload : [];
        $documentFacts = is_array($analysis['document_facts'] ?? null) ? $analysis['document_facts'] : null;
        $rawText = is_string($upload->extracted_text ?? null) ? (string) $upload->extracted_text : null;

        $analysisWithoutFacts = $analysis;
        unset($analysisWithoutFacts['document_facts']);

        if ($analysisWithoutFacts !== []) {
            return $this->buildFactsFromPayload($analysis, $upload, $rawText);
        }

        if (is_array($documentFacts)) {
            return DocumentFacts::fromArray($documentFacts);
        }

        return $this->buildFactsFromPayload($analysis, $upload, $rawText);
    }

    /**
     * @param  array<string, mixed>  $analysis
     */
    public function buildFactsFromPayload(array $analysis, Upload $upload, ?string $rawText = null): DocumentFacts
    {
        $domain = is_array($analysis['domain'] ?? null) ? $analysis['domain'] : [];
        $organizations = array_values(array_filter(
            is_array($analysis['organizations'] ?? null) ? $analysis['organizations'] : [],
            static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
        ));

        $companyName = $this->cleanCompanyName((string) ($analysis['company_name'] ?? ($domain['recipient_label'] ?? ($organizations[0] ?? ''))));
        $recipientLabel = $this->cleanCompanyName((string) ($analysis['company_name'] ?? ($domain['recipient_label'] ?? $companyName)));
        $recommendedChannel = trim((string) ($domain['recommended_channel'] ?? ''));
        $recipientContactPoints = array_values(array_filter(
            is_array($domain['recipient_contact_points'] ?? null) ? $domain['recipient_contact_points'] : [],
            static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
        ));

        if ($recommendedChannel !== '' && $recipientContactPoints === []) {
            $recipientContactPoints = [$recommendedChannel];
        }

        $contractDate = trim((string) ($analysis['contract_date'] ?? ''));
        $text = is_string($rawText) ? trim($rawText) : '';
        if ($text === '') {
            $text = is_string($upload->extracted_text ?? null) ? trim((string) $upload->extracted_text) : '';
        }
        $actionDeadlineDate = $this->extractActionDeadlineDate($analysis, $text);
        $coolingDaysLeft = is_numeric($analysis['cooling_period_days_left'] ?? null)
            ? (int) $analysis['cooling_period_days_left']
            : null;
        $coolingPeriodValid = (bool) ($analysis['cooling_period_valid'] ?? false);

        if ($actionDeadlineDate !== '') {
            [$coolingDaysLeft, $coolingPeriodValid] = $this->calculateDaysUntilDate($actionDeadlineDate);
        } elseif ($coolingDaysLeft === null && $contractDate !== '') {
            try {
                $calculated = $this->coolingPeriodCalculator->calculate(new DateTimeImmutable($contractDate), now());
                $coolingDaysLeft = $calculated['cooling_period_days_left'];
                $coolingPeriodValid = $calculated['cooling_period_valid'];
            } catch (\Throwable) {
                // Leave as unknown.
            }
        }

        return new DocumentFacts(
            documentType: trim((string) ($analysis['document_type'] ?? ($analysis['type'] ?? 'не определён'))),
            companyName: $companyName,
            recipientLabel: $recipientLabel,
            contractNumber: trim((string) ($analysis['contract_number'] ?? '')),
            contractDate: $contractDate,
            actionDeadlineDate: $actionDeadlineDate,
            coolingDaysLeft: $coolingDaysLeft,
            coolingPeriodValid: $coolingPeriodValid,
            recommendedChannel: $recommendedChannel,
            recipientLegalAddress: trim((string) ($domain['recipient_legal_address'] ?? '')),
            recipientContactPoints: $recipientContactPoints,
            organizations: $organizations,
            uploadedFiles: $upload->sourceDocuments(),
        );
    }

    private function cleanCompanyName(?string $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        $company = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        $patterns = [
            '/\s*\((?:(?!\)).)*(?:огрн|инн|кпп|адрес|р\/с|e-?mail|email|https?:\/\/).*$/iu',
            '/\s*,\s*(?:огрн|инн|кпп|адрес\s+места\s+нахождения|юридический\s+адрес|адрес|р\/с|e-?mail|email|https?:\/\/).*/iu',
            '/\s+(?:адрес\s+места\s+нахождения|юридический\s+адрес)\s*:.*$/iu',
            '/\s+(?:https?:\/\/|e-?mail\s*:|email\s*:).*/iu',
        ];

        foreach ($patterns as $pattern) {
            $company = preg_replace($pattern, '', $company) ?? $company;
        }

        return trim($company, " \t\n\r\0\x0B,.;:-");
    }

    private function extractContractNumberFromOriginalName(?string $originalName): ?string
    {
        if (! is_string($originalName) || trim($originalName) === '') {
            return null;
        }

        $basename = pathinfo($originalName, PATHINFO_FILENAME);
        if (! is_string($basename) || trim($basename) === '') {
            return null;
        }

        if (preg_match('/(?:^|[_\-\s])(\d{8,20}(?:-\d{1,4})?)(?:[_\-\s]|$)/u', $basename, $matches) === 1) {
            return trim((string) ($matches[1] ?? '')) ?: null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $analysis
     */
    private function extractActionDeadlineDate(array $analysis, string $text): string
    {
        $candidates = [
            $analysis['action_deadline_date'] ?? null,
            $analysis['document_facts']['action_deadline_date'] ?? null,
        ];

        foreach ($candidates as $candidate) {
            $normalized = $this->normalizeDateString($candidate);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        if ($text === '') {
            return '';
        }

        $patterns = [
            '/крайн(?:яя|ий)\s+дата\s+для\s+отказа(?:\s+от\s+услуг[аиы])?\s*:?\s*(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})/iu',
            '/срок\s+действия\s+лицензии\s*:?\s*до\s*(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})/iu',
            '/срок\s+действия\s+программы\s*:?\s*до\s*(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})/iu',
            '/действ(?:ует|ительна?)\s+до\s*(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) !== 1) {
                continue;
            }

            $normalized = $this->normalizeDateString($matches[1] ?? null);
            if ($normalized !== '') {
                return $normalized;
            }
        }

        return '';
    }

    /**
     * @return array{0:?int,1:bool}
     */
    private function calculateDaysUntilDate(string $date): array
    {
        try {
            $deadlineDay = DateTimeImmutable::createFromFormat('Y-m-d', $date);
            $todayDay = DateTimeImmutable::createFromFormat('Y-m-d', now()->format('Y-m-d'));
        } catch (\Throwable) {
            return [null, false];
        }

        if (! $deadlineDay || ! $todayDay) {
            return [null, false];
        }

        $daysLeft = (int) $todayDay->diff($deadlineDay)->format('%r%a');

        return [$daysLeft, $daysLeft >= 0];
    }

    private function normalizeDateString(mixed $value): string
    {
        if (! is_string($value)) {
            return '';
        }

        $candidate = trim($value);
        if ($candidate === '') {
            return '';
        }

        $candidate = str_replace('/', '.', str_replace('-', '.', $candidate));

        foreach (['Y.m.d', 'd.m.Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $candidate);
            if ($date !== false) {
                return $date->format('Y-m-d');
            }
        }

        return '';
    }
}
