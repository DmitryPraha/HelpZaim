<?php

namespace App\Services;

use Illuminate\Support\Str;

class JavaAnalysisPayloadAdapterService
{
    public function __construct(
        private readonly BrandRefundProfileService $brandProfileService,
        private readonly DomainResolutionService $domainResolutionService,
        private readonly TemplateStrategyResolverService $templateStrategyResolver,
        private readonly UploadBorrowerFieldsExtractorService $borrowerFieldsExtractor,
        private readonly UploadContractFactsExtractorService $contractFactsExtractor,
        private readonly RefundableServicesAnalysisService $refundableServicesAnalysis,
    ) {
    }

    /**
     * @param  array<string, mixed>  $javaResponse
     * @param  list<array{original_name?:string,role_key?:?string,role_label?:?string,mime?:string}>  $sourceDocuments
     * @return array<string, mixed>
     */
    public function adapt(array $javaResponse, array $sourceDocuments = []): array
    {
        $javaPayload = is_array($javaResponse['analysisPayload'] ?? null)
            ? $javaResponse['analysisPayload']
            : [];
        $rawText = $this->stringOrNull($javaResponse['rawText'] ?? null);
        $javaPayload = $this->prepareJavaPayloadForAdaptation($javaPayload, $rawText);
        $precomputedRefundDisplayAmount = $this->resolvePrecomputedRefundDisplayAmount($javaPayload);
        $contractFields = is_array($javaPayload['contract_fields'] ?? null) ? $javaPayload['contract_fields'] : [];
        $contractExtracted = $this->contractFactsExtractor->extract($rawText);

        $company = is_array($javaPayload['company'] ?? null) ? $javaPayload['company'] : [];
        $companyName = $this->cleanCompanyName(
            $this->stringOrNull($company['name'] ?? null)
            ?? $this->stringOrNull($javaPayload['resolvedCompanyName'] ?? null)
            ?? $this->stringOrNull($javaPayload['resolved_company_name'] ?? null)
            ?? $this->stringOrNull($javaPayload['companyName'] ?? null)
            ?? $this->stringOrNull($javaPayload['company_name'] ?? null)
            ?? $this->stringOrNull($contractFields['companyName'] ?? null)
            ?? $this->stringOrNull($contractFields['company_name'] ?? null)
            ?? $this->stringOrNull($contractExtracted['company_name'] ?? null)
        );
        $companyShortName = $this->extractCompanyShortName($companyName);
        $companyInn = $this->stringOrNull($company['inn'] ?? null)
            ?? $this->stringOrNull($javaPayload['companyInn'] ?? null)
            ?? $this->stringOrNull($javaPayload['company_inn'] ?? null)
            ?? $this->stringOrNull($contractFields['companyInn'] ?? null)
            ?? $this->stringOrNull($contractFields['company_inn'] ?? null);
        $companyOgrn = $this->stringOrNull($company['ogrn'] ?? null)
            ?? $this->stringOrNull($javaPayload['companyOgrn'] ?? null)
            ?? $this->stringOrNull($javaPayload['company_ogrn'] ?? null)
            ?? $this->stringOrNull($contractFields['companyOgrn'] ?? null)
            ?? $this->stringOrNull($contractFields['company_ogrn'] ?? null);
        $companyAddress = $this->stringOrNull($company['address'] ?? null)
            ?? $this->extractCompanyAddress($rawText);
        $companyDomain = $this->normalizeDomain(
            $company['domain']
            ?? $javaPayload['resolvedCompanyDomain']
            ?? $javaPayload['resolved_company_domain']
            ?? $javaPayload['companyDomain']
            ?? $javaPayload['company_domain']
            ?? null
        );
        $borrower = is_array($javaPayload['borrower'] ?? null) ? $javaPayload['borrower'] : [];
        $borrowerExtracted = $this->borrowerFieldsExtractor->extract($rawText);
        $borrowerName = $this->stringOrNull($borrower['name'] ?? null)
            ?? $this->stringOrNull($contractFields['borrowerName'] ?? null)
            ?? $this->stringOrNull($contractFields['borrower_name'] ?? null)
            ?? $borrowerExtracted['name'];
        $borrowerPassportSeries = $this->sanitizeDigits(
            $borrower['passport_series'] ?? $contractFields['passportSeries'] ?? $contractFields['passport_series'] ?? null,
            4
        ) ?? $borrowerExtracted['document_series'];
        $borrowerPassportNumber = $this->sanitizeDigits(
            $borrower['passport_number'] ?? $contractFields['passportNumber'] ?? $contractFields['passport_number'] ?? null,
            6
        ) ?? $borrowerExtracted['document_number'];
        $borrowerPassport = $this->formatPassport($borrowerPassportSeries, $borrowerPassportNumber);
        $borrowerPhone = $this->normalizePhone($borrower['phone'] ?? null)
            ?? $this->normalizePhone($contractFields['phone'] ?? null);
        $documentEmails = $this->extractEmails($rawText);
        $borrowerEmail = $this->stringOrNull($borrower['email'] ?? null)
            ?? $this->stringOrNull($contractFields['email'] ?? null)
            ?? $this->resolveBorrowerEmail($documentEmails, $companyDomain);
        $borrowerAddress = $borrowerExtracted['address'];
        $borrowerDocumentIssuedAt = $borrowerExtracted['document_issued_at'];
        $borrowerDocumentIssuedBy = $borrowerExtracted['document_issued_by'];
        $resolvedContractNumber = $this->normalizeContractNumber(
            $this->stringOrNull($contractExtracted['contract_number'] ?? null)
                ?? $this->stringOrNull($javaPayload['contractNumber'] ?? null)
                ?? $this->stringOrNull($javaPayload['contract_number'] ?? null)
                ?? $this->stringOrNull($contractFields['contractNumber'] ?? null)
                ?? $this->stringOrNull($contractFields['contract_number'] ?? null),
            $rawText
        );
        $resolvedContractDate = $this->normalizeContractDate(
            $this->stringOrNull($contractExtracted['contract_date'] ?? null)
                ?? $this->stringOrNull($javaPayload['contractDate'] ?? null)
                ?? $this->stringOrNull($javaPayload['contract_date'] ?? null)
                ?? $this->stringOrNull($contractFields['contractDate'] ?? null)
                ?? $this->stringOrNull($contractFields['contract_date'] ?? null),
            $rawText
        );

        $knownSite = $this->resolveKnownSite($companyDomain, $companyName);
        $knownSiteKeys = $knownSite !== null ? [$knownSite['key']] : [];
        $knownSites = $knownSite !== null ? [$knownSite['display']] : [];

        $matchedBrandProfiles = $this->brandProfileService->match($knownSiteKeys);
        $matchedBrands = $this->brandProfileService->summarize($matchedBrandProfiles);

        $detectedServices = is_array($javaPayload['detectedServices'] ?? null)
            ? $javaPayload['detectedServices']
            : [];
        if ($detectedServices === []) {
            $detectedServices = $this->extractDetectedServicesFromRawText($rawText);
        }

        $knownServices = $this->buildKnownServices($detectedServices, $matchedBrands);
        $services = $this->buildServices($detectedServices, $knownServices);
        [$knownServices, $services] = $this->applyConsentAwareServiceFiltering(
            $rawText,
            $companyDomain,
            $knownServices,
            $services
        );
        $amounts = $this->buildAmounts(
            $javaPayload,
            $this->stringOrNull($contractExtracted['refundable_amount'] ?? null)
        );
        $signals = $this->buildSignals($services, $knownServices, $matchedBrands, $knownSites);

        $roleEntities = [
            'recipient' => [],
            'lender' => $companyName !== null ? [$companyName] : [],
            'partner' => [],
            'insurer' => [],
            'service_provider' => [],
        ];

        $serviceAmounts = [];
        foreach ($knownServices as $service) {
            foreach (($service['observed_amounts'] ?? []) as $amount) {
                if (is_string($amount) && $amount !== '') {
                    $serviceAmounts[] = $amount;
                }
            }
        }

        $documentUrls = $companyDomain !== null ? ['https://'.$companyDomain] : [];
        $domain = $this->domainResolutionService->resolve(
            $companyName !== null ? [$companyName] : [],
            $amounts,
            $services,
            $knownServices,
            $matchedBrands,
            $signals,
            $documentEmails,
            $documentUrls,
            $roleEntities,
            $serviceAmounts
        );
        $domain['recipient_legal_address'] = $this->stringOrNull($domain['recipient_legal_address'] ?? null) ?? $companyAddress;
        $domain['recipient_requisites'] = $this->stringOrNull($domain['recipient_requisites'] ?? null)
            ?? $this->formatCompanyRequisites($companyInn, $companyOgrn);
        $domain['recipient_email'] = $this->resolveRecipientEmail(
            is_array($domain['recipient_contact_points'] ?? null) ? $domain['recipient_contact_points'] : [],
            $documentEmails,
            $companyDomain
        );
        $domain['detected_emails'] = $documentEmails;
        if ($precomputedRefundDisplayAmount !== null) {
            $domain['refundable_amount'] = $precomputedRefundDisplayAmount;
        }

        $templateStrategy = $this->templateStrategyResolver->resolve(
            $knownSites,
            $knownSiteKeys,
            $knownServices,
            $matchedBrands,
            $signals
        );

        $summary = $this->buildSummary(
            $companyName,
            $resolvedContractNumber,
            $knownServices,
            $precomputedRefundDisplayAmount ?? ($domain['refundable_amount'] ?? null),
            $this->stringOrNull($javaPayload['documentType'] ?? null)
                ?? $this->stringOrNull($javaPayload['document_type'] ?? null)
        );

        $payload = [
            'version' => $this->stringOrNull($javaResponse['analysisVersion'] ?? null)
                ?? $this->stringOrNull($javaPayload['version'] ?? null)
                ?? 'java-analysis',
            'confidence' => (float) ($javaResponse['analysisConfidence'] ?? $javaPayload['totalConfidence'] ?? $javaPayload['total_confidence'] ?? 0),
            'summary' => $summary,
            'document_type' => $this->stringOrNull($javaPayload['documentType'] ?? null)
                ?? $this->stringOrNull($javaPayload['document_type'] ?? null)
                ?? 'Не определён',
            'company_name' => $companyName,
            'company_short_name' => $companyShortName,
            'company_inn' => $companyInn,
            'company_ogrn' => $companyOgrn,
            'company_address' => $companyAddress,
            'company_domain' => $companyDomain,
            'contract_number' => $resolvedContractNumber,
            'contract_date' => $resolvedContractDate,
            'cooling_period_days_left' => $this->nullableInt($javaPayload['cooling_period_days_left'] ?? $javaPayload['coolingPeriodDaysLeft'] ?? null),
            'cooling_period_valid' => (bool) ($javaPayload['cooling_period_valid'] ?? $javaPayload['coolingPeriodValid'] ?? false),
            'organizations' => $companyName !== null ? [$companyName] : [],
            'amounts' => $amounts,
            'borrower' => [
                'name' => $borrowerName,
                'passport_series' => $borrowerPassportSeries,
                'passport_number' => $borrowerPassportNumber,
                'passport' => $borrowerPassport,
                'phone' => $borrowerPhone,
                'email' => $borrowerEmail,
                'address' => $borrowerAddress,
                'document_issued_at' => $borrowerDocumentIssuedAt,
                'document_issued_by' => $borrowerDocumentIssuedBy,
            ],
            'company' => [
                'name' => $companyName,
                'short_name' => $companyShortName,
                'inn' => $companyInn,
                'ogrn' => $companyOgrn,
                'address' => $companyAddress,
                'domain' => $companyDomain,
                'email' => $domain['recipient_email'] ?? null,
            ],
            'known_sites' => $knownSites,
            'matched_brands' => $matchedBrands,
            'known_services' => $knownServices,
            'services' => $services,
            'signals' => $signals,
            'template_strategy' => $templateStrategy,
            'domain' => $domain,
        ];

        if (is_array($javaPayload['matched_documents'] ?? null)) {
            $payload['matched_documents'] = array_values(array_filter($javaPayload['matched_documents'], static fn (mixed $item): bool => is_array($item)));
        }

        if (is_array($javaPayload['amount_candidates'] ?? null)) {
            $payload['amount_candidates'] = array_values(array_filter($javaPayload['amount_candidates'], static fn (mixed $item): bool => is_array($item)));
        }

        if (is_array($javaPayload['loan_contracts'] ?? null)) {
            $payload['loan_contracts'] = array_values(array_filter($javaPayload['loan_contracts'], static fn (mixed $item): bool => is_array($item)));
        }

        if (is_array($javaPayload['refund_analysis'] ?? null)) {
            $payload['refund_analysis'] = $javaPayload['refund_analysis'];
        }

        return $this->refundableServicesAnalysis->enrichAnalysisPayload($payload, $rawText, $sourceDocuments);
    }

