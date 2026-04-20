<?php

namespace App\Services;

class RefundableServicesAnalysisService
{
    /**
     * @var list<string>
     */
    private array $positiveMarkers = [
        'стоимость услуги',
        'стоимость страхования',
        'стоимость страховой услуги',
        'стоимость лицензии',
        'стоимость лицензионного ключа',
        'стоимость пакета',
        'стоимость программы',
        'стоимость предоставления права использования',
        'плата за участие',
        'подключение к программе',
        'договор страхования',
        'коллективного страхования',
        'программа страхования',
        'телемедицина',
        'юридическая помощь',
        'медицинская услуга',
        'юридическая услуга',
        'юрист',
        'еюс',
        'цифромарс',
        'витамед',
        'cashmed',
        'chargeback',
        'лиценз',
        'сертификат',
        'кредитный рейтинг',
        'eqscoreplus',
        'антивор',
        'unisafe',
        'звездный оракул',
        'психолог',
        'доктор',
        'дополнительная услуга',
        'дополнительные услуги',
        'страхов',
        'полис',
        'clickservice',
        'velstar',
        'доступ к приложению',
    ];

    /**
     * @var list<string>
     */
    private array $stopMarkers = [
        'сумма займа',
        'сумма кредита',
        'сумма предоставляемого займа',
        'размер займа',
        'кредитный лимит',
        'лимит кредитования',
        'сумма к возврату',
        'сумма платежа',
        'размер платежа',
        'возврат займа',
        'погашение процентов',
        'проценты',
        'процентная ставка',
        'пск',
        'годовых',
        'в денежном выражении',
        'полная стоимость кредита',
        'полная стоимость займа',
        'полная стоимость потребительского займа',
        'размер полной стоимости кредита',
        'основной долг',
        'остаток долга',
        'остаток задолженности',
        'общая сумма платежей заемщика',
        'ежемесячный платеж',
        'примерный размер среднемесячного платежа',
        'штраф',
        'неустойка',
        'график платежей',
        'для направления корреспонденции',
        'адрес места нахождения',
        'почтовый адрес',
        'а/я',
        'телефон',
        '8 800',
        'огрн',
        'инн',
        'лимит',
        'количество токенов',
        'срок страхования',
        'срок действия лицензии',
        'территория действия',
        'страховая сумма',
        'страховая выплата',
        'размер страховых выплат',
        'на дату включения',
        'реестровая запись',
        'свидетельство no',
    ];

    /**
     * @var list<string>
     */
    private array $mandatoryInsuranceMarkers = [
        'необходимо заключить',
        'обязуется заключить',
        'обязательное условие',
        'необходимо для заключения договора',
        'необходимо для исполнения договора',
        'договор страхования имущества обязателен',
        'обязан застраховать',
        'обязан осуществлять страхование',
        'обязан заключить договор страхования',
        'должен быть застрахован',
    ];

    /**
     * @var list<string>
     */
    private array $optionalInsuranceMarkers = [
        'добровольного страхования',
        'добровольного договора страхования',
        'добровольный договор страхования',
        'добровольно заключенного',
        'добровольно заключённого',
        'добровольное оформление',
        'по желанию заемщика',
        'по желанию заёмщика',
        'по желанию клиента',
        'не является обязательным',
        'может быть оформлен',
        'может быть заключен',
        'может быть заключён',
        'вправе отказаться',
        'вправе подключить',
    ];

    /**
     * @var list<string>
     */
    private array $optionalDiscountInsuranceMarkers = [
        'льготн',
        'скидк',
        'дисконт',
        'пониженн',
        'если договор страхования не заключен',
        'если договор страхования не заключён',
        'при отказе от страхования',
        'при отсутствии договора страхования',
        'процентная ставка увеличивается',
        'процентная ставка повышается',
    ];

    /**
     * @var list<string>
     */
    private array $mortgageOptionalProgramMarkers = [
        'расширенн',
        'будь здоров',
        'альфазащитник',
        'забота о здоровье',
    ];

    public function __construct(
        private readonly UploadSourceDocumentClassifierService $documentClassifier,
    ) {
    }

    /**
     * @param  array<string, mixed>  $analysisPayload
     * @param  list<array{
     *     original_name?:string,
     *     role_key?:?string,
     *     role_label?:?string,
     *     mime?:string
     * }>  $sourceDocuments
     * @return array<string, mixed>
     */
    public function analyze(?string $rawText, array $analysisPayload = [], array $sourceDocuments = []): array
    {
        $text = preg_replace('/\s+/u', ' ', trim((string) $rawText)) ?? trim((string) $rawText);
        $documents = $this->classifyDocuments($sourceDocuments, $text, $analysisPayload);
        $contractFamily = $this->resolveContractFamily($documents, $text, $analysisPayload);
        $loanContractNumber = $this->resolveLoanContractNumber($analysisPayload);
        $loanContractFound = $loanContractNumber !== null
            || $this->hasAnyDocumentType($documents, ['loan_contract', 'mortgage_contract', 'credit_contract'])
            || preg_match('/индивидуальн|договор\s+(?:займа|кредита)|заемщик|кредитор/iu', $text) === 1;

        $services = [];
        $services = $this->mergeServices($services, $this->extractServicesFromKnownServices($analysisPayload, $documents));
        $services = $this->mergeServices($services, $this->extractServicesFromRawText($text, $documents));
        $insuranceItems = $this->extractInsuranceItems($text, $analysisPayload, $documents, $services, $contractFamily);
        $services = $this->mergeServices($services, $this->refundableServicesFromInsuranceItems($insuranceItems, $documents, $contractFamily));
        $services = $this->applySourcePrecedence($services);
        $services = $this->decorateServices($services, $text, $documents, $contractFamily, $insuranceItems);
        $insuranceItems = $this->normalizeInsuranceItems($insuranceItems, $services, $contractFamily);

        $preferredTotal = $this->extractPreferredTotal($text);
        $explicitClaimTotal = $this->extractExplicitClaimAmount($text);
        $maxPossible = array_sum(array_map(
            static fn (array $service): int => (int) ($service['amount'] ?? 0),
            $services
        ));
        $strict = $this->resolveStrictRefundAmount($explicitClaimTotal, $preferredTotal, $maxPossible);
        $maxPossible = max($maxPossible, $strict);

        $documentLevelStops = $this->documentLevelStops($documents, $text);
        $paidServicesPresent = $this->resolvePaidServicesPresent($documents, $services, $strict, $documentLevelStops);
        $warnings = $this->buildWarnings($documents, $services, $strict, $maxPossible, $text, $loanContractFound, $documentLevelStops);
        $explanation = $this->buildExplanation($documents, $services, $strict, $maxPossible, $text, $documentLevelStops);
        $confidenceLevel = $this->resolveConfidenceLevel($documents, $services, $strict, $warnings);
        $manualReviewRequired = count($warnings) >= 2 || ($maxPossible > $strict && $strict > 0);

        return [
            'document_type' => 'loan_bundle_analysis',
            'contract_family' => $contractFamily,
            'loan_contract_found' => $loanContractFound,
            'loan_contract_number' => $loanContractNumber,
            'documents' => $documents,
            'services_found' => array_values($services),
            'insurance_items' => $insuranceItems,
            'totals' => [
                'strict_refund_amount' => $strict,
                'max_possible_refund_amount' => $maxPossible,
            ],
            'explanation' => array_values(array_unique(array_filter($explanation))),
            'warnings' => array_values(array_unique(array_filter($warnings))),
            'confidence_level' => $confidenceLevel,
            'paid_services_present' => $paidServicesPresent,
            'document_level_stops' => $documentLevelStops,
            'manual_review_required' => $manualReviewRequired,
        ];
    }

    /**
     * @param  array<string, mixed>  $analysisPayload
     * @param  list<array{
     *     original_name?:string,
     *     role_key?:?string,
     *     role_label?:?string,
     *     mime?:string
     * }>  $sourceDocuments
     * @return array<string, mixed>
     */
    public function enrichAnalysisPayload(array $analysisPayload, ?string $rawText, array $sourceDocuments = []): array
    {
        $refundAnalysis = $this->resolveExistingRefundAnalysis($analysisPayload)
            ?? $this->analyze($rawText, $analysisPayload, $sourceDocuments);
        $strict = (int) ($refundAnalysis['totals']['strict_refund_amount'] ?? 0);
        $max = (int) ($refundAnalysis['totals']['max_possible_refund_amount'] ?? 0);
        $displayAmount = $strict > 0 ? $this->formatMoney($strict) : ($max > 0 ? $this->formatMoney($max) : null);

        $analysisPayload['refund_analysis'] = $refundAnalysis;
        $analysisPayload['loan_contract_found'] = $refundAnalysis['loan_contract_found'];
        $analysisPayload['loan_contract_number'] = $refundAnalysis['loan_contract_number'];
        $analysisPayload['contract_family'] = $refundAnalysis['contract_family'] ?? 'consumer_credit';
        $analysisPayload['services_found'] = $refundAnalysis['services_found'];
        $analysisPayload['insurance_items'] = $refundAnalysis['insurance_items'] ?? [];
        $analysisPayload['totals'] = $refundAnalysis['totals'];
        $analysisPayload['explanation'] = $refundAnalysis['explanation'];
        $analysisPayload['warnings'] = $refundAnalysis['warnings'];
        $analysisPayload['confidence_level'] = $refundAnalysis['confidence_level'];
        $analysisPayload['paid_services_present'] = $refundAnalysis['paid_services_present'] ?? false;
        $analysisPayload['document_level_stops'] = $refundAnalysis['document_level_stops'] ?? [];
        $analysisPayload['manual_review_required'] = (bool) ($refundAnalysis['manual_review_required'] ?? false);

        $domain = is_array($analysisPayload['domain'] ?? null) ? $analysisPayload['domain'] : [];
        if ($displayAmount !== null) {
            $domain['refundable_amount'] = $displayAmount;
        } else {
            unset($domain['refundable_amount']);
        }
        $analysisPayload['domain'] = $domain;

        return $analysisPayload;
    }

