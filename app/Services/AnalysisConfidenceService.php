<?php

namespace App\Services;

class AnalysisConfidenceService
{
    public const BAND_HIGH = 'high';
    public const BAND_MEDIUM = 'medium';
    public const BAND_LOW = 'low';
    public const BAND_UNKNOWN = 'unknown';

    public function band(?float $confidence): string
    {
        if (! is_numeric($confidence)) {
            return self::BAND_UNKNOWN;
        }

        $value = (float) $confidence;
        $high = (float) config('security.analysis_confidence.high_threshold', 0.78);
        $medium = (float) config('security.analysis_confidence.medium_threshold', 0.52);

        if ($value >= $high) {
            return self::BAND_HIGH;
        }

        if ($value >= $medium) {
            return self::BAND_MEDIUM;
        }

        return self::BAND_LOW;
    }

    /**
     * @param  array<string, mixed>  $estimate
     * @param  array<string, mixed>  $analysisPayload
     */
    public function requiresManualReview(?float $confidence, array $estimate, array $analysisPayload = []): bool
    {
        $band = $this->band($confidence);

        if ($band === self::BAND_LOW || $band === self::BAND_UNKNOWN) {
            return true;
        }

        $refundAmountValue = isset($estimate['refund_amount_value']) ? (int) ($estimate['refund_amount_value'] ?? 0) : 0;
        $servicesCount = isset($estimate['services_count']) ? (int) ($estimate['services_count'] ?? 0) : 0;
        $knownServices = is_array($analysisPayload['known_services'] ?? null) ? $analysisPayload['known_services'] : [];

        return $refundAmountValue <= 0 && $servicesCount <= 0 && $knownServices === [];
    }

    /**
     * @param  array<string, mixed>  $estimate
     */
    public function canShowPublicEstimate(?float $confidence, array $estimate): bool
    {
        $refundAmountValue = isset($estimate['refund_amount_value']) ? (int) ($estimate['refund_amount_value'] ?? 0) : 0;
        $servicesCount = isset($estimate['services_count']) ? (int) ($estimate['services_count'] ?? 0) : 0;

        return $refundAmountValue > 0 || $servicesCount > 0;
    }
}
