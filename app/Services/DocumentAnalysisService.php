<?php

namespace App\Services;

use App\Data\AnalysisResult;
use DateTimeImmutable;
use Illuminate\Support\Str;

class DocumentAnalysisService
{
    public const VERSION = '2026.04.17-v7';

    /**
     * @var array<string, array{label:string, patterns:list<string>}>
     */
    private array $serviceMap = [
        'insurance' => [
            'label' => 'Страхование',
            'patterns' => ['страхов', 'страховой'],
        ],
        'notifications' => [
            'label' => 'Уведомления',
            'patterns' => ['смс', 'sms', 'уведомл'],
        ],
        'subscription' => [
            'label' => 'Подписка',
            'patterns' => ['подписк', 'абонент', 'будь в курсе'],
        ],
        'legal_support' => [
            'label' => 'Юридический сервис',
            'patterns' => ['юридическ', 'правов', 'amulex', 'забота от соседа', 'национальная юридическая служба'],
        ],
        'partner_service' => [
            'label' => 'Партнёрская услуга',
            'patterns' => ['партнер', 'партнёр', 'сервис сопровожд', 'дополнительн', 'velstar', 'клик it', 'clickservice'],
        ],
        'telemedicine' => [
            'label' => 'Телемедицина',
            'patterns' => ['телемед', 'медицинск', 'онлайн-доктор', 'электронный доктор', 'витамед', 'call4life', 'cashmed'],
        ],
        'software_access' => [
            'label' => 'Лицензия / ПО',
            'patterns' => ['лицензион', 'лиценз', 'программн', 'cashmed', 'clickservice', 'velstar', 'витамед'],
        ],
    ];

    public function __construct(
        private readonly DomainResolutionService $domainResolver,
        private readonly BrandRefundProfileService $brandProfileService,
        private readonly TemplateStrategyResolverService $templateStrategyResolver,
        private readonly CorpusKnowledgeService $corpusKnowledge,
        private readonly CoolingPeriodCalculator $coolingPeriodCalculator,
    ) {
    }

    public function analyze(string $text): AnalysisResult
    {
        $normalized = trim(preg_replace('/\s+/u', ' ', $text) ?? '');

        if ($normalized === '') {
            return AnalysisResult::empty(self::VERSION);
        }

        $documentType = $this->detectDocumentType($normalized);
        $contractNumber = $this->extractContractNumber($normalized);
        $contractDate = $this->extractContractDate($normalized);
        $coolingPeriod = $this->coolingPeriodCalculator->calculate($contractDate);
        $organizations = $this->extractOrganizations($normalized);
        $amounts = $this->extractAmounts($normalized);
        $serviceAmounts = $this->extractServiceAmounts($normalized);
        $knownSiteMatches = $this->detectKnownSiteMatches($normalized);
        $knownSiteKeys = array_column($knownSiteMatches, 'key');
        $knownSites = array_column($knownSiteMatches, 'display');
        $emails = $this->extractEmails($normalized, $knownSiteKeys);
        $urls = $this->extractUrls($normalized);
        $roleEntities = $this->extractRoleEntities($normalized);
        $matchedBrandProfiles = $this->brandProfileService->match($knownSiteKeys);
        $matchedBrands = $this->brandProfileService->summarize($matchedBrandProfiles);
        $matchedBrands = $this->corpusKnowledge->enrichMatchedBrands(
            $this->overlayDocumentCounterpartyHints($matchedBrands, $roleEntities, $emails, $urls)
        );
        $knownServices = $this->mergeKnownServices(
            $this->detectKnownServices($normalized),
            $this->brandProfileService->detectServices($normalized, $matchedBrandProfiles)
        );
        $services = $this->extractServices($normalized);
        if ($this->shouldSuppressLoanContractServiceHints($normalized, $documentType)) {
            $knownServices = [];
            $services = [];
        }
        $signals = $this->buildSignals($services, $amounts, $knownSites, $matchedBrands, $knownServices);
        $domain = $this->domainResolver->resolve($organizations, $amounts, $services, $knownServices, $matchedBrands, $signals, $emails, $urls, $roleEntities, $serviceAmounts);
        $companyName = $this->detectCompanyName($roleEntities, $organizations, $matchedBrands, $domain, $knownSites, $normalized);
        $companyInn = $this->extractCompanyInn($normalized);
        $companyOgrn = $this->extractCompanyOgrn($normalized);
        $domain['legal_basis'] = $this->mergeKnownServiceLegalBasis($domain['legal_basis'] ?? [], $knownServices);
        $templateStrategy = $this->templateStrategyResolver->resolve($knownSites, $knownSiteKeys, $knownServices, $matchedBrands, $signals);
        $confidence = $this->buildConfidence($contractNumber, $contractDate, $organizations, $amounts, $knownSites, $matchedBrands, $knownServices, $services, $domain);
        $summary = $this->buildSummary($contractNumber, $contractDate, $coolingPeriod, $knownSites, $matchedBrands, $knownServices, $services, $amounts, $templateStrategy, $documentType, $companyName);

        return new AnalysisResult(
            version: self::VERSION,
            confidence: $confidence,
            summary: $summary,
            documentType: $documentType,
            companyName: $companyName,
            companyInn: $companyInn,
            companyOgrn: $companyOgrn,
            contractNumber: $contractNumber,
            contractDate: $contractDate?->format('Y-m-d'),
            coolingPeriodDaysLeft: $coolingPeriod['cooling_period_days_left'],
            coolingPeriodValid: $coolingPeriod['cooling_period_valid'],
            organizations: $organizations,
            amounts: $amounts,
            knownSites: $knownSites,
            matchedBrands: $matchedBrands,
            knownServices: $knownServices,
            services: $services,
            signals: $signals,
            templateStrategy: $templateStrategy,
            domain: $domain,
        );
    }


    private function extractContractNumber(string $text): ?string
{
    $candidates = [];
    $familyCounts = [];
    $patterns = [
        '/(?:договор(?:а)?|контракт|индивидуальные\s+условия|заявлени[ея]|номер\s+договора)[^.\n]{0,180}?(?:№|#|N)\s*([A-ZА-Я0-9\-\/]{5,})/iu',
        '/№\s*([A-ZА-Я0-9]+(?:-[A-ZА-Я0-9]+){1,4})/u',
    ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $raw = (string) (($match[1][0] ?? '') ?: '');
                $offset = (int) (($match[0][1] ?? 0));
                $candidate = $this->sanitizeContractNumberCandidate($raw);

                if ($candidate === null) {
                    continue;
                }

            if (preg_match('/^(\d{6,})-\d{1,2}$/', $candidate, $familyMatch) === 1) {
                $familyBase = (string) ($familyMatch[1] ?? '');
                $familyCounts[$familyBase] = ($familyCounts[$familyBase] ?? 0) + 1;
            }

            $context = mb_strtolower((string) mb_strcut($text, max(0, $offset - 120), 260, 'UTF-8'), 'UTF-8');
            $score = 0;
            if (preg_match('/индивидуальн|договор|займа|кредита/u', $context) === 1) {
                $score += 8;
            }
            if (preg_match('/№|номер/u', $context) === 1) {
                $score += 3;
            }
            if (str_contains($candidate, 'КЛ')) {
                $score += 2;
            }

            $candidates[] = [
                'value' => $candidate,
                'score' => $score,
            ];
        }
    }

    if ($candidates === []) {
        return null;
    }