    /**
     * @param  list<array<string, mixed>>  $detectedServices
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @return list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands?:list<string>,attachments?:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,observed_amounts?:list<string>}>
     */
    private function buildKnownServices(array $detectedServices, array $matchedBrands): array
    {
        $brand = $matchedBrands[0] ?? null;
        $result = [];

        foreach ($detectedServices as $index => $service) {
            if (! is_array($service)) {
                continue;
            }

            $label = $this->stringOrNull($service['name'] ?? null);
            if ($label === null) {
                continue;
            }

            $type = $this->stringOrNull($service['type'] ?? null) ?? 'other';
            $category = $this->categoryForType($type, $label);
            $amount = $this->formatCurrency($service['amount'] ?? null);
            $excerpt = $this->stringOrNull($service['context'] ?? null) ?? $label;
            $partnerService = $this->isLikelyPartnerService($label, $excerpt);
            $recipientType = is_array($brand)
                ? ($brand['default_recipient_type'] ?? 'mfo')
                : ($partnerService ? 'partner_service' : 'mfo');
            $recipientLabel = is_array($brand)
                ? ($brand['default_recipient_label'] ?? null)
                : $this->resolvePartnerRecipientLabel($excerpt);

            $result[] = [
                'key' => $this->serviceKey($label, $index),
                'label' => $label,
                'category' => $category,
                'template_strategy' => $this->templateStrategyForCategory($category),
                'excerpt' => $excerpt,
                'legal_basis' => $this->legalBasisForCategory($category),
                'demands' => $this->demandsForCategory($category, $label),
                'attachments' => [
                    'Копия договора займа/кредита',
                    'Документ, подтверждающий оплату дополнительной услуги (при наличии)',
                ],
                'recipient_type' => $recipientType,
                'recipient_label' => $recipientLabel,
                'recipient_directory_key' => is_array($brand) ? ($brand['directory_key'] ?? null) : null,
                'recipient_contact_points' => is_array($brand) ? array_values($brand['contact_points'] ?? []) : [],
                'recipient_legal_address' => is_array($brand) ? ($brand['legal_address'] ?? null) : null,
                'recipient_requisites' => is_array($brand) ? ($brand['requisites'] ?? null) : null,
                'brand_key' => is_array($brand) ? ($brand['key'] ?? null) : null,
                'brand_label' => is_array($brand) ? ($brand['label'] ?? null) : null,
                'observed_amounts' => $amount !== null ? [$amount] : [],
            ];
        }

        return $result;
    }

    /**
     * @param  list<array<string, mixed>>  $detectedServices
     * @param  list<array<string, mixed>>  $knownServices
     * @return list<array{type:string,label:string,excerpt:string}>
     */
    private function buildServices(array $detectedServices, array $knownServices): array
    {
        $services = [];

        foreach ($detectedServices as $index => $service) {
            if (! is_array($service)) {
                continue;
            }

            $label = $this->stringOrNull($service['name'] ?? null);
            if ($label === null) {
                continue;
            }

            $services[] = [
                'type' => $this->legacyServiceType(
                    $this->stringOrNull($service['type'] ?? null) ?? 'other',
                    $knownServices[$index]['category'] ?? null,
                    $label
                ),
                'label' => $label,
                'excerpt' => $this->stringOrNull($service['context'] ?? null) ?? $label,
            ];
        }

        return $services;
    }

    /**
     * @return list<array{name:string,type:string,amount:int,context:string}>
     */
    private function extractDetectedServicesFromRawText(?string $rawText): array
    {
        if ($rawText === null || trim($rawText) === '') {
            return [];
        }

        preg_match_all(
            '/(?P<context>(?:[^\n\r]*\R){0,2}Пакет\s*:\s*(?P<label>[^\n\r]{2,80})(?:.*\R){0,2}?Стоимость\s*[:\-–]\s*(?P<amount>[\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽))/iu',
            $rawText,
            $matches,
            PREG_SET_ORDER
        );

        if ($matches === []) {
            return [];
        }

        $services = [];

        foreach ($matches as $match) {
            $label = trim((string) ($match['label'] ?? ''));
            $context = trim((string) ($match['context'] ?? ''));
            $amount = $this->parseDetectedServiceAmount((string) ($match['amount'] ?? ''));

            if ($label === '' || $amount <= 0) {
                continue;
            }

            $displayLabel = preg_match('/clickservice|velstar/iu', $context.' '.$label) === 1
                ? 'Пакет "'.$label.'" (Clickservice)'
                : 'Пакет "'.$label.'"';

            $services[] = [
                'name' => $displayLabel,
                'type' => 'service',
                'amount' => $amount,
                'context' => $context,
            ];
        }

        return $services;
    }

    /**
     * @param  array<string, mixed>  $javaPayload
     * @return list<string>
     */
    private function buildAmounts(array $javaPayload, ?string $fallbackRefundAmount = null): array
    {
        $amounts = [];

        foreach ([
            $javaPayload['refund_amount'] ?? null,
            $javaPayload['refundAmount'] ?? null,
            $javaPayload['detectedServicesTotalAmount'] ?? null,
            $javaPayload['insuranceAmount'] ?? null,
            $fallbackRefundAmount,
        ] as $candidate) {
            $formatted = is_string($candidate)
                ? $this->normalizeCurrencyLabel($candidate)
                : $this->formatCurrency($candidate);
            if ($formatted !== null) {
                $amounts[] = $formatted;
            }
        }

        return array_values(array_unique($amounts));
    }

    /**
     * @param  list<array{type:string,label:string,excerpt:string}>  $services
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands?:list<string>,attachments?:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,observed_amounts?:list<string>}>  $knownServices
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @param  list<string>  $knownSites
     * @return array<string, bool>
     */
    private function buildSignals(array $services, array $knownServices, array $matchedBrands, array $knownSites): array
    {
        $serviceTypes = array_values(array_unique(array_filter(array_map(
            static fn (array $service): ?string => $service['type'] ?? null,
            $services
        ))));
        $knownServiceCategories = array_values(array_unique(array_filter(array_map(
            static fn (array $service): ?string => $service['category'] ?? null,
            $knownServices
        ))));
        $knownServiceRecipientTypes = array_values(array_unique(array_filter(array_map(
            static fn (array $service): ?string => $service['recipient_type'] ?? null,
            $knownServices
        ))));

        $hasInsuranceCategory = in_array('insurance', $knownServiceCategories, true);
        $hasNonInsuranceCategory = count(array_diff($knownServiceCategories, ['insurance'])) > 0;

        return [
            'has_paid_amounts' => $knownServices !== [],
            'has_known_site' => $knownSites !== [],
            'has_brand_profile' => $matchedBrands !== [],
            'has_known_service' => $knownServices !== [],
            'has_services' => $services !== [],
            'has_insurance' => in_array('insurance', $serviceTypes, true),
            'has_notifications' => in_array('notifications', $serviceTypes, true),
            'has_subscription' => in_array('subscription', $serviceTypes, true),
            'has_partner_service' => in_array('partner_service', $serviceTypes, true),
            'has_health_service' => in_array('health_service', $knownServiceCategories, true),
            'has_legal_consultation' => in_array('legal_service', $knownServiceCategories, true),
            'has_software_access' => in_array('software_access', $knownServiceCategories, true),
            'has_partner_target' => in_array('partner_service', $knownServiceRecipientTypes, true),
            'has_mixed_bundle' => $hasInsuranceCategory && $hasNonInsuranceCategory,
            'has_score_service' => false,
            'has_psych_service' => false,
        ];
    }

    private function resolveKnownSite(?string $domain, ?string $companyName): ?array
    {
        $catalog = config('known_lenders.catalog', []);
        $haystacks = array_filter([
            $this->normalizeNeedle($domain),
            $this->normalizeNeedle($companyName),
        ]);

        foreach ($catalog as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $patterns = array_values(array_filter($entry['patterns'] ?? [], static fn ($item): bool => is_string($item) && trim($item) !== ''));
            foreach ($patterns as $pattern) {
                $needle = $this->normalizeNeedle($pattern);
                if ($needle === '') {
                    continue;
                }

                foreach ($haystacks as $haystack) {
                    if ($haystack !== '' && str_contains($haystack, $needle)) {
                        return [
                            'key' => (string) ($entry['key'] ?? $needle),
                            'display' => (string) ($entry['display'] ?? $needle),
                        ];
                    }
                }
            }
        }

        return null;
    }

