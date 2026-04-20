<?php

namespace App\Services\UploadPipeline;

use App\Models\Upload;
use App\Services\DocumentAnalysisService;
use App\Services\ExtractorService;
use App\Services\JavaAnalysisBridgeService;

class UploadExtractionStageService
{
    public function __construct(
        private readonly JavaAnalysisBridgeService $javaAnalysisBridge,
        private readonly ExtractorService $extractor,
        private readonly DocumentAnalysisService $analysisService,
    ) {
    }

    /**
     * @return array{
     *     result:array<string,mixed>,
     *     analysis_payload:?array<string,mixed>,
     *     analysis_version:?string,
     *     analysis_confidence:?float
     * }
     */
    public function run(Upload $upload): array
    {
        $driver = (string) config('security.document_analysis.driver', 'local');
        $analysisPayload = null;
        $analysisVersion = null;
        $analysisConfidenceValue = null;
        $result = null;
        $sourceDocuments = $upload->sourceDocuments();
        $hasMultipleSourceDocuments = count($sourceDocuments) > 1;

        if ($driver === 'java_api') {
            $result = $this->javaAnalysisBridge->analyze($upload);
            $analysisPayload = is_array($result['analysis_payload'] ?? null) ? $result['analysis_payload'] : null;
            $analysisVersion = is_string($result['analysis_version'] ?? null) ? $result['analysis_version'] : null;
            $analysisConfidenceValue = isset($result['analysis_confidence']) ? (float) $result['analysis_confidence'] : null;

            if (
                ($result['status'] ?? null) === Upload::STATUS_FAILED
                && (bool) config('security.document_analysis.java_api.allow_php_fallback', false)
            ) {
                $result = null;
                $analysisPayload = null;
                $analysisVersion = null;
                $analysisConfidenceValue = null;
            }
        }

        if ($result === null) {
            $result = $hasMultipleSourceDocuments
                ? $this->extractor->extractStoredDocuments($sourceDocuments)
                : $this->extractor->extract($upload);

            if (
                ($result['status'] ?? null) === Upload::STATUS_FAILED
                && str_contains(mb_strtolower((string) ($upload->mime ?? '')), 'pdf')
                && ! $hasMultipleSourceDocuments
            ) {
                $result = $this->extractor->extract($upload);
            }
        }

        if (($result['status'] ?? null) === Upload::STATUS_COMPLETED && filled($result['extracted_text']) && $analysisPayload === null) {
            $analysis = $this->analysisService->analyze((string) $result['extracted_text']);
            $analysisPayload = $analysis->toArray();
            $analysisPayload['analysis_source'] = $result['analysis_source'] ?? null;
            $analysisPayload['ocr_page_count'] = (int) ($result['ocr_page_count'] ?? 0);
            $analysisVersion = $analysis->version;
            $analysisConfidenceValue = $analysis->confidence;
        }

        return [
            'result' => $result ?? ['status' => Upload::STATUS_FAILED],
            'analysis_payload' => $analysisPayload,
            'analysis_version' => $analysisVersion,
            'analysis_confidence' => $analysisConfidenceValue,
        ];
    }
}
