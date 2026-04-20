<?php

namespace App\Services;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class RefundCorpusTrainerService
{
    public function __construct(
        private readonly ExtractorService $extractor,
        private readonly DocumentAnalysisService $analysis,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function ingest(string $path, ?string $outputPath = null): array
    {
        $files = [];
        $brands = [];

        foreach ($this->discoverFiles($path) as $filePath) {
            $extracted = $this->extractor->extractFromAbsolutePath($filePath);
            $text = is_string($extracted['extracted_text'] ?? null) ? $extracted['extracted_text'] : '';
            $analysis = $text !== '' ? $this->analysis->analyze($text)->toArray() : null;
            $structured = $text !== '' ? $this->extractStructuredHints($text) : $this->emptyHints();

            $sample = [
                'file' => basename($filePath),
                'path' => $filePath,
                'kind' => strtolower(pathinfo($filePath, PATHINFO_EXTENSION)),
                'sample_type' => $this->detectSampleType(basename($filePath), $text),
                'status' => $extracted['status'] ?? 'unknown',
                'reason' => $extracted['reason'] ?? null,
                'analysis_source' => $extracted['analysis_source'] ?? null,
                'ocr_page_count' => (int) ($extracted['ocr_page_count'] ?? 0),
                'brand_keys' => $analysis !== null ? array_values(array_unique(array_map(
                    static fn (array $item): string => (string) ($item['key'] ?? ''),
                    array_values(array_filter($analysis['matched_brands'] ?? [], static fn ($item): bool => is_array($item)))
                ))) : [],
                'brand_labels' => $analysis !== null ? array_values(array_unique(array_map(
                    static fn (array $item): string => (string) ($item['label'] ?? ''),
                    array_values(array_filter($analysis['matched_brands'] ?? [], static fn ($item): bool => is_array($item)))
                ))) : [],
                'emails' => $structured['emails'],
                'urls' => $structured['urls'],
                'domains' => $structured['domains'],
                'entities' => $structured['entities'],
                'roles' => $structured['roles'],
                'service_items' => $structured['service_items'],
                'analysis_summary' => $analysis['summary'] ?? null,
                'analysis_domain' => $analysis['domain'] ?? null,
            ];

            $files[] = $sample;
            $this->aggregateBrands($brands, $sample);
        }

        $report = [
            'generated_at' => now()->toIso8601String(),
            'source_path' => $path,
            'files' => $files,
            'brands' => $brands,
            'learned_services' => $this->buildLearnedServices($brands, $files),
        ];

        $destination = $outputPath ?: storage_path('app/private/knowledge/refund_corpus.json');
        $directory = dirname($destination);

        if (! is_dir($directory)) {
            mkdir($directory, 0775, true);
        }

        file_put_contents(
            $destination,
            json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
        );

        return [
            'path' => $destination,
            'files_total' => count($files),
            'brands_total' => count($brands),
            'report' => $report,
        ];
    }

    /**
     * @return list<string>
     */
    private function discoverFiles(string $path): array
    {
        if (is_file($path)) {
            return [$path];
        }

        $allowed = ['pdf', 'docx', 'doc', 'jpg', 'jpeg', 'png'];
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        $files = [];

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $extension = strtolower($file->getExtension());

            if (! in_array($extension, $allowed, true)) {
                continue;
            }

            $files[] = $file->getPathname();
        }

        sort($files);

        return $files;
    }

    /**
     * @return array{
     *     emails:list<string>,
     *     urls:list<string>,
     *     domains:list<string>,
     *     entities:list<string>,
     *     roles:array{recipient:list<string>,lender:list<string>,partner:list<string>,insurer:list<string>,service_provider:list<string>},
     *     service_items:list<array{label:string,amount:?string,role:?string}>
     * }
     */
    private function extractStructuredHints(string $text): array
    {
        return [
            'emails' => $this->extractEmails($text),
            'urls' => $this->extractUrls($text),
            'domains' => $this->extractDomains($text),
            'entities' => $this->extractEntities($text),
            'roles' => $this->extractRoles($text),
            'service_items' => $this->extractServiceItems($text),
        ];
    }