    private function categoryForType(string $type, string $label): string
    {
        $labelLower = mb_strtolower($label);

        return match ($type) {
            'insurance' => 'insurance',
            'legal' => 'legal_service',
            'medical' => 'health_service',
            'subscription' => str_contains($labelLower, 'смс') || str_contains($labelLower, 'sms')
                ? 'software_access'
                : 'software_access',
            default => match (true) {
                str_contains($labelLower, 'юрид') || str_contains($labelLower, 'правов') => 'legal_service',
                str_contains($labelLower, 'мед') || str_contains($labelLower, 'телемед') || str_contains($labelLower, 'вет') => 'health_service',
                str_contains($labelLower, 'страх') => 'insurance',
                default => 'software_access',
            },
        };
    }

    private function isLikelyPartnerService(string $label, string $excerpt): bool
    {
        $haystack = $this->normalizeNeedle($label.' '.$excerpt);

        return preg_match('/clickservice|velstar|ао\s+кит|пакет/u', $haystack) === 1;
    }

    private function resolvePartnerRecipientLabel(string $excerpt): ?string
    {
        $haystack = $this->normalizeNeedle($excerpt);

        return match (true) {
            preg_match('/ао\s+кит/u', $haystack) === 1 => 'АО «КИТ»',
            preg_match('/clickservice/u', $haystack) === 1 => 'Clickservice',
            default => null,
        };
    }

    private function legacyServiceType(string $type, ?string $category, string $label): string
    {
        if ($type === 'insurance') {
            return 'insurance';
        }

        if ($type === 'subscription') {
            return str_contains(mb_strtolower($label), 'смс') ? 'notifications' : 'subscription';
        }

        if ($type === 'legal') {
            return 'legal_support';
        }

        if ($type === 'medical') {
            return 'telemedicine';
        }

        return match ($category) {
            'legal_service' => 'legal_support',
            'health_service' => 'telemedicine',
            default => 'partner_service',
        };
    }

    private function templateStrategyForCategory(string $category): ?string
    {
        return match ($category) {
            'insurance' => 'insurance_refund_30_days',
            'legal_service' => 'legal_consultation_refund',
            'health_service' => 'mixed_bundle_refund',
            'software_access' => 'software_access_refund',
            default => 'ancillary_bundle_refund',
        };
    }

    /**
     * @return list<string>
     */
    private function legalBasisForCategory(string $category): array
    {
        return match ($category) {
            'insurance' => [
                'Услуга страхования оформлена одновременно с заключением договора и может быть прекращена по заявлению клиента в период охлаждения.',
                'При отказе от страхового продукта заявитель вправе требовать возврат уплаченной страховой премии в предусмотренном законом объёме.',
            ],
            default => [
                'Дополнительная услуга не относится к обязательным условиям предоставления займа или кредита.',
                'Плата за навязанную услугу подлежит возврату при отказе от её дальнейшего оказания.',
            ],
        };
    }

    /**
     * @return list<string>
     */
    private function demandsForCategory(string $category, string $label): array
    {
        return match ($category) {
            'insurance' => [
                'Прекратить действие страхового продукта.',
                'Вернуть уплаченные денежные средства за услугу "'.$label.'".',
            ],
            default => [
                'Прекратить оказание услуги "'.$label.'".',
                'Вернуть уплаченные денежные средства за указанную услугу.',
            ],
        };
    }

    private function buildSummary(
        ?string $companyName,
        ?string $contractNumber,
        array $knownServices,
        ?string $refundableAmount,
        ?string $documentType
    ): string {
        $serviceLabels = array_values(array_filter(array_map(
            static fn (array $service): ?string => $service['label'] ?? null,
            $knownServices
        )));

        $parts = [];
        if ($documentType !== null && trim($documentType) !== '') {
            $parts[] = 'Документ определён как: '.$documentType.'.';
        }
        if ($companyName !== null) {
            $parts[] = 'Кредитор: '.$companyName.'.';
        }
        if ($contractNumber !== null && trim($contractNumber) !== '') {
            $parts[] = 'Договор № '.$contractNumber.'.';
        }
        if ($serviceLabels !== []) {
            $parts[] = 'Обнаружены дополнительные услуги: '.implode(', ', $serviceLabels).'.';
        }
        if ($refundableAmount !== null) {
            $parts[] = 'Предварительная сумма возврата: '.$refundableAmount.'.';
        }

        return implode(' ', $parts) !== ''
            ? implode(' ', $parts)
            : 'По результатам автоматического анализа договора выявлены признаки дополнительных платных услуг.';
    }

    private function serviceKey(string $label, int $index): string
    {
        $slug = Str::slug($label, '_');
        return $slug !== '' ? $slug : 'service_'.$index;
    }

    private function formatCurrency(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        $amount = (float) $value;
        if ($amount <= 0) {
            return null;
        }

        if (abs($amount - round($amount)) < 0.01) {
            return number_format((float) round($amount), 0, '.', ' ').' ₽';
        }

        return number_format($amount, 2, '.', ' ').' ₽';
    }

    private function normalizeCurrencyLabel(?string $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        if (preg_match('/([\d\s]+(?:[.,]\d{1,2})?)\s*₽/u', $value, $matches) !== 1) {
            return null;
        }

        $normalized = str_replace(' ', '', (string) ($matches[1] ?? ''));
        $normalized = str_replace(',', '.', $normalized);
        if (! is_numeric($normalized)) {
            return null;
        }

        return $this->formatCurrency((float) $normalized);
    }

    private function parseDetectedServiceAmount(string $value): int
    {
        $normalized = str_replace(' ', '', trim($value));
        $normalized = str_replace(',', '.', $normalized);

        if (! is_numeric($normalized)) {
            return 0;
        }

        $amount = (float) $normalized;

        return $amount > 0 ? (int) round($amount) : 0;
    }

    private function nullableInt(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }

    private function normalizeDomain(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $normalized = preg_replace('#^https?://#i', '', trim($value)) ?? trim($value);
        $normalized = preg_replace('#/.*$#', '', $normalized) ?? $normalized;
        $normalized = preg_replace('#^www\.#i', '', $normalized) ?? $normalized;

        return $normalized !== '' ? mb_strtolower($normalized) : null;
    }

    private function normalizeNeedle(?string $value): string
    {
        if (! is_string($value) || trim($value) === '') {
            return '';
        }

        $normalized = mb_strtolower(trim($value));
        $normalized = str_replace(['«', '»', '"', "'", 'ё'], ['', '', '', '', 'е'], $normalized);

        return preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function cleanCompanyName(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $companyName = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $companyName = trim($companyName);

        $patterns = [
            '/\s*\((?:(?!\)).)*(?:огрн|инн|кпп|адрес|р\/с|e-?mail|email|https?:\/\/).*$/iu',
            '/\s*,\s*(?:огрн|инн|кпп|адрес\s+места\s+нахождения|юридический\s+адрес|адрес|р\/с|e-?mail|email|https?:\/\/).*/iu',
            '/\s+(?:адрес\s+места\s+нахождения|юридический\s+адрес)\s*:.*$/iu',
            '/\s+(?:https?:\/\/|e-?mail\s*:|email\s*:).*/iu',
        ];

        foreach ($patterns as $pattern) {
            $companyName = preg_replace($pattern, '', $companyName) ?? $companyName;
        }

        $companyName = preg_replace('/\s*\((?:сокращенн(?:ое|ого)\s+наименование|зарегистрировано).*$/iu', '', $companyName) ?? $companyName;
        $companyName = preg_replace('/\s+При\s+перечислении\s+транша.*$/iu', '', $companyName) ?? $companyName;
        $companyName = trim($companyName, " \t\n\r\0\x0B,.;:-");

        return $companyName !== '' ? $companyName : null;
    }

    private function extractCompanyShortName(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        if (preg_match_all('/[«"]([^»"]+)[»"]/u', $value, $matches) >= 1) {
            $lastMatch = end($matches[1]);
            if (is_string($lastMatch) && trim($lastMatch) !== '') {
                return trim($lastMatch);
            }
        }

        $shortName = preg_replace(
            '/\b(общество\s+с\s+ограниченной\s+ответственностью|акционерное\s+общество|публичное\s+акционерное\s+общество|микрокредитная\s+компания|микрофинансовая\s+компания|ооо|ао|пао|мкк|мфк)\b/iu',
            '',
            $value
        ) ?? $value;

        $shortName = preg_replace('/\s+/u', ' ', $shortName) ?? $shortName;
        $shortName = trim($shortName, " \t\n\r\0\x0B\"'«»,.;:-");

        return $shortName !== '' ? $shortName : null;
    }

    private function formatCompanyRequisites(?string $inn, ?string $ogrn): ?string
    {
        $parts = [];

        if ($inn !== null) {
            $parts[] = 'ИНН '.$inn;
        }

        if ($ogrn !== null) {
            $parts[] = 'ОГРН '.$ogrn;
        }

        return $parts !== [] ? implode(', ', $parts) : null;
    }

    /**
     * @param  list<mixed>  $contactPoints
     * @param  list<string>  $documentEmails
     */
    private function resolveRecipientEmail(array $contactPoints, array $documentEmails, ?string $companyDomain): ?string
    {
        foreach ($contactPoints as $contactPoint) {
            if (! is_string($contactPoint) || trim($contactPoint) === '') {
                continue;
            }

            if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', $contactPoint, $matches) === 1) {
                return mb_strtolower(trim((string) ($matches[0] ?? '')));
            }
        }

        if ($companyDomain !== null) {
            $companyDomain = mb_strtolower($companyDomain);
            foreach ($documentEmails as $email) {
                if (str_ends_with(mb_strtolower($email), '@'.$companyDomain)) {
                    return $email;
                }
            }
        }

        return $documentEmails[0] ?? null;
    }

    /**
     * @param  list<string>  $documentEmails
     */
    private function resolveBorrowerEmail(array $documentEmails, ?string $companyDomain): ?string
    {
        $normalizedDomain = $companyDomain !== null ? mb_strtolower($companyDomain, 'UTF-8') : null;

        foreach ($documentEmails as $email) {
            $normalized = mb_strtolower($email, 'UTF-8');
            if ($normalizedDomain !== null && str_ends_with($normalized, '@'.$normalizedDomain)) {
                continue;
            }

            if ($this->looksLikePublicMailbox($normalized)) {
                return $normalized;
            }
        }

        foreach ($documentEmails as $email) {
            $normalized = mb_strtolower($email, 'UTF-8');
            if ($normalizedDomain !== null && str_ends_with($normalized, '@'.$normalizedDomain)) {
                continue;
            }

            return $normalized;
        }

        return null;
    }

