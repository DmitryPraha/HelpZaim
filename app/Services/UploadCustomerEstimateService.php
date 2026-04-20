<?php

namespace App\Services;

use App\Models\Upload;
use Illuminate\Support\Facades\Cache;

class UploadCustomerEstimateService
{
    private const ESTIMATE_CACHE_TTL_SECONDS = 900;
    private const REFUND_ANALYSIS_SCHEMA_VERSION = 12;
    private const REFUND_SERVICES_SCHEMA_VERSION = 17;

    public function __construct(
        private readonly ExtractorService $extractorService,
        private readonly DocumentAnalysisService $analysisService,
        private readonly RefundableServicesAnalysisService $refundableServicesAnalysis,
    ) {
    }

    /**
     * @return array{
     *     product_type:string,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     services:list<array{label:string,amount_label:string,amount_value:int,source:string}>,
     *     services_count:int,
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
    public function estimate(Upload $claimCase): array
    {
        $signature = $this->estimateSignature($claimCase);
        $cached = $this->estimateFromPayloadCache($claimCase, $signature);
        if ($cached !== null) {
            return $cached;
        }

        $analysis = is_array($claimCase->analysis_payload ?? null) ? $claimCase->analysis_payload : [];
        $text = is_string($claimCase->extracted_text ?? null) ? (string) $claimCase->extracted_text : '';
        $productType = $this->detectProductType($claimCase, $analysis, $text);
        $refundAnalysis = $this->resolveRefundAnalysis($claimCase, $analysis, $text);
        $suppressLoanOnlyFallback = $this->shouldSuppressLoanOnlyRefundFallback($productType, $text, $refundAnalysis);

        $services = $this->resolveServices($productType, $text, $analysis, $refundAnalysis);

        $servicesTotal = $this->sumServices($services);
        $strictRefundAmountValue = (int) ($refundAnalysis['totals']['strict_refund_amount'] ?? 0);
        $maxPossibleRefundAmountValue = (int) ($refundAnalysis['totals']['max_possible_refund_amount'] ?? 0);
        $refundAmountValue = $servicesTotal > 0
            ? $servicesTotal
            : ($strictRefundAmountValue > 0 ? $strictRefundAmountValue : 0);

        if ($servicesTotal > 0) {
            $strictRefundAmountValue = $servicesTotal;
            $maxPossibleRefundAmountValue = max($maxPossibleRefundAmountValue, $servicesTotal);
        }

        if ($refundAmountValue <= 0 && ! $suppressLoanOnlyFallback && ! $this->refundAnalysisRepresentsStructuredDecision($refundAnalysis)) {
            $refundAmountValue = $maxPossibleRefundAmountValue > 0
                ? $maxPossibleRefundAmountValue
                : $this->parseAmount($analysis['domain']['refundable_amount'] ?? null);
        }

        $fee = $this->estimateFee($productType, $refundAmountValue);

        $estimate = [
            'product_type' => $productType,
            'contract_family' => is_string($refundAnalysis['contract_family'] ?? null)
                ? (string) $refundAnalysis['contract_family']
                : $this->mapProductTypeToContractFamily($productType),
            'refund_amount' => $refundAmountValue > 0 ? $this->formatMoney($refundAmountValue) : '',
            'refund_amount_value' => $refundAmountValue > 0 ? $refundAmountValue : null,
            'services' => array_values($services),
            'services_count' => count($services),
            'summary' => $this->buildSummary($services, $refundAmountValue, $productType),
            'service_fee_display' => $fee['display'],
            'service_fee_value' => $fee['value'],
            'service_fee_note' => $fee['note'],
            'strict_refund_amount_value' => $strictRefundAmountValue > 0 ? $strictRefundAmountValue : null,
            'max_possible_refund_amount_value' => $maxPossibleRefundAmountValue > 0 ? $maxPossibleRefundAmountValue : null,
            'confidence_level' => is_string($refundAnalysis['confidence_level'] ?? null) ? (string) $refundAnalysis['confidence_level'] : 'low',
            'manual_review_required' => (bool) ($refundAnalysis['manual_review_required'] ?? false),
            'warnings' => array_values(array_filter(
                is_array($refundAnalysis['warnings'] ?? null) ? $refundAnalysis['warnings'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            'explanation' => array_values(array_filter(
                is_array($refundAnalysis['explanation'] ?? null) ? $refundAnalysis['explanation'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            'paid_services_present' => (bool) ($refundAnalysis['paid_services_present'] ?? false),
            'document_level_stops' => array_values(array_filter(
                is_array($refundAnalysis['document_level_stops'] ?? null) ? $refundAnalysis['document_level_stops'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            'insurance_items' => array_values(array_filter(
                is_array($refundAnalysis['insurance_items'] ?? null) ? $refundAnalysis['insurance_items'] : [],
                static fn (mixed $item): bool => is_array($item)
            )),
        ];

        $this->persistEstimateCache($claimCase, $estimate, $signature);

        return $estimate;
    }

    /**
     * @return array{
     *     product_type:string,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     services:list<array{label:string,amount_label:string,amount_value:int,source:string}>,
     *     services_count:int,
     *     summary:string,
     *     service_fee_display:string,
     *     service_fee_value:?int,
     *     service_fee_note:string
     * }
     */
    public function estimateWithRecovery(Upload $claimCase): array
    {
        $signature = $this->estimateSignature($claimCase);
        $cached = $this->estimateFromPayloadCache($claimCase, $signature);
        if ($cached !== null) {
            return $cached;
        }

        if (! $claimCase->exists || $claimCase->getKey() === null) {
            return $this->estimateWithRecoveryUncached($claimCase, $signature);
        }

        return Cache::remember(
            $this->estimateCacheKey($claimCase, $signature),
            now()->addSeconds(self::ESTIMATE_CACHE_TTL_SECONDS),
            fn (): array => $this->estimateWithRecoveryUncached($claimCase->fresh() ?? $claimCase, $signature),
        );
    }