    /**
     * @return array{
     *     emails:list<string>,
     *     urls:list<string>,
     *     domains:list<string>,
     *     entities:list<string>,
     *     roles:array{recipient:list<string>,lender:list<string>,partner:list<string>,insurer:list<string>,service_provider:list<string>},
     *     service_items:list<array{label:string,amount:?string,role:?string}>
     * }
     */
    private function emptyHints(): array
    {
        return [
            'emails' => [],
            'urls' => [],
            'domains' => [],
            'entities' => [],
            'roles' => [
                'recipient' => [],
                'lender' => [],
                'partner' => [],
                'insurer' => [],
                'service_provider' => [],
            ],
            'service_items' => [],
        ];
    }

    private function detectSampleType(string $filename, string $text): string
    {
        $subject = mb_strtolower($filename.' '.$text);

        if (str_contains($subject, 'заявление') || str_contains($subject, 'претенз')) {
            return 'claim_template';
        }

        if (str_contains($subject, 'индивидуальные условия') || str_contains($subject, 'договор займа')) {
            return 'contract';
        }

        return 'mixed';
    }

    /**
     * @return list<string>
     */
    private function extractEmails(string $text): array
    {
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/iu', $text, $matches);

        return $this->uniqueList($matches[0] ?? []);
    }

    /**
     * @return list<string>
     */
    private function extractUrls(string $text): array
    {
        preg_match_all('/https?:\/\/[^\s"<>()]+/iu', $text, $matches);

        return $this->uniqueList(array_map(
            static fn (string $item): string => rtrim($item, '.,;:)'),
            $matches[0] ?? []
        ));
    }

    /**
     * @return list<string>
     */
    private function extractDomains(string $text): array
    {
        $domains = [];

        foreach ($this->extractUrls($text) as $url) {
            $host = parse_url($url, PHP_URL_HOST);

            if (is_string($host) && $host !== '') {
                $domains[] = mb_strtolower($host);
            }
        }

        foreach ($this->extractEmails($text) as $email) {
            $parts = explode('@', mb_strtolower($email));

            if (count($parts) === 2 && $parts[1] !== '') {
                $domains[] = $parts[1];
            }
        }

        return $this->uniqueList($domains);
    }

    /**
     * @return list<string>
     */
    private function extractEntities(string $text): array
    {
        preg_match_all(
            '/(?:\b(?:ООО|АО|ПАО|САО|ИП|МФК|МКК|ПКО)\b(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,8}|'
            .'(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)'
            .'(?:\s+(?:[A-Za-zА-Яа-я0-9"«»().,\-]{1,40})){1,10})/u',
            $text,
            $matches
        );

        return $this->uniqueList(array_map(
            fn (string $item): string => $this->normalizeEntity($item),
            $matches[0] ?? []
        ));
    }