    private function looksLikePublicMailbox(string $email): bool
    {
        $domain = mb_strtolower((string) preg_replace('/^.*@/u', '', $email), 'UTF-8');

        return in_array($domain, [
            'gmail.com',
            'mail.ru',
            'bk.ru',
            'list.ru',
            'inbox.ru',
            'yandex.ru',
            'ya.ru',
            'yandex.com',
            'icloud.com',
            'me.com',
            'hotmail.com',
            'outlook.com',
            'live.com',
            'rambler.ru',
        ], true);
    }

    /**
     * @return list<string>
     */
    private function extractEmails(?string $text): array
    {
        if ($text === null || $text === '') {
            return [];
        }

        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', $text, $matches);

        return array_values(array_unique(array_map(
            static fn (string $email): string => mb_strtolower(trim($email)),
            $matches[0] ?? []
        )));
    }

    private function extractCompanyAddress(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return null;
        }

        $patterns = [
            '/(?:адрес\s+места\s+нахождения|юридический\s+адрес)\s*:\s*(.+?)(?=(?:\n|\r|р\/с|инн|огрн|https?:\/\/|e-?mail|email))/isu',
            '/(?:адрес\s+места\s+нахождения|юридический\s+адрес)\s*:\s*(.+)$/isu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) !== 1) {
                continue;
            }