    /**
     * @param  string  $signature
     * @return array{
     *     product_type:string,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     services:list<array{label:string,amount_label:string,amount_value:int,source:string}>,
     *     services_count:int,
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
    private function estimateWithRecoveryUncached(Upload $claimCase, string $signature): array
    {
        $estimate = $this->estimate($claimCase);

        if (! $this->shouldAttemptRecovery($claimCase, $estimate)) {
            return $estimate;
        }

        if (($estimate['product_type'] ?? '') === 'mortgage') {
            $mortgageEstimate = $this->recoverMortgageEstimate($claimCase, $estimate);
            if ($mortgageEstimate !== null) {
                $this->persistEstimateCache($claimCase, $mortgageEstimate, $signature);

                return $mortgageEstimate;
            }
        }

        if ($claimCase->status !== Upload::STATUS_COMPLETED || count($claimCase->sourceDocuments()) <= 1) {
            return $estimate;
        }

        $documentSets = $this->buildRecoveryDocumentSets($claimCase, (string) ($estimate['product_type'] ?? 'unknown'));
        $bestEstimate = $estimate;
        $bestScore = $this->estimateScore($estimate);
        $bestRecoveredText = null;
        $bestAnalysisPayload = null;
        $bestAnalysisVersion = null;
        $bestAnalysisConfidence = null;
        $seenTextHashes = [];
        $currentTextHash = sha1(trim((string) ($claimCase->extracted_text ?? '')));

        foreach ($documentSets as $documents) {
            if ($documents === []) {
                continue;
            }

            $recovered = $this->extractorService->extractStoredDocuments($documents);
            $recoveredText = is_string($recovered['extracted_text'] ?? null) ? trim((string) $recovered['extracted_text']) : '';

            if (($recovered['status'] ?? null) !== Upload::STATUS_COMPLETED || $recoveredText === '') {
                continue;
            }

            $recoveredHash = sha1($recoveredText);
            if ($recoveredHash === $currentTextHash || isset($seenTextHashes[$recoveredHash])) {
                continue;
            }
            $seenTextHashes[$recoveredHash] = true;

            $analysis = $this->analysisService->analyze($recoveredText);
            $analysisPayload = $analysis->toArray();
            $analysisPayload['analysis_source'] = $recovered['analysis_source'] ?? null;
            $analysisPayload['ocr_page_count'] = (int) ($recovered['ocr_page_count'] ?? 0);

            $candidateUpload = clone $claimCase;
            $candidateUpload->extracted_text = $recoveredText;
            $candidateUpload->analysis_payload = $analysisPayload;

            $candidateEstimate = $this->estimate($candidateUpload);
            $candidateScore = $this->estimateScore($candidateEstimate);

            if ($candidateScore <= $bestScore) {
                continue;
            }

            $bestEstimate = $candidateEstimate;
            $bestScore = $candidateScore;
            $bestRecoveredText = $recoveredText;
            $bestAnalysisPayload = $analysisPayload;
            $bestAnalysisVersion = $analysis->version;
            $bestAnalysisConfidence = $analysis->confidence;
        }

        if ($bestRecoveredText !== null && $bestAnalysisPayload !== null) {
            $claimCase->forceFill([
                'extracted_text' => $bestRecoveredText,
                'analysis_payload' => $bestAnalysisPayload,
                'analysis_version' => $bestAnalysisVersion,
                'analysis_confidence' => $bestAnalysisConfidence,
                'reason' => null,
            ])->save();

            $claimCase->refresh();
        }

        $this->persistEstimateCache($claimCase, $bestEstimate, $signature);

        return $bestEstimate;
    }

    /**
     * @param  array{
     *     product_type:string,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     services:list<array{label:string,amount_label:string,amount_value:int,source:string}>,
     *     services_count:int,
     *     summary:string,
     *     service_fee_display:string,
     *     service_fee_value:?int,
     *     service_fee_note:string
     * }  $estimate
     * @return array{
     *     product_type:string,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     services:list<array{label:string,amount_label:string,amount_value:int,source:string}>,
     *     services_count:int,
     *     summary:string,
     *     service_fee_display:string,
     *     service_fee_value:?int,
     *     service_fee_note:string
     * }|null
     */
    private function recoverMortgageEstimate(Upload $claimCase, array $estimate): ?array
    {
        $documents = $this->documentsByRole($claimCase->sourceDocuments(), [
            'insurance_document',
            'add_services_application',
            'mortgage_contract',
        ]);

        if ($documents === []) {
            return null;
        }

        $mergedServices = [];
        $recoveredTexts = [];
        $seenTextHashes = [];
        $currentTextHash = sha1(trim((string) ($claimCase->extracted_text ?? '')));

        foreach ($documents as $document) {
            $recovered = $this->extractorService->extractStoredDocuments([$document]);
            $recoveredText = is_string($recovered['extracted_text'] ?? null) ? trim((string) $recovered['extracted_text']) : '';

            if (($recovered['status'] ?? null) !== Upload::STATUS_COMPLETED || $recoveredText === '') {
                continue;
            }

            $recoveredHash = sha1($recoveredText);
            if ($recoveredHash === $currentTextHash || isset($seenTextHashes[$recoveredHash])) {
                continue;
            }
            $seenTextHashes[$recoveredHash] = true;

            $candidateUpload = clone $claimCase;
            $candidateUpload->extracted_text = $recoveredText;
            $candidateUpload->analysis_payload = [];

            $candidateEstimate = $this->estimate($candidateUpload);
            if (! $this->hasVisibleEstimate($candidateEstimate)) {
                continue;
            }

            foreach ((array) ($candidateEstimate['services'] ?? []) as $service) {
                if (! is_array($service)) {
                    continue;
                }

                $this->pushService($mergedServices, [
                    'label' => (string) ($service['label'] ?? ''),
                    'amount_value' => (int) ($service['amount_value'] ?? 0),
                    'source' => (string) ($service['source'] ?? 'analysis'),
                ]);
            }

            $label = is_string($document['original_name'] ?? null) ? trim((string) $document['original_name']) : 'Документ';
            $recoveredTexts[] = '=== '.$label." ===\n".$recoveredText;
        }

        if ($mergedServices === []) {
            return null;
        }

        $mergedEstimate = $this->buildEstimateFromServices('mortgage', $mergedServices);

        if ($this->estimateScore($mergedEstimate) <= $this->estimateScore($estimate)) {
            return null;
        }

        $joinedText = trim(implode("\n\n", $recoveredTexts));
        if ($joinedText !== '') {
            $analysis = $this->analysisService->analyze($joinedText);
            $analysisPayload = $analysis->toArray();

            $claimCase->forceFill([
                'extracted_text' => mb_substr($joinedText, 0, 160000),
                'analysis_payload' => $analysisPayload,
                'analysis_version' => $analysis->version,
                'analysis_confidence' => $analysis->confidence,
                'reason' => null,
            ])->save();

            $claimCase->refresh();
        }

        return $mergedEstimate;
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @param  array<string, mixed>  $refundAnalysis
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function resolveServices(string $productType, string $text, array $analysis, array $refundAnalysis): array
    {
        $services = $this->filterServicesAgainstRawTextContext(
            $this->servicesFromRefundAnalysis($refundAnalysis),
            $text
        );
        if ($services !== []) {
            $services = $this->normalizeResolvedServices($services);

            if ($this->shouldUseTrustedRefundAnalysisServices($refundAnalysis, $services)) {
                return $services;
            }

            $fallbackServices = $this->filterServicesAgainstRawTextContext(
                $this->fallbackServices($analysis),
                $text
            );
            $reconciledServices = $this->normalizeResolvedServices(
                $this->mergeServices($services, $fallbackServices)
            );

            if ($this->shouldPreferResolvedServices($reconciledServices, $services)) {
                return $reconciledServices;
            }

            return $services;
        }

        if ($this->shouldSuppressLoanOnlyRefundFallback($productType, $text, $refundAnalysis)) {
            return [];
        }

        $candidates = [
            $this->extractDoctorLicenseServices($text),
            $productType === 'mortgage'
                ? $this->mergeServices(
                    $this->extractMortgageRefundableServices($text),
                    $this->extractMortgageNarrativeServices($text),
                )
                : $this->extractAcceptedServices($text),
            $this->extractAcceptedServices($text),
            $this->extractMortgageRefundableServices($text),
            $this->extractMortgageNarrativeServices($text),
            $this->fallbackServices($analysis),
        ];

        foreach ($candidates as $candidate) {
            $candidate = $this->normalizeResolvedServices(
                $this->filterServicesAgainstRawTextContext($candidate, $text)
            );
            if ($candidate !== []) {
                return $candidate;
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     */
    private function shouldUseTrustedRefundAnalysisServices(array $refundAnalysis, array $services): bool
    {
        if ($services === []) {
            return false;
        }

        $confidenceLevel = mb_strtolower(trim((string) ($refundAnalysis['confidence_level'] ?? 'low')));
        $manualReviewRequired = (bool) ($refundAnalysis['manual_review_required'] ?? false);
        $strict = (int) ($refundAnalysis['totals']['strict_refund_amount'] ?? 0);
        $max = (int) ($refundAnalysis['totals']['max_possible_refund_amount'] ?? 0);

        if ($confidenceLevel === 'low' || $manualReviewRequired || $strict <= 0 || $max <= 0) {
            return false;
        }

        if ($this->refundAnalysisHasTrustedSupportingDocuments($refundAnalysis, $services)) {
            return true;
        }

        return $this->refundAnalysisServicesAreExplainable($refundAnalysis, $services);
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     */
    private function refundAnalysisHasTrustedSupportingDocuments(array $refundAnalysis, array $services): bool
    {
        $trustedTypes = [
            'additional_services_statement',
            'insurance_policy',
            'insurance_application',
            'insurance_kid',
            'software_license',
            'service_certificate',
            'medical_service_application',
            'legal_service_application',
            'payment_receipt',
        ];

        foreach ((array) ($refundAnalysis['documents'] ?? []) as $document) {
            if (! is_array($document)) {
                continue;
            }

            if (array_key_exists('linked', $document) && ! (bool) ($document['linked'] ?? false)) {
                continue;
            }

            $type = trim((string) ($document['type'] ?? ''));
            if (in_array($type, $trustedTypes, true)) {
                return true;
            }
        }

        foreach ($services as $service) {
            $source = trim((string) ($service['source'] ?? ''));
            if (in_array($source, $trustedTypes, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     * @param  list<array<string, mixed>>  $services
     */
    private function refundAnalysisServicesAreExplainable(array $refundAnalysis, array $services): bool
    {
        $contractFamily = trim((string) ($refundAnalysis['contract_family'] ?? ''));
        if ($contractFamily === '') {
            return false;
        }

        foreach ($services as $service) {
            $amountType = trim((string) ($service['amount_type'] ?? ''));
            $includeReason = trim((string) ($service['include_reason'] ?? ''));
            $evidenceSpan = trim((string) ($service['evidence_span'] ?? ''));

            if ($amountType === '' || $includeReason === '' || $evidenceSpan === '') {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     */
    private function shouldSuppressLoanOnlyRefundFallback(string $productType, string $text, array $refundAnalysis): bool
    {
        if (! in_array($productType, ['mfo', 'credit'], true)) {
            return false;
        }

        if ((int) ($refundAnalysis['totals']['strict_refund_amount'] ?? 0) > 0) {
            return false;
        }

        if ((int) ($refundAnalysis['totals']['max_possible_refund_amount'] ?? 0) > 0) {
            return false;
        }

        if ($this->refundAnalysisHasTrustedSupportingDocuments($refundAnalysis, [])) {
            return false;
        }

        if ($this->servicesFromRefundAnalysis($refundAnalysis) !== []) {
            return false;
        }

        if ($this->refundAnalysisSignalsNoPaidServices($refundAnalysis)) {
            return true;
        }

        return $this->textSignalsNoPaidServices($text);
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     */
    private function refundAnalysisRepresentsStructuredDecision(array $refundAnalysis): bool
    {
        if ($refundAnalysis === []) {
            return false;
        }

        if (array_key_exists('paid_services_present', $refundAnalysis)) {
            return true;
        }

        if ((array) ($refundAnalysis['document_level_stops'] ?? []) !== []) {
            return true;
        }

        if ((array) ($refundAnalysis['services_found'] ?? []) !== []) {
            return true;
        }

        if ((int) ($refundAnalysis['totals']['strict_refund_amount'] ?? 0) > 0) {
            return true;
        }

        if ((int) ($refundAnalysis['totals']['max_possible_refund_amount'] ?? 0) > 0) {
            return true;
        }

        return is_string($refundAnalysis['confidence_level'] ?? null)
            && trim((string) $refundAnalysis['confidence_level']) !== '';
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     */
    private function refundAnalysisSignalsNoPaidServices(array $refundAnalysis): bool
    {
        $hasExplicitDocumentStop = false;

        foreach ((array) ($refundAnalysis['document_level_stops'] ?? []) as $stop) {
            if (! is_string($stop)) {
                continue;
            }

            if (in_array(trim($stop), [
                'loan_contract_services_not_applicable',
                'loan_contract_not_linked_to_other_contracts',
                'services_are_free',
            ], true)) {
                $hasExplicitDocumentStop = true;
                return true;
            }
        }

        if (
            array_key_exists('paid_services_present', $refundAnalysis)
            && (bool) ($refundAnalysis['paid_services_present'] ?? true) === false
            && $hasExplicitDocumentStop
        ) {
            return true;
        }

        foreach ((array) ($refundAnalysis['explanation'] ?? []) as $item) {
            if (! is_string($item)) {
                continue;
            }

            $normalized = $this->normalizeAmountContext($item);
            if (
                str_contains($normalized, 'услуги за отдельную плату не указаны')
                || str_contains($normalized, 'дополнительные услуги не подтверждены')
                || str_contains($normalized, 'дополнительные услуги отсутствуют')
            ) {
                return true;
            }
        }

        return false;
    }

    private function textSignalsNoPaidServices(string $text): bool
    {
        $normalized = $this->normalizeAmountContext($text);
        if ($normalized === '') {
            return false;
        }

        return preg_match(
            '/(?:п\.\s*15|\b15\b[\s\S]{0,120}оказываем(?:ые|ая)\s+услуг[аиы])[\s\S]{0,900}не\s+применимо|оказываем(?:ые|ая)\s+услуг[аиы][\s\S]{0,220}за\s+отдельную\s+плату[\s\S]{0,220}не\s+применимо|услуги\s+за\s+отдельную\s+плату\s+не\s+указаны|дополнительные\s+услуги\s+не\s+подключал(?:ись|ась|ся)|дополнительные\s+услуги\s+отсутствуют|не\s+связан[ао]?\s+с\s+заключением\s+других\s+договор|в\s+том\s+числе\s+страхов(?:ых|ого)?|бесплатн(?:о|ая|ые)|без\s+взимания\s+платы/u',
            $normalized
        ) === 1;
    }

    private function estimateSignature(Upload $claimCase): string
    {
        $analysis = is_array($claimCase->analysis_payload ?? null) ? $claimCase->analysis_payload : [];
        unset(
            $analysis['refund_services'],
            $analysis['refund_services_signature'],
            $analysis['refund_services_schema_version'],
            $analysis['refund_decision'],
            $analysis['document_facts'],
            $analysis['estimate_cache_signature']
        );

        $payloadJson = json_encode($analysis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';
        $sourceDocumentsJson = json_encode($claimCase->sourceDocuments(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]';
        $text = is_string($claimCase->extracted_text ?? null) ? trim((string) $claimCase->extracted_text) : '';

        return sha1(implode('|', [
            (string) self::REFUND_ANALYSIS_SCHEMA_VERSION,
            (string) self::REFUND_SERVICES_SCHEMA_VERSION,
            (string) $claimCase->status,
            (string) ($claimCase->analysis_version ?? ''),
            sha1($payloadJson),
            sha1($sourceDocumentsJson),
            sha1($text),
        ]));
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @return array<string, mixed>
     */
    private function resolveRefundAnalysis(Upload $claimCase, array &$analysis, string $text): array
    {
        $cachedRefundAnalysis = is_array($analysis['refund_analysis'] ?? null)
            ? $analysis['refund_analysis']
            : null;
        $cachedVersion = (int) ($analysis['refund_analysis_schema_version'] ?? 0);
        $invalidatePositiveLoanOnlyResult = $cachedRefundAnalysis !== null
            && $this->shouldInvalidateCachedPositiveLoanOnlyResult($cachedRefundAnalysis, null, $text);

        if (
            $cachedRefundAnalysis !== null
            && $cachedVersion >= self::REFUND_ANALYSIS_SCHEMA_VERSION
            && ! $invalidatePositiveLoanOnlyResult
        ) {
            $analysis = $this->refundableServicesAnalysis->enrichAnalysisPayload($analysis, $text, $claimCase->sourceDocuments());
            $analysis['refund_analysis_schema_version'] = self::REFUND_ANALYSIS_SCHEMA_VERSION;

            if ($claimCase->exists && $claimCase->getKey() !== null) {
                $claimCase->forceFill([
                    'analysis_payload' => $analysis,
                ])->save();
            } else {
                $claimCase->analysis_payload = $analysis;
            }

            return is_array($analysis['refund_analysis'] ?? null) ? $analysis['refund_analysis'] : [];
        }

        $analysis = $this->clearDerivedRefundAnalysisState($analysis);
        if ($invalidatePositiveLoanOnlyResult) {
            $analysis = $this->clearDerivedLoanOnlyServiceHintState($analysis);
        }

        $analysis = $this->refundableServicesAnalysis->enrichAnalysisPayload($analysis, $text, $claimCase->sourceDocuments());
        $refundAnalysis = is_array($analysis['refund_analysis'] ?? null)
            ? $analysis['refund_analysis']
            : [];
        $analysis['refund_analysis_schema_version'] = self::REFUND_ANALYSIS_SCHEMA_VERSION;

        if ($claimCase->exists && $claimCase->getKey() !== null) {
            $claimCase->forceFill([
                'analysis_payload' => $analysis,
            ])->save();
        } else {
            $claimCase->analysis_payload = $analysis;
        }

        return $refundAnalysis;
    }

    /**
     * @return array{
     *     product_type:string,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     services:list<array{label:string,amount_label:string,amount_value:int,source:string}>,
     *     services_count:int,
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
     * }|null
     */
    private function estimateFromPayloadCache(Upload $claimCase, string $signature): ?array
    {
        $analysis = is_array($claimCase->analysis_payload ?? null) ? $claimCase->analysis_payload : [];
        $cachedRefundAnalysisVersion = (int) ($analysis['refund_analysis_schema_version'] ?? 0);
        $cachedEstimateVersion = (int) ($analysis['refund_services_schema_version'] ?? 0);
        $cachedSignature = is_string($analysis['refund_services_signature'] ?? null)
            ? trim((string) $analysis['refund_services_signature'])
            : '';
        $cachedEstimate = is_array($analysis['refund_services'] ?? null) ? $analysis['refund_services'] : null;

        if (
            $cachedRefundAnalysisVersion < self::REFUND_ANALYSIS_SCHEMA_VERSION
            || $cachedEstimateVersion < self::REFUND_SERVICES_SCHEMA_VERSION
            || $cachedSignature === ''
            || $cachedSignature !== $signature
            || $cachedEstimate === null
        ) {
            return null;
        }

        $cachedRefundAnalysis = is_array($analysis['refund_analysis'] ?? null)
            ? $analysis['refund_analysis']
            : [];
        $text = is_string($claimCase->extracted_text ?? null) ? trim((string) $claimCase->extracted_text) : '';

        if ($this->shouldInvalidateCachedPositiveLoanOnlyResult($cachedRefundAnalysis, $cachedEstimate, $text)) {
            return null;
        }

        return $this->normalizeEstimateShape($cachedEstimate);
    }

    /**
     * @param  array<string, mixed>  $estimate
     * @return array{
     *     product_type:string,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     services:list<array{label:string,amount_label:string,amount_value:int,source:string}>,
     *     services_count:int,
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
    private function normalizeEstimateShape(array $estimate): array
    {
        $services = array_values(array_filter(array_map(
            static function (mixed $item): ?array {
                if (! is_array($item)) {
                    return null;
                }

                return [
                    'label' => is_string($item['label'] ?? null) ? trim((string) $item['label']) : '',
                    'amount_label' => is_string($item['amount_label'] ?? null) ? trim((string) $item['amount_label']) : '',
                    'amount_value' => is_numeric($item['amount_value'] ?? null) ? (int) $item['amount_value'] : 0,
                    'source' => is_string($item['source'] ?? null) ? trim((string) $item['source']) : 'analysis',
                    'amount_type' => is_string($item['amount_type'] ?? null) ? trim((string) $item['amount_type']) : '',
                    'service_type' => is_string($item['service_type'] ?? null) ? trim((string) $item['service_type']) : '',
                    'contract_family' => is_string($item['contract_family'] ?? null) ? trim((string) $item['contract_family']) : '',
                    'insurance_type' => is_string($item['insurance_type'] ?? null) ? trim((string) $item['insurance_type']) : '',
                    'mandatory_status' => is_string($item['mandatory_status'] ?? null) ? trim((string) $item['mandatory_status']) : '',
                    'evidence_span' => is_string($item['evidence_span'] ?? null) ? trim((string) $item['evidence_span']) : '',
                    'include_reason' => is_string($item['include_reason'] ?? null) ? trim((string) $item['include_reason']) : '',
                    'source_document_type' => is_string($item['source_document_type'] ?? null) ? trim((string) $item['source_document_type']) : '',
                    'source_file_name' => is_string($item['source_file_name'] ?? null) ? trim((string) $item['source_file_name']) : '',
                ];
            },
            is_array($estimate['services'] ?? null) ? $estimate['services'] : [],
        ), static fn (?array $item): bool => $item !== null));

        $refundAmountValue = $this->canonicalRefundAmountValue(
            $services,
            is_numeric($estimate['refund_amount_value'] ?? null) ? (int) $estimate['refund_amount_value'] : null,
            is_numeric($estimate['strict_refund_amount_value'] ?? null) ? (int) $estimate['strict_refund_amount_value'] : null,
            is_numeric($estimate['max_possible_refund_amount_value'] ?? null) ? (int) $estimate['max_possible_refund_amount_value'] : null,
        );
        $strictRefundAmountValue = $this->canonicalStrictAmountValue(
            $services,
            is_numeric($estimate['strict_refund_amount_value'] ?? null) ? (int) $estimate['strict_refund_amount_value'] : null,
        );
        $maxPossibleRefundAmountValue = $this->canonicalMaxAmountValue(
            $services,
            is_numeric($estimate['max_possible_refund_amount_value'] ?? null) ? (int) $estimate['max_possible_refund_amount_value'] : null,
        );

        return [
            'product_type' => is_string($estimate['product_type'] ?? null) ? (string) $estimate['product_type'] : 'unknown',
            'contract_family' => is_string($estimate['contract_family'] ?? null) ? (string) $estimate['contract_family'] : '',
            'refund_amount' => $refundAmountValue !== null && $refundAmountValue > 0 ? $this->formatMoney($refundAmountValue) : '',
            'refund_amount_value' => $refundAmountValue,
            'services' => $services,
            'services_count' => is_numeric($estimate['services_count'] ?? null) ? (int) $estimate['services_count'] : count($services),
            'summary' => is_string($estimate['summary'] ?? null) ? (string) $estimate['summary'] : '',
            'service_fee_display' => is_string($estimate['service_fee_display'] ?? null) ? (string) $estimate['service_fee_display'] : '',
            'service_fee_value' => is_numeric($estimate['service_fee_value'] ?? null) ? (int) $estimate['service_fee_value'] : null,
            'service_fee_note' => is_string($estimate['service_fee_note'] ?? null) ? (string) $estimate['service_fee_note'] : '',
            'strict_refund_amount_value' => $strictRefundAmountValue,
            'max_possible_refund_amount_value' => $maxPossibleRefundAmountValue,
            'confidence_level' => is_string($estimate['confidence_level'] ?? null) ? (string) $estimate['confidence_level'] : 'low',
            'manual_review_required' => (bool) ($estimate['manual_review_required'] ?? false),
            'warnings' => array_values(array_filter(
                is_array($estimate['warnings'] ?? null) ? $estimate['warnings'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            'explanation' => array_values(array_filter(
                is_array($estimate['explanation'] ?? null) ? $estimate['explanation'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            'paid_services_present' => (bool) ($estimate['paid_services_present'] ?? false),
            'document_level_stops' => array_values(array_filter(
                is_array($estimate['document_level_stops'] ?? null) ? $estimate['document_level_stops'] : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            'insurance_items' => array_values(array_filter(
                is_array($estimate['insurance_items'] ?? null) ? $estimate['insurance_items'] : [],
                static fn (mixed $item): bool => is_array($item)
            )),
        ];
    }

    /**
     * @param  array<string, mixed>  $estimate
     */
    private function persistEstimateCache(Upload $claimCase, array $estimate, string $signature): void
    {
        if (! $claimCase->exists || $claimCase->getKey() === null) {
            return;
        }

        $normalizedEstimate = $this->normalizeEstimateShape($estimate);
        $analysis = is_array($claimCase->analysis_payload ?? null) ? $claimCase->analysis_payload : [];
        $currentSignature = is_string($analysis['refund_services_signature'] ?? null)
            ? trim((string) $analysis['refund_services_signature'])
            : '';
        $currentEstimate = is_array($analysis['refund_services'] ?? null)
            ? $this->normalizeEstimateShape($analysis['refund_services'])
            : null;

        if ($currentSignature === $signature && $currentEstimate === $normalizedEstimate) {
            return;
        }

        $analysis['refund_services'] = $normalizedEstimate;
        $analysis['refund_services_signature'] = $signature;
        $analysis['refund_services_schema_version'] = self::REFUND_SERVICES_SCHEMA_VERSION;

        $claimCase->forceFill([
            'analysis_payload' => $analysis,
        ])->save();
    }

    private function estimateCacheKey(Upload $claimCase, string $signature): string
    {
        return 'upload-estimate:'.$claimCase->getKey().':'.$signature;
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @return array<string, mixed>
     */
    private function clearDerivedRefundAnalysisState(array $analysis): array
    {
        unset(
            $analysis['refund_analysis'],
            $analysis['loan_contract_found'],
            $analysis['loan_contract_number'],
            $analysis['services_found'],
            $analysis['totals'],
            $analysis['explanation'],
            $analysis['warnings'],
            $analysis['confidence_level'],
            $analysis['contract_family'],
            $analysis['paid_services_present'],
            $analysis['document_level_stops'],
            $analysis['insurance_items'],
            $analysis['manual_review_required'],
            $analysis['refund_services'],
            $analysis['refund_services_signature'],
            $analysis['refund_services_schema_version'],
            $analysis['refund_decision']
        );

        return $analysis;
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @return array<string, mixed>
     */
    private function clearDerivedLoanOnlyServiceHintState(array $analysis): array
    {
        unset(
            $analysis['known_services'],
            $analysis['services']
        );

        if (is_array($analysis['domain'] ?? null)) {
            unset($analysis['domain']['refundable_amount']);
        }

        return $analysis;
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     * @param  array<string, mixed>|null  $cachedEstimate
     */
    private function shouldInvalidateCachedPositiveLoanOnlyResult(array $refundAnalysis, ?array $cachedEstimate, string $text): bool
    {
        if (
            ! $this->refundAnalysisSignalsNoPaidServices($refundAnalysis)
            && ! $this->textSignalsNoPaidServices($text)
        ) {
            return false;
        }

        if ($this->refundAnalysisHasTrustedSupportingDocuments($refundAnalysis, [])) {
            return false;
        }

        if (! $this->refundAnalysisLooksLoanOnly($refundAnalysis)) {
            return false;
        }

        if ($this->servicesFromRefundAnalysis($refundAnalysis) !== []) {
            return true;
        }

        if ((int) ($refundAnalysis['totals']['strict_refund_amount'] ?? 0) > 0) {
            return true;
        }

        if ((int) ($refundAnalysis['totals']['max_possible_refund_amount'] ?? 0) > 0) {
            return true;
        }

        if (! is_array($cachedEstimate)) {
            return false;
        }

        $normalizedEstimate = $this->normalizeEstimateShape($cachedEstimate);

        return ((int) ($normalizedEstimate['refund_amount_value'] ?? 0) > 0)
            || ((int) ($normalizedEstimate['services_count'] ?? 0) > 0);
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     */
    private function refundAnalysisLooksLoanOnly(array $refundAnalysis): bool
    {
        $documents = array_values(array_filter(
            is_array($refundAnalysis['documents'] ?? null) ? $refundAnalysis['documents'] : [],
            static fn (mixed $document): bool => is_array($document)
        ));

        if ($documents === []) {
            return false;
        }

        foreach ($documents as $document) {
            $type = trim((string) ($document['type'] ?? ''));

            if (! in_array($type, ['loan_contract', 'mortgage_contract', 'credit_contract', 'unknown'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     */
    private function canonicalRefundAmountValue(array $services, ?int $refundAmountValue, ?int $strictRefundAmountValue, ?int $maxPossibleRefundAmountValue): ?int
    {
        $servicesTotal = $this->sumServices($services);
        if ($servicesTotal > 0) {
            return $servicesTotal;
        }

        foreach ([$refundAmountValue, $strictRefundAmountValue, $maxPossibleRefundAmountValue] as $value) {
            if (is_int($value) && $value > 0) {
                return $value;
            }
        }

        return null;
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     */
    private function canonicalStrictAmountValue(array $services, ?int $strictRefundAmountValue): ?int
    {
        $servicesTotal = $this->sumServices($services);

        if ($servicesTotal > 0) {
            return $servicesTotal;
        }

        return is_int($strictRefundAmountValue) && $strictRefundAmountValue > 0
            ? $strictRefundAmountValue
            : null;
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     */
    private function canonicalMaxAmountValue(array $services, ?int $maxPossibleRefundAmountValue): ?int
    {
        $servicesTotal = $this->sumServices($services);

        if ($servicesTotal > 0) {
            return max($servicesTotal, (int) ($maxPossibleRefundAmountValue ?? 0));
        }

        return is_int($maxPossibleRefundAmountValue) && $maxPossibleRefundAmountValue > 0
            ? $maxPossibleRefundAmountValue
            : null;
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     */
    private function sumServices(array $services): int
    {
        return array_sum(array_map(
            static fn (array $service): int => (int) ($service['amount_value'] ?? 0),
            $services
        ));
    }

    /**
     * @param  array{
     *     refund_amount_value:?int,
     *     services_count:int
     * }  $estimate
     */
    private function hasVisibleEstimate(array $estimate): bool
    {
        return (int) ($estimate['refund_amount_value'] ?? 0) > 0
            || (int) ($estimate['services_count'] ?? 0) > 0;
    }

    /**
     * @param  array{
     *     product_type:string,
     *     refund_amount_value:?int,
     *     services_count:int
     * }  $estimate
     */
    private function shouldAttemptRecovery(Upload $claimCase, array $estimate): bool
    {
        if (! $this->hasVisibleEstimate($estimate)) {
            return true;
        }

        if (($estimate['product_type'] ?? '') !== 'mortgage') {
            return false;
        }

        if (count($claimCase->sourceDocuments()) <= 1) {
            return false;
        }

        $text = is_string($claimCase->extracted_text ?? null) ? (string) $claimCase->extracted_text : '';
        $expectedSignals = $this->countMortgageRefundableSignals($text);
        $refundAmountValue = (int) ($estimate['refund_amount_value'] ?? 0);
        $servicesCount = (int) ($estimate['services_count'] ?? 0);

        $hasMortgagePackageRoles = $this->documentsByRole($claimCase->sourceDocuments(), [
            'mortgage_contract',
            'add_services_application',
        ]) !== [];

        if ($refundAmountValue < 50000 || $servicesCount === 0) {
            return true;
        }

        if ($expectedSignals >= 1 && $servicesCount < min(4, $expectedSignals)) {
            return true;
        }

        return $hasMortgagePackageRoles && $expectedSignals === 0 && $servicesCount < 2;
    }

    /**
     * @param  array{
     *     refund_amount_value:?int,
     *     services_count:int
     * }  $estimate
     */
    private function estimateScore(array $estimate): int
    {
        return ((int) ($estimate['refund_amount_value'] ?? 0) * 100) + (int) ($estimate['services_count'] ?? 0);
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     * @return array{
     *     product_type:string,
     *     refund_amount:string,
     *     refund_amount_value:?int,
     *     services:list<array{label:string,amount_label:string,amount_value:int,source:string}>,
     *     services_count:int,
     *     summary:string,
     *     service_fee_display:string,
     *     service_fee_value:?int,
     *     service_fee_note:string
     * }
     */
    private function buildEstimateFromServices(string $productType, array $services): array
    {
        $refundAmountValue = array_sum(array_map(
            static fn (array $service): int => (int) ($service['amount_value'] ?? 0),
            $services
        ));
        $fee = $this->estimateFee($productType, $refundAmountValue);

        return [
            'product_type' => $productType,
            'refund_amount' => $refundAmountValue > 0 ? $this->formatMoney($refundAmountValue) : '',
            'refund_amount_value' => $refundAmountValue > 0 ? $refundAmountValue : null,
            'services' => array_values($services),
            'services_count' => count($services),
            'summary' => $this->buildSummary($services, $refundAmountValue, $productType),
            'service_fee_display' => $fee['display'],
            'service_fee_value' => $fee['value'],
            'service_fee_note' => $fee['note'],
        ];
    }

    /**
     * @return list<array<int, array{
     *     disk:string,
     *     path:string,
     *     mime:string,
     *     original_name:string,
     *     size:int,
     *     role_key:?string,
     *     role_label:?string,
     *     source_archive:?string
     * }>>
     */
    private function buildRecoveryDocumentSets(Upload $claimCase, string $productType): array
    {
        $documents = $claimCase->sourceDocuments();
        $sets = [];

        $push = function (array $subset) use (&$sets): void {
            if ($subset === []) {
                return;
            }

            $signature = implode('|', array_map(
                static fn (array $document): string => (string) ($document['path'] ?? ''),
                $subset
            ));

            foreach ($sets as $existing) {
                $existingSignature = implode('|', array_map(
                    static fn (array $document): string => (string) ($document['path'] ?? ''),
                    $existing
                ));

                if ($existingSignature === $signature) {
                    return;
                }
            }

            $sets[] = array_values($subset);
        };

        if ($productType === 'mortgage') {
            $push($this->documentsByRole($documents, ['mortgage_contract']));
            $push($this->documentsByRole($documents, ['mortgage_contract', 'add_services_application']));
            $push($this->documentsByRole($documents, ['mortgage_contract', 'add_services_application', 'insurance_document']));
            $push($this->documentsByRole($documents, ['insurance_document']));
            $push($this->documentsByRole($documents, ['add_services_application', 'insurance_document']));
        } elseif ($productType === 'mfo') {
            $push($this->documentsByRole($documents, ['add_services_application', 'contract_document']));
            $push($this->documentsByRole($documents, ['contract_document']));
            $push($this->documentsByRole($documents, ['add_services_application']));
        } elseif ($productType === 'credit') {
            $push($this->documentsByRole($documents, ['contract_document', 'insurance_document']));
            $push($this->documentsByRole($documents, ['contract_document', 'add_services_application']));
            $push($this->documentsByRole($documents, ['contract_document']));
        }

        foreach ($documents as $document) {
            $push([$document]);
        }

        $push($documents);

        return $sets;
    }

    /**
     * @param  list<array{
     *     disk:string,
     *     path:string,
     *     mime:string,
     *     original_name:string,
     *     size:int,
     *     role_key:?string,
     *     role_label:?string,
     *     source_archive:?string
     * }>  $documents
     * @param  list<string>  $roleKeys
     * @return list<array{
     *     disk:string,
     *     path:string,
     *     mime:string,
     *     original_name:string,
     *     size:int,
     *     role_key:?string,
     *     role_label:?string,
     *     source_archive:?string
     * }>
     */
    private function documentsByRole(array $documents, array $roleKeys): array
    {
        return array_values(array_filter(
            $documents,
            static fn (array $document): bool => in_array((string) ($document['role_key'] ?? ''), $roleKeys, true)
        ));
    }

    /**
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */

private function extractAcceptedServices(string $text): array
{
    $normalized = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
    if ($normalized === '') {
        return [];
    }

    $services = [];

    if (preg_match_all('/Стоимость\s+страховой\s+услуги\s*:\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu', $normalized, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) >= 1) {
        foreach ($matches as $match) {
            $rawAmount = (string) (($match[1][0] ?? '') ?: '');
            $offset = (int) (($match[0][1] ?? 0));
            $segment = $this->serviceBlockAroundOffset($normalized, $offset);
            if ($this->resolveCheckedChoice($segment) === 'declined') {
                continue;
            }

            $this->pushService($services, [
                'label' => 'Страховая услуга',
                'amount_value' => $this->parseAmount($rawAmount),
                'source' => 'explicit_consent',
            ]);
        }
    }

    if (preg_match_all('/услугу\s+[«"]([^»"]+)[»"].{0,240}?Стоимость\s+услуги\s*:\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu', $normalized, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) >= 1) {
        foreach ($matches as $match) {
            $label = trim((string) (($match[1][0] ?? '') ?: 'Дополнительная услуга'));
            $rawAmount = (string) (($match[2][0] ?? '') ?: '');
            $offset = (int) (($match[0][1] ?? 0));
            $segment = $this->serviceBlockAroundOffset($normalized, $offset);
            if ($this->resolveCheckedChoice($segment) === 'declined') {
                continue;
            }

            $this->pushService($services, [
                'label' => $label,
                'amount_value' => $this->parseAmount($rawAmount),
                'source' => 'explicit_consent',
            ]);
        }
    }

    if (preg_match_all('/Сумма\s+платы[^.]{0,220}?составлял[аи]?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu', $normalized, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) >= 1) {
        foreach ($matches as $match) {
            $rawAmount = (string) (($match[1][0] ?? '') ?: '');
            $offset = (int) (($match[0][1] ?? 0));
            $segment = $this->sliceByByteOffset($normalized, $offset, 180, 520);

            if ($this->resolveCheckedChoice($segment) === 'declined') {
                continue;
            }

            $this->pushService($services, [
                'label' => $this->extractProgramLabelFromSegment($segment),
                'amount_value' => $this->parseAmount($rawAmount),
                'source' => 'stated_fee',
            ]);
        }
    }

    if (preg_match_all('/Стоимость\s*[:\-]?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu', $normalized, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) >= 1) {
        foreach ($matches as $match) {
            $rawAmount = (string) (($match[1][0] ?? '') ?: '');
            $offset = (int) (($match[0][1] ?? 0));
            $segmentStart = max(0, $offset - 260);
            $segmentLength = 520;
            $segment = mb_strcut($normalized, $segmentStart, $segmentLength, 'UTF-8') ?: '';

            if (! $this->looksLikeServicePackageSegment($segment)) {
                continue;
            }

            if ($this->resolveCheckedChoice($segment) === 'declined') {
                continue;
            }

            $label = $this->extractPackageServiceLabelForAmount($segment, $rawAmount)
                ?? $this->extractPackageServiceLabel($segment)
                ?? $this->extractContextualServiceLabel($segment);

            $this->pushService($services, [
                'label' => $label,
                'amount_value' => $this->parseAmount($rawAmount),
                'source' => 'service_license',
            ]);
        }
    }

    $genericPatterns = [
        '/(?:стоимость(?:ю)?(?:\s+страховой|\s+услуги)?(?:\s+составляет)?|стоимость)\s*[:\-]?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
        '/в размере\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
    ];

    foreach ($genericPatterns as $pattern) {
        if (preg_match_all($pattern, $normalized, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            continue;
        }

        foreach ($matches as $match) {
            $rawAmount = (string) (($match[1][0] ?? '') ?: '');
            $offset = (int) (($match[0][1] ?? 0));
            $segment = $this->sliceByByteOffset($normalized, $offset, 180, 520);
            $packageSegmentStart = max(0, $offset - 260);
            $packageSegmentLength = 520;
            $packageSegment = mb_strcut($normalized, $packageSegmentStart, $packageSegmentLength, 'UTF-8') ?: '';

            if ($this->looksLikeServicePackageSegment($packageSegment)) {
                continue;
            }

            if ($this->resolveCheckedChoice($segment) === 'declined' || ! $this->looksLikeServiceSegment($segment)) {
                continue;
            }

            $this->pushService($services, [
                'label' => $this->extractContextualServiceLabel($segment),
                'amount_value' => $this->parseAmount($rawAmount),
                'source' => 'service_context',
            ]);
        }
    }

    return array_values(array_filter(
        $services,
        static fn (array $service): bool => (int) ($service['amount_value'] ?? 0) > 0
    ));
}

/**
 * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
 */
private function extractDoctorLicenseServices(string $text): array
{
    $normalized = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
    if ($normalized === '') {
        return [];
    }

    $services = [];
    $phrases = [
        'стоимость предоставления права использования программы',
        'стоимость предоставления права на использование программы',
        'сублицензионного вознаграждения',
    ];

    foreach ($phrases as $phrase) {
        $offset = 0;

        while (($position = mb_stripos($normalized, $phrase, $offset)) !== false) {
            $segment = mb_substr($normalized, $position, 1800);
            $haystack = mb_strtolower($segment);

            $offset = $position + mb_strlen($phrase);

            if (
                ! str_contains($haystack, 'электронный доктор')
                && ! str_contains($haystack, 'онлайн-доктор')
                && ! str_contains($haystack, 'онлайн доктор')
            ) {
                continue;
            }

            if ($this->resolveCheckedChoice($segment) === 'declined') {
                continue;
            }

            if (preg_match_all('/\d[\d\s]{0,12}(?:[.,]\d{1,2})?/u', $segment, $amountMatches) < 1) {
                continue;
            }

            foreach ((array) ($amountMatches[0] ?? []) as $rawAmount) {
                $amountValue = $this->parseAmount($rawAmount);

                if ($amountValue < 500 || $amountValue > 50000) {
                    continue;
                }

                $this->pushService($services, [
                    'label' => 'Онлайн доктор',
                    'amount_value' => $amountValue,
                    'source' => 'service_license',
                ]);

                break;
            }
        }
    }

    return array_values(array_filter(
        $services,
        static fn (array $service): bool => (int) ($service['amount_value'] ?? 0) > 0
    ));
}

private function looksLikeServiceSegment(string $segment): bool
{
    $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $segment) ?? $segment);

    if (preg_match('/сумма\s+займа|размер\s+займа|полная\s+стоимость(?:\s+потребительского)?\s+займа|процент|проценты|годовых|уникальн(?:ый|ого)\s+идентификатор(?:а)?\s+договора/u', $normalized) === 1) {
        return false;
    }

    return preg_match('/дополнительн|услуг|программ|психолог|доктор|юнитим|экодиджитал|лицензионн|ключ|cashmed|витамед|виртуальн(?:ая|ой)\s+клиник|забота\s+от\s+соседа|страх|полис|сертификат/u', $normalized) === 1;
}

private function looksLikeServicePackageSegment(string $segment): bool
{
    $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $segment) ?? $segment);

    if (preg_match('/полная\s+стоимость(?:\s+потребительского)?\s+займа|сумма\s+займа|уникальн(?:ый|ого)\s+идентификатор(?:а)?\s+договора/u', $normalized) === 1) {
        return false;
    }

    return preg_match('/пакет\s*:|лицензия|доступ\s+к\s+приложению|clickservice|velstar|dzeny/u', $normalized) === 1;
}

private function extractContextualServiceLabel(string $segment): string
{
    if (preg_match('/электронный\s+доктор|онлайн[-\s]?доктор|call4life/iu', $segment) === 1) {
        return 'Онлайн доктор';
    }

    if (preg_match('/лицензионн(?:ого|ый)\s+ключ[^#\n\r]{0,120}ООО\s+[«"]?ЭКОДИДЖИТАЛ[»"]?\s*#?\s*([A-ZА-Я0-9\-]+)/iu', $segment, $matches) === 1) {
        $suffix = trim((string) ($matches[1] ?? ''));

        return $suffix !== ''
            ? 'Подключение при заключении договора займа лицензионного ключа ООО "ЭКОДИДЖИТАЛ" #'.$suffix
            : 'Подключение при заключении договора займа лицензионного ключа ООО "ЭКОДИДЖИТАЛ"';
    }

    if (preg_match('/ЭКОДИДЖИТАЛ/iu', $segment) === 1) {
        return 'Подключение при заключении договора займа лицензионного ключа ООО "ЭКОДИДЖИТАЛ"';
    }

    if (preg_match('/мой\s+доктор\s+онлайн/iu', $segment) === 1) {
        return 'Услуга по программе "Мой доктор онлайн"';
    }

    if (preg_match('/мой\s+психолог/iu', $segment) === 1) {
        return 'Услуга по программе "Мой психолог"';
    }

    if (preg_match('/cashmed\.ru|витамед/iu', $segment) === 1) {
        return 'Лицензионный ключ доступа к сервису cashmed.ru';
    }

    $packageLabel = $this->extractPackageServiceLabel($segment);
    if ($packageLabel !== null) {
        return $packageLabel;
    }

    if (preg_match('/виртуальн(?:ая|ой)\s+клиник|забота\s+от\s+соседа/iu', $segment) === 1) {
        return 'Виртуальная Клиника «Забота от Соседа»';
    }

    if (preg_match('/по программе\s+[«"]([^»"]+)[»"]/iu', $segment, $matches) === 1) {
        $program = trim((string) ($matches[1] ?? ''));

        return $program !== '' ? 'Услуга по программе "'.$program.'"' : 'Платная услуга';
    }

    if (preg_match('/ООО\s+[«"]ЮНИТИМ[»"]/iu', $segment) === 1) {
        return 'Дополнительная услуга ООО «ЮНИТИМ»';
    }

    $programLabel = $this->extractProgramLabelFromSegment($segment);
    if ($programLabel !== 'Платная услуга') {
        return 'Услуга по программе "'.$programLabel.'"';
    }

    if (preg_match('/страх/u', $segment) === 1) {
        return 'Страховая услуга';
    }

    if (preg_match('/дополнительн/u', $segment) === 1) {
        return 'Дополнительная услуга';
    }

    return 'Платная услуга';
}

private function extractPackageServiceLabel(string $segment): ?string
{
    if (preg_match_all('/пакет\s*:\s*([^\n\r.]{2,80}?)(?=(?:\.|\s+(?:вам\s+доступны|опции|территория|стоимость|срок\s+действия|1\s+шаг|2\s+шаг|3\s+шаг))|$)/iu', $segment, $matches) >= 1) {
        $labels = array_values(array_filter(
            array_map(static fn (mixed $item): string => trim((string) $item), $matches[1] ?? []),
            static fn (string $item): bool => mb_strlen($item) >= 4
        ));
        $label = trim((string) ($labels !== [] ? end($labels) : end($matches[1])));
        $label = preg_replace('/\s+/u', ' ', $label) ?? $label;
        $label = trim($label, " \t\n\r\0\x0B,.;:-");

        if ($label !== '') {
            if (preg_match('/clickservice/iu', $segment) === 1) {
                return 'Пакет "'.$label.'" (Clickservice)';
            }

            return 'Пакет "'.$label.'"';
        }
    }

    if (preg_match('/velstar|dzeny/iu', $segment) === 1) {
        return 'Пакет "Velstar VIP"';
    }

    return null;
}

private function extractPackageServiceLabelForAmount(string $segment, string $rawAmount): ?string
{
    $needle = trim($rawAmount);
    if ($needle === '') {
        return null;
    }

    $amountPosition = mb_stripos($segment, $needle);
    if ($amountPosition === false) {
        return null;
    }

    $prefix = mb_substr($segment, 0, $amountPosition);
    if (! is_string($prefix) || trim($prefix) === '') {
        return null;
    }

    return $this->extractPackageServiceLabel($prefix);
}

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     * @param  array{label:string,amount_value:int,source:string}  $candidate
     */
    private function pushService(array &$services, array $candidate): void
    {
        $amountValue = (int) ($candidate['amount_value'] ?? 0);
        if ($amountValue <= 0) {
            return;
        }

        $label = $this->canonicalServiceLabel(trim((string) ($candidate['label'] ?? '')));
        $evidenceSpan = trim((string) ($candidate['evidence_span'] ?? ''));
        if (
            $evidenceSpan !== ''
            && (
                preg_match('/дополнительн(?:ая|ые)\s+услуг[^\\d]{0,48}'.preg_quote((string) $amountValue, '/').'/iu', $evidenceSpan) === 1
                || (
                    preg_match('/дополнительн(?:ая|ые)\s+услуг/u', $evidenceSpan) === 1
                    && preg_match('/по программе/u', $evidenceSpan) !== 1
                )
            )
        ) {
            $label = 'Дополнительная услуга';
        }
        if ($label === '') {
            $label = 'Дополнительная услуга';
        }

        $key = mb_strtolower($label).'|'.$amountValue;
        foreach ($services as $index => $service) {
            $existingKey = mb_strtolower((string) ($service['label'] ?? '')).'|'.(int) ($service['amount_value'] ?? 0);
            if ($existingKey === $key) {
                $services[$index] = array_merge($service, array_filter([
                    'amount_type' => is_string($candidate['amount_type'] ?? null) ? trim((string) $candidate['amount_type']) : null,
                    'service_type' => is_string($candidate['service_type'] ?? null) ? trim((string) $candidate['service_type']) : null,
                    'contract_family' => is_string($candidate['contract_family'] ?? null) ? trim((string) $candidate['contract_family']) : null,
                    'insurance_type' => is_string($candidate['insurance_type'] ?? null) ? trim((string) $candidate['insurance_type']) : null,
                    'mandatory_status' => is_string($candidate['mandatory_status'] ?? null) ? trim((string) $candidate['mandatory_status']) : null,
                    'evidence_span' => is_string($candidate['evidence_span'] ?? null) ? trim((string) $candidate['evidence_span']) : null,
                    'include_reason' => is_string($candidate['include_reason'] ?? null) ? trim((string) $candidate['include_reason']) : null,
                    'source_document_type' => is_string($candidate['source_document_type'] ?? null) ? trim((string) $candidate['source_document_type']) : null,
                    'source_file_name' => is_string($candidate['source_file_name'] ?? null) ? trim((string) $candidate['source_file_name']) : null,
                ], static fn (mixed $value): bool => $value !== null && $value !== ''));
                return;
            }
        }

        $services[] = array_filter([
            'label' => $label,
            'amount_label' => $this->formatMoney($amountValue),
            'amount_value' => $amountValue,
            'source' => (string) ($candidate['source'] ?? 'analysis'),
            'amount_type' => is_string($candidate['amount_type'] ?? null) ? trim((string) $candidate['amount_type']) : null,
            'service_type' => is_string($candidate['service_type'] ?? null) ? trim((string) $candidate['service_type']) : null,
            'contract_family' => is_string($candidate['contract_family'] ?? null) ? trim((string) $candidate['contract_family']) : null,
            'insurance_type' => is_string($candidate['insurance_type'] ?? null) ? trim((string) $candidate['insurance_type']) : null,
            'mandatory_status' => is_string($candidate['mandatory_status'] ?? null) ? trim((string) $candidate['mandatory_status']) : null,
            'evidence_span' => is_string($candidate['evidence_span'] ?? null) ? trim((string) $candidate['evidence_span']) : null,
            'include_reason' => is_string($candidate['include_reason'] ?? null) ? trim((string) $candidate['include_reason']) : null,
            'source_document_type' => is_string($candidate['source_document_type'] ?? null) ? trim((string) $candidate['source_document_type']) : null,
            'source_file_name' => is_string($candidate['source_file_name'] ?? null) ? trim((string) $candidate['source_file_name']) : null,
        ], static fn (mixed $value): bool => $value !== null && $value !== '');
    }

    private function canonicalServiceLabel(string $label): string
    {
        $label = trim($label);
        if ($label === '') {
            return '';
        }

        if (preg_match('/^дополнительная\s+услуга\b/iu', $label) === 1) {
            return 'Дополнительная услуга';
        }

        if (preg_match('/по\s+программе\s+[«"]?([^"»\n]+)[»"]?/iu', $label, $matches) === 1) {
            $programLabel = trim((string) ($matches[1] ?? ''));
            if ($programLabel !== '') {
                $label = $programLabel;
            }
        }

        $normalized = mb_strtolower($label);

        if (str_contains($normalized, 'мой психолог')) {
            return 'Мой психолог';
        }

        if (str_contains($normalized, 'мой доктор')) {
            return 'Мой доктор';
        }

        if (
            str_contains($normalized, 'vitamed')
            || str_contains($normalized, 'вита мед')
            || str_contains($normalized, 'витамед')
        ) {
            return 'ВитаМед';
        }

        return $this->normalizeVisibleServiceLabel($label, '');
    }

    private function resolveCheckedChoice(string $segment): string
    {
        $normalized = preg_replace('/\s+/u', ' ', $segment) ?? $segment;
        $agreePosition = $this->selectedMarkerPosition($normalized, [
            'я соглашаюсь',
            'я согласен получить',
            'я согласна получить',
            'согласен с получением',
            'согласна с получением',
        ]);
        $declinePosition = $this->selectedMarkerPosition($normalized, [
            'я отказываюсь',
            'не согласен',
            'не согласна',
        ]);

        if ($agreePosition === false && $declinePosition === false) {
            if (preg_match('/\bя\s+не\s+соглас(?:ен|на)\s+получить\s+услуг/iu', $normalized) === 1) {
                return 'declined';
            }

            if (preg_match('/\bя\s+соглас(?:ен|на)\s+получить\s+услуг/iu', $normalized) === 1) {
                return 'accepted';
            }

            return 'unknown';
        }

        if ($agreePosition === false) {
            return 'declined';
        }

        if ($declinePosition === false) {
            return 'accepted';
        }

        return $agreePosition > $declinePosition ? 'accepted' : 'declined';
    }

    /**
     * @param  list<string>  $phrases
     */
    private function selectedMarkerPosition(string $text, array $phrases): int|false
    {
        $selectedPosition = false;

        foreach ($phrases as $phrase) {
            $searchOffset = 0;

            while (true) {
                $position = mb_stripos($text, $phrase, $searchOffset);
                if (! is_int($position)) {
                    break;
                }

                $windowStart = max(0, $position - 4);
                $window = mb_substr($text, $windowStart, mb_strlen($phrase) + 10);
                if (preg_match('/[●◉⬤☑✓✔✖✗✕×╳■◆]/u', $window) === 1) {
                    $selectedPosition = $position;
                }

                $searchOffset = $position + max(1, mb_strlen($phrase));
            }
        }

        return $selectedPosition;
    }

    private function sliceByByteOffset(string $text, int $offset, int $backtrack, int $length): string
    {
        $start = max(0, $offset - $backtrack);

        return mb_strcut($text, $start, $length, 'UTF-8') ?: '';
    }

    private function serviceBlockAroundOffset(string $text, int $offset): string
    {
        $markers = [
            'Стоимость страховой услуги',
            'Стоимость страхования',
            'Стоимость услуги',
            'Стоимость лицензионного ключа',
            'Стоимость лицензии',
            'Стоимость предоставления права использования',
            'Стоимость предоставления права на использование',
            'Сумма платы',
            'Вознаграждение Лицензиата',
            'Пакет:',
        ];

        $windowStart = max(0, $offset - 220);
        $window = mb_strcut($text, $windowStart, 760, 'UTF-8') ?: '';
        if ($window === '') {
            return '';
        }

        $prefix = mb_strcut($text, $windowStart, max(0, $offset - $windowStart), 'UTF-8') ?: '';
        $amountRelative = mb_strlen($prefix, 'UTF-8');
        $start = max(0, $amountRelative - 80);
        $end = min(mb_strlen($window, 'UTF-8'), $amountRelative + 320);

        $beforeAmount = mb_substr($window, 0, $amountRelative, 'UTF-8') ?: '';
        foreach ($markers as $marker) {
            $position = mb_strripos($beforeAmount, $marker, 0, 'UTF-8');
            if (is_int($position)) {
                $start = $position;
                break;
            }
        }

        $nearestNextMarker = null;
        foreach ($markers as $marker) {
            $position = mb_stripos($window, $marker, $amountRelative + 1, 'UTF-8');
            if (! is_int($position)) {
                continue;
            }

            if ($nearestNextMarker === null || $position < $nearestNextMarker) {
                $nearestNextMarker = $position;
            }
        }

        if (is_int($nearestNextMarker)) {
            $end = min($end, $nearestNextMarker);
        }

        return trim(mb_substr($window, $start, max(0, $end - $start), 'UTF-8') ?: '');
    }

    private function extractProgramLabelFromSegment(string $segment): string
    {
        $patterns = [
            '/по программе\s+[«"]?([^"»\n]+)[»"]?/iu',
            '/договор(?:у)?\s+страхования\s+по программе\s+[«"]?([^"»\n]+)[»"]?/iu',
            '/по программе\s+([^.,;\n]+?)(?:\s+с\s+|\.|,|НДС|$)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $segment, $matches) === 1) {
                $label = trim((string) ($matches[1] ?? ''));
                $label = preg_replace('/\s+/u', ' ', $label) ?? $label;
                $label = trim($label, " \t\n\r\0\x0B,.;:-");

                if ($label !== '') {
                    return match (true) {
                        preg_match('/будь\s+здоров/iu', $label) === 1 => 'Будь здоров!',
                        preg_match('/альфазащитник/iu', $label) === 1 => 'АльфаЗащитник',
                        preg_match('/забота\s+о\s+здоровье/iu', $label) === 1 => 'Забота о здоровье',
                        preg_match('/виртуальн(?:ая|ой)\s+клиник|забота\s+от\s+соседа/iu', $label) === 1 => 'Виртуальная Клиника «Забота от Соседа»',
                        preg_match('/расширенн.*полис/iu', $label) === 1 => 'Расширенный полис страхования',
                        default => $label,
                    };
                }
            }
        }

        return 'Платная услуга';
    }

    /**
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function extractMortgageNarrativeServices(string $text): array
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if ($normalized === '') {
            return [];
        }

        $services = [];
        $pattern = '/(?:по|к)\s+программе\s+[«"“]?([^"»“”]+?)[»"”]?\s+и\s+поэтому.{0,260}?Сумма\s+платы.{0,220}?составлял[аи]?\s*([\d\s]+(?:[.,]\d+)?)/iu';

        if (preg_match_all($pattern, $normalized, $matches, PREG_SET_ORDER) !== 1 && empty($matches)) {
            return [];
        }

        foreach ($matches as $match) {
            $label = $this->normalizeMortgageNarrativeLabel(trim((string) ($match[1] ?? '')));
            $amountValue = $this->parseAmount((string) ($match[2] ?? ''));

            if ($amountValue <= 0 || ! $this->isRefundableMortgageProgram($label, $label)) {
                continue;
            }

            $this->pushService($services, [
                'label' => $label,
                'amount_value' => $amountValue,
                'source' => 'mortgage_narrative_fee',
            ]);
        }

        return $services;
    }

    private function normalizeMortgageNarrativeLabel(string $label): string
    {
        $label = preg_replace('/\s+/u', ' ', $label) ?? $label;
        $label = trim($label, " \t\n\r\0\x0B,.;:-");

        return match (true) {
            preg_match('/расширенн.*полис/iu', $label) === 1 => 'Расширенный полис страхования',
            preg_match('/будь\s+здоров/iu', $label) === 1 => 'Будь здоров!',
            preg_match('/альфазащитник/iu', $label) === 1 => 'АльфаЗащитник',
            preg_match('/забота\s+о\s+здоровье/iu', $label) === 1 => 'Забота о здоровье',
            default => $label !== '' ? $label : 'Дополнительная страховая программа',
        };
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  ...$serviceSets
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function mergeServices(array ...$serviceSets): array
    {
        $merged = [];

        foreach ($serviceSets as $services) {
            foreach ($services as $service) {
                $this->pushService($merged, [
                    'label' => (string) ($service['label'] ?? ''),
                    'amount_value' => (int) ($service['amount_value'] ?? 0),
                    'source' => (string) ($service['source'] ?? 'analysis'),
                    'amount_type' => (string) ($service['amount_type'] ?? ''),
                    'service_type' => (string) ($service['service_type'] ?? ''),
                    'contract_family' => (string) ($service['contract_family'] ?? ''),
                    'insurance_type' => (string) ($service['insurance_type'] ?? ''),
                    'mandatory_status' => (string) ($service['mandatory_status'] ?? ''),
                    'evidence_span' => (string) ($service['evidence_span'] ?? ''),
                    'include_reason' => (string) ($service['include_reason'] ?? ''),
                    'source_document_type' => (string) ($service['source_document_type'] ?? ''),
                    'source_file_name' => (string) ($service['source_file_name'] ?? ''),
                ]);
            }
        }

        return array_values($merged);
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function normalizeResolvedServices(array $services): array
    {
        if ($services === []) {
            return [];
        }

        $services = $this->dropGenericServicesWhenSpecificAmountExists($services);

        usort($services, static function (array $left, array $right): int {
            $amountCompare = ((int) ($right['amount_value'] ?? 0)) <=> ((int) ($left['amount_value'] ?? 0));
            if ($amountCompare !== 0) {
                return $amountCompare;
            }

            return mb_strtolower((string) ($left['label'] ?? '')) <=> mb_strtolower((string) ($right['label'] ?? ''));
        });

        return array_values($services);
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $candidate
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $baseline
     */
    private function shouldPreferResolvedServices(array $candidate, array $baseline): bool
    {
        $candidateMetrics = $this->serviceSetMetrics($candidate);
        $baselineMetrics = $this->serviceSetMetrics($baseline);

        if ($candidateMetrics['specific_count'] !== $baselineMetrics['specific_count']) {
            return $candidateMetrics['specific_count'] > $baselineMetrics['specific_count'];
        }

        if ($candidateMetrics['unique_amount_count'] !== $baselineMetrics['unique_amount_count']) {
            return $candidateMetrics['unique_amount_count'] > $baselineMetrics['unique_amount_count'];
        }

        if ($candidateMetrics['generic_count'] !== $baselineMetrics['generic_count']) {
            return $candidateMetrics['generic_count'] < $baselineMetrics['generic_count'];
        }

        if ($candidateMetrics['service_count'] !== $baselineMetrics['service_count']) {
            return $candidateMetrics['service_count'] < $baselineMetrics['service_count'];
        }

        return false;
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     * @return array{specific_count:int,unique_amount_count:int,generic_count:int,service_count:int}
     */
    private function serviceSetMetrics(array $services): array
    {
        $specificCount = 0;
        $genericCount = 0;
        $uniqueAmounts = [];

        foreach ($services as $service) {
            $amountValue = (int) ($service['amount_value'] ?? 0);
            if ($amountValue > 0) {
                $uniqueAmounts[$amountValue] = true;
            }

            if ($this->isGenericVisibleServiceLabel((string) ($service['label'] ?? ''))) {
                $genericCount++;
            } else {
                $specificCount++;
            }
        }

        return [
            'specific_count' => $specificCount,
            'unique_amount_count' => count($uniqueAmounts),
            'generic_count' => $genericCount,
            'service_count' => count($services),
        ];
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function dropGenericServicesWhenSpecificAmountExists(array $services): array
    {
        $amountGroups = [];

        foreach ($services as $index => $service) {
            $amountValue = (int) ($service['amount_value'] ?? 0);
            if ($amountValue <= 0) {
                continue;
            }

            $amountGroups[$amountValue][] = $index;
        }

        $keep = array_fill(0, count($services), true);

        foreach ($amountGroups as $indexes) {
            $hasSpecific = false;

            foreach ($indexes as $index) {
                if (! $this->isGenericVisibleServiceLabel((string) ($services[$index]['label'] ?? ''))) {
                    $hasSpecific = true;
                    break;
                }
            }

            if (! $hasSpecific) {
                continue;
            }

            foreach ($indexes as $index) {
                if ($this->isGenericVisibleServiceLabel((string) ($services[$index]['label'] ?? ''))) {
                    $keep[$index] = false;
                }
            }
        }

        $filtered = [];
        foreach ($services as $index => $service) {
            if ($keep[$index] ?? false) {
                $filtered[] = $service;
            }
        }

        return array_values($filtered);
    }

    private function isGenericVisibleServiceLabel(string $label): bool
    {
        $normalized = mb_strtolower(trim($label));

        return in_array($normalized, [
            'страховая услуга',
            'дополнительная услуга',
            'платная услуга',
        ], true);
    }

    /**
     * @param  array<string, mixed>  $analysis
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function fallbackServices(array $analysis): array
    {
        $services = [];

        foreach ((array) ($analysis['known_services'] ?? []) as $service) {
            if (! is_array($service)) {
                continue;
            }

            $label = trim((string) ($service['label'] ?? ''));
            $amounts = is_array($service['observed_amounts'] ?? null) ? $service['observed_amounts'] : [];
            $excerpt = trim((string) ($service['excerpt'] ?? ''));
            $amountCandidates = array_values(array_unique(array_filter(
                array_map(fn (mixed $value): int => $this->parseAmount($value), $amounts),
                static fn (int $value): bool => $value > 0
            )));

            if ($label === '' || $amountCandidates === []) {
                continue;
            }

            foreach ($amountCandidates as $amountValue) {
                if ($excerpt !== '' && ! $this->isTrustedKnownServiceExcerpt($label, $amountValue, $excerpt)) {
                    continue;
                }

                $this->pushService($services, [
                    'label' => $label,
                    'amount_value' => $amountValue,
                    'source' => 'known_service',
                ]);
            }
        }

        return $services;
    }

    /**
     * @param  array<string, mixed>  $refundAnalysis
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function servicesFromRefundAnalysis(array $refundAnalysis): array
    {
        $services = [];

        foreach ((array) ($refundAnalysis['services_found'] ?? []) as $service) {
            if (! is_array($service)) {
                continue;
            }

            $label = $this->normalizeVisibleServiceLabel(
                trim((string) ($service['name'] ?? '')),
                trim((string) ($service['type'] ?? '')),
                is_string($service['insurance_type'] ?? null) ? trim((string) $service['insurance_type']) : null
            );
            $amountValue = (int) ($service['amount'] ?? 0);
            $sourceDocumentType = trim((string) ($service['source_document_type'] ?? 'analysis'));
            $evidenceText = trim((string) ($service['evidence_text'] ?? $service['evidenceText'] ?? ''));
            $includeReason = trim((string) ($service['include_reason'] ?? ''));
            $contractFamily = trim((string) ($refundAnalysis['contract_family'] ?? $service['contract_family'] ?? ''));

            if ($label === '' || $amountValue <= 0) {
                continue;
            }

            if (
                $evidenceText !== ''
                && ! $this->serviceAllowsExplainableMortgagePaymentContext([
                    'include_reason' => $includeReason,
                    'contract_family' => $contractFamily,
                ])
                && ! $this->isTrustedRefundAnalysisAmountEvidence($amountValue, $evidenceText)
            ) {
                continue;
            }

            $this->pushService($services, [
                'label' => $label,
                'amount_value' => $amountValue,
                'source' => $sourceDocumentType !== '' ? $sourceDocumentType : 'analysis',
                'amount_type' => is_string($service['amount_type'] ?? null) ? trim((string) $service['amount_type']) : '',
                'service_type' => is_string($service['service_type'] ?? null) ? trim((string) $service['service_type']) : '',
                'contract_family' => $contractFamily,
                'insurance_type' => is_string($service['insurance_type'] ?? null) ? trim((string) $service['insurance_type']) : '',
                'mandatory_status' => is_string($service['mandatory_status'] ?? null) ? trim((string) $service['mandatory_status']) : '',
                'evidence_span' => trim((string) ($service['evidence_span'] ?? $evidenceText)),
                'include_reason' => $includeReason,
                'source_document_type' => $sourceDocumentType,
                'source_file_name' => is_string($service['source_file_name'] ?? null) ? trim((string) $service['source_file_name']) : '',
            ]);
        }

        return $services;
    }

    private function isTrustedRefundAnalysisAmountEvidence(int $amount, string $evidenceText): bool
    {
        $normalized = $this->normalizeAmountContext($evidenceText);
        if ($amount <= 0 || $normalized === '') {
            return true;
        }

        $hasGlobalMoneyMarker = $this->hasMoneyMarkerInAmountContext($normalized);

        if (
            ! $hasGlobalMoneyMarker
            && preg_match('/дата\s+оплаты|дата\s*:/u', $normalized) === 1
            && preg_match('/\b\d{2}[.\-\/]\d{2}[.\-\/]\d{4}\b/u', $normalized) === 1
        ) {
            return false;
        }

        if (
            ! $hasGlobalMoneyMarker
            && preg_match('/количеств(?:о|а)\s+(?:токенов|единиц|штук)|токен(?:ы|ов)|(?:^|\s)шт\.?(?:\s|$)|\bштук\b|\bединиц(?:а|ы)?\b/u', $normalized) === 1
        ) {
            return false;
        }

        $contexts = $this->findTightAmountContextWindows($amount, $evidenceText);
        if ($contexts === []) {
            $contexts = [[
                'before' => mb_substr($evidenceText, 0, 48) ?: '',
                'after' => mb_substr($evidenceText, 48, 72) ?: '',
            ]];
        }

        foreach ($contexts as $window) {
            $before = $this->normalizeAmountContext((string) ($window['before'] ?? ''));
            $after = $this->normalizeAmountContext((string) ($window['after'] ?? ''));
            $local = trim($before.' '.$after);
            $hasStructuredPositivePriceSignal = $this->hasStructuredPositivePriceSignal($local);

            if ($this->hasStrongNonRefundAmountMarker($amount, $local) && ! $hasStructuredPositivePriceSignal) {
                return false;
            }

            $hasMoneyMarker = $this->hasMoneyMarkerInAmountContext($local);

            $hasNonMoneyMarker = preg_match(
                '/количеств(?:о|а)\s+(?:токенов|единиц|штук)|токен(?:ы|ов)|(?:^|\s)шт\.?(?:\s|$)|\bштук\b|\bединиц(?:а|ы)?\b|дата\s+оплаты|(?:п\.\s*\d+\s*)?ст\.\s*\d+\s*гк\s*рф|\b\d+\s*-\s*фз\b|\bфз\b|федеральн(?:ый|ого)\s+закон|%|календарн(?:ых|ые|ый)\s+дн|(?:^|\s)\d{1,3}\s+дн(?:ей|я|ь)(?:\s|$)/u',
                $local
            ) === 1;

            if ($hasNonMoneyMarker && ! $hasMoneyMarker && ! $hasStructuredPositivePriceSignal) {
                return false;
            }
        }

        return true;
    }

    private function normalizeVisibleServiceLabel(string $label, string $type, ?string $insuranceType = null): string
    {
        $normalizedLabel = mb_strtolower(trim($label));
        $normalizedType = mb_strtolower(trim($type));

        if ($normalizedLabel === 'страхование' || ($normalizedType === 'insurance' && $normalizedLabel === '')) {
            return match ($insuranceType) {
                'property' => 'Страхование имущества',
                'life_health' => 'Страхование жизни и здоровья',
                default => 'Страховая услуга',
            };
        }

        if (
            $normalizedType === 'insurance'
            && $normalizedLabel !== ''
            && ! in_array($normalizedLabel, ['страховая услуга', 'дополнительная услуга', 'платная услуга'], true)
        ) {
            return $label;
        }

        if (
            str_contains($normalizedLabel, 'электронный доктор')
            || str_contains($normalizedLabel, 'онлайн доктор')
            || str_contains($normalizedLabel, 'онлайн-доктор')
        ) {
            return 'Онлайн доктор';
        }

        return $label;
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function filterServicesAgainstRawTextContext(array $services, string $text): array
    {
        if (trim($text) === '' || $services === []) {
            return $services;
        }

        return array_values(array_filter(
            $services,
            fn (array $service): bool => ! $this->isInsuranceBreakdownSubamount($service, $text)
                && $this->isServiceAmountSupportedByRawText($service, $text)
        ));
    }

    /**
     * @param  array{label:string,amount_label:string,amount_value:int,source:string}  $service
     */
    private function isServiceAmountSupportedByRawText(array $service, string $text): bool
    {
        $amount = (int) ($service['amount_value'] ?? 0);
        if ($amount <= 0 || trim($text) === '') {
            return true;
        }

        if ($this->serviceAllowsExplainableMortgagePaymentContext($service)) {
            return true;
        }

        $windows = $this->findTightAmountContextWindows($amount, $text);
        if ($windows === []) {
            return true;
        }

        foreach ($windows as $window) {
            $before = $this->normalizeAmountContext((string) ($window['before'] ?? ''));
            $after = $this->normalizeAmountContext((string) ($window['after'] ?? ''));
            $local = trim($before.' '.$after);
            $hasStructuredPositivePriceSignal = $this->hasStructuredPositivePriceSignal($local);

            if ($hasStructuredPositivePriceSignal) {
                return true;
            }

            if ($this->hasStrongNonRefundAmountMarker($amount, $local)) {
                continue;
            }

            $hasMoneyMarker = $this->hasMoneyMarkerInAmountContext($local);

            $hasNonMoneyMarker = preg_match(
                '/количеств(?:о|а)\s+(?:токенов|единиц|штук)|токен(?:ы|ов)|(?:^|\s)шт\.?(?:\s|$)|\bштук\b|\bединиц(?:а|ы)?\b|дата\s+оплаты|дата\s*:|(?:п\.\s*\d+\s*)?ст\.\s*\d+\s*гк\s*рф|\b\d+\s*-\s*фз\b|\bфз\b|федеральн(?:ый|ого)\s+закон|%|календарн(?:ых|ые|ый)\s+дн|(?:^|\s)\d{1,3}\s+дн(?:ей|я|ь)(?:\s|$)/u',
                $local
            ) === 1;

            if ($hasMoneyMarker) {
                return true;
            }

            if ($hasNonMoneyMarker) {
                continue;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $service
     */
    private function serviceAllowsExplainableMortgagePaymentContext(array $service): bool
    {
        return trim((string) ($service['contract_family'] ?? '')) === 'mortgage_credit'
            && trim((string) ($service['include_reason'] ?? '')) === 'optional_mortgage_insurance_program';
    }

    private function isTrustedKnownServiceExcerpt(string $label, int $amount, string $excerpt): bool
    {
        if ($amount <= 0) {
            return false;
        }

        if (! $this->hasAmountNeedleInText($amount, $excerpt)) {
            return false;
        }

        $normalizedExcerpt = $this->normalizeAmountContext($excerpt);
        if ($normalizedExcerpt === '') {
            return ! $this->isGenericVisibleServiceLabel($label);
        }

        if ($this->hasStrongNonRefundAmountMarker($amount, $normalizedExcerpt)) {
            return false;
        }

        $windows = $this->findTightAmountContextWindows($amount, $excerpt);
        if ($windows === []) {
            $windows = [[
                'before' => mb_substr($excerpt, 0, 48) ?: '',
                'after' => mb_substr($excerpt, 48, 72) ?: '',
            ]];
        }

        $hasMoneySupport = false;

        foreach ($windows as $window) {
            $before = $this->normalizeAmountContext((string) ($window['before'] ?? ''));
            $after = $this->normalizeAmountContext((string) ($window['after'] ?? ''));
            $local = trim($before.' '.$after);

            if ($this->hasStrongNonRefundAmountMarker($amount, $local)) {
                return false;
            }

            if ($this->hasMoneyMarkerInAmountContext($local)) {
                $hasMoneySupport = true;
            }
        }

        if (! $this->isGenericVisibleServiceLabel($label)) {
            return $hasMoneySupport || preg_match('/психолог|доктор|витамед|страх|сертификат|лиценз|доступ/u', $normalizedExcerpt) === 1;
        }

        return $hasMoneySupport;
    }

    /**
     * @return list<array{before:string,after:string}>
     */
    private function findTightAmountContextWindows(int $amount, string $text): array
    {
        $trimmed = trim($text);
        if ($amount <= 0 || $trimmed === '') {
            return [];
        }

        $digits = str_split((string) $amount);
        $pattern = '/(?<!\d)'.implode('\s*', array_map(
            static fn (string $digit): string => preg_quote($digit, '/'),
            $digits
        )).'(?:[.,]\d{1,2})?(?!\d)/u';

        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $windows = [];

        foreach ($matches[0] as $match) {
            $matchedAmount = (string) (($match[0] ?? '') ?: '');
            $offset = (int) (($match[1] ?? 0));
            $before = mb_strcut($text, max(0, $offset - 80), min(80, $offset), 'UTF-8') ?: '';
            $after = mb_strcut($text, $offset + strlen($matchedAmount), 96, 'UTF-8') ?: '';
            $windows[] = [
                'before' => $before,
                'after' => $after,
            ];
        }

        return $windows;
    }

    private function hasMoneyMarkerInAmountContext(string $context): bool
    {
        return preg_match(
            '/стоим(?:ость|остью|ости)?|цена|плата|вознагражден|удерж|руб(?:\.|лей|ля)?|₽|\bр\./u',
            $context
        ) === 1;
    }

    private function hasStructuredPositivePriceSignal(string $context): bool
    {
        return preg_match(
            '/стоим(?:ость|остью|ости)(?:\s+(?:страх(?:ования|овой\s+услуги)|лицензионного\s+ключа|услуги|лицензии|пакета|программы))?(?:\s+составляет|:)?|стоимость\s+предоставления\s+права(?:\s+на\s+использование)?|сумма\s+платы|вознаграждени[ея]/iu',
            $context
        ) === 1;
    }

    private function hasStrongNonRefundAmountMarker(int $amount, string $context): bool
    {
        if ($context === '') {
            return false;
        }

        if (
            preg_match('/кредитн(?:ый|ого)\s+лимит|лимит\s+кредитования|кредитования\s+на\s+сумму|сумма\s+займа|сумма\s+кредита|размер\s+займа|минимальн(?:ый|ого)\s+размер\s+транша|размер\s+транша|примерн(?:ый|ого)\s+размер\s+среднемесячного\s+платежа|\bтранш(?:а|ей|у)?\b|код\s+подтверждения|общая\s+сумма\s+платежей\s+заемщика|график\s+платежей|сумма\s+платежа|размер\s+платежа|ежемесячн(?:ый|ого)\s+платеж|основной\s+долг/u', $context) === 1
        ) {
            return true;
        }

        if (
            preg_match('/размер\s+полной\s+стоимости\s+кредита|полная\s+стоимость(?:\s+потребительского)?\s+(?:займа|кредита)|в\s+денежном\s+выражени[ия]|годовых|процентн(?:ая|ой)\s+ставк|сумма\s+предоставляемого\s+займа|страхова(?:я|ой)\s+сумм|страхов(?:ая|ой)\s+выплат|размер\s+страховых\s+выплат|на\s+дату\s+включения|срок\s+страхования|срок\s+действия\s+лицензии|территория\s+действия|количеств(?:о|а)\s+токенов|месячн(?:ый|ого)\s+доход/u', $context) === 1
        ) {
            return true;
        }

        if ($amount >= 1900 && $amount <= 2100 && preg_match('/\b\d{1,2}[.\-\/]\d{1,2}[.\-\/](?:19|20)\d{2}\b/u', $context) === 1) {
            return true;
        }

        return false;
    }

    /**
     * @param  array{label:string,amount_label:string,amount_value:int,source:string}  $service
     */
    private function isInsuranceBreakdownSubamount(array $service, string $text): bool
    {
        $amount = (int) ($service['amount_value'] ?? 0);
        if ($amount <= 0) {
            return false;
        }

        $label = mb_strtolower(trim((string) ($service['label'] ?? '')));
        if (! str_contains($label, 'страх')) {
            return false;
        }

        foreach ($this->findAmountContextWindows($amount, $text) as $window) {
            $before = $this->normalizeAmountContext((string) ($window['before'] ?? ''));
            $after = $this->normalizeAmountContext((string) ($window['after'] ?? ''));
            $local = trim($before.' '.$after);
            if ($this->hasStructuredPositivePriceSignal($local)) {
                continue;
            }
            if ($before === '') {
                if ($this->isNonMonetaryAmountReference($before, $after)) {
                    return true;
                }
            } else {
                if ($this->isNonMonetaryAmountReference($before, $after)) {
                    return true;
                }
            }

            $lastCostMarker = $this->lastMarkerPosition($before, [
                'стоимость страхования',
                'стоимость страховой услуги',
            ]);
            $lastBreakdownMarker = $this->lastMarkerPosition($before, [
                'из них',
                'страховая премия',
                'страховые риски',
                'основные страховые риски',
                'дополнительные страховые риски',
            ]);

            if ($lastBreakdownMarker !== null && ($lastCostMarker === null || $lastBreakdownMarker > $lastCostMarker)) {
                return true;
            }
        }

        return false;
    }

    private function isNonMonetaryAmountReference(string $before, string $after): bool
    {
        $context = trim($before.' '.$after);

        if (
            preg_match('/(?:п\.\s*\d+\s*)?ст\.\s*$|гк\s+рф|гражданского\s+кодекса/u', $context) === 1
            || preg_match('/^гк\s+рф/u', $after) === 1
        ) {
            return true;
        }

        if (
            preg_match('/^%/u', $after) === 1
            || preg_match('/%\s*стоимости\s+страхования/u', $after) === 1
            || preg_match('/%\s*страховой\s+премии/u', $after) === 1
        ) {
            return true;
        }

        return false;
    }

    /**
     * @return list<array{before:string,after:string}>
     */
    private function findAmountContextWindows(int $amount, string $text): array
    {
        $trimmed = trim($text);
        if ($amount <= 0 || $trimmed === '') {
            return [];
        }

        $digits = str_split((string) $amount);
        $pattern = '/(?<!\d)'.implode('\s*', array_map(
            static fn (string $digit): string => preg_quote($digit, '/'),
            $digits
        )).'(?:[.,]\d{1,2})?(?!\d)/u';

        if (preg_match_all($pattern, $text, $matches, PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $windows = [];

        foreach ($matches[0] as $match) {
            $matchedAmount = (string) (($match[0] ?? '') ?: '');
            $offset = (int) (($match[1] ?? 0));
            $before = mb_strcut($text, max(0, $offset - 180), min(180, $offset), 'UTF-8') ?: '';
            $after = mb_strcut($text, $offset + strlen($matchedAmount), 180, 'UTF-8') ?: '';
            $windows[] = [
                'before' => $before,
                'after' => $after,
            ];
        }

        return $windows;
    }

    private function normalizeAmountContext(string $value): string
    {
        $normalized = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $normalized = mb_strtolower(trim($normalized));

        return str_replace('ё', 'е', $normalized);
    }

    private function hasAmountNeedleInText(int $amount, string $text): bool
    {
        foreach ($this->findTightAmountContextWindows($amount, $text) as $window) {
            if (
                trim((string) ($window['before'] ?? '')) !== ''
                || trim((string) ($window['after'] ?? '')) !== ''
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $markers
     */
    private function lastMarkerPosition(string $haystack, array $markers): ?int
    {
        $lastPosition = null;

        foreach ($markers as $marker) {
            $position = mb_strripos($haystack, $marker);
            if (! is_int($position)) {
                continue;
            }

            if ($lastPosition === null || $position > $lastPosition) {
                $lastPosition = $position;
            }
        }

        return $lastPosition;
    }

    /**
     * @param  array<string, mixed>  $analysis
     */
    private function detectProductType(Upload $claimCase, array $analysis, string $text): string
    {
        $sourceDocumentHints = implode(' ', array_map(
            static fn (array $document): string => trim(implode(' ', array_filter([
                is_string($document['original_name'] ?? null) ? (string) $document['original_name'] : '',
                is_string($document['role_label'] ?? null) ? (string) $document['role_label'] : '',
                is_string($document['role_key'] ?? null) ? (string) $document['role_key'] : '',
            ]))),
            $claimCase->sourceDocuments()
        ));

        $haystack = mb_strtolower(implode(' ', array_filter([
            is_string($analysis['document_type'] ?? null) ? (string) $analysis['document_type'] : null,
            is_string($analysis['company_name'] ?? null) ? (string) $analysis['company_name'] : null,
            is_string($analysis['summary'] ?? null) ? (string) $analysis['summary'] : null,
            $sourceDocumentHints,
            $text,
            implode(' ', array_filter(
                is_array($analysis['known_sites'] ?? null) ? $analysis['known_sites'] : [],
                static fn (mixed $item): bool => is_string($item)
            )),
        ])));

        if (preg_match('/ипотек|закладн|залог\s+недвиж/u', $haystack) === 1) {
            return 'mortgage';
        }

        if (preg_match('/\bмкк\b|\bмфк\b|\bмфо\b|микрозайм|договор\s+займа|займ|nadodeneg|zaim/u', $haystack) === 1) {
            return 'mfo';
        }

        if (preg_match('/кредит|банк/u', $haystack) === 1) {
            return 'credit';
        }

        return 'unknown';
    }

    private function mapProductTypeToContractFamily(string $productType): string
    {
        return match ($productType) {
            'mortgage' => 'mortgage_credit',
            'mfo' => 'mfo_loan',
            default => 'consumer_credit',
        };
    }

    /**
     * @return array{display:string,value:?int,note:string}
     */
    private function estimateFee(string $productType, int $refundAmountValue): array
    {
        return match ($productType) {
            'mfo' => $this->estimateMfoFee($refundAmountValue),
            default => $this->estimateDeferredFee(),
        };
    }

    /**
     * @return array{display:string,value:?int,note:string}
     */
    private function estimateDeferredFee(): array
    {
        return [
            'display' => 'после проверки',
            'value' => null,
            'note' => 'Точную стоимость подтвержу после ручной проверки.',
        ];
    }

    /**
     * @return array{display:string,value:int,note:string}
     */
    private function estimateMfoFee(int $refundAmountValue): array
    {
        $estimated = (int) round($refundAmountValue * 0.15 / 50) * 50;
        $estimated = max(500, $estimated);
        $estimated = min(1000, $estimated);

        return [
            'display' => $this->formatMoney($estimated),
            'value' => $estimated,
            'note' => 'Примерную стоимость показываю сразу. Точную подтвержу после ручной проверки.',
        ];
    }

    /**
     * @param  list<array{label:string,amount_label:string,amount_value:int,source:string}>  $services
     */
    private function buildSummary(array $services, int $refundAmountValue, string $productType): string
    {
        if ($services !== []) {
            if ($productType === 'mortgage') {
                if (count($services) === 1) {
                    return 'По ипотечному пакету видно одну возвратную программу на '.$this->formatMoney((int) $services[0]['amount_value']).'.';
                }

                return 'По ипотечному пакету видно '.count($services).' возвратные программы на '.$this->formatMoney($refundAmountValue).'.';
            }

            if (count($services) === 1) {
                return 'По этим файлам нашлась одна платная услуга на '.$this->formatMoney((int) $services[0]['amount_value']).'.';
            }

            return 'Система собрала несколько платных услуг и сложила их в один расчёт.';
        }

        return match ($productType) {
            'mfo' => $refundAmountValue > 0
                ? 'Сумма рассчитана по загруженным документам займа.'
                : 'По текущим документам возвратные допуслуги не обнаружены.',
            'mortgage' => 'Сумма собрана только по тем программам, от которых можно отказаться.',
            'credit' => $refundAmountValue > 0
                ? 'Сумма рассчитана по загруженным документам по кредиту.'
                : 'По текущим документам возвратные допуслуги не обнаружены.',
            default => $refundAmountValue > 0 ? 'Система собрала предварительную сумму по этим файлам.' : 'Показываю только то, что удалось уверенно выделить из документов.',
        };
    }

    /**
     * @return list<array{label:string,amount_label:string,amount_value:int,source:string}>
     */
    private function extractMortgageRefundableServices(string $text): array
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if ($normalized === '') {
            return [];
        }

        $services = [];
        $pattern = '/Сумма платежа:\s*([\d\s]+(?:[.,]\d+)?)\s*руб\.?,\s*назначение платежа:\s*(.+?)(?=(?:Прошу\s+перевести\s+страховую\s+премию|Сумма платежа:|Получатель\s+[А-ЯA-Z]|Оставшуюся часть Кредита|Я подтверждаю|Я извещен|$))/iu';

        if (preg_match_all($pattern, $normalized, $matches, PREG_SET_ORDER) !== 1 && empty($matches)) {
            return [];
        }

        foreach ($matches as $match) {
            $amountValue = $this->parseAmount((string) ($match[1] ?? ''));
            $description = trim((string) ($match[2] ?? ''));

            if ($amountValue <= 0 || $description === '') {
                continue;
            }

            $label = $this->extractMortgageProgramLabel($description);

            if (! $this->isRefundableMortgageProgram($label, $description)) {
                continue;
            }

            $this->pushService($services, [
                'label' => $label,
                'amount_value' => $amountValue,
                'source' => 'mortgage_payment_instruction',
            ]);
        }

        return $services;
    }

    private function extractMortgageProgramLabel(string $description): string
    {
        if (preg_match('/по программе\s+(.+?)(?:НДС не облагается|$)/iu', $description, $matches) === 1) {
            $label = trim((string) ($matches[1] ?? ''));
        } else {
            $label = trim($description);
        }

        $label = preg_replace('/\s+/u', ' ', $label) ?? $label;
        $label = trim($label, " \t\n\r\0\x0B,.;:-");

        return match (true) {
            preg_match('/расширенн.*полис/u', $label) === 1 => 'Расширенный полис страхования',
            preg_match('/будь\s+здоров/u', $label) === 1 => 'Будь здоров!',
            preg_match('/альфазащитник/u', $label) === 1 => 'АльфаЗащитник',
            preg_match('/забота\s+о\s+здоровье/u', $label) === 1 => 'Забота о здоровье',
            default => $label !== '' ? $label : 'Дополнительная страховая программа',
        };
    }

    private function isRefundableMortgageProgram(string $label, string $description): bool
    {
        $haystack = mb_strtolower($label.' '.$description);

        if (
            str_contains($haystack, 'расширенн')
            || str_contains($haystack, 'будь здоров')
            || str_contains($haystack, 'альфазащитник')
            || str_contains($haystack, 'забота о здоровье')
        ) {
            return true;
        }

        if (
            str_contains($haystack, 'страхование имущества')
            && ! str_contains($haystack, 'расширенн')
        ) {
            return false;
        }

        if (
            str_contains($haystack, 'страхование жизни и здоровья')
            && str_contains($haystack, 'базов')
        ) {
            return false;
        }

        return false;
    }

    private function countMortgageRefundableSignals(string $text): int
    {
        $haystack = mb_strtolower($text);
        $count = 0;

        foreach ([
            'расширенн',
            'будь здоров',
            'альфазащитник',
            'забота о здоровье',
        ] as $signal) {
            if (str_contains($haystack, $signal)) {
                $count++;
            }
        }

        return $count;
    }

    private function parseAmount(mixed $value): int
    {
        if (is_int($value)) {
            return max(0, $value);
        }

        if (is_float($value)) {
            return max(0, (int) round($value));
        }

        if (! is_string($value)) {
            return 0;
        }

        if (preg_match('/(\d[\d\s]*)(?:[.,]\d+)?/u', $value, $matches) !== 1) {
            return 0;
        }

        $normalized = str_replace(' ', '', (string) ($matches[1] ?? ''));

        return ctype_digit($normalized) ? (int) $normalized : 0;
    }

    private function formatMoney(int $value): string
    {
        return number_format($value, 0, ',', ' ').' ₽';
    }
}