    /**
     * @return array{recipient:list<string>,lender:list<string>,partner:list<string>,insurer:list<string>,service_provider:list<string>}
     */
    private function extractRoles(string $text): array
    {
        return [
            'recipient' => $this->extractRoleEntities($text, [
                '/(?:^|\\s)(?:кому|в адрес|адресат)[:\\s]+((?:(?:ООО|АО|ПАО|САО|ИП|МФК|МКК|ПКО)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,10}))/u',
            ]),
            'lender' => $this->extractRoleEntities($text, [
                '/((?:(?:ООО|АО|ПАО|САО|ИП|МФК|МКК)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,10}))[^.]{0,120}?(?:именуем[а-я\\s]{0,30}займодавец|займодавец|заимодавец)/u',
                '/(?:займодавец|заимодавец|кредитор)[:\\s]+((?:(?:ООО|АО|ПАО|САО|ИП|МФК|МКК)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,10}))/u',
            ]),
            'partner' => $this->extractRoleEntities($text, [
                '/(?:принципал|агент|субагент|страхователь)[:\\s]+((?:(?:ООО|АО|ПАО|САО|ИП|МФК|МКК|ПКО)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,10}))/u',
            ]),
            'insurer' => $this->extractRoleEntities($text, [
                '/(?:страховщик)[:\\s]+((?:(?:ООО|АО|ПАО|САО)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,10}))/u',
            ]),
            'service_provider' => $this->extractRoleEntities($text, [
                '/(?:ооо\\s+["«]теледоктор\\s*24["»]|ооо\\s+["«]еюс["»]|ооо\\s+["«]цифромарс["»])/iu',
                '/(?:компания|исполнитель)[:\\s]+((?:(?:ООО|АО|ПАО|САО)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,8}|(?:Общество с ограниченной ответственностью|Акционерное общество|Публичное акционерное общество|Страховое акционерное общество)(?:\\s+(?:[A-Za-zА-Яа-я0-9"«»().,\\-]{1,40})){1,10}))/u',
            ]),
        ];
    }

    /**
     * @param  list<string>  $patterns
     * @return list<string>
     */
    private function extractRoleEntities(string $text, array $patterns): array
    {
        $entities = [];

        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $text, $matches);

            if (($matches[1] ?? []) !== []) {
                foreach ($matches[1] as $match) {
                    $entities[] = $this->normalizeEntity((string) $match);
                }

                continue;
            }

