<?php

namespace App\Data\UploadResult;

final class DocumentFacts
{
    /**
     * @param  list<string>  $recipientContactPoints
     * @param  list<string>  $organizations
     * @param  list<array{
     *     disk:string,
     *     path:string,
     *     mime:string,
     *     original_name:string,
     *     size:int,
     *     role_key?:?string,
     *     role_label?:?string,
     *     source_archive?:?string
     * }>  $uploadedFiles
     */
    public function __construct(
        public readonly string $documentType,
        public readonly string $companyName,
        public readonly string $recipientLabel,
        public readonly string $contractNumber,
        public readonly string $contractDate,
        public readonly string $actionDeadlineDate,
        public readonly ?int $coolingDaysLeft,
        public readonly bool $coolingPeriodValid,
        public readonly string $recommendedChannel,
        public readonly string $recipientLegalAddress,
        public readonly array $recipientContactPoints,
        public readonly array $organizations,
        public readonly array $uploadedFiles,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            documentType: self::stringValue($payload['document_type'] ?? null),
            companyName: self::stringValue($payload['company_name'] ?? null),
            recipientLabel: self::stringValue($payload['recipient_label'] ?? null),
            contractNumber: self::stringValue($payload['contract_number'] ?? null),
            contractDate: self::stringValue($payload['contract_date'] ?? null),
            actionDeadlineDate: self::stringValue($payload['action_deadline_date'] ?? null),
            coolingDaysLeft: is_numeric($payload['cooling_days_left'] ?? null) ? (int) $payload['cooling_days_left'] : null,
            coolingPeriodValid: (bool) ($payload['cooling_period_valid'] ?? false),
            recommendedChannel: self::stringValue($payload['recommended_channel'] ?? null),
            recipientLegalAddress: self::stringValue($payload['recipient_legal_address'] ?? null),
            recipientContactPoints: self::stringList($payload['recipient_contact_points'] ?? null),
            organizations: self::stringList($payload['organizations'] ?? null),
            uploadedFiles: self::fileList($payload['uploaded_files'] ?? null),
        );
    }

    /**
     * @return array{
     *     document_type:string,
     *     company_name:string,
     *     recipient_label:string,
     *     contract_number:string,
     *     contract_date:string,
     *     action_deadline_date:string,
     *     cooling_days_left:?int,
     *     cooling_period_valid:bool,
     *     recommended_channel:string,
     *     recipient_legal_address:string,
     *     recipient_contact_points:list<string>,
     *     organizations:list<string>,
     *     uploaded_files:list<array{
     *         disk:string,
     *         path:string,
     *         mime:string,
     *         original_name:string,
     *         size:int,
     *         role_key?:?string,
     *         role_label?:?string,
     *         source_archive?:?string
     *     }>
     * }
     */
    public function toArray(): array
    {
        return [
            'document_type' => $this->documentType,
            'company_name' => $this->companyName,
            'recipient_label' => $this->recipientLabel,
            'contract_number' => $this->contractNumber,
            'contract_date' => $this->contractDate,
            'action_deadline_date' => $this->actionDeadlineDate,
            'cooling_days_left' => $this->coolingDaysLeft,
            'cooling_period_valid' => $this->coolingPeriodValid,
            'recommended_channel' => $this->recommendedChannel,
            'recipient_legal_address' => $this->recipientLegalAddress,
            'recipient_contact_points' => array_values($this->recipientContactPoints),
            'organizations' => array_values($this->organizations),
            'uploaded_files' => array_values($this->uploadedFiles),
        ];
    }

    public function companyDisplay(): string
    {
        return $this->companyName !== '' ? $this->companyName : 'Кредитор уточнится после проверки';
    }

    public function recipientDisplay(): string
    {
        return $this->recipientLabel !== '' ? $this->recipientLabel : 'Будет уточнён после проверки';
    }

    /**
     * @param  mixed  $value
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $item): string => self::stringValue($item),
            $value,
        ), static fn (string $item): bool => $item !== ''));
    }

    /**
     * @param  mixed  $value
     * @return list<array{
     *     disk:string,
     *     path:string,
     *     mime:string,
     *     original_name:string,
     *     size:int,
     *     role_key?:?string,
     *     role_label?:?string,
     *     source_archive?:?string
     * }>
     */
    private static function fileList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static function (mixed $item): ?array {
                if (! is_array($item)) {
                    return null;
                }

                return [
                    'disk' => self::stringValue($item['disk'] ?? null),
                    'path' => self::stringValue($item['path'] ?? null),
                    'mime' => self::stringValue($item['mime'] ?? null),
                    'original_name' => self::stringValue($item['original_name'] ?? null),
                    'size' => is_numeric($item['size'] ?? null) ? (int) $item['size'] : 0,
                    'role_key' => self::stringValue($item['role_key'] ?? null) ?: null,
                    'role_label' => self::stringValue($item['role_label'] ?? null) ?: null,
                    'source_archive' => self::stringValue($item['source_archive'] ?? null) ?: null,
                ];
            },
            $value,
        ), static fn (?array $item): bool => $item !== null));
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