    /**
     * @param  array<string, mixed>  $analysisPayload
     * @return array<string, mixed>|null
     */
    private function resolveExistingRefundAnalysis(array $analysisPayload): ?array
    {
        $refundAnalysis = is_array($analysisPayload['refund_analysis'] ?? null)
            ? $analysisPayload['refund_analysis']
            : null;

        if (! is_array($refundAnalysis)) {
            return null;
        }

        $totals = is_array($refundAnalysis['totals'] ?? null) ? $refundAnalysis['totals'] : null;
        $hasStrict = is_int($totals['strict_refund_amount'] ?? null) || ctype_digit((string) ($totals['strict_refund_amount'] ?? ''));
        $hasMax = is_int($totals['max_possible_refund_amount'] ?? null) || ctype_digit((string) ($totals['max_possible_refund_amount'] ?? ''));

        if (! $hasStrict || ! $hasMax) {
            return null;
        }

        $refundAnalysis['document_type'] = is_string($refundAnalysis['document_type'] ?? null)
            ? (string) $refundAnalysis['document_type']
            : 'loan_bundle_analysis';
        $refundAnalysis['contract_family'] = is_string($refundAnalysis['contract_family'] ?? null)
            ? trim((string) $refundAnalysis['contract_family'])
            : $this->resolveContractFamily([], '', $analysisPayload);
        $refundAnalysis['loan_contract_found'] = (bool) ($refundAnalysis['loan_contract_found'] ?? false);
        $refundAnalysis['loan_contract_number'] = is_string($refundAnalysis['loan_contract_number'] ?? null)
            ? trim((string) $refundAnalysis['loan_contract_number'])
            : null;
        $refundAnalysis['documents'] = array_values(array_filter(
            is_array($refundAnalysis['documents'] ?? null) ? $refundAnalysis['documents'] : [],
            static fn (mixed $document): bool => is_array($document)
        ));
        $refundAnalysis['services_found'] = array_values(array_filter(
            is_array($refundAnalysis['services_found'] ?? null) ? $refundAnalysis['services_found'] : [],
            static fn (mixed $service): bool => is_array($service)
        ));
        $refundAnalysis['insurance_items'] = array_values(array_filter(
            is_array($refundAnalysis['insurance_items'] ?? null) ? $refundAnalysis['insurance_items'] : [],
            static fn (mixed $item): bool => is_array($item)
        ));
        $refundAnalysis['totals'] = [
            'strict_refund_amount' => (int) ($totals['strict_refund_amount'] ?? 0),
            'max_possible_refund_amount' => (int) ($totals['max_possible_refund_amount'] ?? 0),
        ];
        $refundAnalysis['explanation'] = array_values(array_filter(
            is_array($refundAnalysis['explanation'] ?? null) ? $refundAnalysis['explanation'] : [],
            static fn (mixed $value): bool => is_string($value) && trim($value) !== ''
        ));
        $refundAnalysis['warnings'] = array_values(array_filter(
            is_array($refundAnalysis['warnings'] ?? null) ? $refundAnalysis['warnings'] : [],
            static fn (mixed $value): bool => is_string($value) && trim($value) !== ''
        ));

        $confidenceLevel = is_string($refundAnalysis['confidence_level'] ?? null)
            ? trim((string) $refundAnalysis['confidence_level'])
            : 'low';
        $refundAnalysis['confidence_level'] = in_array($confidenceLevel, ['high', 'medium', 'low'], true)
            ? $confidenceLevel
            : 'low';
        $refundAnalysis['paid_services_present'] = (bool) ($refundAnalysis['paid_services_present'] ?? false);
        $refundAnalysis['document_level_stops'] = array_values(array_filter(
            is_array($refundAnalysis['document_level_stops'] ?? null) ? $refundAnalysis['document_level_stops'] : [],
            static fn (mixed $value): bool => is_string($value) && trim($value) !== ''
        ));

        if (array_key_exists('manual_review_required', $refundAnalysis)) {
            $refundAnalysis['manual_review_required'] = (bool) $refundAnalysis['manual_review_required'];
        }

        $refundAnalysis['services_found'] = $this->decorateServices(
            $refundAnalysis['services_found'],
            is_string($analysisPayload['raw_text'] ?? null) ? (string) $analysisPayload['raw_text'] : '',
            $refundAnalysis['documents'],
            $refundAnalysis['contract_family'],
            $refundAnalysis['insurance_items']
        );
        $refundAnalysis['insurance_items'] = $this->normalizeInsuranceItems(
            $refundAnalysis['insurance_items'],
            $refundAnalysis['services_found'],
            $refundAnalysis['contract_family']
        );

        return $refundAnalysis;
    }

    /**
     * @param  list<array{
     *     original_name?:string,
     *     role_key?:?string,
     *     role_label?:?string,
     *     mime?:string
     * }>  $sourceDocuments
     * @param  array<string, mixed>  $analysisPayload
     * @return list<array{type:string,source_file_name:?string,role_key:?string}>
     */
    private function classifyDocuments(array $sourceDocuments, string $text, array $analysisPayload): array
    {
        $documents = [];

        foreach ($sourceDocuments as $document) {
            if (! is_array($document)) {
                continue;
            }

            $originalName = is_string($document['original_name'] ?? null) ? trim((string) $document['original_name']) : null;
            $roleKey = is_string($document['role_key'] ?? null) ? trim((string) $document['role_key']) : null;
            $documents[] = [
                'type' => $this->documentClassifier->classifyDocumentType($originalName, $roleKey),
                'source_file_name' => $originalName !== '' ? $originalName : null,
                'role_key' => $roleKey !== '' ? $roleKey : null,
            ];
        }

        if ($documents !== []) {
            return $documents;
        }

        $fallbackType = $this->inferDocumentTypeFromText(
            $text,
            is_string($analysisPayload['document_type'] ?? null) ? (string) $analysisPayload['document_type'] : null
        );

        return [[
            'type' => $fallbackType,
            'source_file_name' => null,
            'role_key' => null,
        ]];
    }

    private function resolveLoanContractNumber(array $analysisPayload): ?string
    {
        $value = $analysisPayload['contract_number'] ?? $analysisPayload['loan_contract_number'] ?? null;
        if (! is_string($value)) {
            return null;
        }

        $normalized = trim($value);

        return $normalized !== '' ? $normalized : null;
    }