    foreach ($candidates as &$candidate) {
        $value = (string) ($candidate['value'] ?? '');
        if (preg_match('/^(\d{6,})-\d{1,2}$/', $value, $familyMatch) === 1) {
            $familyBase = (string) ($familyMatch[1] ?? '');
            if (($familyCounts[$familyBase] ?? 0) >= 1) {
                $candidate['value'] = $familyBase;
                $candidate['score'] = (int) ($candidate['score'] ?? 0) + 4;
            }
        }
    }
    unset($candidate);

    usort($candidates, static fn (array $left, array $right): int => ($right['score'] <=> $left['score']));

    return (string) ($candidates[0]['value'] ?? '');
    }

    private function extractContractDate(string $text): ?DateTimeImmutable
{
    $candidates = [];

    $russianPatterns = [
        [
            'pattern' => '/(?:индивидуальные\s+условия|договор(?:а)?(?:\s+потребительского\s+займа)?)[^.\n]{0,180}?от\s+[«"]?(\d{1,2})[»"]?[-\s]+([а-яё.]+)[-\s]+(\d{4})/iu',
            'score' => 15,
        ],
        [
            'pattern' => '/г\.\s*[A-ZА-Яа-яЁё\-\s]{2,40}\s+[«"]?(\d{1,2})[»"]?[-\s]+([а-яё.]+)[-\s]+(\d{4})\s*г?\.?/iu',
            'score' => 14,
        ],
        [
            'pattern' => '/дата\s+принятия\s+заявления\s+к\s+рассмотрению\s*:\s*[«"]?(\d{1,2})[»"]?[-\s]+([а-яё.]+)[-\s]+(\d{4})/iu',
            'score' => 11,
        ],
    ];

    foreach ($russianPatterns as $item) {
        if (preg_match_all($item['pattern'], $text, $matches, PREG_SET_ORDER) < 1) {
            continue;
        }

        foreach ($matches as $match) {
            $parsed = $this->parseRussianContractDate(
                (string) ($match[1] ?? ''),
                (string) ($match[2] ?? ''),
                (string) ($match[3] ?? '')
            );

            if ($parsed instanceof DateTimeImmutable) {
                $candidates[] = [
                    'date' => $parsed,
                    'score' => (int) $item['score'],
                ];
            }
        }
    }

    if (preg_match_all('/\b(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})\b/u', $text, $matches, PREG_OFFSET_CAPTURE) === 1) {
        foreach ($matches[1] ?? [] as $item) {
            $rawDate = is_array($item) ? (string) ($item[0] ?? '') : (string) $item;
            $offset = is_array($item) ? (int) ($item[1] ?? 0) : 0;
            $parsed = $this->parseContractDate($rawDate);

            if (! $parsed instanceof DateTimeImmutable) {
                continue;
            }

            $context = mb_strtolower((string) mb_strcut($text, max(0, $offset - 120), 260, 'UTF-8'), 'UTF-8');
            $score = 0;
            if (preg_match('/индивидуальн|договор|займа|кредита/u', $context) === 1) {
                $score += 8;
            }
            if (preg_match('/дата\s+принятия\s+заявления/u', $context) === 1) {
                $score += 6;
            }
            if (preg_match('/паспорт|дата\s+выдачи|срок\s+действия|крайн(?:яя|ий)\s+дата|отказа/u', $context) === 1) {
                $score -= 8;
            }

            if ($score <= 0) {
                continue;
            }

            $candidates[] = [
                'date' => $parsed,
                'score' => $score,
            ];
        }
    }

    if ($candidates === []) {
        return null;
    }

    usort($candidates, static fn (array $left, array $right): int => ($right['score'] <=> $left['score']));
    $best = $candidates[0];

    return $best['date'] ?? null;
    }

    private function parseContractDate(string $rawDate): ?DateTimeImmutable
{
    $normalized = str_replace(['/', '-'], '.', trim($rawDate));
    $parsed = DateTimeImmutable::createFromFormat('d.m.Y', $normalized);

    if (! $parsed) {
        return null;
    }

    $year = (int) $parsed->format('Y');
    $currentYear = (int) date('Y');

    if ($year < 2010 || $year > ($currentYear + 1)) {
        return null;
    }

    return $parsed;
    }

    private function parseRussianContractDate(string $day, string $monthName, string $year): ?DateTimeImmutable
{
    $months = [
        'января' => 1,
        'янв' => 1,
        'янв.' => 1,
        'февраля' => 2,
        'фев' => 2,
        'фев.' => 2,
        'марта' => 3,
        'мар' => 3,
        'мар.' => 3,
        'апреля' => 4,
        'апр' => 4,
        'апр.' => 4,
        'мая' => 5,
        'май' => 5,
        'июня' => 6,
        'июн' => 6,
        'июн.' => 6,
        'июля' => 7,
        'июл' => 7,
        'июл.' => 7,
        'августа' => 8,
        'авг' => 8,
        'авг.' => 8,
        'сентября' => 9,
        'сен' => 9,
        'сен.' => 9,
        'октября' => 10,
        'окт' => 10,
        'окт.' => 10,
        'ноября' => 11,
        'ноя' => 11,
        'ноя.' => 11,
        'декабря' => 12,
        'дек' => 12,
        'дек.' => 12,
    ];

    $monthKey = mb_strtolower(trim($monthName), 'UTF-8');
    $monthKey = rtrim($monthKey, '.').(str_ends_with($monthKey, '.') ? '.' : '');
    $month = $months[$monthKey] ?? $months[rtrim($monthKey, '.')] ?? null;
    if ($month === null) {
        return null;
    }

    return $this->parseContractDate(sprintf('%02d.%02d.%04d', (int) $day, $month, (int) $year));
    }

    private function detectDocumentType(string $text): string
    {
        $lower = mb_strtolower($text);

        if (preg_match('/\b(ипотек|закладн|предмет\s+ипотеки|залог\s+недвиж)/u', $lower) === 1) {
            return 'Ипотечный кредит';
        }

        if (preg_match('/\b(автокредит|vin|птс|транспортн(?:ого|ое)\s+средств)/u', $lower) === 1) {
            return 'Автокредит';
        }

        if (preg_match('/\b(кредитн(?:ая)?\s+карта|кредитн(?:ый|ого)\s+лимит|лимит\s+кредитования)/u', $lower) === 1) {
            return 'Кредитная карта';
        }

        if (preg_match('/\b(микрозайм|мфо|мкк|мфк|договор\s+займа|потребительск(?:ого|ий)\s+займ)/u', $lower) === 1) {
            return 'Договор займа МФО';
        }

        if (preg_match('/\b(потребительск(?:ого|ий)\s+кредит|кредитн(?:ый|ого)\s+договор|банк)/u', $lower) === 1) {
            return 'Потребительский кредит';
        }

        return 'Не определён';
    }

    /**
     * @param  array{recipient:list<string>,lender:list<string>,partner:list<string>,insurer:list<string>,service_provider:list<string>}  $roleEntities
     * @param  list<string>  $organizations
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @param  array{
     *     recipient_type:?string,
     *     recipient_entity:?string,
     *     recipient_label:?string,
     *     mfo:?string,
     *     insurer:?string,
     *     partner_service:?string,
     *     recipient_source:string,
     *     recipient_legal_address:?string,
     *     recipient_requisites:?string,
     *     recipient_contact_points:list<string>,
     *     detected_emails:list<string>,
     *     detected_urls:list<string>,
     *     refundable_amount:?string,
     *     recommended_channel:string,
     *     legal_basis:list<string>
     * }  $domain
     * @param  list<string>  $knownSites
     */
    private function detectCompanyName(
        array $roleEntities,
        array $organizations,
        array $matchedBrands,
        array $domain,
        array $knownSites,
        string $text
    ): ?string {
        $candidates = [
            $domain['recipient_label'] ?? null,
            $matchedBrands[0]['default_recipient_label'] ?? null,
            $matchedBrands[0]['label'] ?? null,
            $domain['mfo'] ?? null,
            $roleEntities['lender'][0] ?? null,
            $organizations[0] ?? null,
            $knownSites[0] ?? null,
        ];

        if (preg_match('/((?:ООО|АО|ПАО|САО|МФК|МКК)(?:\s+[A-Za-zА-Яа-я0-9"«»().,\-]{1,40}){1,8})[^.\n]{0,100}?(?:ИНН|ОГРН)/u', $text, $match) === 1) {
            $candidates[] = $this->normalizeOrganization((string) $match[1]);
        }

        $best = null;
        $bestScore = PHP_INT_MIN;

        foreach ($candidates as $candidate) {
            if (! is_string($candidate) || trim($candidate) === '') {
                continue;
            }

            $value = $this->normalizeOrganization(trim($candidate));
            if ($value === '') {
                continue;
            }

            $score = $this->companyNameScore($value);

            if ($score > $bestScore) {
                $bestScore = $score;
                $best = $value;
            }
        }

        return $best;
    }

    private function extractCompanyInn(string $text): ?string
    {
        $patterns = [
            '/(?:ООО|АО|ПАО|САО|МФК|МКК)[^.\n]{0,140}?ИНН\s*[:№]?\s*(\d{10,12})/iu',
            '/ИНН\s*[:№]?\s*(\d{10,12})\s*(?:[,\s]|КПП|ОГРН)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $match) === 1) {
                return trim((string) $match[1]);
            }
        }

        return null;
    }

    private function extractCompanyOgrn(string $text): ?string
    {
        $patterns = [
            '/(?:ООО|АО|ПАО|САО|МФК|МКК)[^.\n]{0,160}?ОГРН(?:ИП)?\s*[:№]?\s*(\d{13,15})/iu',
            '/ОГРН(?:ИП)?\s*[:№]?\s*(\d{13,15})/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $match) === 1) {
                return trim((string) $match[1]);
            }
        }

        return null;
    }

    private function companyNameScore(string $value): int
    {
        $lower = mb_strtolower($value);
        $score = 0;

        if (preg_match('/\b(ооо|ао|пао|сао|мкк|мфк|мфо)\b/u', $lower) === 1) {
            $score += 4;
        }

        if (str_contains($value, '«') || str_contains($value, '"')) {
            $score += 2;
        }

        if (preg_match('/(заявлен|подписан|паспорт|договор|услуг|код|дата)/u', $lower) === 1) {
            $score -= 5;
        }

        $digits = preg_match_all('/\d/u', $value);
        if ($digits > 0) {
            $score -= 1;
        }

        if (mb_strlen($value) > 100) {
            $score -= 2;
        }

        return $score;
    }

    /**
     * @return list<string>
     */
    private function extractOrganizations(string $text): array
    {
        preg_match_all(
            '/(?:\b(?:ООО|АО|ПАО|ППК|ИП|МФО|МФК|МКК)\b(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().\-]{2,40})){1,8}|'
            .'(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)'
            .'(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,10})/u',
            $text,
            $matches
        );

        return $this->uniqueLimited(
            array_map(
                fn (string $value): string => $this->normalizeOrganization($value),
                $matches[0] ?? []
            ),
            5
        );
    }

    private function normalizeOrganization(string $value): string
    {
        $normalized = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        $normalized = str_replace(
            [
                'Общество с ограниченной ответственностью Микрокредитная компания',
                'Общество с ограниченной ответственностью Микрофинансовая компания',
                'Общество с ограниченной ответственностью',
                'Публичное акционерное общество',
                'Страховое акционерное общество',
                'Акционерное общество',
            ],
            [
                'ООО МКК',
                'ООО МФК',
                'ООО',
                'ПАО',
                'САО',
                'АО',
            ],
            $normalized
        );
        $tokens = preg_split('/\s+/u', $normalized) ?: [];
        $result = [];
        $stopWords = [
            'и',
            'между',
            'по',
            'подключён',
            'подключена',
            'подключено',
            'страховой',
            'страховой',
            'пакет',
            'услуга',
            'услуги',
            'договор',
            'договору',
            'заемщиком',
            'заёмщиком',
            'огрн',
            'инн',
            'кпп',
            'адрес',
            'email',
            'e-mail',
        ];

        foreach ($tokens as $token) {
            $tokenLower = mb_strtolower(trim($token, "\"'«»().,;:"));

            if ($result !== [] && (in_array($tokenLower, $stopWords, true) || str_contains($tokenLower, 'http') || str_contains($tokenLower, '@') || preg_match('/\d{5,}/', $tokenLower) === 1)) {
                break;
            }

            if ($result !== [] && (str_contains($tokenLower, '.ru') || str_contains($tokenLower, '.com') || str_contains($tokenLower, '.рф') || str_contains($tokenLower, 'www.'))) {
                break;
            }

            $result[] = $token;

            if (count($result) >= 6) {
                break;
            }
        }

        $company = implode(' ', $result);
        $company = preg_replace('/\s*\((?:сокращенн(?:ое|ого)\s+наименование|зарегистрировано).*$/iu', '', $company) ?? $company;
        $company = preg_replace('/\s+При\s+перечислении\s+транша.*$/iu', '', $company) ?? $company;
        $company = trim($company, " \t\n\r\0\x0B,.;:-");

        return trim($company);
    }

    /**
     * @return list<string>
     */
    private function extractAmounts(string $text): array
    {
        preg_match_all('/(?:\d{1,3}(?:[ \x{00A0}]\d{3})+|\d+)(?:[.,]\d{1,2})?\s*(?:руб(?:\.|лей|ля)?|₽)/iu', $text, $matches, PREG_OFFSET_CAPTURE);

        $amounts = [];
        foreach ($matches[0] ?? [] as $match) {
            $value = is_array($match) ? (string) ($match[0] ?? '') : (string) $match;
            $offset = is_array($match) ? (int) ($match[1] ?? 0) : 0;
            $context = mb_strtolower((string) mb_strcut($text, max(0, $offset - 120), 300, 'UTF-8'), 'UTF-8');

            if ($this->isNonRefundableAmountContext($context)) {
                continue;
            }

            if (preg_match('/стоим|сумм(?:а|ы)|плат|оплат|прем|в\s+размере|списан|удержан|лицензионн|ключ|сертификат|страхован/u', $context) !== 1) {
                continue;
            }

            $normalized = $this->normalizeAmountDisplay($value);
            $amounts[] = trim($normalized);
        }

        if ($amounts === []) {
            preg_match_all(
                '/(?:стоим(?:ость|\.?)|сумм(?:а|ы)|плат[аы]|оплат[аы]|страхов(?:ая|ой)?\s+преми(?:я|и)|в\s+размере)\D{0,24}((?:\d{1,3}(?:[ \x{00A0}]\d{3})+|\d{3,6})(?:[.,]\d{1,2})?)/iu',
                $text,
                $contextMatches,
                PREG_SET_ORDER | PREG_OFFSET_CAPTURE
            );

            foreach ($contextMatches as $contextMatch) {
                $numeric = (string) (($contextMatch[1][0] ?? '') ?: '');
                $offset = (int) (($contextMatch[1][1] ?? 0));
                $context = mb_strtolower((string) mb_strcut($text, max(0, $offset - 120), 300, 'UTF-8'), 'UTF-8');

                if ($this->isNonRefundableAmountContext($context)) {
                    continue;
                }

                $normalizedNumeric = trim((string) preg_replace('/\s+/u', ' ', $numeric));
                if ($normalizedNumeric === '') {
                    continue;
                }
                $amounts[] = $this->normalizeAmountDisplay($normalizedNumeric.' ₽');
            }
        }

        return $this->uniqueLimited($amounts, 8);
    }

    private function sanitizeContractNumberCandidate(string $raw): ?string
    {
        $candidate = trim($raw);
        $candidate = preg_replace('/\s+/u', '', $candidate) ?? $candidate;
        $candidate = trim($candidate, " \t\n\r\0\x0B№#:");

        if ($candidate === '' || preg_match('/\d/u', $candidate) !== 1) {
            return null;
        }

        $lower = mb_strtolower($candidate, 'UTF-8');
        if (
            str_contains($lower, 'фз')
            || str_contains($lower, 'contract-part')
            || str_contains($lower, 'dogovor-part')
            || str_contains($lower, 'tract-part')
            || preg_match('/(?:^|[-_\/])(part|page|лист|страниц[аы]?)\d*$/iu', $candidate) === 1
        ) {
            return null;
        }

        if (preg_match('/[A-ZА-Я]/iu', $candidate) === 1 && preg_match_all('/\d/u', $candidate) < 4) {
            return null;
        }

        return $candidate;
    }

    private function normalizeAmountDisplay(string $value): string
    {
        $normalized = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        $normalized = preg_replace('/руб(?:\.|лей|ля)?/u', '₽', $normalized) ?? $normalized;
        $normalized = trim($normalized);

        if (preg_match('/^(\d+)([.,]\d{1,2})?\s*₽$/u', $normalized, $matches) !== 1) {
            return $normalized;
        }

        $integer = number_format((int) ($matches[1] ?? 0), 0, '', ' ');
        $fraction = (string) ($matches[2] ?? '');

        return trim($integer.$fraction.' ₽');
    }

    /**
     * @return list<string>
     */
    private function extractServiceAmounts(string $text): array
    {
        $normalizedAmountText = strtr($text, [
            'S' => '5',
            's' => '5',
            'O' => '0',
            'o' => '0',
            'О' => '0',
            'I' => '1',
            'l' => '1',
            '|' => '1',
            '!' => '1',
            'B' => '8',
            'В' => '8',
        ]);

        $candidateAmounts = [];

        preg_match_all(
            '/(?:стоим(?:ость)?|составл(?:яет|яют|ение|ено)|сост[а-я]{2,9}|прем(?:ия|ии)?|оплат(?:а|ы)?|плат[аы]|в\s+размере|абонент(?:ская)?|тариф)\D{0,42}((?:\d{1,3}(?:[ \x{00A0}]\d{3})+|\d{2,6})(?:[.,]\d{1,2})?)/iu',
            $normalizedAmountText,
            $matches,
            PREG_OFFSET_CAPTURE
        );

        foreach ($matches[1] ?? [] as $match) {
            $raw = is_array($match) ? (string) ($match[0] ?? '') : (string) $match;
            $offset = is_array($match) ? (int) ($match[1] ?? 0) : 0;

            if ($this->isEmbeddedAmountToken($normalizedAmountText, $offset, $raw)) {
                continue;
            }

            $candidateAmounts[] = ['token' => $raw, 'offset' => $offset];
        }

        $contextualAnchors = [
            'страх',
            'дополнительн',
            'услуг',
            'подключ',
            'телемед',
            'медицин',
            'юридическ',
            'альфа партнер',
            'еюс',
            'цифромарс',
            'ветпомощ',
            'информацион',
            'платформ',
            'сервис',
            'программ',
            'clickservice',
            'velstar',
            'пакет',
            'клик it',
            'витамед',
            'cashmed',
            'call4life',
            'онлайн-доктор',
            'электронный доктор',
            'будь в курсе',
            'виртуальная клиника',
            'забота от соседа',
            'amulex',
            'национальная юридическая служба',
        ];

        foreach ($contextualAnchors as $anchor) {
            preg_match_all('/.{0,120}'.preg_quote($anchor, '/').'.{0,220}/iu', $normalizedAmountText, $fragments, PREG_OFFSET_CAPTURE);

            foreach ($fragments[0] ?? [] as $fragmentMatch) {
                $fragment = is_array($fragmentMatch) ? (string) ($fragmentMatch[0] ?? '') : (string) $fragmentMatch;
                $fragmentOffset = is_array($fragmentMatch) ? (int) ($fragmentMatch[1] ?? 0) : 0;

                preg_match_all('/((?:\d{1,3}(?:[ \x{00A0}]\d{3})+|\d{2,6})(?:[.,]\d{1,2})?)/u', $fragment, $fragmentAmounts, PREG_OFFSET_CAPTURE);

                foreach ($fragmentAmounts[1] ?? [] as $amountMatch) {
                    $raw = is_array($amountMatch) ? (string) ($amountMatch[0] ?? '') : (string) $amountMatch;
                    $relativeOffset = is_array($amountMatch) ? (int) ($amountMatch[1] ?? 0) : 0;

                    if ($this->isEmbeddedAmountToken($fragment, $relativeOffset, $raw)) {
                        continue;
                    }

                    $localContextStart = max(0, $relativeOffset - 24);
                    $localContext = mb_strtolower((string) substr($fragment, $localContextStart, strlen($raw) + 56));
                    $hasMoneyMarker = preg_match('/(?:руб|₽|\bр\.|тысяч|копе|стоим|цен|прем|оплат|плат|состав|вознагражден|тариф)/u', $localContext) === 1;
                    $hasBankingOrIdMarker = preg_match('/(?:огрн|инн|кпп|бик|кор(?:\.|\s)?счет|р\/с|паспорт|телефон|дата|г\.|страховая\s+сумма|страхов(?:ой|ая)\s+выплат|лимит|транш|идентификатор|договора|количеств(?:о|а)\s+(?:токенов|единиц|штук)|\bтокен(?:ы|ов)?\b|(?:^|\s)шт\.?(?:\s|$)|\bштук\b|\bединиц(?:а|ы)?\b|\bфз\b|гк\s*рф)/u', $localContext) === 1;
                    $hasPercentMarker = str_contains($localContext, '%');

                    if (! $hasMoneyMarker || $hasBankingOrIdMarker || $hasPercentMarker || $this->isNonRefundableAmountContext($localContext)) {
                        continue;
                    }

                    $candidateAmounts[] = [
                        'token' => $raw,
                        'offset' => $fragmentOffset + $relativeOffset,
                    ];
                }
            }
        }

        $result = [];
        $seenByBucket = [];

        foreach ($candidateAmounts as $candidateAmount) {
            $raw = (string) ($candidateAmount['token'] ?? '');
            $offset = (int) ($candidateAmount['offset'] ?? 0);
            $parsed = $this->parseServiceAmountCandidate($raw);

            if ($parsed === null) {
                continue;
            }

            if ($parsed < 100 || $parsed > 50000) {
                continue;
            }

            $localContextStart = max(0, $offset - 24);
            $localContext = mb_strtolower((string) substr($normalizedAmountText, $localContextStart, strlen($raw) + 56));
            $hasMoneyMarkerLocal = preg_match('/(?:руб|₽|\bр\.|тысяч|копе|стоим|цен|прем|оплат|плат|состав|тариф|вознагражден)/u', $localContext) === 1;
            $hasBankingOrIdLocal = preg_match('/(?:огрн|инн|кпп|бик|кор(?:\.|\s)?счет|р\/с|паспорт|телефон|страховая\s+сумма|страхов(?:ой|ая)\s+выплат|лимит|транш|номер\s+сертификата|код\s+активации|идентификатор|договора|количеств(?:о|а)\s+(?:токенов|единиц|штук)|\bтокен(?:ы|ов)?\b|(?:^|\s)шт\.?(?:\s|$)|\bштук\b|\bединиц(?:а|ы)?\b|\bфз\b|гк\s*рф)/u', $localContext) === 1;
            $hasPercentMarkerLocal = str_contains($localContext, '%');

            if (! $hasMoneyMarkerLocal || $hasBankingOrIdLocal || $hasPercentMarkerLocal || $this->isNonRefundableAmountContext($localContext)) {
                continue;
            }

            $contextStart = max(0, $offset - 90);
            $context = mb_strtolower((string) substr($normalizedAmountText, $contextStart, 240));
            if ($this->isNonRefundableAmountContext($context) || preg_match('/доход|месячн|зарплат|срок\s+страхования|срок\s+действия|количество\s+токенов|\bтокен(?:ы|ов)?\b|(?:^|\s)шт\.?(?:\s|$)|\bштук\b|\bединиц(?:а|ы)?\b|дата\s+оплаты|\bфз\b|гк\s*рф|страховая\s+сумма/u', $context) === 1) {
                continue;
            }

            $bucket = (string) (int) floor($offset / 80);
            $hash = $bucket.'|'.(string) round($parsed, 2);
            if (isset($seenByBucket[$hash])) {
                continue;
            }

            $seenByBucket[$hash] = true;
            $result[] = $this->formatDetectedAmount($parsed);

            if (count($result) >= 12) {
                break;
            }
        }

        return $result;
    }

    private function isNonRefundableAmountContext(string $context): bool
    {
        return preg_match(
            '/сумма\s+займа|сумма\s+кредита|размер\s+займа|кредитн(?:ый|ого)\s+лимит|лимит\s+кредитования|полная\s+стоимость(?:\s+потребительского)?\s+(?:займа|кредита)|размер\s+полной\s+стоимости\s+кредита|общая\s+сумма\s+обязательств|общая\s+сумма\s+платежей\s+заемщика|график\s+платежей|сумма\s+платежа|размер\s+платежа|ежемесячн(?:ый|ого)\s+платеж|основной\s+долг|задолженност|пск|процентн(?:ая|ой)\s+ставк|процент|проценты|страховая\s+сумма|страхов(?:ой|ая)\s+выплат|размер\s+страховых\s+выплат|единовременн(?:ый|ого)\s+платеж|транш|кредитн(?:ая|ый)\s+нагрузка|пдн|уникальн(?:ый|ого)\s+идентификатор(?:а)?\s+договора|идентификатор\s+договора|срок\s+страхования|срок\s+действия|территория\s+действия|страховой\s+случай|страховые\s+риски|количество\s+токенов/u',
            $context
        ) === 1;
    }

    private function isEmbeddedAmountToken(string $text, int $offset, string $raw): bool
    {
        if ($raw === '') {
            return false;
        }

        $before = $offset > 0 ? (mb_strcut($text, $offset - 1, 1, 'UTF-8') ?: '') : '';
        $after = mb_strcut($text, $offset + strlen($raw), 8, 'UTF-8') ?: '';
        $trimmedAfter = ltrim($after);

        if ($trimmedAfter !== '' && preg_match('/^(?:руб|₽|коп|тыс|[.,;:)\]])/u', $trimmedAfter) === 1) {
            return false;
        }

        if ($before !== '' && preg_match('/[\p{L}\p{N}_-]$/u', $before) === 1) {
            return true;
        }

        return $trimmedAfter !== '' && preg_match('/^[\p{L}\p{N}_-]/u', $trimmedAfter) === 1;
    }

    private function parseServiceAmountCandidate(string $token): ?float
    {
        $normalized = strtr(trim($token), [
            'S' => '5',
            's' => '5',
            'O' => '0',
            'o' => '0',
            'О' => '0',
            'I' => '1',
            'l' => '1',
            '|' => '1',
            '!' => '1',
            'B' => '8',
            'В' => '8',
        ]);
        $normalized = preg_replace('/[^\d,.\s]/u', '', $normalized) ?? '';
        $normalized = trim((string) preg_replace('/\s+/u', ' ', $normalized));

        if ($normalized === '') {
            return null;
        }

        if (preg_match('/^\d{1,3}(?:\s\d{3})+$/u', $normalized) === 1) {
            $normalized = str_replace(' ', '', $normalized);
        } else {
            $normalized = str_replace(' ', '', $normalized);
        }

        $normalized = str_replace(',', '.', $normalized);

        if (! is_numeric($normalized)) {
            return null;
        }

        return (float) $normalized;
    }

    private function formatDetectedAmount(float $amount): string
    {
        if (abs($amount - round($amount)) < 0.01) {
            return number_format((float) round($amount), 0, '.', ' ').' ₽';
        }

        return number_format($amount, 2, '.', ' ').' ₽';
    }

    /**
     * @return list<string>
     */
    private function extractEmails(string $text, array $knownSiteKeys = []): array
    {
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', $text, $matches, PREG_OFFSET_CAPTURE);

        $knownRoots = $this->knownDomainRootsBySiteKeys($knownSiteKeys);
        $ranked = [];

        foreach ($matches[0] ?? [] as $match) {
            $email = is_array($match) ? trim((string) ($match[0] ?? '')) : trim((string) $match);
            $offset = is_array($match) ? (int) ($match[1] ?? 0) : 0;

            if ($email === '') {
                continue;
            }

            $emailLower = mb_strtolower($email);
            $domain = mb_strtolower((string) preg_replace('/^.*@/u', '', $emailLower));
            $localPart = mb_strtolower((string) preg_replace('/@.*/u', '', $emailLower));

            $score = 0;
            $contextStart = max(0, $offset - 80);
            $context = mb_strtolower((string) substr($text, $contextStart, 200));

            if (preg_match('/заявител|заемщик|заёмщик|клиент|телефон|паспорт/u', $context) === 1) {
                $score -= 3;
            }

            if (preg_match('/займодавец|кредитор|реквизит|официальн|сайт|личный\s+кабинет|поддержк/u', $context) === 1) {
                $score += 3;
            }

            if (preg_match('/^(info|support|help|mail|contact|claims?|obrasheni)/u', $localPart) === 1) {
                $score += 3;
            }

            if (preg_match('/\d{3,}/u', $localPart) === 1) {
                $score -= 1;
            }

            if (preg_match('/(gmail|yandex|mail|bk|inbox|list|pmail)\./u', $domain) === 1) {
                $score -= 2;
            }

            foreach ($knownRoots as $root) {
                if ($root !== '' && str_contains($domain, $root)) {
                    $score += 4;
                    break;
                }
            }

            if (! isset($ranked[$emailLower]) || $score > $ranked[$emailLower]['score']) {
                $ranked[$emailLower] = [
                    'email' => $emailLower,
                    'score' => $score,
                ];
            }
        }

        $items = array_values($ranked);
        usort($items, static fn (array $left, array $right): int => ($right['score'] <=> $left['score']));

        $result = [];
        foreach ($items as $item) {
            $score = (int) ($item['score'] ?? 0);
            $email = (string) ($item['email'] ?? '');
            if ($email === '') {
                continue;
            }

            if ($score >= 0) {
                $result[] = $email;
            }
        }

        if ($result === []) {
            foreach ($items as $item) {
                $email = (string) ($item['email'] ?? '');
                if ($email !== '') {
                    $result[] = $email;
                }
            }
        }

        return $this->uniqueLimited($result, 6);
    }

    /**
     * @param  list<string>  $knownSiteKeys
     * @return list<string>
     */
    private function knownDomainRootsBySiteKeys(array $knownSiteKeys): array
    {
        $roots = [];
        $catalog = config('known_lenders.catalog', []);

        foreach ($catalog as $entry) {
            $key = isset($entry['key']) ? (string) $entry['key'] : null;
            if ($key === null || ! in_array($key, $knownSiteKeys, true)) {
                continue;
            }

            foreach ($entry['patterns'] ?? [] as $pattern) {
                if (! is_string($pattern) || trim($pattern) === '') {
                    continue;
                }

                $root = $this->domainRoot($pattern);
                if ($root !== '' && ! in_array($root, $roots, true)) {
                    $roots[] = $root;
                }
            }
        }

        return $roots;
    }

    /**
     * @return list<string>
     */
    private function extractUrls(string $text): array
    {
        preg_match_all('/https?:\/\/[^\s"<>()]+/iu', $text, $matches);

        $urls = array_values(array_filter(array_map(
            static function (string $item): ?string {
                $url = rtrim($item, '.,;:)');
                $lower = mb_strtolower($url, 'UTF-8');

                if (str_contains($lower, 'tcpdf.org') || preg_match('/\.pdf(?:$|\?)/u', $lower) === 1) {
                    return null;
                }

                return $url;
            },
            $matches[0] ?? []
        )));

        return $this->uniqueLimited($urls, 6);
    }

    /**
     * @return array{recipient:list<string>,lender:list<string>,partner:list<string>,insurer:list<string>,service_provider:list<string>}
     */
    private function extractRoleEntities(string $text): array
    {
        return [
            'recipient' => $this->extractEntitiesByPatterns($text, [
                '/(?:^|\s)(?:кому|в адрес|адресат)[:\s]+((?:(?:ООО|АО|ПАО|САО|ИП|МФК|МКК|ПКО)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,10}))/u',
            ]),
            'lender' => $this->extractEntitiesByPatterns($text, [
                '/((?:(?:ООО|АО|ПАО|САО|МФК|МКК)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,10}))[^.]{0,140}?(?:именуем[а-я\s]{0,30}займодавец|займодавец|заимодавец)/u',
                '/(?:займодавец|заимодавец|кредитор)[:\s]+((?:(?:ООО|АО|ПАО|САО|МФК|МКК)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,10}))/u',
            ]),
            'partner' => $this->extractEntitiesByPatterns($text, [
                '/(?:принципал|агент|субагент|страхователь)[:\s]+((?:(?:ООО|АО|ПАО|САО|ИП|МФК|МКК|ПКО)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,10}))/u',
            ]),
            'insurer' => $this->extractEntitiesByPatterns($text, [
                '/(?:страховщик)[:\s]+((?:(?:ООО|АО|ПАО|САО)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,10}))/u',
            ]),
            'service_provider' => $this->extractEntitiesByPatterns($text, [
                '/(?:компания|исполнитель)[:\s]+((?:(?:ООО|АО|ПАО|САО)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,10}))/u',
                '/((?:ООО\s+["«]Теледоктор\s*24["»])|(?:ООО\s+["«]ЕЮС["»])|(?:ООО\s+["«]Цифромарс["»]))/iu',
            ]),
        ];
    }

    /**
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private function extractEntitiesByPatterns(string $text, array $patterns): array
    {
        $items = [];

        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $text, $matches);

            if (($matches[1] ?? []) !== []) {
                foreach ($matches[1] as $match) {
                    $items[] = $this->normalizeOrganization((string) $match);
                }

                continue;
            }

            foreach ($matches[0] ?? [] as $match) {
                $items[] = $this->normalizeOrganization((string) $match);
            }
        }

        return $this->uniqueLimited($items, 6);
    }

    /**
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @param  array{recipient:list<string>,lender:list<string>,partner:list<string>,insurer:list<string>,service_provider:list<string>}  $roleEntities
     * @param  list<string>  $emails
     * @param  list<string>  $urls
     * @return list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>
     */
    private function overlayDocumentCounterpartyHints(array $matchedBrands, array $roleEntities, array $emails, array $urls): array
    {
        return array_map(function (array $brand) use ($roleEntities, $emails, $urls): array {
            $recipientType = $brand['default_recipient_type'] ?? null;
            $fallbackLabel = null;

            if ($recipientType === 'mfo') {
                $fallbackLabel = $roleEntities['lender'][0] ?? null;
            } elseif ($recipientType === 'insurer') {
                $fallbackLabel = $roleEntities['insurer'][0] ?? null;
            } elseif ($recipientType === 'partner_service') {
                $fallbackLabel = $roleEntities['partner'][0] ?? $roleEntities['service_provider'][0] ?? null;
            }

            if (is_string($fallbackLabel) && $fallbackLabel !== '') {
                $brand['default_recipient_label'] = $fallbackLabel;
            }

            $contactPoints = array_values(array_filter($brand['contact_points'] ?? [], static fn ($item): bool => is_string($item) && trim($item) !== ''));
            if ($contactPoints === []) {
                foreach ($emails as $email) {
                    $contactPoints[] = 'E-mail: '.$email;
                }
                foreach ($urls as $url) {
                    $contactPoints[] = 'Сайт/личный кабинет: '.$url;
                }
                $brand['contact_points'] = array_values(array_unique($contactPoints));
            }

            if (($brand['default_channel'] ?? null) === null && ($emails !== [] || $urls !== [])) {
                $parts = [];
                if ($emails !== []) {
                    $parts[] = 'на e-mail '.implode(', ', $emails);
                }
                if ($urls !== []) {
                    $parts[] = 'через сайт/личный кабинет '.implode(', ', $urls);
                }
                $brand['default_channel'] = 'Направьте заявление '.implode(' и продублируйте ', $parts).'.';
            }

            return $brand;
        }, $matchedBrands);
    }

    /**
     * @return list<array{key:string,display:string}>
     */
    private function detectKnownSiteMatches(string $text): array
    {
        $textLower = mb_strtolower($text);
        $textCompact = $this->compactForSearch($textLower);
        $matched = [];

        foreach (config('known_lenders.catalog', []) as $entry) {
            $patterns = $entry['patterns'] ?? [];

            foreach ($patterns as $pattern) {
                if (! is_string($pattern) || $pattern === '') {
                    continue;
                }

                if (! $this->patternMatchesText($textLower, $textCompact, $pattern)) {
                    continue;
                }

                $matched[] = [
                    'key' => (string) ($entry['key'] ?? $pattern),
                    'display' => (string) ($entry['display'] ?? $entry['key'] ?? $pattern),
                ];
                break;
            }
        }

        $unique = [];

        foreach ($matched as $item) {
            $key = $item['key'];

            if ($key === '' || isset($unique[$key])) {
                continue;
            }

            $unique[$key] = $item;

            if (count($unique) >= 6) {
                break;
            }
        }

        return array_values($unique);
    }

    private function patternMatchesText(string $textLower, string $textCompact, string $pattern): bool
    {
        $patternLower = mb_strtolower(trim($pattern));

        if ($patternLower === '') {
            return false;
        }

        if (mb_stripos($textLower, $patternLower) !== false) {
            return true;
        }

        $patternCompact = $this->compactForSearch($patternLower);
        if ($patternCompact !== '' && mb_strlen($patternCompact) >= 4 && str_contains($textCompact, $patternCompact)) {
            return true;
        }

        $domainRoot = $this->domainRoot($patternLower);
        if ($domainRoot !== '' && mb_strlen($domainRoot) >= 4 && mb_stripos($textLower, $domainRoot) !== false) {
            return true;
        }

        $tokens = preg_split('/[^\p{L}\p{N}]+/u', $patternLower) ?: [];
        $tokens = array_values(array_filter($tokens, static fn (string $token): bool => mb_strlen($token) >= 4));
        if ($tokens !== []) {
            $allFound = true;
            foreach ($tokens as $token) {
                if (mb_stripos($textLower, $token) === false) {
                    $allFound = false;
                    break;
                }
            }

            if ($allFound) {
                return true;
            }
        }

        return false;
    }

    private function compactForSearch(string $value): string
    {
        return preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($value)) ?? '';
    }

    private function domainRoot(string $pattern): string
    {
        $normalized = preg_replace('/^https?:\/\//', '', trim($pattern)) ?? trim($pattern);
        $normalized = preg_replace('/^www\./', '', $normalized) ?? $normalized;
        $parts = preg_split('/[\/\s]+/u', $normalized) ?: [];
        $host = $parts[0] ?? '';
        $host = trim($host, ' .,;:()');
        if ($host === '') {
            return '';
        }
        $hostParts = explode('.', $host);

        return mb_strtolower($hostParts[0] ?? $host);
    }

    /**
     * @return list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands?:list<string>,attachments?:list<string>,recipient_type?:?string,recipient_label?:?string,brand_key?:string,brand_label?:string,observed_amounts?:list<string>}>
     */
    private function detectKnownServices(string $text): array
    {
        $matched = $this->detectKnownServicesFromCatalog($text, config('known_service_patterns.catalog', []));
        $learned = $this->detectKnownServicesFromCatalog($text, $this->corpusKnowledge->learnedKnownServices());

        return array_values(array_slice($this->mergeKnownServices($matched, $learned), 0, 12));
    }

    /**
     * @param  list<array<string, mixed>>  $catalog
     * @return list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>}>
     */
    private function detectKnownServicesFromCatalog(string $text, array $catalog): array
    {
        $textLower = mb_strtolower($text, 'UTF-8');
        $matched = [];

        foreach ($catalog as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $patterns = is_array($entry['patterns'] ?? null) ? $entry['patterns'] : [];

            foreach ($patterns as $pattern) {
                if (! is_string($pattern) || trim($pattern) === '') {
                    continue;
                }

                $offset = mb_stripos($textLower, mb_strtolower($pattern, 'UTF-8'));
                if ($offset === false) {
                    continue;
                }

                $matched[] = [
                    'key' => (string) ($entry['key'] ?? $pattern),
                    'label' => (string) ($entry['label'] ?? $pattern),
                    'category' => (string) ($entry['category'] ?? 'other'),
                    'template_strategy' => isset($entry['template_strategy']) ? (string) $entry['template_strategy'] : null,
                    'excerpt' => $this->extractExcerpt($text, (int) $offset, 96),
                    'legal_basis' => array_values(array_filter($entry['legal_basis'] ?? [], static fn ($item): bool => is_string($item) && $item !== '')),
                ];

                break;
            }
        }

        return array_values($matched);
    }

    /**
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>}>  $genericServices
     * @param  list<array{key:string,label:string,category:string,brand_key:string,brand_label:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands:list<string>,attachments:list<string>,recipient_type:?string,recipient_label:?string,observed_amounts:list<string>}>  $brandServices
     * @return list<array<string, mixed>>
     */
    private function mergeKnownServices(array $genericServices, array $brandServices): array
    {
        $merged = [];

        foreach ($genericServices as $service) {
            $merged[$service['key']] = $service;
        }

        foreach ($brandServices as $service) {
            $merged[$service['key']] = array_merge($merged[$service['key']] ?? [], $service);
        }

        return array_values(array_slice($merged, 0, 12));
    }

    /**
     * @return list<array{type:string,label:string,excerpt:string}>
     */
    private function extractServices(string $text): array
    {
        $textLower = mb_strtolower($text);
        $services = [];

        foreach ($this->serviceMap as $type => $definition) {
            foreach ($definition['patterns'] as $pattern) {
                $offset = mb_stripos($textLower, $pattern);

                if ($offset === false) {
                    continue;
                }

                $services[] = [
                    'type' => $type,
                    'label' => $definition['label'],
                    'excerpt' => $this->extractExcerpt($text, (int) $offset, 96),
                ];

                break;
            }
        }

        return array_values($services);
    }

    private function shouldSuppressLoanContractServiceHints(string $text, string $documentType): bool
    {
        $normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text) ?? $text), 'UTF-8');
        if ($normalized === '') {
            return false;
        }

        $documentTypeLower = mb_strtolower($documentType, 'UTF-8');
        $looksLikeLoanContract = str_contains($documentTypeLower, 'займ')
            || str_contains($documentTypeLower, 'кредит')
            || str_contains($normalized, 'индивидуальные условия договора потребительского займа')
            || str_contains($normalized, 'сумма займа или лимит кредитования');

        if (! $looksLikeLoanContract) {
            return false;
        }

        if (! $this->loanContractStatesNoPaidServices($normalized)) {
            return false;
        }

        return ! $this->hasExplicitStandaloneServiceEvidence($normalized);
    }

    private function loanContractStatesNoPaidServices(string $text): bool
    {
        return preg_match(
            '/(?:\bп\.?\s*15\b|\b15\b)[\s\S]{0,900}оказываем(?:ые|ая)\s+услуг[аиы][\s\S]{0,900}не\s+применимо|\bуслуги\s+за\s+отдельную\s+плату\s+не\s+указаны\b|\bдополнительные\s+услуги\s+не\s+подключал(?:ись|ась|ся)\b|\bдополнительные\s+услуги\s+отсутствуют\b|\bне\s+связан[ао]?\s+с\s+заключением\s+других\s+договор\b|\bбесплатн(?:о|ая|ые)\b|\bбез\s+взимания\s+платы\b/u',
            $text
        ) === 1;
    }

    private function hasExplicitStandaloneServiceEvidence(string $text): bool
    {
        return preg_match(
            '/заявление\s+о\s+предоставлении\s+дополнительных\s+услуг|стоимость\s+страхования|стоимость\s+страховой\s+услуги|стоимость\s+услуги|стоимость\s+лицензионного\s+ключа|стоимость\s+предоставления\s+права\s+использования|сумма\s+платы|лицензионн(?:ый|ого)\s+ключ|сертификат\s+(?:доступа|застрахованного)|пакет\s*:\s*[^\s]/u',
            $text
        ) === 1;
    }

    /**
     * @param  list<array{type:string,label:string,excerpt:string}>  $services
     * @param  list<string>  $amounts
     * @param  list<string>  $knownSites
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string}>  $matchedBrands
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,recipient_type?:?string}>  $knownServices
     * @return array<string, bool>
     */
    private function buildSignals(array $services, array $amounts, array $knownSites, array $matchedBrands, array $knownServices): array
    {
        $serviceTypes = array_column($services, 'type');
        $knownServiceKeys = array_column($knownServices, 'key');
        $knownServiceCategories = array_column($knownServices, 'category');
        $knownServiceRecipientTypes = array_values(array_filter(array_map(
            static fn (array $service): ?string => isset($service['recipient_type']) && is_string($service['recipient_type']) ? $service['recipient_type'] : null,
            $knownServices
        )));
        $hasInsuranceCategory = in_array('insurance', $knownServiceCategories, true);
        $hasNonInsuranceCategory = count(array_diff($knownServiceCategories, ['insurance'])) > 0;

        return [
            'has_paid_amounts' => $amounts !== [],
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
            'has_score_service' => in_array('eqscoreplus', $knownServiceKeys, true),
            'has_psych_service' => in_array('my_psychologist', $knownServiceKeys, true),
        ];
    }

    /**
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string}>  $matchedBrands
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>}>  $knownServices
     * @param  list<array{type:string,label:string,excerpt:string}>  $services
     * @param  list<string>  $amounts
     * @param  array{key:string,label:string,source:string}  $templateStrategy
     */
    private function buildSummary(
        ?string $contractNumber,
        ?DateTimeImmutable $contractDate,
        array $coolingPeriod,
        array $knownSites,
        array $matchedBrands,
        array $knownServices,
        array $services,
        array $amounts,
        array $templateStrategy,
        string $documentType,
        ?string $companyName
    ): ?string
    {
        $parts = [];

        if ($documentType !== '' && ! str_contains(mb_strtolower($documentType), 'не определ')) {
            $parts[] = 'тип документа: '.$documentType;
        }

        if (is_string($companyName) && $companyName !== '') {
            $parts[] = 'компания: '.$companyName;
        }

        if ($contractNumber !== null) {
            $parts[] = 'Найден номер договора '.$contractNumber;
        }

        if ($contractDate !== null) {
            $parts[] = 'дата договора: '.$contractDate->format('d.m.Y');
        }

        if ($matchedBrands !== []) {
            $parts[] = 'распознаны бренды: '.implode(', ', array_slice(array_column($matchedBrands, 'label'), 0, 3));
        }

        if ($knownSites !== []) {
            $parts[] = 'распознаны известные площадки: '.implode(', ', array_slice($knownSites, 0, 3));
        }

        if ($knownServices !== []) {
            $parts[] = 'обнаружены типовые услуги: '.implode(', ', array_slice(array_column($knownServices, 'label'), 0, 3));
        }

        if ($services !== []) {
            $labels = $this->uniqueLimited(array_column($services, 'label'), 3);
            $parts[] = 'обнаружены признаки услуг: '.implode(', ', $labels);
        }

        if ($amounts !== []) {
            $parts[] = 'встречаются суммы: '.implode(', ', array_slice($amounts, 0, 3));
        }

        if (($templateStrategy['key'] ?? 'default') !== 'default') {
            $parts[] = 'рекомендуется стратегия шаблона: '.($templateStrategy['label'] ?? $templateStrategy['key']);
        }

        if (($coolingPeriod['cooling_period_valid'] ?? false) === true) {
            $daysLeft = $coolingPeriod['cooling_period_days_left'];
            $parts[] = 'договор в периоде охлаждения'.(is_int($daysLeft) ? ' (осталось дней: '.$daysLeft.')' : '');
        }

        if ($parts === []) {
            return 'Текст извлечён, но явные юридические сущности пока не распознаны.';
        }

        return Str::ucfirst(implode('; ', $parts)).'.';
    }

    /**
     * @param  list<string>  $organizations
     * @param  list<string>  $amounts
     * @param  list<string>  $knownSites
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string}>  $matchedBrands
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>}>  $knownServices
     * @param  list<array{type:string,label:string,excerpt:string}>  $services
     * @param  array{
     *     recipient_type:?string,
     *     recipient_entity:?string,
     *     recipient_label:?string,
     *     mfo:?string,
     *     insurer:?string,
     *     partner_service:?string,
     *     recipient_source:string,
     *     refundable_amount:?string,
     *     recommended_channel:string,
     *     legal_basis:list<string>
     * }  $domain
     */
    private function buildConfidence(
        ?string $contractNumber,
        ?DateTimeImmutable $contractDate,
        array $organizations,
        array $amounts,
        array $knownSites,
        array $matchedBrands,
        array $knownServices,
        array $services,
        array $domain
    ): float
    {
        $score = 0.18;

        if ($contractNumber !== null) {
            $score += 0.18;
        }

        if ($contractDate !== null) {
            $score += 0.08;
        }

        if ($organizations !== []) {
            $score += 0.16;
        }

        if ($amounts !== []) {
            $score += 0.16;
        }

        if ($knownSites !== []) {
            $score += 0.1;
        }

        if ($matchedBrands !== []) {
            $score += 0.08;
        }

        if ($knownServices !== []) {
            $score += min(0.12, 0.06 * count($knownServices));
        }

        if ($services !== []) {
            $score += min(0.2, 0.08 * count($services));
        }

        if (($domain['recipient_type'] ?? null) !== null) {
            $score += 0.08;
        }

        if (($domain['refundable_amount'] ?? null) !== null) {
            $score += 0.08;
        }

        return round(min(0.99, $score), 4);
    }

    /**
     * @param  list<string>  $base
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>}>  $knownServices
     * @return list<string>
     */
    private function mergeKnownServiceLegalBasis(array $base, array $knownServices): array
    {
        $items = $base;

        foreach ($knownServices as $service) {
            foreach ($service['legal_basis'] as $basis) {
                if (! in_array($basis, $items, true)) {
                    $items[] = $basis;
                }
            }
        }

        return array_values($items);
    }

    private function extractExcerpt(string $text, int $offset, int $radius): string
    {
        $start = max(0, $offset - $radius);
        $length = ($radius * 2) + 32;
        $excerpt = mb_substr($text, $start, $length);
        $excerpt = trim(preg_replace('/\s+/u', ' ', $excerpt) ?? $excerpt);

        if ($start > 0) {
            $excerpt = '...'.$excerpt;
        }

        if (($start + $length) < mb_strlen($text)) {
            $excerpt .= '...';
        }

        return $excerpt;
    }

    /**
     * @param  list<string>  $items
     * @return list<string>
     */
    private function uniqueLimited(array $items, int $limit): array
    {
        $unique = [];

        foreach ($items as $item) {
            $value = trim($item);

            if ($value === '' || in_array($value, $unique, true)) {
                continue;
            }

            $unique[] = $value;

            if (count($unique) >= $limit) {
                break;
            }
        }

        return $unique;
    }
}