            $address = $this->cleanupExtractedAddress($matches[1] ?? null);
            if ($address !== null) {
                return $address;
            }
        }

        return null;
    }

    private function cleanupExtractedAddress(mixed $value): ?string
    {
        $address = $this->stringOrNull($value);
        if ($address === null) {
            return null;
        }

        $address = preg_replace('/\s+/u', ' ', $address);
        $address = is_string($address) ? trim($address, " \t\n\r\0\x0B,;:.") : '';

        if ($address === '') {
            return null;
        }

        $address = preg_split(
            '/\s+(?=(?:инн|огрн|кпп|р\/с|р\/счет|расчетный\s+счет|корр\.\s*счет|корреспондентский\s+счет|бик|e-?mail|email|https?:\/\/))/iu',
            $address,
            2
        )[0] ?? $address;

        $address = preg_replace('/\s*[;,.:]+\s*$/u', '', (string) $address);
        $address = trim((string) $address);

        return $address !== '' ? $address : null;
    }

    private function sanitizeDigits(mixed $value, int $length): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $digits = preg_replace('/\D+/u', '', (string) $value);

        return is_string($digits) && strlen($digits) === $length ? $digits : null;
    }

    private function formatPassport(?string $series, ?string $number): ?string
    {
        if ($series === null && $number === null) {
            return null;
        }

        return trim(implode(' ', array_filter([$series, $number], static fn (?string $value): bool => $value !== null && $value !== '')));
    }

    private function normalizePhone(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $digits = preg_replace('/\D+/u', '', (string) $value);
        if (! is_string($digits) || strlen($digits) < 10) {
            return null;
        }

        if (strlen($digits) === 10) {
            $digits = '7'.$digits;
        }

        if (strlen($digits) === 11 && ($digits[0] === '7' || $digits[0] === '8')) {
            $digits = '7'.substr($digits, 1);
        }

        return strlen($digits) === 11 ? '+'.$digits : null;
    }

    private function normalizeDate(mixed $value): ?string
    {
        $date = $this->stringOrNull($value);
        if ($date === null) {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1) {
            return $date;
        }

        $date = str_replace(['/', '-'], '.', $date);
        $timestamp = strtotime($date);

        return $timestamp === false ? null : date('Y-m-d', $timestamp);
    }

    private function normalizeContractNumber(?string $value, ?string $rawText): ?string
    {
        $candidate = $this->sanitizeContractNumber($value);
        if ($candidate !== null && $this->isLikelyContractNumber($candidate, $rawText)) {
            return $candidate;
        }

        return $this->extractContractNumberFromText($rawText);
    }

    private function sanitizeContractNumber(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $candidate = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        $candidate = trim($candidate, " \t\n\r\0\x0B№#:");
        if ($candidate === '') {
            return null;
        }

        $lower = mb_strtolower($candidate, 'UTF-8');
        foreach ([
            'условие',
            'индивидуальные условия',
            'договор',
            'кредитный договор',
            'договор займа',
            'заявление',
        ] as $blocked) {
            if ($lower === $blocked) {
                return null;
            }
        }

        $compact = preg_replace('/\s+/u', '', $candidate) ?? $candidate;

        if (str_contains($lower, 'фз') || str_contains($lower, 'ст')) {
            return null;
        }

        if (
            str_contains($lower, 'contract-part')
            || str_contains($lower, 'dogovor-part')
            || str_contains($lower, 'tract-part')
            || preg_match('/(?:^|[-_\/])(part|page|лист|страниц[аы]?)\d*$/iu', $compact) === 1
        ) {
            return null;
        }

        if ($compact === '' || preg_match('/\d/u', $compact) !== 1) {
            return null;
        }

        if (preg_match('/[A-ZА-Я]/iu', $compact) === 1 && preg_match_all('/\d/u', $compact) < 4) {
            return null;
        }

        if (preg_match('/^[noо]\d{8,}$/iu', $compact) === 1) {
            return null;
        }

        if (preg_match('/^(\d{6,})-\d{1,2}$/', $compact, $matches) === 1) {
            return (string) ($matches[1] ?? $compact);
        }

        return preg_match('/^[A-ZА-Я0-9\-\/]{5,}$/iu', $compact) === 1
            ? $compact
            : null;
    }

    private function extractContractNumberFromText(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $contractFacts = $this->contractFactsExtractor->extract($text);
        $extracted = $this->sanitizeContractNumber($this->stringOrNull($contractFacts['contract_number'] ?? null));
        if ($extracted !== null && $this->isLikelyContractNumber($extracted, $text)) {
            return $extracted;
        }

        $patterns = [
            '/(?:договор(?:а)?|контракт|индивидуальные\s+условия)[^.\n]{0,120}?(?:№|#|N)\s*([A-ZА-Я0-9\-\/\s]{5,})/iu',
            '/(?:договор(?:а)?|контракт)[^.\n]{0,100}?номер\s*([A-ZА-Я0-9\-\/]{5,})/iu',
            '/(?:№|#)\s*([A-ZА-Я0-9\-\/]{6,})/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) !== 1) {
                continue;
            }

            $candidate = $this->sanitizeContractNumber(is_string($matches[1] ?? null) ? $matches[1] : null);
            if ($candidate !== null && $this->isLikelyContractNumber($candidate, $text)) {
                return $candidate;
            }
        }

        return null;
    }

    private function isLikelyContractNumber(string $candidate, ?string $rawText): bool
    {
        if ($rawText === null || trim($rawText) === '') {
            return true;
        }

        $position = mb_stripos($rawText, $candidate);
        if (! is_int($position)) {
            return true;
        }

        $contextStart = max(0, $position - 100);
        $context = mb_substr($rawText, $contextStart, 220);
        $context = mb_strtolower($context, 'UTF-8');
        $score = 0;

        if (preg_match('/договор|контракт|индивидуальн|займа|кредита|заявлен/u', $context) === 1) {
            $score += 4;
        }

        if (preg_match('/№|номер/u', $context) === 1) {
            $score += 2;
        }

        if (preg_match('/свидетельств|реестров(?:ая|ой)\s+запис|государственн(?:ый|ого)\s+реестр|федеральной\s+службой\s+по\s+интеллектуальной\s+собственности|лицензионн(?:ого|ый)\s+ключ|сертификат|дата\s+оплаты/u', $context) === 1) {
            $score -= 8;
        }

        return $score > 0;
    }

    private function normalizeContractDate(?string $value, ?string $rawText): ?string
    {
        $candidate = $this->normalizeDate($value);
        if ($candidate !== null && $this->isLikelyContractDate($candidate, $rawText)) {
            return $candidate;
        }

        return $this->extractContractDateFromText($rawText);
    }

    private function extractContractDateFromText(?string $text): ?string
    {
        if ($text === null || trim($text) === '') {
            return null;
        }

        $contractFacts = $this->contractFactsExtractor->extract($text);
        $extracted = $this->normalizeDate($this->stringOrNull($contractFacts['contract_date'] ?? null));
        if ($extracted !== null) {
            return $extracted;
        }

        preg_match_all('/\b(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})\b/u', $text, $matches);
        foreach (($matches[1] ?? []) as $rawDate) {
            if (! is_string($rawDate)) {
                continue;
            }

            $normalized = $this->normalizeDate($rawDate);
            if ($normalized !== null && $this->isLikelyContractDate($normalized, $text)) {
                return $normalized;
            }
        }

        return null;
    }

    private function isLikelyContractDate(string $normalizedDate, ?string $rawText): bool
    {
        $timestamp = strtotime($normalizedDate);
        if ($timestamp === false) {
            return false;
        }

        $year = (int) date('Y', $timestamp);
        $currentYear = (int) date('Y');

        $yearLooksReasonable = $year >= 2010 && $year <= ($currentYear + 1);
        if ($rawText === null || trim($rawText) === '') {
            return $yearLooksReasonable && $score > 0;
        }

        $displayDate = date('d.m.Y', $timestamp);
        $position = mb_stripos($rawText, $displayDate);
        if (! is_int($position)) {
            return $yearLooksReasonable;
        }

        $contextStart = max(0, $position - 80);
        $context = mb_substr($rawText, $contextStart, 180);
        $context = mb_strtolower($context, 'UTF-8');
        $score = 0;

        if (preg_match('/договор|кредит|займ|заем|индивидуальн|заключен/u', $context) === 1) {
            $score += 4;
        }

        if (preg_match('/от\s+\d{2}[.\-\/]\d{2}[.\-\/]\d{4}/u', $context) === 1) {
            $score += 2;
        }

        $hasNegativeContext = preg_match('/рожд|дата\s+рождения|паспорт|дата\s+выдачи|выдан|адрес|федеральн|закон|стать|редакц|реестров(?:ая|ой)\s+запис|свидетельств|интеллектуальной\s+собственности|дата\s+оплаты/u', $context) === 1;
        if ($hasNegativeContext) {
            $score -= 5;
        }

        if ($score >= 3) {
            return true;
        }

        if ($hasNegativeContext || $score <= -3) {
            return false;
        }

        return $yearLooksReasonable && $score > 0;
    }

    /**
     * @param  list<array<string, mixed>>  $knownServices
     * @param  list<array<string, mixed>>  $services
     * @return array{0:list<array<string, mixed>>,1:list<array<string, mixed>>}
     */
    private function applyConsentAwareServiceFiltering(?string $rawText, ?string $companyDomain, array $knownServices, array $services): array
    {
        $domain = $this->normalizeDomain($companyDomain);
        if ($rawText === null || $rawText === '' || $domain !== 'web-zaim.ru') {
            return [$knownServices, $services];
        }

        $selection = $this->detectWebZaimAdditionalServiceSelection($rawText);
        if ($selection === []) {
            return [$knownServices, $services];
        }

        $filteredKnownServices = array_values(array_filter(
            $knownServices,
            function (array $service) use ($selection): bool {
                $key = $this->resolveWebZaimServiceKey(
                    trim((string) ($service['label'] ?? '')).' '.trim((string) ($service['excerpt'] ?? ''))
                );

                return $key === null || ! array_key_exists($key, $selection) || $selection[$key] !== false;
            }
        ));

        $filteredServices = array_values(array_filter(
            $services,
            function (array $service) use ($selection): bool {
                $key = $this->resolveWebZaimServiceKey(
                    trim((string) ($service['label'] ?? '')).' '.trim((string) ($service['excerpt'] ?? ''))
                );

                return $key === null || ! array_key_exists($key, $selection) || $selection[$key] !== false;
            }
        ));

        return [$filteredKnownServices, $filteredServices];
    }

    /**
     * @return array<string, bool>
     */
    private function detectWebZaimAdditionalServiceSelection(string $rawText): array
    {
        [$sectionText, $postSectionText] = $this->extractWebZaimAdditionalServicesContext($rawText);
        if ($sectionText === null || $sectionText === '') {
            return [];
        }

        preg_match_all(
            '/(?:^|\R)\s*(\d+)\.\s*Я,.*?(?=(?:\R\s*\d+\.\s*Я,)|\R\s*Подписано\s+с\s+использованием\s+электронной\s+подписи|\z)/uis',
            $sectionText,
            $matches,
            PREG_SET_ORDER
        );

        if ($matches === []) {
            return [];
        }

        $selection = [];
        foreach ($matches as $match) {
            $itemText = trim((string) ($match[0] ?? ''));
            if ($itemText === '') {
                continue;
            }

            $key = $this->resolveWebZaimServiceKey($itemText);
            if ($key === null) {
                continue;
            }

            $explicit = $this->detectConsentStatusFromMarkers($itemText);
            if ($explicit !== null) {
                $selection[$key] = $explicit;
                continue;
            }

            $fallback = $this->inferWebZaimConsentFromFollowupDocuments($key, $postSectionText);
            if ($fallback !== null) {
                $selection[$key] = $fallback;
            }
        }

        return $selection;
    }

    /**
     * @return array{0:?string,1:string}
     */
    private function extractWebZaimAdditionalServicesContext(string $rawText): array
    {
        if (preg_match_all(
            '/Заявление\s+о\s+предоставлении\s+дополнительных\s+услуг(?P<section>.+?)(?=(?:Согласие\s+на\s+обработку\s+персональных\s+данных|Заявление\s+о\s+включении\s+в\s+Договор\s+коллективного\s+страхования))/uis',
            $rawText,
            $matches,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE
        ) >= 1) {
            $match = end($matches);
            if (is_array($match)) {
                $fullMatch = $match[0][0] ?? null;
                $fullOffset = $match[0][1] ?? null;
                $sectionText = trim((string) ($match['section'][0] ?? ''));

                if (is_string($fullMatch) && is_int($fullOffset) && $sectionText !== '') {
                    $postSectionText = trim((string) substr($rawText, $fullOffset + strlen($fullMatch)));

                    return [$sectionText, $postSectionText];
                }
            }
        }

        if (preg_match('/Заявление\s+о\s+предоставлении\s+дополнительных\s+услуг/iu', $rawText, $match, PREG_OFFSET_CAPTURE) !== 1) {
            return [null, ''];
        }

        $startByte = (int) ($match[0][1] ?? 0);
        $tail = substr($rawText, $startByte);
        if (! is_string($tail) || $tail === '') {
            return [null, ''];
        }

        return [trim($tail) !== '' ? trim($tail) : null, ''];
    }

    private function resolveWebZaimServiceKey(string $text): ?string
    {
        $needle = $this->normalizeNeedle($text);

        return match (true) {
            str_contains($needle, 'рекуррент') => 'recurring_payments',
            str_contains($needle, 'к-1.3'), str_contains($needle, 'к 1 3'), str_contains($needle, 'д2 страхован') => 'insurance_d2',
            str_contains($needle, '260h3nzi3200000000'), str_contains($needle, 'сао вск') => 'insurance_vsk',
            str_contains($needle, 'цифромарс'), str_contains($needle, 'телемеди'), str_contains($needle, 'медицинск') => 'medical_cifromars',
            str_contains($needle, 'еюс'), str_contains($needle, 'юрист лайт') => 'legal_eus',
            str_contains($needle, 'страхован') => 'insurance_vsk',
            default => null,
        };
    }

    private function detectConsentStatusFromMarkers(string $text): ?bool
    {
        $flattened = preg_replace('/\s+/u', ' ', $text) ?? $text;
        $agreePosition = mb_stripos($flattened, 'согласен');
        $disagreePosition = mb_stripos($flattened, 'не согласен');

        if (! is_int($agreePosition) || ! is_int($disagreePosition)) {
            return null;
        }

        $agreeSelected = $this->hasSelectedMarkerNear($flattened, $agreePosition, mb_strlen('согласен'));
        $disagreeSelected = $this->hasSelectedMarkerNear($flattened, $disagreePosition, mb_strlen('не согласен'));

        if ($agreeSelected === $disagreeSelected) {
            return null;
        }

        return $agreeSelected;
    }

    private function hasSelectedMarkerNear(string $text, int $position, int $keywordLength): bool
    {
        $start = max(0, $position - 4);
        $window = mb_substr($text, $start, $keywordLength + 10);

        return preg_match('/[●◉⬤☑✓✔✖✗✕×╳■◆]/u', $window) === 1;
    }

    private function inferWebZaimConsentFromFollowupDocuments(string $serviceKey, string $postSectionText): ?bool
    {
        $tail = $this->normalizeNeedle($postSectionText);
        if ($tail === '') {
            return null;
        }

        return match ($serviceKey) {
            'insurance_d2' => preg_match(
                '/заявление\s+о\s+включении.+д2\s+страхован|договор\s+добровольного\s+коллективного\s+страхования\s+№\s*01-ап/u',
                $tail
            ) === 1,
            'insurance_vsk' => preg_match(
                '/заявление\s+о\s+включении\s+в\s+договор\s+коллективного\s+страхования|260h3nzi3200000000|сао\s+вск/u',
                $tail
            ) === 1,
            'medical_cifromars' => preg_match(
                '/заявление\s+на\s+оказание\s+дистанционных\s+информационных\s+услуг\s+медицинского\s+характера|теледоктор\s+24|цифромарс/u',
                $tail
            ) === 1,
            'legal_eus' => preg_match(
                '/заявление\s+на\s+получение\s+консультационно-юридических\s+услуг|правилам\s+предоставления\s+продуктов.+еюс|ооо\s+еюс/u',
                $tail
            ) === 1,
            'recurring_payments' => false,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $javaPayload
     * @return array<string, mixed>
     */
    private function prepareJavaPayloadForAdaptation(array $javaPayload, ?string $rawText): array
    {
        $refundAnalysis = $this->buildTrustedRefundAnalysis($javaPayload, $rawText);
        if ($refundAnalysis === null) {
            unset(
                $javaPayload['refund_analysis'],
                $javaPayload['services_found'],
                $javaPayload['servicesFound'],
                $javaPayload['totals'],
                $javaPayload['detectedServices'],
                $javaPayload['detected_services'],
                $javaPayload['refundAmount'],
                $javaPayload['refund_amount'],
                $javaPayload['detectedServicesTotalAmount'],
                $javaPayload['detected_services_total_amount']
            );

            return $javaPayload;
        }

        $javaPayload['refund_analysis'] = $refundAnalysis;
        $javaPayload['services_found'] = $refundAnalysis['services_found'];
        $javaPayload['detectedServices'] = array_map(
            static fn (array $service): array => [
                'type' => (string) ($service['type'] ?? 'service'),
                'name' => (string) ($service['name'] ?? 'Дополнительная услуга'),
                'context' => (string) (($service['evidence_text'] ?? null) ?: ($service['name'] ?? '')),
                'amount' => (int) ($service['amount'] ?? 0),
            ],
            $refundAnalysis['services_found']
        );
        $javaPayload['totals'] = $refundAnalysis['totals'];
        $javaPayload['refundAmount'] = $refundAnalysis['totals']['strict_refund_amount'];
        $javaPayload['detectedServicesTotalAmount'] = $refundAnalysis['totals']['strict_refund_amount'];
        $javaPayload['loan_contract_found'] = $refundAnalysis['loan_contract_found'];
        $javaPayload['loanContractFound'] = $refundAnalysis['loan_contract_found'];
        $javaPayload['loan_contract_number'] = $refundAnalysis['loan_contract_number'];
        $javaPayload['loanContractNumber'] = $refundAnalysis['loan_contract_number'];
        $javaPayload['confidence_level'] = $refundAnalysis['confidence_level'];
        $javaPayload['confidenceLevel'] = $refundAnalysis['confidence_level'];
        $javaPayload['manual_review_required'] = $refundAnalysis['manual_review_required'] ?? false;
        $javaPayload['manualReviewRequired'] = $refundAnalysis['manual_review_required'] ?? false;

        return $javaPayload;
    }

    /**
     * @param  array<string, mixed>  $javaPayload
     * @return array{
     *     document_type:string,
     *     loan_contract_found:bool,
     *     loan_contract_number:?string,
     *     documents:list<array<string, mixed>>,
     *     services_found:list<array<string, mixed>>,
     *     totals:array{strict_refund_amount:int,max_possible_refund_amount:int},
     *     explanation:list<string>,
     *     warnings:list<string>,
     *     confidence_level:'high'|'medium'|'low',
     *     manual_review_required:bool
     * }|null
     */
    private function buildTrustedRefundAnalysis(array $javaPayload, ?string $rawText): ?array
    {
        $candidates = $this->collectJavaRefundServiceCandidates($javaPayload);
        if ($candidates === []) {
            return null;
        }

        $services = [];
        $filteredCandidates = 0;

        foreach ($candidates as $candidate) {
            $service = $this->sanitizeJavaRefundServiceCandidate($candidate, $rawText);
            if ($service === null) {
                $filteredCandidates++;
                continue;
            }

            $services = $this->mergeTrustedRefundServices($services, $service);
        }

        $services = $this->filterTrustedRefundServicesByConsent(
            $services,
            $rawText,
            $this->normalizeDomain($javaPayload['company']['domain'] ?? $javaPayload['companyDomain'] ?? $javaPayload['company_domain'] ?? null)
        );
        $services = $this->refineTrustedServicesFromRawText($services, $rawText);
        $services = $this->dropGenericTrustedRefundDuplicates($services);
        $services = $this->deduplicateTrustedRefundServicesAfterRefinement($services);

        if ($services === []) {
            return null;
        }

        $strict = array_sum(array_map(
            static fn (array $service): int => (int) ($service['amount'] ?? 0),
            $services
        ));

        if ($strict <= 0) {
            return null;
        }

        $warnings = $this->normalizeRefundAnalysisStrings(
            $javaPayload['refund_analysis']['warnings']
                ?? $javaPayload['warnings']
                ?? []
        );
        if ($filteredCandidates > 0) {
            $warnings[] = 'Подозрительные OCR-значения и служебные числа исключены из расчёта.';
        }

        $explanation = $this->normalizeRefundAnalysisStrings(
            $javaPayload['refund_analysis']['explanation']
                ?? $javaPayload['explanation']
                ?? []
        );
        if ($explanation === []) {
            $explanation[] = 'Собрана предварительная сумма только по найденным дополнительным услугам.';
        }

        $confidenceLevel = $this->normalizeConfidenceLevel(
            $javaPayload['refund_analysis']['confidence_level']
                ?? $javaPayload['confidenceLevel']
                ?? $javaPayload['confidence_level']
                ?? null
        );
        if ($filteredCandidates > 0 && $confidenceLevel === 'high') {
            $confidenceLevel = 'medium';
        }

        $manualReviewRequired = (bool) (
            $javaPayload['refund_analysis']['manual_review_required']
                ?? $javaPayload['refund_analysis']['manualReviewRequired']
                ?? $javaPayload['manualReviewRequired']
                ?? $javaPayload['manual_review_required']
                ?? false
        );
        if ($filteredCandidates > 0) {
            $manualReviewRequired = true;
        }

        $documents = is_array($javaPayload['refund_analysis']['documents'] ?? null)
            ? array_values(array_filter($javaPayload['refund_analysis']['documents'], static fn (mixed $document): bool => is_array($document)))
            : [];

        return [
            'document_type' => $this->stringOrNull($javaPayload['refund_analysis']['document_type'] ?? null)
                ?? $this->stringOrNull($javaPayload['document_type'] ?? null)
                ?? 'loan_bundle_analysis',
            'loan_contract_found' => (bool) (
                $javaPayload['refund_analysis']['loan_contract_found']
                    ?? $javaPayload['loan_contract_found']
                    ?? $javaPayload['loanContractFound']
                    ?? false
            ),
            'loan_contract_number' => $this->stringOrNull(
                $javaPayload['refund_analysis']['loan_contract_number']
                    ?? $javaPayload['loan_contract_number']
                    ?? $javaPayload['loanContractNumber']
                    ?? null
            ),
            'documents' => $documents,
            'services_found' => $services,
            'totals' => [
                'strict_refund_amount' => $strict,
                'max_possible_refund_amount' => $strict,
            ],
            'explanation' => array_values(array_unique($explanation)),
            'warnings' => array_values(array_unique($warnings)),
            'confidence_level' => $confidenceLevel,
            'manual_review_required' => $manualReviewRequired,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    private function refineTrustedServicesFromRawText(array $services, ?string $rawText): array
    {
        if ($rawText === null || trim($rawText) === '') {
            return $services;
        }

        foreach ($services as $index => $service) {
            $name = (string) ($service['name'] ?? '');
            $type = (string) ($service['type'] ?? 'service');
            $amount = (int) ($service['amount'] ?? 0);

            if ($amount <= 0 || (! $this->isGenericRefundServiceName($name) && ! $this->isTrustedRefundGenericType($type))) {
                continue;
            }

            $bestRefinement = $this->resolveRefundServiceFromRawTextAmount($amount, $rawText, $name, $type);
            if ($bestRefinement === null) {
                continue;
            }

            $services[$index]['name'] = $bestRefinement['name'];
            $services[$index]['type'] = $bestRefinement['type'];
        }

        return $services;
    }

    /**
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    private function dropGenericTrustedRefundDuplicates(array $services): array
    {
        $grouped = [];
        foreach ($services as $index => $service) {
            $groupKey = mb_strtolower(
                (string) ($service['source_file_name'] ?? '').'|'.(int) ($service['amount'] ?? 0)
            );
            $grouped[$groupKey][] = $index;
        }

        $keep = array_fill(0, count($services), true);
        foreach ($grouped as $indexes) {
            $hasSpecific = false;
            foreach ($indexes as $index) {
                if (! $this->isGenericRefundServiceName((string) ($services[$index]['name'] ?? ''))) {
                    $hasSpecific = true;
                    break;
                }
            }

            if (! $hasSpecific) {
                continue;
            }

            foreach ($indexes as $index) {
                if ($this->isGenericRefundServiceName((string) ($services[$index]['name'] ?? ''))) {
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

        usort($filtered, static function (array $left, array $right): int {
            return [$right['amount'] ?? 0, mb_strtolower((string) ($left['name'] ?? ''))]
                <=> [$left['amount'] ?? 0, mb_strtolower((string) ($right['name'] ?? ''))];
        });

        return array_values($filtered);
    }

    /**
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    private function deduplicateTrustedRefundServicesAfterRefinement(array $services): array
    {
        $deduplicated = [];

        foreach ($services as $service) {
            $canonicalName = $this->canonicalRefundServiceName((string) ($service['name'] ?? ''));
            $key = mb_strtolower(
                (string) ($service['source_file_name'] ?? '').'|'
                .(string) ($service['type'] ?? 'service').'|'
                .$canonicalName.'|'
                .(int) ($service['amount'] ?? 0).'|'
            );

            if (! isset($deduplicated[$key])) {
                $service['name'] = $canonicalName !== '' ? $canonicalName : (string) ($service['name'] ?? '');
                $deduplicated[$key] = $service;
                continue;
            }

            $existing = $deduplicated[$key];
            $existingConfidence = (float) ($existing['confidence'] ?? 0.0);
            $candidateConfidence = (float) ($service['confidence'] ?? 0.0);
            $existingPage = $this->nullableInt($existing['source_page'] ?? null) ?? PHP_INT_MAX;
            $candidatePage = $this->nullableInt($service['source_page'] ?? null) ?? PHP_INT_MAX;

            if ($candidateConfidence > $existingConfidence || ($candidateConfidence === $existingConfidence && $candidatePage < $existingPage)) {
                $deduplicated[$key] = $service;
            }
        }

        $result = array_values($deduplicated);
        usort($result, static function (array $left, array $right): int {
            return [$right['amount'] ?? 0, mb_strtolower((string) ($left['name'] ?? ''))]
                <=> [$left['amount'] ?? 0, mb_strtolower((string) ($right['name'] ?? ''))];
        });

        return $result;
    }

    private function trustedRefundEvidenceSignature(string $evidenceText): string
    {
        $normalized = $this->normalizeNeedle($evidenceText);
        $normalized = preg_replace('/\d+/u', '#', $normalized) ?? $normalized;
        $normalized = preg_replace('/https?:\/\/\S+/u', '', $normalized) ?? $normalized;

        return $normalized;
    }

    /**
     * @param  array<string, mixed>  $javaPayload
     * @return list<array<string, mixed>>
     */
    private function collectJavaRefundServiceCandidates(array $javaPayload): array
    {
        foreach ([
            $javaPayload['refund_analysis']['services_found'] ?? null,
            $javaPayload['services_found'] ?? null,
            $javaPayload['servicesFound'] ?? null,
            $javaPayload['detectedServices'] ?? null,
        ] as $candidateList) {
            if (! is_array($candidateList)) {
                continue;
            }

            $services = array_values(array_filter($candidateList, static fn (mixed $service): bool => is_array($service)));
            if ($services !== []) {
                return $services;
            }
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @return array<string, mixed>|null
     */
    private function sanitizeJavaRefundServiceCandidate(array $candidate, ?string $rawText): ?array
    {
        $amount = $this->nullableInt($candidate['amount'] ?? null);
        if (! is_int($amount) || $amount <= 0) {
            return null;
        }

        $evidenceText = $this->stringOrNull(
            $candidate['evidence_text']
                ?? $candidate['evidenceText']
                ?? $candidate['context']
                ?? null
        ) ?? '';
        $amountContext = $this->findRawTextFragmentNearAmount($amount, $rawText);
        $tightAmountContext = $this->findTightRawAmountContext($amount, $rawText);
        $namingEvidence = $evidenceText;
        if ($amountContext !== null && $amountContext !== '') {
            $namingEvidence = trim($evidenceText.' '.$amountContext);
        }
        $name = $this->resolveRefundServiceName(
            $this->stringOrNull($candidate['name'] ?? null),
            $namingEvidence
        );
        $type = $this->normalizeRefundServiceType(
            $this->stringOrNull($candidate['type'] ?? null),
            $name,
            $namingEvidence
        );

        if ($this->isInsuranceBreakdownSubamount($amount, $evidenceText, $rawText)) {
            return null;
        }

        $noiseEvidence = trim($evidenceText !== '' ? $evidenceText : ($tightAmountContext ?? ''));

        if ($this->isLikelyServiceMetadataNoise($amount, $name, $noiseEvidence)) {
            return null;
        }

        $consentContext = trim($evidenceText.' '.($tightAmountContext ?? ''));
        $consentChoice = $this->resolveConsentChoiceFromText($consentContext);

        if ($consentChoice === 'declined') {
            return null;
        }

        if (preg_match('/не\s+согласен(?:а)?\s+получить\s+услуг/iu', $consentContext) === 1) {
            return null;
        }

        if ($this->isExplicitlyDeclinedService($name, $rawText)) {
            return null;
        }

        return [
            'type' => $type,
            'name' => $name,
            'amount' => $amount,
            'amount_type' => $this->stringOrNull($candidate['amount_type'] ?? $candidate['amountType'] ?? null),
            'source_document_type' => $this->stringOrNull($candidate['source_document_type'] ?? $candidate['sourceDocumentType'] ?? null) ?? 'unknown',
            'source_file_name' => $this->stringOrNull($candidate['source_file_name'] ?? $candidate['sourceFileName'] ?? null),
            'source_page' => $this->nullableInt($candidate['source_page'] ?? $candidate['sourcePage'] ?? null),
            'evidence_text' => $evidenceText !== '' ? $evidenceText : $name,
            'include_reason' => $this->stringOrNull($candidate['include_reason'] ?? $candidate['includeReason'] ?? null),
            'matched_markers' => array_values(array_filter(
                is_array($candidate['matched_markers'] ?? $candidate['matchedMarkers'] ?? null)
                    ? ($candidate['matched_markers'] ?? $candidate['matchedMarkers'])
                    : [],
                static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
            )),
            'document_stop_reason' => $this->stringOrNull($candidate['document_stop_reason'] ?? $candidate['documentStopReason'] ?? null),
            'confidence' => $this->normalizeRefundServiceConfidence($candidate['confidence'] ?? null),
        ];
    }

    private function resolveRefundServiceName(?string $name, string $evidenceText): string
    {
        $normalizedName = trim((string) $name);
        $haystack = $this->normalizeNeedle($normalizedName.' '.$evidenceText);

        return $this->canonicalRefundServiceName(match (true) {
            str_contains($haystack, 'витамед') => 'ВитаМед',
            str_contains($haystack, 'velstar vip') => 'Velstar VIP',
            str_contains($haystack, 'velstar') => 'Velstar',
            str_contains($haystack, 'клик it'),
            str_contains($haystack, 'clickservice') => 'КЛИК IT',
            str_contains($haystack, 'мой доктор') => 'Мой доктор',
            str_contains($haystack, 'мой психолог') => 'Мой психолог',
            str_contains($haystack, 'онлайн доктор') => 'Онлайн доктор',
            str_contains($haystack, 'юридическ'),
            str_contains($haystack, 'правов'),
            str_contains($haystack, 'юрист'),
            str_contains($haystack, 'юнитим') => 'Юридическая услуга',
            str_contains($haystack, 'защита платеж') => 'Защита платежей',
            str_contains($haystack, 'забота о здоров') => 'Забота о здоровье',
            str_contains($haystack, 'электронный доктор') => 'Электронный доктор',
            $normalizedName !== '' && $normalizedName !== 'Дополнительная услуга' => $normalizedName,
            default => 'Дополнительная услуга',
        });
    }

    private function canonicalRefundServiceName(string $name): string
    {
        $normalized = $this->normalizeNeedle($name);

        if (
            str_contains($normalized, 'электронный доктор')
            || str_contains($normalized, 'онлайн доктор')
            || str_contains($normalized, 'онлайн-доктор')
        ) {
            return 'Онлайн доктор';
        }

        return trim($name);
    }

    private function normalizeRefundServiceType(?string $type, string $name, string $evidenceText): string
    {
        $haystack = $this->normalizeNeedle($name.' '.$evidenceText);

        $resolvedType = match (true) {
            str_contains($haystack, 'юридическ'),
            str_contains($haystack, 'правов'),
            str_contains($haystack, 'юрист'),
            str_contains($haystack, 'юнитим') => 'legal',
            str_contains($haystack, 'доктор'),
            str_contains($haystack, 'психолог'),
            str_contains($haystack, 'здоров'),
            str_contains($haystack, 'телемед') => 'medical',
            str_contains($haystack, 'страх'), str_contains($haystack, 'полис') => 'insurance',
            default => '',
        };

        if ($resolvedType !== '') {
            return $resolvedType;
        }

        $normalizedType = trim((string) $type);
        if ($normalizedType !== '' && $normalizedType !== 'service') {
            return $normalizedType;
        }

        return 'service';
    }

    private function isLikelyServiceMetadataNoise(int $amount, string $name, string $evidenceText): bool
    {
        $normalized = $this->normalizeNeedle($name.' '.$evidenceText);
        $normalizedContext = $this->normalizeNeedle($evidenceText);
        $specificName = $name !== 'Дополнительная услуга' ? $this->normalizeNeedle($name) : '';
        $hasStrongPriceEvidence = preg_match(
            '/стоим(?:ость)?|цена|плата|оплат|удерж|вознагражден|в\s+размере|тарифн(?:ый|ого)\s+план|стоимость\s+лицензионного\s+ключа|стоимость\s+страхования|стоимость\s+услуги|сумма\s+платы|руб(?:\.|лей|ля)?|₽|\bр\./u',
            $normalizedContext
        ) === 1
            || ($specificName !== '' && preg_match('/витамед|velstar|страх|полис|доктор|психолог|здоров|юридическ|правов|клик it/u', $specificName) === 1
                && preg_match('/стоим(?:ость)?|цена|плата|оплат|удерж|вознагражден|в\s+размере|руб(?:\.|лей|ля)?|₽|\bр\./u', $normalizedContext) === 1);

        if (
            preg_match(
                '/реестров(?:ая|ой)\s+запис|свидетельств|федеральной\s+службой\s+по\s+интеллектуальной\s+собственности|количеств(?:о|а)\s+(?:токенов|единиц|штук)|токен(?:ы|ов)|(?:^|\s)шт\.?(?:\s|$)|\bштук\b|\bединиц(?:а|ы)?\b|стоимость\s+одной\s+единицы\s+лекарства|не\s+подлежит\s+возмещению|компенсац(?:ии|ия)\s+стоимости|не\s+выплачивается|лекарства\s+не\s+подтверждены\s+чеком|подлежат\s+препараты|ред\.\s*\d+|powered\s+by\s+tcpdf|срок\s+страхования|срок\s+оказания\s+услуги|крайн(?:яя|ий)\s+дата\s+для\s+отказа|календарн(?:ых|ые|ый)\s+дн|(?:^|\s)\d{1,3}\s+дн(?:ей|я|ь)(?:\s|$)|(?:п\.\s*\d+\s*)?ст\.\s*\d+\s*гк\s*рф|\b\d+\s*-\s*фз\b|\bфз\b|федеральн(?:ый|ого)\s+закон|\d+\s*%\s*стоимости\s+страхования|\d+\s*%\s*страховой\s+премии/u',
                $normalized
            ) === 1
        ) {
            return true;
        }

        if (
            preg_match(
                '/подписано\s+электрон|код[ау]?\s*:|дата\s+подписан|адрес\s+регистрац|почтовый\s+адрес|адрес\s+местонахожд|по\s+адресу|г\.\s*москва|проезд|строени|пом\.?\s*\d+|нащокинск|переулок|улиц|кв\.?\s*\d+|support@|moneyman\.ru|https?:|8-800|\d{4}-\d{2}-\d{2}t\d{2}:\d{2}|сертификат.*[a-z0-9]{6,}|огрн|инн|регистрационн/u',
                $normalized
            ) === 1
        ) {
            return true;
        }

        if ($amount >= 100000 && ! $hasStrongPriceEvidence) {
            return true;
        }

        if ($amount >= 100000 && $name === 'Дополнительная услуга') {
            return true;
        }

        if ($amount >= 2000 && $amount <= 2035 && ! $hasStrongPriceEvidence) {
            return true;
        }

        if ($name === 'Дополнительная услуга' && ! $hasStrongPriceEvidence) {
            return true;
        }

        return false;
    }

    private function isInsuranceBreakdownSubamount(int $amount, string $evidenceText, ?string $rawText): bool
    {
        $normalizedEvidence = $this->normalizeNeedle($evidenceText);
        if (
            preg_match(
                '/страхов(?:ая|ые)\s+преми(?:я|и)|основн(?:ые|ая)\s+страхов(?:ые|ая)\s+риск|дополнительн(?:ые|ая)\s+страхов(?:ые|ая)\s+риск/u',
                $normalizedEvidence
            ) === 1
        ) {
            return true;
        }

        foreach ($this->findRawAmountContextWindows($amount, $rawText) as $window) {
            $before = $this->normalizeNeedle((string) ($window['before'] ?? ''));
            if ($before === '') {
                continue;
            }

            $lastCostMarker = $this->lastNeedlePosition($before, [
                'стоимость страхования',
                'стоимость страховой услуги',
            ]);
            $lastBreakdownMarker = $this->lastNeedlePosition($before, [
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

    private function isExplicitlyDeclinedService(string $serviceName, ?string $rawText): bool
    {
        if ($rawText === null || $rawText === '' || $serviceName === 'Дополнительная услуга') {
            return false;
        }

        $quotedName = preg_quote($serviceName, '/');

        return preg_match(
            '/не\s+согласен(?:а)?\s+получить\s+услуг[ауи]?\s+[«"]?'.$quotedName.'[»"]?/iu',
            $rawText
        ) === 1;
    }

    private function resolveConsentChoiceFromText(string $text): string
    {
        $flattened = preg_replace('/\s+/u', ' ', $text) ?? $text;

        $agreePosition = $this->selectedMarkerPosition($flattened, [
            'я соглашаюсь',
            'я согласен получить',
            'я согласна получить',
            'согласен с получением',
            'согласна с получением',
        ]);
        $declinePosition = $this->selectedMarkerPosition($flattened, [
            'я отказываюсь',
            'не согласен',
            'не согласна',
        ]);

        if ($agreePosition === false && $declinePosition === false) {
            if (preg_match('/\bя\s+не\s+соглас(?:ен|на)\s+получить\s+услуг/iu', $flattened) === 1) {
                return 'declined';
            }

            if (preg_match('/\bя\s+соглас(?:ен|на)\s+получить\s+услуг/iu', $flattened) === 1) {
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

                if ($this->hasSelectedMarkerNear($text, $position, mb_strlen($phrase))) {
                    $selectedPosition = $position;
                }

                $searchOffset = $position + max(1, mb_strlen($phrase));
            }
        }

        return $selectedPosition;
    }

    private function findRawTextFragmentNearAmount(int $amount, ?string $rawText): ?string
    {
        $fragments = $this->findRawTextFragmentsByAmount($amount, $rawText);

        return count($fragments) === 1 ? $fragments[0] : null;
    }

    /**
     * @return list<string>
     */
    private function findRawTextFragmentsByAmount(int $amount, ?string $rawText): array
    {
        if ($rawText === null || trim($rawText) === '' || $amount <= 0) {
            return [];
        }

        $digits = str_split((string) $amount);
        $pattern = '(?<!\d)'.implode('\s*', array_map(static fn (string $digit): string => preg_quote($digit, '/'), $digits)).'(?:[.,]\d{1,2})?(?!\d)';
        $wrappedPattern = '/'.$pattern.'/u';

        if (preg_match_all($wrappedPattern, $rawText, $matches, PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $fragments = [];
        foreach ($matches[0] as $match) {
            $amountMatch = (string) (($match[0] ?? '') ?: '');
            $amountOffset = (int) (($match[1] ?? 0));
            $amountEnd = $amountOffset + strlen($amountMatch);

            $scanStart = max(0, $amountOffset - 320);
            $beforeChunk = substr($rawText, $scanStart, $amountOffset - $scanStart);
            $beforeBoundaryPos = max(
                (int) strrpos($beforeChunk, "\n\n"),
                (int) strrpos($beforeChunk, "\r\n\r\n")
            );
            $fragmentStart = $beforeBoundaryPos > 0 ? $scanStart + $beforeBoundaryPos + 2 : max(0, $amountOffset - 260);

            $afterChunk = substr($rawText, $amountEnd, 320);
            $doubleNlPos = strpos($afterChunk, "\n\n");
            $doubleCrLfPos = strpos($afterChunk, "\r\n\r\n");
            $boundaryCandidates = array_filter([$doubleNlPos, $doubleCrLfPos], static fn ($value): bool => $value !== false);
            $fragmentEnd = $boundaryCandidates !== []
                ? $amountEnd + min($boundaryCandidates)
                : min(strlen($rawText), $amountEnd + 220);

            $fragment = mb_strcut($rawText, $fragmentStart, max(0, $fragmentEnd - $fragmentStart), 'UTF-8');
            $fragment = trim(preg_replace('/\s+/u', ' ', (string) $fragment) ?? (string) $fragment);
            if ($fragment !== '') {
                $fragments[] = $fragment;
            }
        }

        return array_values(array_unique($fragments));
    }

    /**
     * @return list<array{before:string,after:string}>
     */
    private function findRawAmountContextWindows(int $amount, ?string $rawText): array
    {
        if ($rawText === null || trim($rawText) === '' || $amount <= 0) {
            return [];
        }

        $digits = str_split((string) $amount);
        $pattern = '/(?<!\d)'.implode('\s*', array_map(
            static fn (string $digit): string => preg_quote($digit, '/'),
            $digits
        )).'(?:[.,]\d{1,2})?(?!\d)/u';

        if (preg_match_all($pattern, $rawText, $matches, PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        $windows = [];
        foreach ($matches[0] as $match) {
            $matchedAmount = (string) (($match[0] ?? '') ?: '');
            $offset = (int) (($match[1] ?? 0));
            $before = mb_strcut($rawText, max(0, $offset - 180), min(180, $offset), 'UTF-8') ?: '';
            $after = mb_strcut($rawText, $offset + strlen($matchedAmount), 180, 'UTF-8') ?: '';
            $windows[] = [
                'before' => $before,
                'after' => $after,
            ];
        }

        return $windows;
    }

    private function findTightRawAmountContext(int $amount, ?string $rawText): ?string
    {
        $windows = $this->findRawAmountContextWindows($amount, $rawText);
        if ($windows === []) {
            return null;
        }

        $window = $windows[0];
        $before = is_string($window['before'] ?? null) ? (string) $window['before'] : '';
        $after = is_string($window['after'] ?? null) ? (string) $window['after'] : '';
        $before = mb_substr($before, max(0, mb_strlen($before, 'UTF-8') - 24), null, 'UTF-8');
        $after = mb_substr($after, 0, 32, 'UTF-8');

        return trim($before.' '.$amount.' '.$after);
    }

    /**
     * @param  list<string>  $needles
     */
    private function lastNeedlePosition(string $haystack, array $needles): ?int
    {
        $lastPosition = null;

        foreach ($needles as $needle) {
            $position = mb_strripos($haystack, $needle);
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
     * @return array{name:string,type:string}|null
     */
    private function resolveRefundServiceFromRawTextAmount(int $amount, string $rawText, string $fallbackName, string $fallbackType): ?array
    {
        $fragments = $this->findRawTextFragmentsByAmount($amount, $rawText);
        if ($fragments === []) {
            return null;
        }

        $best = null;
        $bestScore = -1;

        foreach ($fragments as $fragment) {
            $resolvedName = $this->resolveRefundServiceName($fallbackName, $fragment);
            $resolvedType = $this->normalizeRefundServiceType($fallbackType, $resolvedName, $fragment);
            $score = 0;
            if (! $this->isGenericRefundServiceName($resolvedName)) {
                $score += 4;
            }
            if (! $this->isTrustedRefundGenericType($resolvedType)) {
                $score += 2;
            }
            if (preg_match('/стоим|в\s+размере|программ|услуг|доктор|психолог|юридическ|правов|юнитим/u', $this->normalizeNeedle($fragment)) === 1) {
                $score += 1;
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = [
                    'name' => $resolvedName,
                    'type' => $resolvedType,
                ];
            }
        }

        return $bestScore > 0 ? $best : null;
    }

    /**
     * @param  list<array<string, mixed>>  $services
     * @param  array<string, mixed>  $candidate
     * @return list<array<string, mixed>>
     */
    private function mergeTrustedRefundServices(array $services, array $candidate): array
    {
        foreach ($services as $index => $existing) {
            if (! $this->canTrustedRefundServicesReferToSameService($existing, $candidate)) {
                continue;
            }

            $services[$index] = $this->mergeTrustedRefundServicePair($existing, $candidate);

            return $services;
        }

        $services[] = $candidate;

        usort($services, static function (array $left, array $right): int {
            return [$right['amount'] ?? 0, mb_strtolower((string) ($left['name'] ?? ''))]
                <=> [$left['amount'] ?? 0, mb_strtolower((string) ($right['name'] ?? ''))];
        });

        return array_values($services);
    }

    /**
     * @param  array<string, mixed>  $existing
     * @param  array<string, mixed>  $candidate
     */
    private function canTrustedRefundServicesReferToSameService(array $existing, array $candidate): bool
    {
        if ((int) ($existing['amount'] ?? 0) !== (int) ($candidate['amount'] ?? 0)) {
            return false;
        }

        $existingName = (string) ($existing['name'] ?? '');
        $candidateName = (string) ($candidate['name'] ?? '');
        if ($this->normalizeRefundServiceName($existingName) === $this->normalizeRefundServiceName($candidateName)) {
            return true;
        }

        if (! $this->trustedRefundServiceTypesAreCompatible(
            (string) ($existing['type'] ?? 'service'),
            (string) ($candidate['type'] ?? 'service'),
        )) {
            return false;
        }

        $sameSourceFile = $this->stringOrNull($existing['source_file_name'] ?? null) === $this->stringOrNull($candidate['source_file_name'] ?? null);
        $sameSourcePage = $this->nullableInt($existing['source_page'] ?? null) === $this->nullableInt($candidate['source_page'] ?? null);
        if (! $sameSourceFile || ! $sameSourcePage) {
            return false;
        }

        return $this->isGenericRefundServiceName($existingName) || $this->isGenericRefundServiceName($candidateName);
    }

    /**
     * @param  array<string, mixed>  $left
     * @param  array<string, mixed>  $right
     * @return array<string, mixed>
     */
    private function mergeTrustedRefundServicePair(array $left, array $right): array
    {
        $merged = $left;

        if (
            $this->isGenericRefundServiceName((string) ($merged['name'] ?? ''))
            && ! $this->isGenericRefundServiceName((string) ($right['name'] ?? ''))
        ) {
            $merged['name'] = $right['name'];
        }

        if (
            $this->isTrustedRefundGenericType((string) ($merged['type'] ?? 'service'))
            && ! $this->isTrustedRefundGenericType((string) ($right['type'] ?? 'service'))
        ) {
            $merged['type'] = $right['type'];
        }

        if ((float) ($right['confidence'] ?? 0) > (float) ($merged['confidence'] ?? 0)) {
            foreach (['confidence', 'evidence_text', 'source_document_type', 'source_file_name', 'source_page', 'include_reason', 'amount_type', 'matched_markers', 'document_stop_reason'] as $field) {
                if (array_key_exists($field, $right)) {
                    $merged[$field] = $right[$field];
                }
            }
        }

        return $merged;
    }

    private function trustedRefundServiceTypesAreCompatible(string $left, string $right): bool
    {
        if ($left === $right) {
            return true;
        }

        return $this->isTrustedRefundGenericType($left) || $this->isTrustedRefundGenericType($right);
    }

    private function isTrustedRefundGenericType(string $type): bool
    {
        return in_array(trim($type), ['service', 'unknown_refundable'], true);
    }

    private function isGenericRefundServiceName(string $name): bool
    {
        return in_array(
            $this->normalizeRefundServiceName($name),
            [
                $this->normalizeRefundServiceName('Дополнительная услуга'),
                $this->normalizeRefundServiceName('Медицинская услуга'),
                $this->normalizeRefundServiceName('Юридическая услуга'),
            ],
            true
        );
    }

    private function normalizeRefundServiceName(string $name): string
    {
        return preg_replace('/\s+/u', ' ', mb_strtolower(trim($name))) ?? mb_strtolower(trim($name));
    }

    /**
     * @param  mixed  $value
     * @return list<string>
     */
    private function normalizeRefundAnalysisStrings(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(
                fn (mixed $item): ?string => $this->stringOrNull($item),
                $value
            ),
            static fn (?string $item): bool => is_string($item) && $item !== ''
        ));
    }

    /**
     * @param  mixed  $value
     * @return 'high'|'medium'|'low'
     */
    private function normalizeConfidenceLevel(mixed $value): string
    {
        $level = is_string($value) ? trim($value) : '';

        return in_array($level, ['high', 'medium', 'low'], true) ? $level : 'low';
    }

    private function normalizeRefundServiceConfidence(mixed $value): float
    {
        $confidence = is_numeric($value) ? (float) $value : 0.58;

        return max(0.0, min(1.0, $confidence));
    }

    /**
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    private function filterTrustedRefundServicesByConsent(array $services, ?string $rawText, ?string $companyDomain): array
    {
        $domain = $this->normalizeDomain($companyDomain);
        if ($rawText === null || $rawText === '' || $domain !== 'web-zaim.ru') {
            return $services;
        }

        $selection = $this->detectWebZaimAdditionalServiceSelection($rawText);
        if ($selection === []) {
            return $services;
        }

        return array_values(array_filter(
            $services,
            function (array $service) use ($selection): bool {
                $key = $this->resolveWebZaimServiceKey(
                    trim((string) ($service['name'] ?? '')).' '.trim((string) ($service['evidence_text'] ?? ''))
                );

                return $key === null || ! array_key_exists($key, $selection) || $selection[$key] !== false;
            }
        ));
    }

    /**
     * @param  array<string, mixed>  $javaPayload
     */
    private function resolvePrecomputedRefundDisplayAmount(array $javaPayload): ?string
    {
        $strict = $this->nullableInt(
            $javaPayload['totals']['strict_refund_amount'] ?? $javaPayload['refund_analysis']['totals']['strict_refund_amount'] ?? null
        );
        $max = $this->nullableInt(
            $javaPayload['totals']['max_possible_refund_amount'] ?? $javaPayload['refund_analysis']['totals']['max_possible_refund_amount'] ?? null
        );

        $display = $strict ?? $max;

        if (! is_int($display) || $display <= 0) {
            return null;
        }

        return number_format($display, 0, ',', ' ').' ₽';
    }
}