    /**
     * @param  array<string, mixed>  $analysisPayload
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @return list<array{
     *     type:string,
     *     name:string,
     *     amount:int,
     *     source_document_type:string,
     *     source_file_name:?string,
     *     confidence:float
     * }>
     */
    private function extractServicesFromKnownServices(array $analysisPayload, array $documents): array
    {
        $services = [];

        foreach ((array) ($analysisPayload['known_services'] ?? []) as $service) {
            if (! is_array($service)) {
                continue;
            }

            $label = trim((string) ($service['label'] ?? ''));
            $amounts = is_array($service['observed_amounts'] ?? null) ? $service['observed_amounts'] : [];
            $category = trim((string) ($service['category'] ?? ''));
            $excerpt = trim((string) ($service['excerpt'] ?? ''));

            if ($label === '' || $amounts === []) {
                continue;
            }

            foreach ($amounts as $amount) {
                $parsed = $this->parseAmount($amount);
                if ($parsed <= 0) {
                    continue;
                }

                if ($this->isDeclinedConsentSegment($excerpt)) {
                    continue;
                }

                if (! $this->shouldTrustKnownServiceCandidate($label, $excerpt, $parsed)) {
                    continue;
                }

                $type = $this->mapServiceType($category, $label);
                $sourceDocumentType = $this->resolveSourceDocumentTypeForService($type, $documents, $label);

                $services[] = [
                    'type' => $type,
                    'name' => $label,
                    'amount' => $parsed,
                    'amount_type' => $this->resolveExplicitAmountType($type, $excerpt, $label),
                    'service_type' => $this->resolveServiceTypeLabel($type),
                    'source_document_type' => $sourceDocumentType,
                    'source_file_name' => $this->resolveSourceFileName($documents, $sourceDocumentType),
                    'evidence_text' => $excerpt,
                    'evidence_span' => $excerpt,
                    'include_reason' => 'known_service_candidate_confirmed_by_local_context',
                    'confidence' => $this->normalizeConfidence(
                        $sourceDocumentType === 'loan_contract' ? 0.83 : 0.92
                    ),
                ];
            }
        }

        return $services;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @return list<array{
     *     type:string,
     *     name:string,
     *     amount:int,
     *     source_document_type:string,
     *     source_file_name:?string,
     *     confidence:float
     * }>
     */
    private function extractServicesFromRawText(string $text, array $documents): array
    {
        if ($text === '') {
            return [];
        }

        $services = $this->extractExactPatternServices($text, $documents);
        $patterns = [
            [
                'pattern' => '/Стоимость\s+страх(?:ования|овой\s+услуги)\s*(?:составляет|:)?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Стоимость\s+лицензионного\s+ключа\s*(?:составляет|:)?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Стоимость\s+услуги\s*(?:составляет|:)?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Стоимость\s+составляет\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Стоимостью\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Стоимость\s*[:\-–]\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Стоимость\s+предоставления\s+права\s+использования[^.\n]{0,220}?(?:в\s+руб\.?\s*)?([\d\s]+(?:[.,]\d{1,2})?)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Стоимость\s+предоставления\s+права\s+на\s+использование[^.\n]{0,220}?(?:в\s+руб\.?\s*)?([\d\s]+(?:[.,]\d{1,2})?)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Вознаграждени[ея]\s+Лицензиата[^.\n]{0,160}?(?:в\s+руб\.?\s*)?([\d\s]+(?:[.,]\d{1,2})?)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/Сумма\s+платы[^.]{0,220}?составлял[аи]?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'context_mode' => 'structured_cost',
            ],
            [
                'pattern' => '/(?:в\s+размере|на\s+сумму)\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'context_mode' => 'strong_service_context',
            ],
        ];

        foreach ($patterns as $definition) {
            $pattern = (string) ($definition['pattern'] ?? '');
            $contextMode = (string) ($definition['context_mode'] ?? 'structured_cost');

            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $rawAmount = (string) (($match[1][0] ?? '') ?: '');
                $offset = (int) (($match[0][1] ?? 0));
                $amountOffset = (int) (($match[1][1] ?? $offset));
                $segment = $this->extractSentenceAroundOffset($text, $amountOffset);
                $contextWindow = $this->sliceByByteOffset($text, $amountOffset, 180, 560);
                $amount = $this->parseAmount($rawAmount);
                $amountLocalContext = $this->extractAmountLocalContext(trim($segment.' '.$contextWindow), $amount);
                $hasStructuredPositivePriceSignal = $contextMode === 'structured_cost'
                    && $this->hasStructuredServicePriceSignal($amountLocalContext);
                $validationContext = $contextMode === 'structured_cost' && $hasStructuredPositivePriceSignal
                    ? $amountLocalContext
                    : ($contextMode === 'structured_cost' ? $segment : trim($segment.' '.$contextWindow));

                if (
                    $amount <= 0
                    || ! $this->shouldTrustRawTextAmountMatch($contextMode, $segment, $contextWindow, $documents)
                    || (! $this->isRefundableServiceSegment($validationContext) && ! $hasStructuredPositivePriceSignal)
                    || $this->isNonMonetaryAmountReference($text, $amountOffset, $rawAmount, $amount)
                ) {
                    continue;
                }

                if ($this->isDeclinedConsentSegment(trim($segment.' '.$contextWindow))) {
                    continue;
                }

                if ($services !== [] && $this->hasServiceWithAmount($services, $amount)) {
                    continue;
                }

                $namingContext = $validationContext;
                if (
                    $contextMode === 'strong_service_context'
                    && preg_match('/дополнительн(?:ая|ые)\s+услуг/u', $segment) === 1
                    && preg_match('/по программе/u', $segment) !== 1
                ) {
                    $namingContext = $segment;
                }

                $name = $this->extractServiceNameFromSegment($namingContext);
                $packageLabel = $this->extractPackageServiceLabelForAmount($validationContext, $rawAmount);
                if ($packageLabel !== null) {
                    $name = $packageLabel;
                }
                $tightWindow = $this->sliceByByteOffset($text, $amountOffset, 96, 160);
                $beforeAmountWindow = $this->sliceByByteOffset($text, $amountOffset, 96, 96);
                if (
                    preg_match('/дополнительн(?:ая|ые)\s+услуг/u', $beforeAmountWindow) === 1
                    && preg_match('/по программе/u', $beforeAmountWindow) !== 1
                ) {
                    $name = 'Дополнительная услуга';
                }
                if (
                    in_array($name, ['Дополнительная услуга', 'Программа / доступ к сервису', 'Медицинская услуга', 'Юридическая услуга'], true)
                    && ! (
                        (
                            preg_match('/дополнительн(?:ая|ые)\s+услуг/u', $segment) === 1
                            || preg_match('/дополнительн(?:ая|ые)\s+услуг/u', $beforeAmountWindow) === 1
                        )
                        && preg_match('/по программе/u', $segment.' '.$beforeAmountWindow) !== 1
                    )
                ) {
                    $name = $this->extractServiceNameNearOffset($text, $amountOffset, $validationContext);
                }
                $type = $this->mapServiceType(null, $name.' '.$validationContext);
                $sourceDocumentType = $this->resolveSourceDocumentTypeForSegment($validationContext, $documents, $type);

                $services[] = [
                    'type' => $type,
                    'name' => $name,
                    'amount' => $amount,
                    'amount_type' => $this->resolveExplicitAmountType($type, $validationContext, $name),
                    'service_type' => $this->resolveServiceTypeLabel($type),
                    'source_document_type' => $sourceDocumentType,
                    'source_file_name' => $this->resolveSourceFileName($documents, $sourceDocumentType),
                    'evidence_text' => $validationContext,
                    'evidence_span' => $validationContext,
                    'include_reason' => $contextMode === 'structured_cost'
                        ? 'strong_structured_service_price_signal'
                        : 'trusted_service_context_match',
                    'confidence' => $this->normalizeConfidence(
                        in_array($sourceDocumentType, [...$this->trustedServiceDocumentTypes(), 'screen_or_account_summary'], true)
                            ? 0.89
                            : 0.76
                    ),
                ];
            }
        }

        return $services;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     */
    private function shouldTrustRawTextAmountMatch(string $contextMode, string $segment, string $contextWindow, array $documents): bool
    {
        $normalizedSegment = mb_strtolower(preg_replace('/\s+/u', ' ', $segment) ?? $segment);
        $normalizedContext = mb_strtolower(preg_replace('/\s+/u', ' ', trim($segment.' '.$contextWindow)) ?? trim($segment.' '.$contextWindow));

        if ($contextMode === 'structured_cost') {
            return $this->hasStructuredServicePriceSignal($normalizedSegment);
        }

        if (
            preg_match('/дополнительн(?:ая|ые)\s+услуг|услуга\s+по\s+программе|оказываем(?:ой|ая)\s+мне\s+услуг/u', $normalizedContext) === 1
            && preg_match('/в\s+размере|на\s+сумму|руб(?:лей|ля)?|₽/u', $normalizedContext) === 1
        ) {
            return true;
        }

        if (
            ! $this->hasTrustedServiceDocumentType($documents)
            && preg_match('/заявление\s+о\s+предоставлении\s+дополнительных\s+услуг/u', $normalizedContext) !== 1
        ) {
            return false;
        }

        return preg_match('/стоим(?:ость)?|оплат(?:а|ы|ить)|услуг(?:а|и)|лиценз|тариф|пакет|сертификат|доступ|программ/u', $normalizedContext) === 1;
    }

    private function hasStructuredServicePriceSignal(string $segment): bool
    {
        return preg_match(
            '/стоим(?:ость|остью|ости)(?:\s+(?:страх(?:ования|овой\s+услуги)|лицензионного\s+ключа|услуги|лицензии|пакета|программы))?\s*(?:составляет|:)?|стоимость\s+предоставления\s+права(?:\s+на\s+использование)?|сумма\s+платы[^.]{0,120}?составлял|вознаграждени[ея]\s+лицензиата/iu',
            $segment
        ) === 1;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     */
    private function hasTrustedServiceDocumentType(array $documents): bool
    {
        foreach ($documents as $document) {
            if (in_array($document['type'] ?? null, $this->trustedServiceDocumentTypes(), true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @return list<array{
     *     type:string,
     *     name:string,
     *     amount:int,
     *     source_document_type:string,
     *     source_file_name:?string,
     *     confidence:float
     * }>
     */
    private function extractExactPatternServices(string $text, array $documents): array
    {
        $services = [];
        $definitions = [
            [
                'pattern' => '/ООО\s+[«"]ЮНИТИМ[»"][^.]{0,100}?в размере\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'name' => static fn (array $matches): string => 'Дополнительная услуга ООО «ЮНИТИМ»',
            ],
            [
                'pattern' => '/Услуга\s+по\s+программе\s+[«"]Мой психолог[»"][^.]{0,60}?в размере\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'name' => static fn (array $matches): string => 'Услуга по программе "Мой психолог"',
            ],
            [
                'pattern' => '/Услуга\s+по\s+программе\s+[«"]Мой доктор онлайн[»"][^.]{0,60}?в размере\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'name' => static fn (array $matches): string => 'Услуга по программе "Мой доктор онлайн"',
            ],
            [
                'pattern' => '/Стоимость\s+составляет\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)\s*по программе коллективного страхования/iu',
                'name' => static fn (array $matches): string => 'Программа коллективного страхования',
            ],
            [
                'pattern' => '/Стоимость\s+составляет\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)\s*по программе страхования/iu',
                'name' => static fn (array $matches): string => 'Программа страхования',
            ],
            [
                'pattern' => '/Стоимость\s+составляет\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)\s*согласно\s+Тарифу\s+[«"]([^»"]+)[»"]/iu',
                'name' => static fn (array $matches): string => 'Услуга по программе "'.trim((string) ($matches[2] ?? '')).'"',
            ],
            [
                'pattern' => '/Стоимость\s+составляет\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)\s*согласно\s+Тарифному\s+плану\s+[«"]([^»"]+)[»"]/iu',
                'name' => static fn (array $matches): string => 'Услуга по программе "'.trim((string) ($matches[2] ?? '')).'"',
            ],
            [
                'pattern' => '/Пакет\s*:\s*([^\n\r.]{2,80}?)\.\s*Стоимость\s*:\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'name' => static function (array $matches): string {
                    $label = trim((string) ($matches[1] ?? ''));
                    $full = mb_strtolower((string) ($matches[0] ?? ''), 'UTF-8');

                    if ($label === '') {
                        return 'Дополнительная услуга';
                    }

                    return str_contains($full, 'clickservice')
                        ? 'Пакет "'.$label.'" (Clickservice)'
                        : 'Пакет "'.$label.'"';
                },
                'amount_index' => 2,
            ],
            [
                'pattern' => '/Страхов(?:ой|ая)\s+пакет\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'name' => static fn (array $matches): string => 'Страховой пакет',
            ],
            [
                'pattern' => '/Услуга\s+уведомлений\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'name' => static fn (array $matches): string => 'Услуга уведомлений',
            ],
        ];

        foreach ($definitions as $definition) {
            $pattern = (string) ($definition['pattern'] ?? '');
            $amountIndex = (int) ($definition['amount_index'] ?? 1);

            if ($pattern === '' || preg_match_all($pattern, $text, $matches, PREG_SET_ORDER) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $amount = $this->parseAmount((string) ($match[$amountIndex] ?? ''));
                if ($amount <= 0) {
                    continue;
                }

                if ($this->isDeclinedConsentSegment((string) ($match[0] ?? ''))) {
                    continue;
                }

                $nameResolver = $definition['name'];
                $name = is_callable($nameResolver) ? trim((string) $nameResolver($match)) : '';
                if ($name === '') {
                    continue;
                }

                $type = $this->mapServiceType(null, $name.' '.((string) ($match[0] ?? '')));
                $sourceDocumentType = $this->resolveSourceDocumentTypeForSegment((string) ($match[0] ?? ''), $documents, $type);

                $services[] = [
                    'type' => $type,
                    'name' => $name,
                    'amount' => $amount,
                    'amount_type' => $this->resolveExplicitAmountType($type, (string) ($match[0] ?? ''), $name),
                    'service_type' => $this->resolveServiceTypeLabel($type),
                    'source_document_type' => $sourceDocumentType,
                    'source_file_name' => $this->resolveSourceFileName($documents, $sourceDocumentType),
                    'evidence_text' => (string) ($match[0] ?? ''),
                    'evidence_span' => (string) ($match[0] ?? ''),
                    'include_reason' => 'exact_pattern_service_match',
                    'confidence' => 0.95,
                ];
            }
        }

        foreach ($services as &$service) {
            if (
                ($service['name'] ?? null) === 'Пакет "Стандарт"'
                && preg_match('/clickservice[\s\S]{0,120}пакет\s*:\s*стандарт/iu', $text) === 1
            ) {
                $service['name'] = 'Пакет "Стандарт" (Clickservice)';
            }
        }
        unset($service);

        return $this->mergeServices([], $services);
    }

    private function extractPreferredTotal(string $text): ?int
    {
        if ($text === '') {
            return null;
        }

        $patterns = [
            '/общ(?:ая|ую)\s+сумм(?:а|у)\s+списан(?:ных|ных\s+денежных\s+средств)?[^\\d]{0,80}([\d\s]+(?:[.,]\d{1,2})?)/iu',
            '/итого\s+к\s+возврату[^\\d]{0,40}([\d\s]+(?:[.,]\d{1,2})?)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) === 1) {
                $amount = $this->parseAmount((string) ($matches[1] ?? ''));
                if ($amount > 0) {
                    return $amount;
                }
            }
        }

        return null;
    }

    private function extractExplicitClaimAmount(string $text): ?int
    {
        if ($text === '') {
            return null;
        }

        $patterns = [
            '/(?:прошу|требую)\s+вернуть[^\\d]{0,100}([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
            '/сумм(?:а|у)\s+к\s+возврату[^\\d]{0,60}([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) === 1) {
                $amount = $this->parseAmount((string) ($matches[1] ?? ''));
                if ($amount > 0) {
                    return $amount;
                }
            }
        }

        return null;
    }

    private function resolveStrictRefundAmount(?int $explicitClaimTotal, ?int $preferredTotal, int $maxPossible): int
    {
        if ($explicitClaimTotal !== null && $explicitClaimTotal > 0) {
            return $explicitClaimTotal;
        }

        if ($preferredTotal !== null && $preferredTotal > 0) {
            return $preferredTotal;
        }

        return max(0, $maxPossible);
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $services
     * @return list<string>
     */
    private function buildWarnings(array $documents, array $services, int $strict, int $maxPossible, string $text, bool $loanContractFound, array $documentLevelStops): array
    {
        $warnings = [];

        if ($loanContractFound && $services === [] && $this->hasOnlyLoanDocuments($documents)) {
            $warnings[] = 'Загружен в основном только основной договор. Дополнительные услуги часто лежат в сертификатах, лицензиях, чеках и отдельных заявлениях.';
        }

        if ($strict > 0 && $maxPossible > $strict) {
            $warnings[] = 'Найдены несколько услуг, но точно подтверждена только часть суммы. Максимум может быть выше после ручной проверки.';
        }

        if (in_array('loan_contract_services_not_applicable', $documentLevelStops, true)) {
            $warnings[] = 'В основном договоре услуги могут быть не указаны. Анализ нужно продолжать по приложениям, полисам, лицензиям и чекам.';
        }

        if (in_array('loan_contract_not_linked_to_other_contracts', $documentLevelStops, true)) {
            $warnings[] = 'Основной договор прямо указывает, что он не связан с заключением других договоров. Для возврата нужны отдельные документы на допуслуги, если они оформлялись.';
        }

        if ($services === [] && ! $this->hasSupportingDocuments($documents)) {
            $warnings[] = 'Без дополнительных документов лучше не делать вывод, что возврата нет.';
        }

        return $warnings;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $services
     * @return list<string>
     */
    private function buildExplanation(array $documents, array $services, int $strict, int $maxPossible, string $text, array $documentLevelStops): array
    {
        $explanation = [];

        if (in_array('loan_contract_services_not_applicable', $documentLevelStops, true)) {
            $explanation[] = 'В основном договоре услуги не указаны.';
        }

        if (in_array('loan_contract_not_linked_to_other_contracts', $documentLevelStops, true)) {
            $explanation[] = 'Основной договор не связан с заключением других договоров или страховок.';
        }

        if (in_array('services_are_free', $documentLevelStops, true)) {
            $explanation[] = 'В документе указано, что соответствующие услуги бесплатны.';
        }

        if ($this->hasAnyDocumentType($documents, ['insurance_policy', 'insurance_application', 'insurance_kid']) && $this->hasServiceType($services, 'insurance')) {
            $explanation[] = 'Отдельно найдена страховка.';
        }

        if ($this->hasAnyDocumentType($documents, ['software_license', 'service_certificate']) && $this->hasServiceType($services, 'software')) {
            $explanation[] = 'Отдельно найдено ПО или цифровой доступ.';
        }

        if ($this->hasAnyDocumentType($documents, ['receipt', 'payment_receipt', 'screen_or_account_summary'])) {
            $explanation[] = 'Есть отдельное подтверждение оплаты или движения денег.';
        }

        if ($this->hasDocumentType($documents, 'additional_services_statement')) {
            $explanation[] = 'При наличии заявления о дополнительных услугах стоимость услуг берется из него, остальные документы используются как подтверждение.';
        }

        if ($services !== [] && $strict > 0 && $maxPossible === $strict) {
            $explanation[] = 'Собрана предварительная сумма только по найденным дополнительным услугам.';
        }

        if ($services === [] && $strict > 0) {
            $explanation[] = 'В документах найден итог по возвратным услугам, но детальная разбивка указана не полностью.';
        }

        return $explanation;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $services
     * @param  list<string>  $warnings
     * @return 'high'|'medium'|'low'
     */
    private function resolveConfidenceLevel(array $documents, array $services, int $strict, array $warnings): string
    {
        $score = 0;

        if ($strict > 0) {
            $score += 2;
        }

        if ($services !== []) {
            $score += 2;
        }

        if ($this->hasSupportingDocuments($documents)) {
            $score += 2;
        }

        if ($this->hasAnyDocumentType($documents, ['receipt', 'payment_receipt', 'screen_or_account_summary'])) {
            $score += 1;
        }

        if (count($warnings) >= 2) {
            $score -= 1;
        }

        return match (true) {
            $score >= 5 => 'high',
            $score >= 3 => 'medium',
            default => 'low',
        };
    }

    /**
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $base
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $incoming
     * @return list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>
     */
    private function mergeServices(array $base, array $incoming): array
    {
        $services = $base;

        foreach ($incoming as $candidate) {
            $amount = (int) ($candidate['amount'] ?? 0);
            $name = trim((string) ($candidate['name'] ?? ''));
            $type = trim((string) ($candidate['type'] ?? 'unknown_refundable'));

            if ($amount <= 0 || $name === '') {
                continue;
            }

            $key = mb_strtolower($type.'|'.$name).'|'.$amount;
            $replaced = false;

            foreach ($services as $index => $existing) {
                $existingKey = mb_strtolower((string) ($existing['type'] ?? '').'|'.(string) ($existing['name'] ?? '')).'|'.(int) ($existing['amount'] ?? 0);
                if (
                    $existingKey !== $key
                    && ! $this->servicesShareSemanticIdentity($existing, $candidate)
                ) {
                    continue;
                }

                if ((float) ($candidate['confidence'] ?? 0.0) > (float) ($existing['confidence'] ?? 0.0)) {
                    $services[$index] = $candidate;
                }

                $replaced = true;
                break;
            }

            if (! $replaced) {
                $services[] = $candidate;
            }
        }

        usort($services, static function (array $left, array $right): int {
            return [$right['amount'] ?? 0, mb_strtolower((string) ($left['name'] ?? ''))]
                <=> [$left['amount'] ?? 0, mb_strtolower((string) ($right['name'] ?? ''))];
        });

        return array_values($services);
    }

    /**
     * @param  array{type?:string,name?:string,amount?:int,source_document_type?:string,source_file_name?:?string}  $left
     * @param  array{type?:string,name?:string,amount?:int,source_document_type?:string,source_file_name?:?string}  $right
     */
    private function servicesShareSemanticIdentity(array $left, array $right): bool
    {
        if ((int) ($left['amount'] ?? 0) <= 0 || (int) ($left['amount'] ?? 0) !== (int) ($right['amount'] ?? 0)) {
            return false;
        }

        if (trim((string) ($left['type'] ?? '')) !== trim((string) ($right['type'] ?? ''))) {
            return false;
        }

        $leftName = $this->normalizeServiceNameForSemanticDedup((string) ($left['name'] ?? ''));
        $rightName = $this->normalizeServiceNameForSemanticDedup((string) ($right['name'] ?? ''));
        if ($leftName !== '' && $leftName === $rightName) {
            return true;
        }

        $leftSource = mb_strtolower(trim((string) (($left['source_document_type'] ?? '').'|'.($left['source_file_name'] ?? ''))), 'UTF-8');
        $rightSource = mb_strtolower(trim((string) (($right['source_document_type'] ?? '').'|'.($right['source_file_name'] ?? ''))), 'UTF-8');
        if ($leftSource === '' || $rightSource === '' || $leftSource !== $rightSource) {
            return false;
        }

        return $leftName === $rightName;
    }

    private function normalizeServiceNameForSemanticDedup(string $name): string
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $name) ?? $name), 'UTF-8');
        $normalized = preg_replace('/\s+\((?:clickservice|клик\s*it)\)\s*$/iu', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/^пакет\s+/iu', '', $normalized) ?? $normalized;
        $normalized = str_replace(['«', '»', '"', '“', '”'], '', $normalized);

        return trim($normalized, " \t\n\r\0\x0B,.;:-()");
    }

    /**
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $services
     * @return list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>
     */
    private function applySourcePrecedence(array $services): array
    {
        if ($services === []) {
            return [];
        }

        $statementServices = array_values(array_filter(
            $services,
            static fn (array $service): bool => ($service['source_document_type'] ?? null) === 'additional_services_statement'
        ));

        return $statementServices !== [] ? $statementServices : $services;
    }

    private function inferDocumentTypeFromText(string $text, ?string $documentType): string
    {
        $haystack = mb_strtolower(trim($documentType.' '.$text));

        return match (true) {
            str_contains($haystack, 'претенз') || str_contains($haystack, 'отказ') => 'rejection_form',
            str_contains($haystack, 'ключевой информационный документ') || str_contains($haystack, 'кид') => 'insurance_kid',
            str_contains($haystack, 'заявление о включении в договор страхования')
                || str_contains($haystack, 'заявление на страхование') => 'insurance_application',
            str_contains($haystack, 'заявление на оказание дистанционных информационных услуг медицинского характера') => 'medical_service_application',
            str_contains($haystack, 'заявление на получение консультационно-юридических услуг') => 'legal_service_application',
            str_contains($haystack, 'заявление о предоставлении дополнительных услуг')
                || str_contains($haystack, 'добровольное оформление дополнительной услуги') => 'additional_services_statement',
            str_contains($haystack, 'полис') || str_contains($haystack, 'договор страхования') || str_contains($haystack, 'страхов') => 'insurance_policy',
            str_contains($haystack, 'лицензионный ключ') || str_contains($haystack, 'лиценз') || str_contains($haystack, 'cashmed') || str_contains($haystack, 'витамед') => 'software_license',
            str_contains($haystack, 'сертификат') => 'service_certificate',
            str_contains($haystack, 'payment_receipt') || str_contains($haystack, 'payment_proof') => 'payment_receipt',
            str_contains($haystack, 'выписк') || str_contains($haystack, 'чек') || str_contains($haystack, 'квитанц') => 'receipt',
            str_contains($haystack, 'история') || str_contains($haystack, 'пополнение') || str_contains($haystack, 'выплата по претензии') => 'screen_or_account_summary',
            str_contains($haystack, 'ипотек') || str_contains($haystack, 'закладн') => 'mortgage_contract',
            str_contains($haystack, 'кредитная карта') || str_contains($haystack, 'лимит кредитования') || str_contains($haystack, 'договор кредита') => 'credit_contract',
            str_contains($haystack, 'индивидуальные условия')
                || str_contains($haystack, 'договор займа')
                || str_contains($haystack, 'договор кредита')
                || str_contains($haystack, 'заемщик')
                || str_contains($haystack, 'кредитор') => 'loan_contract',
            default => 'unknown',
        };
    }

    private function shouldTrustKnownServiceCandidate(string $label, string $excerpt, int $amount): bool
    {
        if ($amount <= 0) {
            return false;
        }

        if ($excerpt === '' || ! $this->hasAmountNeedleInText($amount, $excerpt)) {
            return false;
        }

        $context = trim($label.' '.$excerpt);
        $amountContext = $this->extractAmountLocalContext($context, $amount);

        if ($this->hasAdjacentNonMoneyMarker($context, $amount)) {
            return false;
        }

        if ($this->isSuspiciousAdministrativeContext($amountContext)) {
            return false;
        }

        if ($this->isNonMonetaryAmountContext($amountContext)) {
            return false;
        }

        if ($amount >= 20000 && ! $this->hasExplicitMoneyMarker($amountContext)) {
            return false;
        }

        $hasLocalMoneySupport = $this->hasExplicitMoneyMarker($amountContext);
        $hasLocalServiceSupport = $this->isRefundableServiceSegment($amountContext);

        if ($excerpt !== '' && $hasLocalServiceSupport) {
            return true;
        }

        if ($this->isGenericServiceLabel($label)) {
            if (
                $hasLocalMoneySupport
                && $this->hasStructuredServicePriceSignal($context)
                && $this->hasTightRubleMarkerForAmount($amount, $context)
                && preg_match('/страх|полис|телемед|юрид|лиценз|доступ/u', $context) === 1
            ) {
                return true;
            }

            return $hasLocalMoneySupport && $hasLocalServiceSupport;
        }

        return $hasLocalMoneySupport || $hasLocalServiceSupport || $this->isRefundableServiceSegment($label);
    }

    private function hasTightRubleMarkerForAmount(int $amount, string $text): bool
    {
        foreach ($this->amountSearchNeedles($amount) as $needle) {
            $quotedNeedle = preg_quote(trim($needle), '/');
            if ($quotedNeedle === '') {
                continue;
            }

            if (
                preg_match('/'.$quotedNeedle.'\s*(?:руб(?:\.|лей|ля)?|₽)/iu', $text) === 1
                || preg_match('/(?:стоим(?:ость|остью|ости)|цена|плата|вознагражден)[^\\d]{0,24}'.$quotedNeedle.'/iu', $text) === 1
            ) {
                return true;
            }
        }

        return false;
    }

    private function isSuspiciousAdministrativeContext(string $context): bool
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $context) ?? $context);

        foreach ([
            'для направления корреспонденции',
            'адрес места нахождения',
            'почтовый адрес',
            'а/я',
            'огрн',
            'инн',
            'свидетельство no',
            'реестровая запись',
            '800 775',
            'amulex.ru/lk',
            'линия бесплатной юридической помощи',
        ] as $marker) {
            if (str_contains($normalized, $marker)) {
                return true;
            }
        }

        return preg_match('/\b\d{6}\b/u', $normalized) === 1
            && preg_match('/(?:а\/я|адрес|корреспонденц|офис|переулок|улиц|г\.)/u', $normalized) === 1;
    }

