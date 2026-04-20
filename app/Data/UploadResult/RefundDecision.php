<?php

namespace App\Data\UploadResult;

final class RefundDecision
{
    public function __construct(
        public readonly string $state,
        public readonly string $title,
        public readonly string $lead,
        public readonly string $amountNoteLabel,
        public readonly string $daysLeftLabel,
        public readonly string $deadlineToneClass,
        public readonly int $daysProgressPercent,
        public readonly bool $analysisInfrastructureFailed,
        public readonly string $friendlyFailureReason,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        return new self(
            state: self::stringValue($payload['state'] ?? null) ?: 'processing',
            title: self::stringValue($payload['title'] ?? null),
            lead: self::stringValue($payload['lead'] ?? null),
            amountNoteLabel: self::stringValue($payload['amount_note_label'] ?? null),
            daysLeftLabel: self::stringValue($payload['days_left_label'] ?? null),
            deadlineToneClass: self::stringValue($payload['deadline_tone_class'] ?? null) ?: 'text-slate-600',
            daysProgressPercent: is_numeric($payload['days_progress_percent'] ?? null) ? (int) $payload['days_progress_percent'] : 45,
            analysisInfrastructureFailed: (bool) ($payload['analysis_infrastructure_failed'] ?? false),
            friendlyFailureReason: self::stringValue($payload['friendly_failure_reason'] ?? null),
        );
    }

    /**
     * @return array{
     *     state:string,
     *     title:string,
     *     lead:string,
     *     amount_note_label:string,
     *     days_left_label:string,
     *     deadline_tone_class:string,
     *     days_progress_percent:int,
     *     analysis_infrastructure_failed:bool,
     *     friendly_failure_reason:string
     * }
     */
    public function toArray(): array
    {
        return [
            'state' => $this->state,
            'title' => $this->title,
            'lead' => $this->lead,
            'amount_note_label' => $this->amountNoteLabel,
            'days_left_label' => $this->daysLeftLabel,
            'deadline_tone_class' => $this->deadlineToneClass,
            'days_progress_percent' => $this->daysProgressPercent,
            'analysis_infrastructure_failed' => $this->analysisInfrastructureFailed,
            'friendly_failure_reason' => $this->friendlyFailureReason,
        ];
    }

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }
}