            foreach ($matches[0] ?? [] as $match) {
                $entities[] = $this->normalizeEntity((string) $match);
            }
        }

        return $this->uniqueList($entities);
    }

    /**
     * @return list<array{label:string,amount:?string,role:?string}>
     */
    private function extractServiceItems(string $text): array
    {
        $items = [];
        $patterns = [
            [
                'label' => static function (array $matches): string {
                    $label = trim((string) ($matches[1] ?? ''));

                    return $label !== '' ? $label : 'Пакет / дополнительная услуга';
                },
                'regex' => '/Пакет\s*:\s*([^\n\r.]{2,80}?)\.\s*Стоимость\s*:\s*(\d{1,3}(?:\s\d{3})*(?:[.,]\d{1,2})?)/iu',
                'amount_index' => 2,
                'role' => 'partner',
            ],
            [
                'label' => static function (array $matches): string {
                    $label = trim((string) ($matches[1] ?? ''));

                    return $label !== '' ? $label : 'Платная услуга';
                },
                'regex' => '/услуг[ауи]?\s+[«"]([^»"]+)[»"][^.]{0,220}?Стоимость\s+услуг[аи]?\s*:?\s*(\d{1,3}(?:\s\d{3})*(?:[.,]\d{1,2})?)/iu',
                'amount_index' => 2,
                'role' => 'service_provider',
            ],
            [
                'label' => static function (array $matches): string {
                    $label = trim((string) ($matches[1] ?? ''));

                    return $label !== '' ? $label : 'Платная услуга';
                },
                'regex' => '/по\s+программ[еы]\s+[«"]([^»"]+)[»"][^.]{0,220}?в\s+размере\s*(\d{1,3}(?:\s\d{3})*(?:[.,]\d{1,2})?)/iu',
                'amount_index' => 2,
                'role' => 'service_provider',
            ],
            [
                'label' => static function (array $matches): string {
                    $context = mb_strtolower((string) ($matches[0] ?? ''), 'UTF-8');

                    return match (true) {
                        str_contains($context, 'cashmed') => 'cashmed.ru',
                        str_contains($context, 'витамед') => 'ВитаМед',
                        str_contains($context, 'clickservice') => 'Clickservice',
                        default => 'Лицензия / ПО',
                    };
                },
                'regex' => '/(?:стоимость\s+лицензионного\s+ключа|предоставления\s+права\s+использования\s+программы)[^.\n]{0,180}(cashmed|витамед|clickservice)?[^.\n]{0,120}(\d{1,3}(?:\s\d{3})*(?:[.,]\d{1,2})?)/iu',
                'amount_index' => 2,
                'role' => 'service_provider',
            ],
            [
                'label' => 'Страхование',
                'regex' => '/(?:страхован[а-я\\s№"«»\\-0-9().]{0,180}?стоимост[ья]\\s+составляет\\s+)(\\d{1,3}(?:\\s\\d{3})*(?:[.,]\\d{1,2})?)/iu',
                'amount_index' => 1,
                'role' => 'insurer',
            ],
            [
                'label' => 'Телемедицина',
                'regex' => '/(?:телемедицин[а-я\\s"«»\\-0-9().]{0,180}?стоимост[ья]\\s+составляет\\s+)(\\d{1,3}(?:\\s\\d{3})*(?:[.,]\\d{1,2})?)/iu',
                'amount_index' => 1,
                'role' => 'service_provider',
            ],
            [
                'label' => 'Юридический сервис',
                'regex' => '/(?:юридическ[а-я\\s"«»\\-0-9().]{0,180}?стоимост[ья]\\s+составляет\\s+)(\\d{1,3}(?:\\s\\d{3})*(?:[.,]\\d{1,2})?)/iu',
                'amount_index' => 1,
                'role' => 'service_provider',
            ],
            [
                'label' => 'Лицензия / ПО',
                'regex' => '/(?:стоимость\\s+лицензи(?:и|онного\\s+ключа)|стоимость\\s+предоставления\\s+права\\s+использования|вознаграждени[ея]\\s+лицензиата)[^\\d]{0,180}(\\d{1,3}(?:\\s\\d{3})*(?:[.,]\\d{1,2})?)/iu',
                'amount_index' => 1,
                'role' => 'service_provider',
            ],
            [
                'label' => 'Пакет / дополнительная услуга',
                'regex' => '/(?:стоимость\\s+(?:пакета|услуги|программы)|сумма\\s+платы[^\\d]{0,120}?составлял[аи]?|плата\\s+за\\s+участие)[^\\d]{0,120}(\\d{1,3}(?:\\s\\d{3})*(?:[.,]\\d{1,2})?)/iu',
                'amount_index' => 1,
                'role' => 'partner',
            ],
        ];

        foreach ($patterns as $pattern) {
            preg_match_all($pattern['regex'], $text, $matches, PREG_SET_ORDER);

            foreach ($matches as $match) {
                $amountIndex = (int) ($pattern['amount_index'] ?? 1);
                $rawAmount = (string) ($match[$amountIndex] ?? '');
                $labelResolver = $pattern['label'] ?? 'Платная услуга';
                $label = is_callable($labelResolver)
                    ? trim((string) $labelResolver($match))
                    : trim((string) $labelResolver);

                if ($label === '' || $rawAmount === '') {
                    continue;
                }

                $items[] = [
                    'label' => $label,
                    'amount' => $this->formatAmount((string) $rawAmount),
                    'role' => $pattern['role'],
                ];
            }
        }

        $deduped = [];
        foreach ($items as $item) {
            $signature = mb_strtolower((string) ($item['label'] ?? '')).'|'.((string) ($item['amount'] ?? '')).'|'.((string) ($item['role'] ?? ''));
            $deduped[$signature] = $item;
        }

        return array_values(array_slice($deduped, 0, 20));
    }

    /**
     * @param  array<string, array<string, mixed>>  $brands
     * @param  list<array<string, mixed>>  $files
     * @return list<array{
     *     key:string,
     *     label:string,
     *     category:string,
     *     patterns:list<string>,
     *     template_strategy:?string,
     *     legal_basis:list<string>
     * }>
     */
    private function buildLearnedServices(array $brands, array $files): array
    {
        $learned = [];

        foreach ($brands as $brandKey => $brand) {
            $serviceItems = is_array($brand['service_items'] ?? null) ? $brand['service_items'] : [];
            $domains = is_array($brand['domains'] ?? null) ? $brand['domains'] : [];
            $providers = is_array($brand['service_providers'] ?? null) ? $brand['service_providers'] : [];

            foreach ($serviceItems as $serviceItem) {
                if (! is_array($serviceItem)) {
                    continue;
                }

                $label = trim((string) ($serviceItem['label'] ?? ''));
                if ($label === '') {
                    continue;
                }

                $category = $this->mapLearnedServiceCategory($label, (string) ($serviceItem['role'] ?? ''));
                $patterns = array_values(array_filter(array_unique(array_merge(
                    [$label],
                    $this->labelTokens($label),
                    $domains,
                    $providers
                ))));

                if ($patterns === []) {
                    continue;
                }

                $key = 'learned_'.trim((string) preg_replace('/[^a-z0-9]+/u', '_', mb_strtolower($brandKey.'_'.$label, 'UTF-8')), '_');
                $learned[$key] = [
                    'key' => $key,
                    'label' => $label,
                    'category' => $category,
                    'patterns' => array_slice($patterns, 0, 12),
                    'template_strategy' => $this->defaultTemplateStrategyForCategory($category),
                    'legal_basis' => [$this->defaultLegalBasisForCategory($category)],
                ];
            }
        }

        foreach ($files as $sample) {
            foreach ((array) ($sample['service_items'] ?? []) as $serviceItem) {
                if (! is_array($serviceItem)) {
                    continue;
                }

                $label = trim((string) ($serviceItem['label'] ?? ''));
                if ($label === '' || isset($learned['sample_'.md5($label)])) {
                    continue;
                }

                $category = $this->mapLearnedServiceCategory($label, (string) ($serviceItem['role'] ?? ''));
                $patterns = array_values(array_filter(array_unique(array_merge([$label], $this->labelTokens($label)))));
                if ($patterns === []) {
                    continue;
                }

                $key = 'sample_'.md5($label);
                $learned[$key] = [
                    'key' => $key,
                    'label' => $label,
                    'category' => $category,
                    'patterns' => array_slice($patterns, 0, 8),
                    'template_strategy' => $this->defaultTemplateStrategyForCategory($category),
                    'legal_basis' => [$this->defaultLegalBasisForCategory($category)],
                ];
            }
        }

        return array_values($learned);
    }

    /**
     * @return list<string>
     */
    private function labelTokens(string $label): array
    {
        $tokens = preg_split('/[^\p{L}\p{N}.]+/u', mb_strtolower($label, 'UTF-8')) ?: [];

        return array_values(array_filter($tokens, static fn (string $token): bool => mb_strlen(trim($token), 'UTF-8') >= 4));
    }

    private function mapLearnedServiceCategory(string $label, string $role): string
    {
        $haystack = mb_strtolower(trim($label.' '.$role), 'UTF-8');

        return match (true) {
            str_contains($haystack, 'страх') => 'insurance',
            str_contains($haystack, 'доктор') || str_contains($haystack, 'телемед') || str_contains($haystack, 'витамед') || str_contains($haystack, 'психолог') => 'health_service',
            str_contains($haystack, 'юрид') || str_contains($haystack, 'еюс') || str_contains($haystack, 'amulex') => 'legal_service',
            str_contains($haystack, 'лиценз') || str_contains($haystack, 'по') || str_contains($haystack, 'cashmed') || str_contains($haystack, 'clickservice') || str_contains($haystack, 'velstar') => 'software_access',
            default => 'ancillary_bundle',
        };
    }

    private function defaultTemplateStrategyForCategory(string $category): ?string
    {
        return match ($category) {
            'insurance' => 'insurance_refund_30_days',
            'health_service' => 'mixed_bundle_refund',
            'legal_service' => 'legal_consultation_refund',
            'software_access' => 'software_access_refund',
            default => 'ancillary_bundle_refund',
        };
    }

    private function defaultLegalBasisForCategory(string $category): string
    {
        return match ($category) {
            'insurance' => 'Отказ от страховой программы, подключённой одновременно с займом',
            'health_service' => 'Отказ от медицинской или телемедицинской дополнительной услуги',
            'legal_service' => 'Отказ от платной юридической услуги, не обязательной для получения займа',
            'software_access' => 'Отказ от платного лицензионного доступа или цифрового продукта',
            default => 'Отказ от дополнительной платной услуги, подключённой вместе с займом',
        };
    }

    /**
     * @param  array<string, array<string, mixed>>  $brands
     * @param  array<string, mixed>  $sample
     */
    private function aggregateBrands(array &$brands, array $sample): void
    {
        $brandKeys = array_values(array_filter($sample['brand_keys'] ?? [], static fn ($item): bool => is_string($item) && $item !== ''));

        foreach ($brandKeys as $brandKey) {
            if (! isset($brands[$brandKey])) {
                $brands[$brandKey] = [
                    'brand_key' => $brandKey,
                    'brand_labels' => [],
                    'sample_files' => [],
                    'emails' => [],
                    'domains' => [],
                    'contact_points' => [],
                    'legal_entities' => [],
                    'partners' => [],
                    'insurers' => [],
                    'service_providers' => [],
                    'service_items' => [],
                    'default_recipient' => [
                        'role' => null,
                        'label' => null,
                        'channel' => null,
                        'legal_address' => null,
                        'requisites' => null,
                    ],
                ];
            }

            $brand = &$brands[$brandKey];
            $brand['brand_labels'] = $this->mergeLists($brand['brand_labels'], $sample['brand_labels'] ?? []);
            $brand['sample_files'] = $this->mergeLists($brand['sample_files'], [$sample['file']]);
            $brand['emails'] = $this->mergeLists($brand['emails'], $sample['emails'] ?? []);
            $brand['domains'] = $this->mergeLists($brand['domains'], $sample['domains'] ?? []);
            $brand['legal_entities'] = $this->mergeLists($brand['legal_entities'], $sample['entities'] ?? []);
            $brand['partners'] = $this->mergeLists($brand['partners'], $sample['roles']['partner'] ?? []);
            $brand['insurers'] = $this->mergeLists($brand['insurers'], $sample['roles']['insurer'] ?? []);
            $brand['service_providers'] = $this->mergeLists($brand['service_providers'], $sample['roles']['service_provider'] ?? []);

            foreach ($sample['service_items'] ?? [] as $serviceItem) {
                if (! is_array($serviceItem)) {
                    continue;
                }

                $signature = ($serviceItem['label'] ?? '').'|'.($serviceItem['amount'] ?? '').'|'.($serviceItem['role'] ?? '');

                if (! isset($brand['service_items'][$signature])) {
                    $brand['service_items'][$signature] = $serviceItem;
                }
            }

            $contactPoints = array_map(static fn (string $email): string => 'E-mail: '.$email, $brand['emails']);
            $contactPoints = array_merge(
                $contactPoints,
                array_map(static fn (string $domain): string => 'Сайт/кабинет: '.$domain, $brand['domains'])
            );
            $analysisDomain = is_array($sample['analysis_domain'] ?? null) ? $sample['analysis_domain'] : [];
            $contactPoints = array_merge(
                $contactPoints,
                array_values(array_filter($analysisDomain['recipient_contact_points'] ?? [], static fn ($item): bool => is_string($item) && trim($item) !== ''))
            );
            $brand['contact_points'] = $this->mergeLists($brand['contact_points'], $contactPoints);

            if ($brand['default_recipient']['label'] === null) {
                $primary = $this->resolvePrimaryRecipient($sample);

                if ($primary !== null) {
                    $brand['default_recipient'] = array_merge($brand['default_recipient'], $primary);
                }
            }

            if (($brand['default_recipient']['channel'] ?? null) === null) {
                $brand['default_recipient']['channel'] = $this->buildChannel(
                    $brand['emails'],
                    $brand['domains']
                );
            }
        }

        foreach ($brands as &$brand) {
            if (is_array($brand['service_items'] ?? null)) {
                $brand['service_items'] = array_values($brand['service_items']);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $sample
     * @return array{role:string,label:string,channel:?string,legal_address:?string,requisites:?string}|null
     */
    private function resolvePrimaryRecipient(array $sample): ?array
    {
        $roles = is_array($sample['roles'] ?? null) ? $sample['roles'] : [];

        foreach (['recipient', 'lender', 'partner', 'insurer'] as $role) {
            $items = array_values(array_filter($roles[$role] ?? [], static fn ($item): bool => is_string($item) && $item !== ''));

            if ($items === []) {
                continue;
            }

            return [
                'role' => $role,
                'label' => $items[0],
                'channel' => $this->buildChannel($sample['emails'] ?? [], $sample['domains'] ?? []),
                'legal_address' => null,
                'requisites' => null,
            ];
        }

        $domain = is_array($sample['analysis_domain'] ?? null) ? $sample['analysis_domain'] : [];
        $label = is_string($domain['recipient_label'] ?? null) ? $domain['recipient_label'] : null;

        if ($label === null || $label === '') {
            return null;
        }

        return [
            'role' => is_string($domain['recipient_type'] ?? null) ? $domain['recipient_type'] : 'unknown',
            'label' => $label,
            'channel' => is_string($domain['recommended_channel'] ?? null)
                ? $domain['recommended_channel']
                : $this->buildChannel($sample['emails'] ?? [], $sample['domains'] ?? []),
            'legal_address' => is_string($domain['recipient_legal_address'] ?? null) ? $domain['recipient_legal_address'] : null,
            'requisites' => is_string($domain['recipient_requisites'] ?? null) ? $domain['recipient_requisites'] : null,
        ];
    }

    /**
     * @param  list<string>  $emails
     * @param  list<string>  $domains
     */
    private function buildChannel(array $emails, array $domains): ?string
    {
        $parts = [];

        if ($emails !== []) {
            $parts[] = 'e-mail: '.implode(', ', $emails);
        }

        if ($domains !== []) {
            $parts[] = 'сайт/личный кабинет: '.implode(', ', $domains);
        }

        return $parts !== [] ? 'Направьте заявление через '.implode('; ', $parts).'.' : null;
    }

    private function normalizeEntity(string $value): string
    {
        $normalized = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        $normalized = str_replace(
            [
                'Общество с ограниченной ответственностью',
                'Публичное акционерное общество',
                'Страховое акционерное общество',
                'Акционерное общество',
            ],
            [
                'ООО',
                'ПАО',
                'САО',
                'АО',
            ],
            $normalized
        );
        $normalized = trim($normalized, " \t\n\r\0\x0B,;:");

        return $normalized;
    }

    private function formatAmount(string $raw): string
    {
        $normalized = trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw);

        return $normalized.' ₽';
    }

    /**
     * @param  array<int, string>  $items
     * @return list<string>
     */
    private function uniqueList(array $items): array
    {
        $unique = [];

        foreach ($items as $item) {
            $item = trim($item);

            if ($item === '' || isset($unique[$item])) {
                continue;
            }

            $unique[$item] = $item;
        }

        return array_values($unique);
    }

    /**
     * @param  array<int, mixed>  $left
     * @param  array<int, mixed>  $right
     * @return list<string>
     */
    private function mergeLists(array $left, array $right): array
    {
        return $this->uniqueList(array_values(array_filter(array_merge($left, $right), static fn ($item): bool => is_string($item) && trim($item) !== '')));
    }
}