    private function hasExplicitMoneyMarker(string $context): bool
    {
        return preg_match('/(?:стоим(?:ость)?|цена|в\s+размере|сумма\s+платы|плата\s+за|вознагражден|тариф|руб(?:\.|лей|ля)?|₽|\bр\.)/iu', $context) === 1;
    }

    private function isNonMonetaryAmountContext(string $context): bool
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $context) ?? $context);

        if (
            preg_match('/(?:п\.\s*\d+\s*)?ст\.\s*\d+\s*гк\s*рф/u', $normalized) === 1
            || preg_match('/гк\s+рф/u', $normalized) === 1
            || preg_match('/гражданского\s+кодекса/u', $normalized) === 1
        ) {
            return true;
        }

        if (
            preg_match('/\b\d+(?:[.,]\d+)?\s*%\s*стоимости\s+страхования/u', $normalized) === 1
            || preg_match('/\b\d+(?:[.,]\d+)?\s*%\s*страховой\s+премии/u', $normalized) === 1
            || preg_match('/сумма\s+возврата\s+стоимости\s+страхования/u', $normalized) === 1
        ) {
            return true;
        }

        if (
            preg_match('/кредитн(?:ый|ого)\s+лимит|лимит\s+кредитования|кредитования\s+на\s+сумму|сумма\s+займа|сумма\s+кредита|размер\s+займа|минимальн(?:ый|ого)\s+размер\s+транша|размер\s+транша|примерн(?:ый|ого)\s+размер\s+среднемесячного\s+платежа|\bтранш(?:а|ей|у)?\b|код\s+подтверждения/u', $normalized) === 1
        ) {
            return true;
        }

        if (
            preg_match('/размер\s+полной\s+стоимости\s+кредита|полная\s+стоимость(?:\s+потребительского)?\s+(?:займа|кредита)|в\s+денежном\s+выражени[ия]|годовых|сумма\s+предоставляемого\s+займа|страхова(?:я|ой)\s+сумм|страхов(?:ая|ой)\s+выплат|размер\s+страховых\s+выплат|на\s+дату\s+включения|срок\s+страхования|срок\s+действия\s+лицензии|территория\s+действия|количеств(?:о|а)\s+токенов/u', $normalized) === 1
        ) {
            return true;
        }

        return false;
    }

    private function isNonMonetaryAmountReference(string $text, int $offset, string $rawAmount, int $amount): bool
    {
        $matchedAmount = trim($rawAmount);
        if ($matchedAmount === '') {
            return false;
        }

        $before = mb_strcut($text, max(0, $offset - 180), min(180, $offset), 'UTF-8') ?: '';
        $after = mb_strcut($text, $offset + strlen($matchedAmount), 180, 'UTF-8') ?: '';
        $tightBefore = mb_strcut($text, max(0, $offset - 42), min(42, $offset), 'UTF-8') ?: '';
        $tightAfter = mb_strcut($text, $offset + strlen($matchedAmount), 54, 'UTF-8') ?: '';
        $before = mb_strtolower(preg_replace('/\s+/u', ' ', $before) ?? $before);
        $after = mb_strtolower(preg_replace('/\s+/u', ' ', $after) ?? $after);
        $tightBefore = mb_strtolower(preg_replace('/\s+/u', ' ', $tightBefore) ?? $tightBefore);
        $tightAfter = mb_strtolower(preg_replace('/\s+/u', ' ', $tightAfter) ?? $tightAfter);
        $context = trim($before.' '.$after);
        $tightContext = trim($tightBefore.' '.$tightAfter);
        $hasTightMoneyMarker = $this->hasExplicitMoneyMarker($tightContext);

        if (
            preg_match('/(?:п\.\s*\d+\s*)?ст\.\s*$/u', $before) === 1
            || preg_match('/^гк\s*рф/u', $after) === 1
            || preg_match('/(?:п\.\s*\d+\s*)?ст\.\s*\d+\s*гк\s*рф/u', $context) === 1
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

        if (
            preg_match('/^\s*(?:шт\.?|штук|единиц(?:а|ы)?|токен(?:ы|ов)?|дн(?:ей|я|ь)|%)/u', $after) === 1
            || preg_match('/количеств(?:о|а)\s+(?:токенов|единиц|штук)\s*$/u', $before) === 1
            || preg_match('/(?:^|\s)\d+\s*-\s*фз/u', $after) === 1
            || preg_match('/(?:^|\s)(?:гк\s*рф|фз|федеральн(?:ый|ого)\s+закон)/u', $after) === 1
        ) {
            return true;
        }

        if (
            preg_match('/кредитн(?:ый|ого)\s+лимит|лимит\s+кредитования|кредитования\s+на\s+сумму|сумма\s+займа|сумма\s+кредита|размер\s+займа|минимальн(?:ый|ого)\s+размер\s+транша|размер\s+транша|примерн(?:ый|ого)\s+размер\s+среднемесячного\s+платежа|\bтранш(?:а|ей|у)?\b|код\s+подтверждения/u', $context) === 1
            && ! $hasTightMoneyMarker
        ) {
            return true;
        }

        if (
            preg_match('/размер\s+полной\s+стоимости\s+кредита|полная\s+стоимость(?:\s+потребительского)?\s+(?:займа|кредита)|в\s+денежном\s+выражени[ия]|годовых|сумма\s+предоставляемого\s+займа|страхова(?:я|ой)\s+сумм|страхов(?:ая|ой)\s+выплат|размер\s+страховых\s+выплат|на\s+дату\s+включения|срок\s+страхования|срок\s+действия\s+лицензии|территория\s+действия|количеств(?:о|а)\s+токенов/u', $context) === 1
            && ! $hasTightMoneyMarker
        ) {
            return true;
        }

        if (
            $amount >= 1900
            && $amount <= 2100
            && preg_match('/\b\d{1,2}[.\-\/]\d{1,2}[.\-\/](?:19|20)\d{2}\b/u', $context) === 1
        ) {
            return true;
        }

        return false;
    }

    private function extractAmountLocalContext(string $context, int $amount): string
    {
        $normalized = str_replace("\u{00A0}", ' ', $context);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        foreach ($this->amountSearchNeedles($amount) as $needle) {
            $position = mb_stripos($normalized, $needle, 0, 'UTF-8');
            if (! is_int($position)) {
                continue;
            }

            $start = max(0, $position - 28);
            $length = mb_strlen($needle, 'UTF-8') + 84;

            return mb_strtolower(trim(mb_substr($normalized, $start, $length, 'UTF-8')), 'UTF-8');
        }

        return mb_strtolower(trim($normalized), 'UTF-8');
    }

    private function hasAdjacentNonMoneyMarker(string $context, int $amount): bool
    {
        $normalized = str_replace("\u{00A0}", ' ', $context);
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        foreach ($this->amountSearchNeedles($amount) as $needle) {
            $position = mb_stripos($normalized, $needle, 0, 'UTF-8');
            if (! is_int($position)) {
                continue;
            }

            $before = mb_strtolower(trim(mb_substr($normalized, max(0, $position - 30), min(30, $position), 'UTF-8')), 'UTF-8');
            $after = mb_strtolower(trim(mb_substr($normalized, $position + mb_strlen($needle, 'UTF-8'), 36, 'UTF-8')), 'UTF-8');

            if (
                preg_match('/^(?:[.,]\d{1,2})?\s*(?:шт\.?|штук|единиц(?:а|ы)?|токен(?:ы|ов)?|дн(?:ей|я|ь)|%)(?:\b|$)/u', $after) === 1
                || preg_match('/количеств(?:о|а)\s+(?:токенов|единиц|штук)\s*$/u', $before) === 1
                || preg_match('/(?:^|\s)(?:ст\.?\s*\d+\s*|фз\s*|гк\s*рф|федеральн(?:ый|ого)\s+закон)\s*$/u', $before) === 1
                || preg_match('/кредитн(?:ый|ого)\s+лимит|лимит\s+кредитования|кредитования\s+на\s+сумму|сумма\s+займа|сумма\s+кредита|размер\s+займа|минимальн(?:ый|ого)\s+размер\s+транша|размер\s+транша|примерн(?:ый|ого)\s+размер\s+среднемесячного\s+платежа|\bтранш(?:а|ей|у)?\b|код\s+подтверждения|срок\s+страхования|срок\s+действия\s+лицензии|территория\s+действия|количеств(?:о|а)\s+токенов/u', trim($before.' '.$after)) === 1
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function amountSearchNeedles(int $amount): array
    {
        return array_values(array_unique(array_filter([
            (string) $amount,
            number_format($amount, 0, '.', ' '),
            number_format($amount, 2, '.', ''),
            number_format($amount, 2, '.', ' '),
            number_format($amount, 2, ',', ''),
            number_format($amount, 2, ',', ' '),
        ], static fn (string $needle): bool => trim($needle) !== '')));
    }

    private function hasAmountNeedleInText(int $amount, string $text): bool
    {
        foreach ($this->amountSearchNeedles($amount) as $needle) {
            if ($needle !== '' && mb_stripos($text, $needle, 0, 'UTF-8') !== false) {
                return true;
            }
        }

        return false;
    }

    private function isGenericServiceLabel(string $label): bool
    {
        $normalized = mb_strtolower(trim($label));

        return in_array($normalized, [
            'дополнительная услуга',
            'услуга',
            'программа / доступ к сервису',
            'медицинская услуга',
            'юридическая услуга',
            'страхование',
            'программа страхования',
            'программа коллективного страхования',
        ], true);
    }

    private function isRefundableServiceSegment(string $segment): bool
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $segment) ?? $segment);

        foreach ($this->stopMarkers as $marker) {
            if (str_contains($normalized, $marker)) {
                return false;
            }
        }

        foreach ($this->positiveMarkers as $marker) {
            if (str_contains($normalized, $marker)) {
                return true;
            }
        }

        if (preg_match('/услуга\s+ооо/u', $normalized) === 1) {
            return true;
        }

        return false;
    }

    private function isDeclinedConsentSegment(string $segment): bool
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
            return preg_match('/\bя\s+не\s+соглас(?:ен|на)\s+получить\s+услуг/iu', $normalized) === 1;
        }

        if ($agreePosition === false) {
            return true;
        }

        if ($declinePosition === false) {
            return false;
        }

        return $declinePosition > $agreePosition;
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

                $window = mb_substr($text, max(0, $position - 4), mb_strlen($phrase) + 10);
                if (preg_match('/[●◉⬤☑✓✔✖✗✕×╳■◆]/u', $window) === 1) {
                    $selectedPosition = $position;
                }

                $searchOffset = $position + max(1, mb_strlen($phrase));
            }
        }

        return $selectedPosition;
    }

    private function extractServiceNameFromSegment(string $segment): string
    {
        if (preg_match('/ООО\s+[«"]ЭКОДИДЖИТАЛ[»"]/iu', $segment) === 1) {
            return 'Лицензионный ключ ООО «ЭКОДИДЖИТАЛ»';
        }

        if (preg_match('/ООО\s+[«"]ЮНИТИМ[»"]/iu', $segment) === 1) {
            return 'Дополнительная услуга ООО «ЮНИТИМ»';
        }

        if (preg_match('/Тариф(?:у|ному\s+плану)?\s+[«"]([^»"]+)[»"]/iu', $segment, $matches) === 1) {
            $label = trim((string) ($matches[1] ?? ''));
            if ($label !== '') {
                return 'Услуга по программе "'.$label.'"';
            }
        }

        if (preg_match('/cashmed\.ru/iu', $segment) === 1) {
            return 'Доступ к сервису cashmed.ru';
        }

        if (preg_match('/витамед/iu', $segment) === 1) {
            return 'Доступ к сервису ВитаМед';
        }

        $packageLabel = $this->extractPackageServiceLabel($segment);
        if ($packageLabel !== null) {
            return $packageLabel;
        }

        if (preg_match('/мой\s+доктор\s+онлайн/iu', $segment) === 1) {
            return 'Услуга по программе "Мой доктор онлайн"';
        }

        if (preg_match('/мой\s+психолог/iu', $segment) === 1) {
            return 'Услуга по программе "Мой психолог"';
        }

        if (preg_match('/по программе\s+коллективного\s+страхования/iu', $segment) === 1) {
            return 'Программа коллективного страхования';
        }

        if (preg_match('/по программе\s+страхования/iu', $segment) === 1) {
            return 'Программа страхования';
        }

        return match (true) {
            preg_match('/cashmed|витамед|лицензионн|лиценз/u', $segment) === 1 => 'Программа / доступ к сервису',
            preg_match('/кредитн.*рейтинг|eqscore|скоринг/u', $segment) === 1 => 'Кредитный рейтинг',
            preg_match('/юрид|еюс|chargeback/u', $segment) === 1 => 'Юридическая услуга',
            preg_match('/мед|телемед|доктор|психолог/u', $segment) === 1 => 'Медицинская услуга',
            preg_match('/страх|полис/u', $segment) === 1 => 'Страхование',
            default => 'Дополнительная услуга',
        };
    }

    private function extractServiceNameNearOffset(string $text, int $offset, string $fallbackSegment): string
    {
        if (
            preg_match('/дополнительн(?:ая|ые)\s+услуг/u', $fallbackSegment) === 1
            && preg_match('/по программе/u', $fallbackSegment) !== 1
        ) {
            return 'Дополнительная услуга';
        }

        $before = mb_strcut($text, max(0, $offset - 220), 220, 'UTF-8') ?: '';
        $after = mb_strcut($text, $offset, 220, 'UTF-8') ?: '';
        $window = $before.' '.$after;

        if (preg_match('/ООО\s+[«"]ЭКОДИДЖИТАЛ[»"]/iu', $window) === 1) {
            return 'Лицензионный ключ ООО «ЭКОДИДЖИТАЛ»';
        }

        if (preg_match('/cashmed\.ru/iu', $window) === 1) {
            return 'Доступ к сервису cashmed.ru';
        }

        if (preg_match('/витамед/iu', $window) === 1) {
            return 'Доступ к сервису ВитаМед';
        }

        $packageLabel = $this->extractPackageServiceLabel($window);
        if ($packageLabel !== null) {
            return $packageLabel;
        }

        $candidates = array_merge(
            $this->collectLabelCandidates($before, true),
            $this->collectLabelCandidates($after, false),
        );

        if ($candidates !== []) {
            usort($candidates, static fn (array $left, array $right): int => ($left['distance'] <=> $right['distance']));
            $best = $candidates[0]['label'] ?? null;
            if (is_string($best) && $best !== '') {
                return $best;
            }
        }

        return $this->extractServiceNameFromSegment($fallbackSegment);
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
     * @return list<array{label:string,distance:int}>
     */
    private function collectLabelCandidates(string $fragment, bool $isBefore): array
    {
        $candidates = [];
        $fragmentLength = strlen($fragment);

        if (preg_match_all('/ООО\s+[«"]ЮНИТИМ[»"]/iu', $fragment, $matches, PREG_OFFSET_CAPTURE) >= 1) {
            foreach ($matches[0] as $match) {
                $offset = (int) ($match[1] ?? 0);
                $candidates[] = [
                    'label' => 'Дополнительная услуга ООО «ЮНИТИМ»',
                    'distance' => $isBefore ? max(0, $fragmentLength - $offset) : $offset,
                ];
            }
        }

        foreach ([
            '/услуга\s+по\s+программе\s+[«"]([^»"]+)[»"]/iu',
            '/по программе\s+[«"]?([^"»\.\n]+)[»"]?/iu',
            '/Тариф(?:у|ному\s+плану)?\s+[«"]([^»"]+)[»"]/iu',
        ] as $pattern) {
            if (preg_match_all($pattern, $fragment, $matches, PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($matches[1] as $index => $match) {
                $label = trim((string) ($match[0] ?? ''));
                $offset = (int) ($matches[0][$index][1] ?? 0);

                if ($label === '') {
                    continue;
                }

                $candidates[] = [
                    'label' => 'Услуга по программе "'.$label.'"',
                    'distance' => $isBefore ? max(0, $fragmentLength - $offset) : $offset,
                ];
            }
        }

        return $candidates;
    }

    private function extractSentenceAroundOffset(string $text, int $offset): string
    {
        $start = max(0, $offset - 260);
        $window = substr($text, $start, 520);

        if (! is_string($window) || $window === '') {
            return $this->sliceByByteOffset($text, $offset, 140, 220);
        }

        $relativeOffset = max(0, $offset - $start);
        $before = substr($window, 0, $relativeOffset);
        $after = substr($window, $relativeOffset);

        $leftBoundary = 0;
        foreach (['.', ';', "\n"] as $delimiter) {
            $position = strrpos($before, $delimiter);
            if ($position !== false) {
                $leftBoundary = max($leftBoundary, $position + 1);
            }
        }

        $rightBoundary = strlen($window);
        foreach (['.', ';', "\n"] as $delimiter) {
            $position = strpos($after, $delimiter);
            if ($position !== false) {
                $rightBoundary = min($rightBoundary, $relativeOffset + $position + 1);
            }
        }

        $sentence = trim(substr($window, $leftBoundary, max(0, $rightBoundary - $leftBoundary)));

        return $sentence !== '' ? $sentence : $this->sliceByByteOffset($text, $offset, 140, 220);
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     */
    private function resolveSourceDocumentTypeForService(string $serviceType, array $documents, string $label): string
    {
        $labelLower = mb_strtolower($label);

        if ((str_contains($labelLower, 'сертификат') || str_contains($labelLower, 'витамед')) && $this->hasDocumentType($documents, 'service_certificate')) {
            return 'service_certificate';
        }

        if ($serviceType === 'insurance' && $this->hasAnyDocumentType($documents, ['insurance_policy', 'insurance_application', 'insurance_kid'])) {
            foreach (['insurance_application', 'insurance_kid', 'insurance_policy'] as $type) {
                if ($this->hasDocumentType($documents, $type)) {
                    return $type;
                }
            }
        }

        if ($serviceType === 'software' && $this->hasDocumentType($documents, 'software_license')) {
            return 'software_license';
        }

        if ($serviceType === 'medical' && $this->hasDocumentType($documents, 'medical_service_application')) {
            return 'medical_service_application';
        }

        if ($serviceType === 'legal' && $this->hasDocumentType($documents, 'legal_service_application')) {
            return 'legal_service_application';
        }

        if (in_array($serviceType, ['medical', 'legal', 'service', 'credit_score'], true) && $this->hasDocumentType($documents, 'additional_services_statement')) {
            return 'additional_services_statement';
        }

        if ($this->hasSupportingDocuments($documents)) {
            foreach ([
                'additional_services_statement',
                'insurance_application',
                'insurance_kid',
                'insurance_policy',
                'medical_service_application',
                'legal_service_application',
                'software_license',
                'service_certificate',
                'payment_receipt',
                'receipt',
                'screen_or_account_summary',
            ] as $type) {
                if ($this->hasDocumentType($documents, $type)) {
                    return $type;
                }
            }
        }

        return $this->hasAnyDocumentType($documents, ['loan_contract', 'mortgage_contract', 'credit_contract'])
            ? ($this->hasDocumentType($documents, 'mortgage_contract')
                ? 'mortgage_contract'
                : ($this->hasDocumentType($documents, 'credit_contract') ? 'credit_contract' : 'loan_contract'))
            : 'unknown';
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     */
    private function resolveSourceDocumentTypeForSegment(string $segment, array $documents, string $serviceType): string
    {
        $segmentLower = mb_strtolower($segment);

        return match (true) {
            str_contains($segmentLower, 'заявление о предоставлении дополнительных услуг')
                || str_contains($segmentLower, 'добровольное оформление дополнительной услуги') => 'additional_services_statement',
            str_contains($segmentLower, 'ключевой информационный документ')
                || str_contains($segmentLower, 'кид') => 'insurance_kid',
            str_contains($segmentLower, 'заявление о включении в договор страхования')
                || str_contains($segmentLower, 'заявление на страхование') => 'insurance_application',
            str_contains($segmentLower, 'заявление на оказание дистанционных информационных услуг медицинского характера') => 'medical_service_application',
            str_contains($segmentLower, 'заявление на получение консультационно-юридических услуг') => 'legal_service_application',
            str_contains($segmentLower, 'полис')
                || str_contains($segmentLower, 'договор страхования')
                || ($serviceType === 'insurance' && $this->hasAnyDocumentType($documents, ['insurance_policy', 'insurance_application', 'insurance_kid'])) => $this->hasDocumentType($documents, 'insurance_application')
                    ? 'insurance_application'
                    : ($this->hasDocumentType($documents, 'insurance_kid') ? 'insurance_kid' : 'insurance_policy'),
            str_contains($segmentLower, 'лицензионный ключ')
                || str_contains($segmentLower, 'лицензионного ключа')
                || str_contains($segmentLower, 'лицензионн')
                || str_contains($segmentLower, 'cashmed')
                || str_contains($segmentLower, 'витамед')
                || ($serviceType === 'software' && $this->hasDocumentType($documents, 'software_license')) => 'software_license',
            $serviceType === 'medical' && $this->hasDocumentType($documents, 'medical_service_application') => 'medical_service_application',
            $serviceType === 'legal' && $this->hasDocumentType($documents, 'legal_service_application') => 'legal_service_application',
            str_contains($segmentLower, 'сертификат')
                && ($this->hasDocumentType($documents, 'service_certificate') || ! $this->hasDocumentType($documents, 'software_license')) => 'service_certificate',
            $serviceType === 'software' && $this->hasDocumentType($documents, 'service_certificate') => 'service_certificate',
            str_contains($segmentLower, 'сертификат') => 'service_certificate',
            str_contains($segmentLower, 'подтверждение платежа')
                || str_contains($segmentLower, 'payment_receipt') => 'payment_receipt',
            str_contains($segmentLower, 'квитанц')
                || str_contains($segmentLower, 'чек')
                || str_contains($segmentLower, 'выписк') => 'receipt',
            str_contains($segmentLower, 'пополнение')
                || str_contains($segmentLower, 'выплата по претензии')
                || str_contains($segmentLower, 'возврат по реестрам') => 'screen_or_account_summary',
            $this->hasDocumentType($documents, 'additional_services_statement') => 'additional_services_statement',
            $this->hasDocumentType($documents, 'mortgage_contract') => 'mortgage_contract',
            $this->hasDocumentType($documents, 'credit_contract') => 'credit_contract',
            $this->hasDocumentType($documents, 'loan_contract') => 'loan_contract',
            default => 'unknown',
        };
    }

    /**
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $services
     */
    private function hasServiceWithAmount(array $services, int $amount): bool
    {
        foreach ($services as $service) {
            if ((int) ($service['amount'] ?? 0) === $amount) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     */
    private function resolveSourceFileName(array $documents, string $type): ?string
    {
        foreach ($documents as $document) {
            if (($document['type'] ?? null) === $type) {
                return $document['source_file_name'] ?? null;
            }
        }

        return $documents[0]['source_file_name'] ?? null;
    }

    private function mapServiceType(?string $category, string $label): string
    {
        $haystack = mb_strtolower(trim(($category ?? '').' '.$label));

        return match (true) {
            str_contains($haystack, 'insurance') || str_contains($haystack, 'страх') || str_contains($haystack, 'полис') => 'insurance',
            str_contains($haystack, 'credit_score') || str_contains($haystack, 'кредитный рейтинг') || str_contains($haystack, 'eqscore') => 'credit_score',
            str_contains($haystack, 'legal') || str_contains($haystack, 'юрид') || str_contains($haystack, 'юрист') || str_contains($haystack, 'еюс') || str_contains($haystack, 'chargeback') => 'legal',
            str_contains($haystack, 'medical') || str_contains($haystack, 'health') || str_contains($haystack, 'доктор') || str_contains($haystack, 'психолог') || str_contains($haystack, 'телемед') => 'medical',
            str_contains($haystack, 'software') || str_contains($haystack, 'software_access') || str_contains($haystack, 'лиценз') || str_contains($haystack, 'cashmed') || str_contains($haystack, 'витамед') || str_contains($haystack, 'unisafe') || str_contains($haystack, 'антивор') || str_contains($haystack, 'clickservice') || str_contains($haystack, 'velstar') || str_contains($haystack, 'пакет "') => 'software',
            str_contains($haystack, 'service') || str_contains($haystack, 'дополнительн') || str_contains($haystack, 'сервис') || str_contains($haystack, 'подписк') => 'service',
            default => 'unknown_refundable',
        };
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @param  array<string, mixed>  $analysisPayload
     * @return 'mortgage_credit'|'consumer_credit'|'mfo_loan'
     */
    private function resolveContractFamily(array $documents, string $text, array $analysisPayload): string
    {
        $haystack = mb_strtolower(trim(implode(' ', array_filter([
            $text,
            is_string($analysisPayload['document_type'] ?? null) ? (string) $analysisPayload['document_type'] : null,
            is_string($analysisPayload['documentType'] ?? null) ? (string) $analysisPayload['documentType'] : null,
            is_string($analysisPayload['company_name'] ?? null) ? (string) $analysisPayload['company_name'] : null,
            is_string($analysisPayload['summary'] ?? null) ? (string) $analysisPayload['summary'] : null,
            is_string($analysisPayload['contract_family'] ?? null) ? (string) $analysisPayload['contract_family'] : null,
            is_string($analysisPayload['company']['name'] ?? null) ? (string) $analysisPayload['company']['name'] : null,
            implode(' ', array_map(
                static fn (array $document): string => (string) ($document['type'] ?? ''),
                $documents
            )),
        ]))), 'UTF-8');

        return match (true) {
            $this->hasDocumentType($documents, 'mortgage_contract')
                || preg_match('/ипотек|mortgage|закладн|залог\s+недвиж/u', $haystack) === 1 => 'mortgage_credit',
            preg_match('/\bmfo_loan\b|\bмкк\b|\bмфк\b|\bмфо\b|микрозайм|микрокредит/u', $haystack) === 1 => 'mfo_loan',
            default => 'consumer_credit',
        };
    }

    /**
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    private function extractInsuranceItems(string $text, array $analysisPayload, array $documents, array $services, string $contractFamily): array
    {
        $items = $this->insuranceItemsFromServices($services, $text, $contractFamily);

        if ($contractFamily === 'mortgage_credit') {
            $items = $this->mergeInsuranceItems(
                $items,
                $this->extractMortgageInsuranceItems($text, $documents, $contractFamily)
            );
        }

        return $this->normalizeInsuranceItems($items, $services, $contractFamily);
    }

    /**
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    private function insuranceItemsFromServices(array $services, string $text, string $contractFamily): array
    {
        $items = [];

        foreach ($services as $service) {
            $type = trim((string) ($service['type'] ?? ''));
            $sourceDocumentType = trim((string) ($service['source_document_type'] ?? ''));
            if (
                $type !== 'insurance'
                && ! in_array($sourceDocumentType, ['insurance_policy', 'insurance_application', 'insurance_kid'], true)
            ) {
                continue;
            }

            $name = trim((string) ($service['name'] ?? ''));
            $amount = (int) ($service['amount'] ?? 0);
            if ($amount <= 0) {
                continue;
            }

            $evidenceSpan = $this->serviceEvidenceText($service, $text);
            $insuranceType = $this->resolveInsuranceType($name.' '.$evidenceSpan);
            $mandatoryStatus = $this->resolveInsuranceMandatoryStatus($contractFamily, $insuranceType, $name.' '.$evidenceSpan);
            $item = [
                'type' => 'insurance',
                'name' => $name !== '' ? $name : 'Страхование',
                'amount' => $amount,
                'amount_type' => $this->resolveInsuranceAmountType($name.' '.$evidenceSpan),
                'insurance_type' => $insuranceType,
                'mandatory_status' => $mandatoryStatus,
                'contract_family' => $contractFamily,
                'source_document_type' => $sourceDocumentType !== '' ? $sourceDocumentType : 'insurance_policy',
                'source_file_name' => $service['source_file_name'] ?? null,
                'evidence_span' => $evidenceSpan,
                'include_reason' => $mandatoryStatus === 'optional'
                    ? 'optional_insurance_price_with_explicit_service_cost'
                    : 'explicit_insurance_price_with_source_context',
                'refundable_candidate' => $amount > 0,
                'confidence' => $this->normalizeConfidence((float) ($service['confidence'] ?? 0.9)),
            ];

            $items = $this->mergeInsuranceItems($items, [$item]);
        }

        return $items;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @return list<array<string, mixed>>
     */
    private function extractMortgageInsuranceItems(string $text, array $documents, string $contractFamily): array
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
        if ($normalized === '') {
            return [];
        }

        $items = [];
        $pattern = '/Сумма платежа:\s*([\d\s]+(?:[.,]\d+)?)\s*руб\.?,\s*назначение платежа:\s*(.+?)(?=(?:Прошу\s+перевести\s+страховую\s+премию|Сумма платежа:|Получатель\s+[А-ЯA-Z]|Оставшуюся часть Кредита|Я подтверждаю|Я извещен|$))/iu';

        if (preg_match_all($pattern, $normalized, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
            return [];
        }

        foreach ($matches as $match) {
            $amount = $this->parseAmount((string) ($match[1][0] ?? ''));
            $description = trim((string) ($match[2][0] ?? ''));
            $fullMatch = trim((string) ($match[0][0] ?? ''));
            $offset = (int) ($match[0][1] ?? 0);

            if ($amount <= 0 || $description === '') {
                continue;
            }

            $name = $this->extractMortgageInsuranceProgramLabel($description);
            $evidenceSpan = $this->resolveMortgageInsuranceEvidenceSpan($normalized, $offset, $fullMatch);
            $insuranceType = $this->resolveInsuranceType($name.' '.$description.' '.$evidenceSpan);
            $mandatoryStatus = $this->resolveInsuranceMandatoryStatus(
                $contractFamily,
                $insuranceType,
                $name.' '.$description.' '.$evidenceSpan
            );
            $refundableCandidate = $this->isRefundableMortgageInsuranceItem($name, $description, $mandatoryStatus, $insuranceType);

            $items[] = [
                'type' => 'insurance',
                'name' => $name,
                'amount' => $amount,
                'amount_type' => 'insurance_premium',
                'insurance_type' => $insuranceType,
                'mandatory_status' => $mandatoryStatus,
                'contract_family' => $contractFamily,
                'source_document_type' => 'mortgage_contract',
                'source_file_name' => $this->resolveSourceFileName($documents, 'mortgage_contract'),
                'evidence_span' => $evidenceSpan !== '' ? $evidenceSpan : $fullMatch,
                'include_reason' => $refundableCandidate
                    ? 'optional_mortgage_insurance_program'
                    : 'mortgage_insurance_item_recorded_for_classification',
                'refundable_candidate' => $refundableCandidate,
                'confidence' => $this->normalizeConfidence($refundableCandidate ? 0.97 : 0.9),
            ];
        }

        return $items;
    }

    private function extractMortgageInsuranceProgramLabel(string $description): string
    {
        if (preg_match('/по программе\s+(.+?)(?:НДС не облагается|$)/iu', $description, $matches) === 1) {
            $label = trim((string) ($matches[1] ?? ''));
        } else {
            $label = trim($description);
        }

        $label = preg_replace('/\s+/u', ' ', $label) ?? $label;
        $label = trim($label, " \t\n\r\0\x0B,.;:-");

        return match (true) {
            preg_match('/расширенн.*полис/iu', $label) === 1 => 'Расширенный полис страхования',
            preg_match('/будь\s+здоров/iu', $label) === 1 => 'Будь здоров!',
            preg_match('/альфазащитник/iu', $label) === 1 => 'АльфаЗащитник',
            preg_match('/забота\s+о\s+здоровье/iu', $label) === 1 => 'Забота о здоровье',
            default => $label !== '' ? $label : 'Страхование',
        };
    }

    private function resolveMortgageInsuranceEvidenceSpan(string $text, int $offset, string $fallback): string
    {
        $before = mb_strcut($text, max(0, $offset - 280), min(280, $offset), 'UTF-8') ?: '';
        $before = trim($before);
        if ($before === '') {
            return $fallback;
        }

        $sentences = preg_split('/(?<=[.!?])\s+/u', $before) ?: [];
        $lastSentence = trim((string) end($sentences));
        if ($lastSentence === '') {
            return $fallback;
        }

        return trim($lastSentence.' '.$fallback);
    }

    private function isRefundableMortgageInsuranceItem(
        string $label,
        string $description,
        string $mandatoryStatus,
        string $insuranceType,
    ): bool {
        $haystack = mb_strtolower($label.' '.$description, 'UTF-8');

        foreach ($this->mortgageOptionalProgramMarkers as $marker) {
            if (str_contains($haystack, $marker)) {
                return true;
            }
        }

        if (str_contains($haystack, 'страхование имущества') && ! str_contains($haystack, 'расширенн')) {
            return false;
        }

        if (str_contains($haystack, 'страхование жизни и здоровья') && str_contains($haystack, 'базов')) {
            return false;
        }

        if ($mandatoryStatus === 'optional' && $insuranceType !== 'property') {
            return true;
        }

        return false;
    }

    /**
     * @param  list<array<string, mixed>>  $insuranceItems
     * @param  list<array<string, mixed>>  $services
     * @return list<array<string, mixed>>
     */
    private function normalizeInsuranceItems(array $insuranceItems, array $services, string $contractFamily): array
    {
        $normalized = $insuranceItems;

        foreach ($services as $service) {
            $type = trim((string) ($service['type'] ?? ''));
            if ($type !== 'insurance') {
                continue;
            }

            $normalized = $this->mergeInsuranceItems($normalized, [[
                'type' => 'insurance',
                'name' => trim((string) ($service['name'] ?? '')),
                'amount' => (int) ($service['amount'] ?? 0),
                'amount_type' => (string) ($service['amount_type'] ?? 'insurance_premium'),
                'insurance_type' => (string) ($service['insurance_type'] ?? $this->resolveInsuranceType((string) ($service['name'] ?? ''))),
                'mandatory_status' => (string) ($service['mandatory_status'] ?? 'unknown'),
                'contract_family' => $contractFamily,
                'source_document_type' => (string) ($service['source_document_type'] ?? 'insurance_policy'),
                'source_file_name' => $service['source_file_name'] ?? null,
                'evidence_span' => (string) ($service['evidence_span'] ?? $service['evidence_text'] ?? ''),
                'include_reason' => (string) ($service['include_reason'] ?? 'explicit_insurance_price_with_source_context'),
                'refundable_candidate' => true,
                'confidence' => (float) ($service['confidence'] ?? 0.9),
            ]]);
        }

        usort($normalized, static function (array $left, array $right): int {
            $amountCompare = ((int) ($right['amount'] ?? 0)) <=> ((int) ($left['amount'] ?? 0));
            if ($amountCompare !== 0) {
                return $amountCompare;
            }

            return mb_strtolower((string) ($left['name'] ?? ''), 'UTF-8') <=> mb_strtolower((string) ($right['name'] ?? ''), 'UTF-8');
        });

        return array_values($normalized);
    }

    /**
     * @param  list<array<string, mixed>>  $base
     * @param  list<array<string, mixed>>  $incoming
     * @return list<array<string, mixed>>
     */
    private function mergeInsuranceItems(array $base, array $incoming): array
    {
        $items = $base;

        foreach ($incoming as $candidate) {
            $candidateAmount = (int) ($candidate['amount'] ?? 0);
            if ($candidateAmount <= 0) {
                continue;
            }

            $candidateKey = $this->normalizeServiceNameForSemanticDedup((string) ($candidate['name'] ?? '')).'|'.$candidateAmount;
            $merged = false;

            foreach ($items as $index => $existing) {
                $existingKey = $this->normalizeServiceNameForSemanticDedup((string) ($existing['name'] ?? '')).'|'.(int) ($existing['amount'] ?? 0);
                if ($existingKey !== $candidateKey) {
                    continue;
                }

                $mergedItem = array_merge($existing, array_filter(
                    $candidate,
                    static fn (mixed $value): bool => $value !== null && $value !== ''
                ));
                if (($existing['mandatory_status'] ?? 'unknown') !== 'unknown' && ($candidate['mandatory_status'] ?? 'unknown') === 'unknown') {
                    $mergedItem['mandatory_status'] = $existing['mandatory_status'];
                }
                if (mb_strlen((string) ($existing['evidence_span'] ?? ''), 'UTF-8') > mb_strlen((string) ($candidate['evidence_span'] ?? ''), 'UTF-8')) {
                    $mergedItem['evidence_span'] = $existing['evidence_span'];
                }
                if ((float) ($existing['confidence'] ?? 0.0) > (float) ($candidate['confidence'] ?? 0.0)) {
                    $mergedItem['confidence'] = $existing['confidence'];
                }
                $items[$index] = $mergedItem;

                $merged = true;
                break;
            }

            if (! $merged) {
                $items[] = $candidate;
            }
        }

        return array_values($items);
    }

    /**
     * @param  list<array<string, mixed>>  $insuranceItems
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @return list<array<string, mixed>>
     */
    private function refundableServicesFromInsuranceItems(array $insuranceItems, array $documents, string $contractFamily): array
    {
        $services = [];

        foreach ($insuranceItems as $item) {
            if (! (bool) ($item['refundable_candidate'] ?? false)) {
                continue;
            }

            $name = trim((string) ($item['name'] ?? ''));
            $amount = (int) ($item['amount'] ?? 0);
            if ($name === '' || $amount <= 0) {
                continue;
            }

            $sourceDocumentType = trim((string) ($item['source_document_type'] ?? 'insurance_policy'));
            $services[] = [
                'type' => 'insurance',
                'name' => $name,
                'amount' => $amount,
                'amount_type' => (string) ($item['amount_type'] ?? 'insurance_premium'),
                'service_type' => 'insurance',
                'contract_family' => $contractFamily,
                'insurance_type' => (string) ($item['insurance_type'] ?? 'other'),
                'mandatory_status' => (string) ($item['mandatory_status'] ?? 'unknown'),
                'source_document_type' => $sourceDocumentType,
                'source_file_name' => $item['source_file_name'] ?? $this->resolveSourceFileName($documents, $sourceDocumentType),
                'evidence_text' => (string) ($item['evidence_span'] ?? ''),
                'evidence_span' => (string) ($item['evidence_span'] ?? ''),
                'include_reason' => (string) ($item['include_reason'] ?? 'explicit_insurance_price_with_source_context'),
                'confidence' => $this->normalizeConfidence((float) ($item['confidence'] ?? 0.92)),
            ];
        }

        return $services;
    }

    /**
     * @param  list<array<string, mixed>>  $services
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @param  list<array<string, mixed>>  $insuranceItems
     * @return list<array<string, mixed>>
     */
    private function decorateServices(array $services, string $text, array $documents, string $contractFamily, array $insuranceItems): array
    {
        $decorated = [];

        foreach ($services as $service) {
            $type = trim((string) ($service['type'] ?? 'unknown_refundable'));
            $name = trim((string) ($service['name'] ?? ''));
            $amount = (int) ($service['amount'] ?? 0);
            if ($name === '' || $amount <= 0) {
                continue;
            }

            $evidenceSpan = $this->serviceEvidenceText($service, $text);
            $matchedInsuranceItem = $this->matchInsuranceItemForService($service, $insuranceItems);
            if (
                is_array($matchedInsuranceItem)
                && mb_strlen((string) ($matchedInsuranceItem['evidence_span'] ?? ''), 'UTF-8') > mb_strlen($evidenceSpan, 'UTF-8')
            ) {
                $evidenceSpan = (string) ($matchedInsuranceItem['evidence_span'] ?? '');
            }
            $insuranceType = $matchedInsuranceItem['insurance_type'] ?? null;
            $mandatoryStatus = $matchedInsuranceItem['mandatory_status'] ?? null;

            if ($type === 'insurance') {
                $insuranceType = is_string($insuranceType) && $insuranceType !== ''
                    ? $insuranceType
                    : $this->resolveInsuranceType($name.' '.$evidenceSpan);
                $mandatoryStatus = is_string($mandatoryStatus) && $mandatoryStatus !== ''
                    ? $mandatoryStatus
                    : $this->resolveInsuranceMandatoryStatus($contractFamily, $insuranceType, $name.' '.$evidenceSpan);
            }

            $decorated[] = array_merge($service, [
                'amount_type' => (string) ($service['amount_type'] ?? $this->resolveExplicitAmountType($type, $evidenceSpan, $name)),
                'service_type' => (string) ($service['service_type'] ?? $this->resolveServiceTypeLabel($type)),
                'contract_family' => $contractFamily,
                'insurance_type' => $type === 'insurance' ? ($insuranceType ?? 'other') : null,
                'mandatory_status' => $type === 'insurance' ? ($mandatoryStatus ?? 'unknown') : null,
                'evidence_text' => $evidenceSpan,
                'evidence_span' => mb_strlen((string) ($service['evidence_span'] ?? ''), 'UTF-8') > mb_strlen($evidenceSpan, 'UTF-8')
                    ? (string) $service['evidence_span']
                    : $evidenceSpan,
                'include_reason' => (string) ($service['include_reason'] ?? $this->resolveServiceIncludeReason($type, $service, $documents)),
            ]);
        }

        return array_values($decorated);
    }

    /**
     * @param  list<array<string, mixed>>  $insuranceItems
     * @return array<string, mixed>|null
     */
    private function matchInsuranceItemForService(array $service, array $insuranceItems): ?array
    {
        $amount = (int) ($service['amount'] ?? 0);
        $normalizedName = $this->normalizeServiceNameForSemanticDedup((string) ($service['name'] ?? ''));

        foreach ($insuranceItems as $item) {
            if ((int) ($item['amount'] ?? 0) !== $amount) {
                continue;
            }

            $itemName = $this->normalizeServiceNameForSemanticDedup((string) ($item['name'] ?? ''));
            if ($itemName === $normalizedName || $normalizedName === 'страхование') {
                return $item;
            }
        }

        return null;
    }

    private function serviceEvidenceText(array $service, string $text): string
    {
        $evidence = trim((string) ($service['evidence_span'] ?? $service['evidence_text'] ?? ''));
        $type = trim((string) ($service['type'] ?? ''));

        if (
            $evidence !== ''
            && ! (
                $type === 'insurance'
                && trim($text) !== ''
                && ! $this->insuranceEvidenceContainsMandatoryOrOptionalMarkers($evidence)
            )
        ) {
            return $evidence;
        }

        $amount = (int) ($service['amount'] ?? 0);
        if ($amount <= 0 || trim($text) === '') {
            return $evidence;
        }

        foreach ($this->amountSearchNeedles($amount) as $needle) {
            $position = mb_stripos($text, $needle, 0, 'UTF-8');
            if (! is_int($position)) {
                continue;
            }

            if ($type === 'insurance') {
                return trim($this->sliceByByteOffset($text, $position, 220, 460));
            }

            return $this->extractSentenceAroundOffset($text, $position);
        }

        return $evidence;
    }

    private function insuranceEvidenceContainsMandatoryOrOptionalMarkers(string $evidence): bool
    {
        $normalized = mb_strtolower(trim($evidence), 'UTF-8');

        foreach (array_merge(
            $this->mandatoryInsuranceMarkers,
            $this->optionalInsuranceMarkers,
            $this->optionalDiscountInsuranceMarkers
        ) as $marker) {
            if (str_contains($normalized, $marker)) {
                return true;
            }
        }

        return false;
    }

    private function resolveServiceIncludeReason(string $type, array $service, array $documents): string
    {
        $sourceDocumentType = trim((string) ($service['source_document_type'] ?? ''));

        return match (true) {
            $sourceDocumentType === 'additional_services_statement' => 'additional_services_statement_price_row',
            $type === 'software' => 'license_or_certificate_price_row',
            $type === 'insurance' => 'explicit_insurance_price_with_source_context',
            in_array($sourceDocumentType, $this->trustedServiceDocumentTypes(), true) => 'trusted_supporting_document_price_row',
            $this->hasAnyDocumentType($documents, ['receipt', 'payment_receipt']) => 'confirmed_by_payment_document',
            default => 'service_price_with_positive_local_context',
        };
    }

    private function resolveExplicitAmountType(string $type, string $context, string $label): string
    {
        $normalized = mb_strtolower(trim($label.' '.$context), 'UTF-8');

        return match (true) {
            $type === 'insurance' => $this->resolveInsuranceAmountType($normalized),
            $type === 'software' => 'license_price',
            preg_match('/тариф|тарифн|пакет/u', $normalized) === 1 => 'tariff_price',
            default => 'service_price',
        };
    }

    private function resolveInsuranceAmountType(string $context): string
    {
        $normalized = mb_strtolower(trim($context), 'UTF-8');

        return match (true) {
            preg_match('/страхова(?:я|ой)\s+сумм|размер\s+страховых\s+выплат|страхов(?:ая|ой)\s+выплат/u', $normalized) === 1 => 'insurance_sum',
            preg_match('/страхова(?:я|ой)\s+прем/u', $normalized) === 1 => 'insurance_premium',
            default => 'insurance_premium',
        };
    }

    private function resolveServiceTypeLabel(string $type): string
    {
        return match ($type) {
            'insurance' => 'insurance',
            'software' => 'software_license',
            'medical' => 'medical_service',
            'legal' => 'legal_service',
            'credit_score' => 'credit_score_service',
            default => 'additional_service',
        };
    }

    /**
     * @return 'property'|'life_health'|'other'
     */
    private function resolveInsuranceType(string $context): string
    {
        $normalized = mb_strtolower(trim($context), 'UTF-8');

        return match (true) {
            preg_match('/страховани[ея]\s+имуществ|имуществ[ао]|недвижимост|предмет[а]? ипотеки|конструктивных элементов/u', $normalized) === 1 => 'property',
            preg_match('/жизн|здоров|несчастн|болезн|телесн|травм/u', $normalized) === 1 => 'life_health',
            default => 'other',
        };
    }

    /**
     * @return 'mandatory'|'optional'|'unknown'
     */
    private function resolveInsuranceMandatoryStatus(string $contractFamily, string $insuranceType, string $context): string
    {
        $normalized = mb_strtolower(trim($context), 'UTF-8');

        foreach ($this->mandatoryInsuranceMarkers as $marker) {
            if (str_contains($normalized, $marker)) {
                return 'mandatory';
            }
        }

        foreach ($this->optionalInsuranceMarkers as $marker) {
            if (str_contains($normalized, $marker)) {
                return 'optional';
            }
        }

        foreach ($this->optionalDiscountInsuranceMarkers as $marker) {
            if (str_contains($normalized, $marker)) {
                return 'optional';
            }
        }

        if ($contractFamily === 'mortgage_credit' && $insuranceType === 'property') {
            return 'unknown';
        }

        return 'unknown';
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     */
    private function hasSupportingDocuments(array $documents): bool
    {
        foreach ($documents as $document) {
            if (in_array($document['type'] ?? null, [
                ...$this->trustedServiceDocumentTypes(),
                'insurance_claim',
                'screen_or_account_summary',
                'rejection_form',
            ], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     */
    private function hasOnlyLoanDocuments(array $documents): bool
    {
        if ($documents === []) {
            return false;
        }

        foreach ($documents as $document) {
            if (! in_array($document['type'] ?? null, ['loan_contract', 'mortgage_contract', 'credit_contract', 'unknown'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     */
    private function hasDocumentType(array $documents, string $type): bool
    {
        foreach ($documents as $document) {
            if (($document['type'] ?? null) === $type) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @param  list<string>  $types
     */
    private function hasAnyDocumentType(array $documents, array $types): bool
    {
        foreach ($types as $type) {
            if ($this->hasDocumentType($documents, $type)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function trustedServiceDocumentTypes(): array
    {
        return [
            'additional_services_statement',
            'insurance_policy',
            'insurance_application',
            'insurance_kid',
            'software_license',
            'service_certificate',
            'medical_service_application',
            'legal_service_application',
            'payment_receipt',
            'receipt',
        ];
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $services
     * @param  list<string>  $documentLevelStops
     */
    private function resolvePaidServicesPresent(array $documents, array $services, int $strict, array $documentLevelStops): bool
    {
        if ($services !== [] || $strict > 0) {
            return true;
        }

        if ($this->hasSupportingDocuments($documents)) {
            return true;
        }

        if (
            in_array('loan_contract_services_not_applicable', $documentLevelStops, true)
            || in_array('loan_contract_not_linked_to_other_contracts', $documentLevelStops, true)
            || in_array('services_are_free', $documentLevelStops, true)
        ) {
            return false;
        }

        return false;
    }

    /**
     * @param  list<array{type:string,source_file_name:?string,role_key:?string}>  $documents
     * @return list<string>
     */
    private function documentLevelStops(array $documents, string $text): array
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $text) ?? $text);
        $stops = [];

        if ($this->hasAnyDocumentType($documents, ['loan_contract', 'mortgage_contract', 'credit_contract'])) {
            if (
                preg_match('/(?:\bп\.?\s*15\b|\b15\b)[\s\S]{0,900}оказываем(?:ые|ая)\s+услуг[аиы][\s\S]{0,900}не\s+применимо/u', $normalized) === 1
                || preg_match('/услуги\s+за\s+отдельную\s+плату\s+не\s+указаны/u', $normalized) === 1
                || preg_match('/дополнительные\s+услуги\s+отсутствуют/u', $normalized) === 1
            ) {
                $stops[] = 'loan_contract_services_not_applicable';
            }

            if (
                preg_match('/не\s+связан[ао]?\s+с\s+заключением\s+других\s+договор/u', $normalized) === 1
                || preg_match('/в\s+том\s+числе\s+страхов(?:ых|ого)?/u', $normalized) === 1
            ) {
                $stops[] = 'loan_contract_not_linked_to_other_contracts';
            }
        }

        if (preg_match('/бесплатн(?:о|ая|ые)|без\s+взимания\s+платы/u', $normalized) === 1) {
            $stops[] = 'services_are_free';
        }

        return array_values(array_unique($stops));
    }

    /**
     * @param  list<array{type:string,name:string,amount:int,source_document_type:string,source_file_name:?string,confidence:float}>  $services
     */
    private function hasServiceType(array $services, string $type): bool
    {
        foreach ($services as $service) {
            if (($service['type'] ?? null) === $type) {
                return true;
            }
        }

        return false;
    }

    private function sliceByByteOffset(string $text, int $offset, int $backtrack, int $length): string
    {
        $start = max(0, $offset - $backtrack);

        return mb_strcut($text, $start, $length, 'UTF-8') ?: '';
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

    private function normalizeConfidence(float $value): float
    {
        return max(0.0, min(0.99, round($value, 2)));
    }
}
