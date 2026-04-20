<?php

namespace App\Data\UploadResult;

final class RefundServiceItem
{
    public function __construct(
        public readonly string $label,
        public readonly string $amountLabel,
        public readonly ?int $amountValue,
        public readonly string $source,
        public readonly string $amountType = '',
        public readonly string $serviceType = '',
        public readonly string $contractFamily = '',
        public readonly string $insuranceType = '',
        public readonly string $mandatoryStatus = '',
        public readonly string $evidenceSpan = '',
        public readonly string $includeReason = '',
        public readonly string $sourceDocumentType = '',
        public readonly string $sourceFileName = '',
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            label: is_string($payload['label'] ?? null) ? trim((string) $payload['label']) : '',
            amountLabel: is_string($payload['amount_label'] ?? null) ? trim((string) $payload['amount_label']) : '',
            amountValue: is_numeric($payload['amount_value'] ?? null) ? (int) $payload['amount_value'] : null,
            source: is_string($payload['source'] ?? null) ? trim((string) $payload['source']) : 'analysis',
            amountType: is_string($payload['amount_type'] ?? null) ? trim((string) $payload['amount_type']) : '',
            serviceType: is_string($payload['service_type'] ?? null) ? trim((string) $payload['service_type']) : '',
            contractFamily: is_string($payload['contract_family'] ?? null) ? trim((string) $payload['contract_family']) : '',
            insuranceType: is_string($payload['insurance_type'] ?? null) ? trim((string) $payload['insurance_type']) : '',
            mandatoryStatus: is_string($payload['mandatory_status'] ?? null) ? trim((string) $payload['mandatory_status']) : '',
            evidenceSpan: is_string($payload['evidence_span'] ?? null) ? trim((string) $payload['evidence_span']) : '',
            includeReason: is_string($payload['include_reason'] ?? null) ? trim((string) $payload['include_reason']) : '',
            sourceDocumentType: is_string($payload['source_document_type'] ?? null) ? trim((string) $payload['source_document_type']) : '',
            sourceFileName: is_string($payload['source_file_name'] ?? null) ? trim((string) $payload['source_file_name']) : '',
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'amount_label' => $this->amountLabel,
            'amount_value' => $this->amountValue,
            'source' => $this->source,
            'amount_type' => $this->amountType,
            'service_type' => $this->serviceType,
            'contract_family' => $this->contractFamily,
            'insurance_type' => $this->insuranceType,
            'mandatory_status' => $this->mandatoryStatus,
            'evidence_span' => $this->evidenceSpan,
            'include_reason' => $this->includeReason,
            'source_document_type' => $this->sourceDocumentType,
            'source_file_name' => $this->sourceFileName,
        ];
    }
}
