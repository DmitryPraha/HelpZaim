<?php

namespace App\Services;

use App\Models\Upload;

class UploadLifecycleService
{
    public function markUploaded(Upload $upload, ?string $reason = null): void
    {
        $this->transition($upload, Upload::LIFECYCLE_UPLOADED, $reason);
    }

    public function markParsing(Upload $upload): void
    {
        $this->transition($upload, Upload::LIFECYCLE_PARSING, null);
    }

    public function markEstimateReady(Upload $upload): void
    {
        $this->transition($upload, Upload::LIFECYCLE_ESTIMATE_READY, null);
    }

    public function markNothingFound(Upload $upload, ?string $reason = null): void
    {
        $this->transition($upload, Upload::LIFECYCLE_NOTHING_FOUND, $reason);
    }

    public function markAnalysisFailed(Upload $upload, ?string $reason = null): void
    {
        $this->transition($upload, Upload::LIFECYCLE_ANALYSIS_FAILED, $reason);
    }

    private function transition(Upload $upload, string $status, ?string $reason): void
    {
        $upload->forceFill([
            'lifecycle_status' => $status,
            'lifecycle_reason' => $reason,
            'lifecycle_changed_at' => now(),
        ])->save();
    }
}
