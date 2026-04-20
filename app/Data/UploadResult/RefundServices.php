<?php

namespace App\Data\UploadResult;

final class RefundServices
{
    /**
     * @param  list<RefundServiceItem>  $items
     * @param  list<string>  $warnings
     * @param  list<string>  $explanation
     */
    public function __construct(
        public readonly string $productType,
        public readonly string $contractFamily,
        public readonly array $items,
        public readonly string $refundAmount,
        public readonly ?int $refundAmountValue,
        public readonly string $summary,
        public readonly string $serviceFeeDisplay,
        public readonly ?int $serviceFeeValue,
        public readonly string $serviceFeeNote,
        public readonly ?int $strictRefundAmountValue,
        public readonly ?int $maxPossibleRefundAmountValue,
        public readonly string $confidenceLevel,
        public readonly bool $manualReviewRequired,
        public readonly array $warnings,
        public readonly array $explanation,
        public readonly bool $paidServicesPresent,
        public readonly array $documentLevelStops,
        public readonly array $insuranceItems,
    ) {
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public static function fromArray(array $payload): self
    {
        $items = [];
        foreach ((array) ($payload['items'] ?? $payload['services'] ?? []) as $item) {
            if (is_array($item)) {
                $items[] = RefundServiceItem::fromArray($item);
            }
        }

        return new self(
            productType: self::stringValue($payload['product_type'] ?? null),
            contractFamily: self::stringValue($payload['contract_family'] ?? null),
            items: $items,
            refundAmount: self::stringValue($payload['refund_amount'] ?? null),
            refundAmountValue: is_numeric($payload['refund_amount_value'] ?? null) ? (int) $payload['refund_amount_value'] : null,
            summary: self::stringValue($payload['summary'] ?? null),
            serviceFeeDisplay: self::stringValue($payload['service_fee_display'] ?? null),
            serviceFeeValue: is_numeric($payload['service_fee_value'] ?? null) ? (int) $payload['service_fee_value'] : null,
            serviceFeeNote: self::stringValue($payload['service_fee_note'] ?? null),
            strictRefundAmountValue: is_numeric($payload['strict_refund_amount_value'] ?? null) ? (int) $payload['strict_refund_amount_value'] : null,
            maxPossibleRefundAmountValue: is_numeric($payload['max_possible_refund_amount_value'] ?? null) ? (int) $payload['max_possible_refund_amount_value'] : null,
            confidenceLevel: self::stringValue($payload['confidence_level'] ?? null) ?: 'low',
            manualReviewRequired: (bool) ($payload['manual_review_required'] ?? false),
            warnings: self::stringList($payload['warnings'] ?? null),
            explanation: self::stringList($payload['explanation'] ?? null),
            paidServicesPresent: (bool) ($payload['paid_services_present'] ?? false),
            documentLevelStops: self::stringList($payload['document_level_stops'] ?? null),
            insuranceItems: self::arrayList($payload['insurance_items'] ?? null),
        );
    }

    /**
     * @return array{
     *     product_type:string,
     *     services:list<array{label:string,amount_label:string,amount_value:?int,source:string}>,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     summary:string,
     *     service_fee_display:string,
     *     service_fee_value:?int,
     *     service_fee_note:string,
     *     strict_refund_amount_value:?int,
     *     max_possible_refund_amount_value:?int,
     *     confidence_level:string,
     *     manual_review_required:bool,
     *     warnings:list<string>,
     *     explanation:list<string>
     * }
     */
    public function toArray(): array
    {
        return [
            'product_type' => $this->productType,
            'contract_family' => $this->contractFamily,
            'services' => array_map(
                static fn (RefundServiceItem $item): array => $item->toArray(),
                $this->items,
            ),
            'refund_amount' => $this->refundAmount,
            'refund_amount_value' => $this->refundAmountValue,
            'summary' => $this->summary,
            'service_fee_display' => $this->serviceFeeDisplay,
            'service_fee_value' => $this->serviceFeeValue,
            'service_fee_note' => $this->serviceFeeNote,
            'strict_refund_amount_value' => $this->strictRefundAmountValue,
            'max_possible_refund_amount_value' => $this->maxPossibleRefundAmountValue,
            'confidence_level' => $this->confidenceLevel,
            'manual_review_required' => $this->manualReviewRequired,
            'warnings' => array_values($this->warnings),
            'explanation' => array_values($this->explanation),
            'paid_services_present' => $this->paidServicesPresent,
            'document_level_stops' => array_values($this->documentLevelStops),
            'insurance_items' => array_values($this->insuranceItems),
        ];
    }

    public function hasAutomaticEstimate(): bool
    {
        return $this->refundAmount !== '' || $this->items !== [];
    }

    public function servicesCount(): int
    {
        return count($this->items);
    }

    public function feeInlineLabel(): string
    {
        return match (true) {
            $this->serviceFeeDisplay === 'после проверки' => 'Точная стоимость — после проверки',
            $this->serviceFeeDisplay !== '' => 'Примерная стоимость услуг '.$this->serviceFeeDisplay,
            default => 'Примерная стоимость услуг уточняется',
        };
    }

    public function feeTooltip(): string
    {
        return $this->serviceFeeNote !== ''
            ? $this->serviceFeeNote
            : 'Точную стоимость подтвержу после ручной проверки.';
    }

    public function confidenceLabel(): string
    {
        return match ($this->confidenceLevel) {
            'high' => 'Высокая уверенность',
            'medium' => 'Средняя уверенность',
            'low' => 'Низкая уверенность',
            default => 'Уверенность уточняется',
        };
    }

    public function compositionHint(): string
    {
        if ($this->items === []) {
            return '';
        }

        $parts = [];
        foreach (array_slice($this->items, 0, 2) as $item) {
            $label = trim($item->label);
            $amount = trim($item->amountLabel);

            if ($label === '' || $amount === '') {
                continue;
            }

            $parts[] = $label.' — '.$amount;
        }

        if ($parts === []) {
            return '';
        }

        $remaining = count($this->items) - count($parts);
        if ($remaining > 0) {
            $parts[] = 'и ещё '.$remaining.' '.$this->pluralizeService($remaining);
        }

        return 'В сумму входит: '.implode(' · ', $parts);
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

    private static function stringValue(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * @param  mixed  $value
     * @return list<array<string, mixed>>
     */
    private static function arrayList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            $value,
            static fn (mixed $item): bool => is_array($item)
        ));
    }

    private function pluralizeService(int $count): string
    {
        $mod10 = $count % 10;
        $mod100 = $count % 100;

        return match (true) {
            $mod10 === 1 && $mod100 !== 11 => 'услуга',
            in_array($mod10, [2, 3, 4], true) && ! in_array($mod100, [12, 13, 14], true) => 'услуги',
            default => 'услуг',
        };
    }
}
