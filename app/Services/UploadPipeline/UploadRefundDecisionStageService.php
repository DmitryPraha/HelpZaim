<?php

namespace App\Services\UploadPipeline;

use App\Data\UploadResult\DocumentFacts;
use App\Data\UploadResult\RefundDecision;
use App\Data\UploadResult\RefundServiceItem;
use App\Data\UploadResult\RefundServices;
use App\Models\Upload;
use App\Services\CoolingPeriodCalculator;

class UploadRefundDecisionStageService
{
    /**
     * @param  array<string, mixed>  $estimate
     */
    public function buildRefundServices(array $estimate): RefundServices
    {
        $items = [];
        foreach ((array) ($estimate['services'] ?? []) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $items[] = RefundServiceItem::fromArray($item);
        }

        return new RefundServices(
            productType: is_string($estimate['product_type'] ?? null) ? trim((string) $estimate['product_type']) : 'unknown',
            contractFamily: is_string($estimate['contract_family'] ?? null) ? trim((string) $estimate['contract_family']) : '',
            items: $items,
            refundAmount: is_string($estimate['refund_amount'] ?? null) ? trim((string) $estimate['refund_amount']) : '',
            refundAmountValue: is_numeric($estimate['refund_amount_value'] ?? null) ? (int) $estimate['refund_amount_value'] : null,
            summary: is_string($estimate['summary'] ?? null) ? trim((string) $estimate['summary']) : '',
            serviceFeeDisplay: is_string($estimate['service_fee_display'] ?? null) ? trim((string) $estimate['service_fee_display']) : '',
            serviceFeeValue: is_numeric($estimate['service_fee_value'] ?? null) ? (int) $estimate['service_fee_value'] : null,
            serviceFeeNote: is_string($estimate['service_fee_note'] ?? null) ? trim((string) $estimate['service_fee_note']) : '',
            strictRefundAmountValue: is_numeric($estimate['strict_refund_amount_value'] ?? null) ? (int) $estimate['strict_refund_amount_value'] : null,
            maxPossibleRefundAmountValue: is_numeric($estimate['max_possible_refund_amount_value'] ?? null) ? (int) $estimate['max_possible_refund_amount_value'] : null,
            confidenceLevel: is_string($estimate['confidence_level'] ?? null) ? trim((string) $estimate['confidence_level']) : 'low',
            manualReviewRequired: (bool) ($estimate['manual_review_required'] ?? false),
            warnings: array_values(array_filter(
                is_array($estimate['warnings'] ?? null) ? $estimate['warnings'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            explanation: array_values(array_filter(
                is_array($estimate['explanation'] ?? null) ? $estimate['explanation'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            paidServicesPresent: (bool) ($estimate['paid_services_present'] ?? false),
            documentLevelStops: array_values(array_filter(
                is_array($estimate['document_level_stops'] ?? null) ? $estimate['document_level_stops'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            insuranceItems: array_values(array_filter(
                is_array($estimate['insurance_items'] ?? null) ? $estimate['insurance_items'] : [],
                static fn (mixed $item): bool => is_array($item)
            )),
        );
    }

    public function buildDecision(
        Upload $upload,
        DocumentFacts $facts,
        RefundServices $refundServices,
        bool $analysisInfrastructureFailed,
        string $friendlyFailureReason,
    ): RefundDecision {
        $coolingDaysLeft = $facts->coolingDaysLeft;
        $daysLeftLabel = match (true) {
            $coolingDaysLeft === null => '',
            $coolingDaysLeft > 0 => 'Осталось '.$coolingDaysLeft.' '.trans_choice('день|дня|дней', $coolingDaysLeft),
            $coolingDaysLeft === 0 => 'Сегодня последний день',
            default => 'Срок вышел '.abs($coolingDaysLeft).' '.trans_choice('день|дня|дней', abs($coolingDaysLeft)).' назад',
        };
        $deadlineToneClass = match (true) {
            $coolingDaysLeft === null => 'text-slate-600',
            $coolingDaysLeft > 7 => 'text-emerald-800',
            $coolingDaysLeft >= 0 => 'text-amber-800',
            default => 'text-rose-800',
        };
        $daysProgressPercent = $coolingDaysLeft !== null
            ? max(0, min(100, (int) round(($coolingDaysLeft / CoolingPeriodCalculator::PERIOD_DAYS) * 100)))
            : 45;
        $hasAutomaticEstimate = $refundServices->hasAutomaticEstimate();
        $resultTitle = match (true) {
            $refundServices->refundAmount !== '' && $coolingDaysLeft !== null && $coolingDaysLeft < 0 => 'Можно было вернуть '.$refundServices->refundAmount,
            $refundServices->refundAmount !== '' => 'Можно вернуть '.$refundServices->refundAmount,
            default => 'Можно вернуть деньги по этим файлам',
        };
        $lead = match (true) {
            ! $hasAutomaticEstimate => 'По этим файлам допуслуги автоматически не нашлись. Но ниже можно быстро проверить сумму по простому тесту.',
            in_array($refundServices->confidenceLevel, ['low', 'unknown'], true) => 'Система уже видит возможную сумму, но по этим файлам я всё равно проверю детали вручную.',
            $coolingDaysLeft !== null && $coolingDaysLeft < 0 => 'Срок уже вышел, но по этим файлам всё равно видно, сколько можно было вернуть.',
            $refundServices->servicesCount() === 1 => 'Мы нашли платную услугу в вашем договоре.',
            $refundServices->servicesCount() > 1 => 'Мы нашли несколько услуг, от которых можно отказаться.',
            default => 'Мы уже видим сумму, которую можно вернуть.',
        };
        $state = match (true) {
            in_array($upload->status, [Upload::STATUS_QUEUED, Upload::STATUS_PROCESSING], true) => 'processing',
            $upload->status === Upload::STATUS_FAILED => 'analysis_failed',
            ! $hasAutomaticEstimate => 'nothing_found',
            $coolingDaysLeft !== null && $coolingDaysLeft < 0 => 'expired',
            $upload->status === Upload::STATUS_COMPLETED => 'result_found',
            default => 'processing',
        };

        return new RefundDecision(
            state: $state,
            title: $resultTitle,
            lead: $lead,
            amountNoteLabel: $coolingDaysLeft !== null && $coolingDaysLeft < 0 ? 'можно было вернуть' : 'доступно к возврату',
            daysLeftLabel: $daysLeftLabel,
            deadlineToneClass: $deadlineToneClass,
            daysProgressPercent: $daysProgressPercent,
            analysisInfrastructureFailed: $analysisInfrastructureFailed,
            friendlyFailureReason: $friendlyFailureReason,
        );
    }
}
