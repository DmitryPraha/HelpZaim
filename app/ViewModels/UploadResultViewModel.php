<?php

namespace App\ViewModels;

use App\Data\UploadResult\DocumentFacts;
use App\Data\UploadResult\RefundDecision;
use App\Data\UploadResult\RefundServices;

final class UploadResultViewModel
{
    /**
     * @param  list<string>  $trustItems
     */
    public function __construct(
        public readonly string $state,
        public readonly DocumentFacts $facts,
        public readonly RefundServices $refundServices,
        public readonly RefundDecision $decision,
        public readonly string $backUrl,
        public readonly string $refreshUrl,
        public readonly ?string $writeToMeUrl,
        public readonly ?string $fallbackDiagnosticBaseUrl,
        public readonly array $trustItems,
    ) {
    }

    public function showQuickTestFallback(): bool
    {
        return ! $this->refundServices->hasAutomaticEstimate();
    }
}
