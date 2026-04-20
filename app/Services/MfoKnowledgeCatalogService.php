<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

class MfoKnowledgeCatalogService
{
    /**
     * @var array{meta:array<string,mixed>,companies:list<array<string,mixed>>}|null
     */
    private ?array $catalog = null;

    /**
     * @var list<array<string,mixed>>|null
     */
    private ?array $presentedCompanies = null;

    /**
     * @var array<string,array<string,mixed>>|null
     */
    private ?array $seoArticles = null;

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        if ($this->presentedCompanies !== null) {
            return $this->presentedCompanies;
        }

        $this->presentedCompanies = array_map(
            fn (array $company): array => $this->presentCompany($company),
            $this->rawCompanies()
        );

        return $this->presentedCompanies;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        $resolvedSlug = $this->resolveSlug($slug);
        $company = $this->rawCompanyBySlug($resolvedSlug);

        return is_array($company)
            ? $this->presentCompany($company, $slug)
            : null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function extraSeoAliasPages(): array
    {
        $aliases = config('mfo_seo_overrides.aliases', []);

        if (! is_array($aliases)) {
            return [];
        }

        $pages = [];

        foreach ($aliases as $alias => $canonicalSlug) {
            if (! is_string($alias) || trim($alias) === '' || ! is_string($canonicalSlug) || trim($canonicalSlug) === '') {
                continue;
            }

            $normalizedAlias = trim(mb_strtolower($alias));
            $canonicalCompany = $this->rawCompanyBySlug(trim(mb_strtolower($canonicalSlug)));

            if (! is_array($canonicalCompany)) {
                continue;
            }

            $canonicalPage = $this->presentCompany($canonicalCompany);

            if ((string) ($canonicalPage['slug'] ?? '') === $normalizedAlias) {
                continue;
            }

            $pages[$normalizedAlias] = $this->presentCompany($canonicalCompany, $normalizedAlias);
        }

        return array_values($pages);
    }

    /**
     * @return array{company:array<string,mixed>,cluster:array<string,mixed>}|null
     */
    public function findCluster(string $companySlug, string $clusterSlug): ?array
    {
        $company = $this->findBySlug($companySlug);

        if (! is_array($company)) {
            return null;
        }

        foreach (($company['clusters'] ?? []) as $cluster) {
            if ((string) ($cluster['slug'] ?? '') === $clusterSlug) {
                return [
                    'company' => $company,
                    'cluster' => $cluster,
                ];
            }
        }

        return null;
    }

    /**
     * @return array{meta:array<string,mixed>,companies:list<array<string,mixed>>}
     */
    private function catalog(): array
    {
        if ($this->catalog !== null) {
            return $this->catalog;
        }

        $path = (string) config('mfo_catalog.catalog_path', '');

        if ($path === '' || ! File::exists($path)) {
            return $this->catalog = [
                'meta' => [],
                'companies' => [],
            ];
        }

        $decoded = json_decode((string) File::get($path), true);

        if (! is_array($decoded)) {
            return $this->catalog = [
                'meta' => [],
                'companies' => [],
            ];
        }

        return $this->catalog = [
            'meta' => is_array($decoded['meta'] ?? null) ? $decoded['meta'] : [],
            'companies' => array_values(array_filter(
                is_array($decoded['companies'] ?? null) ? $decoded['companies'] : [],
                static fn (mixed $company): bool => is_array($company)
            )),
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function rawCompanies(): array
    {
        return $this->catalog()['companies'];
    }

    /**
     * @return array<string,mixed>|null
     */
    private function rawCompanyBySlug(string $slug): ?array
    {
        foreach ($this->rawCompanies() as $company) {
            if ((string) ($company['slug'] ?? '') === $slug) {
                return $company;
            }
        }

        return null;
    }

    /**
     * @return array<string,mixed>
     */
    private function meta(): array
    {
        return $this->catalog()['meta'];
    }

    /**
     * @param  array<string,mixed>  $company
     * @return array<string,mixed>
     */
    private function presentCompany(array $company, ?string $requestedSlug = null): array
    {
        $canonicalSlug = (string) ($company['slug'] ?? '');
        $pageTemplate = is_array(config('mfo_catalog.page_template')) ? config('mfo_catalog.page_template') : [];
        $cases = $this->buildCases($company);
        $clusters = $this->buildClusters($company, $cases);
        $resolvedRequestedSlug = $requestedSlug !== null ? trim(mb_strtolower($requestedSlug)) : null;
        $canonicalOverride = $this->seoOverrideFor($canonicalSlug);
        $requestedOverride = ($resolvedRequestedSlug !== null && $resolvedRequestedSlug !== '' && $resolvedRequestedSlug !== $canonicalSlug)
            ? $this->seoOverrideFor($resolvedRequestedSlug)
            : [];

        if (
            $requestedOverride !== []
            && ($requestedOverride['generic_template'] ?? false) === true
            && ! array_key_exists('sections', $requestedOverride)
            && ! array_key_exists('faq', $requestedOverride)
        ) {
            unset($canonicalOverride['sections'], $canonicalOverride['faq']);
        }

        $hasRichStructuredOverride =
            is_array($canonicalOverride['sections'] ?? null)
            || is_array($canonicalOverride['faq'] ?? null)
            || is_array($requestedOverride['sections'] ?? null)
            || is_array($requestedOverride['faq'] ?? null);

        $seoOverride = $this->hydrateSeoOverride(
            array_replace_recursive($canonicalOverride, $requestedOverride),
            $company
        );
        $articleOverride = ! $hasRichStructuredOverride
            ? $this->seoArticleOverrideFor($company, $requestedSlug)
            : [];
        $publicSlug = ($resolvedRequestedSlug !== null && $resolvedRequestedSlug !== '')
            ? $resolvedRequestedSlug
            : (
                is_string($seoOverride['public_slug'] ?? null) && trim((string) $seoOverride['public_slug']) !== ''
                    ? trim((string) $seoOverride['public_slug'])
                    : $canonicalSlug
            );

        $presented = array_merge($company, [
            'canonical_slug' => $canonicalSlug,
            'slug' => $publicSlug,
            'title' => $this->interpolate((string) ($pageTemplate['title'] ?? '{brand}'), $company),
            'seo_title' => $this->interpolate((string) ($pageTemplate['title'] ?? '{brand}'), $company),
            'excerpt' => $this->interpolate((string) ($pageTemplate['excerpt'] ?? ''), $company),
            'intro' => $this->interpolate((string) ($pageTemplate['intro'] ?? ''), $company),
            'updated_at' => $this->updatedAtLabel(),
            'url' => $company['official_urls'][0] ?? null,
            'sections' => $this->buildSections(
                is_array($pageTemplate['sections'] ?? null) ? $pageTemplate['sections'] : [],
                $company
            ),
            'faq' => $this->buildFaq(
                is_array($pageTemplate['faq'] ?? null) ? $pageTemplate['faq'] : [],
                $company
            ),
            'facts' => $this->buildFacts($company),
            'clusters' => $clusters,
            'cases' => $cases,
        ]);

        if ($seoOverride !== []) {
            if (is_string($seoOverride['seo_title'] ?? null) && trim((string) $seoOverride['seo_title']) !== '') {
                $presented['seo_title'] = trim((string) $seoOverride['seo_title']);
            }

            if (is_string($seoOverride['title'] ?? null) && trim((string) $seoOverride['title']) !== '') {
                $presented['title'] = trim((string) $seoOverride['title']);
            }

            if (is_string($seoOverride['excerpt'] ?? null) && trim((string) $seoOverride['excerpt']) !== '') {
                $presented['excerpt'] = trim((string) $seoOverride['excerpt']);
            }

            if (is_string($seoOverride['intro'] ?? null) && trim((string) $seoOverride['intro']) !== '') {
                $presented['intro'] = trim((string) $seoOverride['intro']);
            }

            if (($seoOverride['generic_template'] ?? false) === true) {
                $presented['sections'] = $this->buildGenericSeoSections($seoOverride, $company);
                $presented['faq'] = $this->buildGenericSeoFaq($seoOverride, $company);
            }

            if (is_array($seoOverride['sections'] ?? null)) {
                $presented['sections'] = $this->buildSections($seoOverride['sections'], $company);
            }

            if (is_array($seoOverride['faq'] ?? null)) {
                $presented['faq'] = $this->buildFaq($seoOverride['faq'], $company);
            }
        }

        if ($articleOverride !== []) {
            if (is_string($articleOverride['seo_title'] ?? null) && trim((string) $articleOverride['seo_title']) !== '') {
                $presented['seo_title'] = trim((string) $articleOverride['seo_title']);
            }

            if (is_string($articleOverride['title'] ?? null) && trim((string) $articleOverride['title']) !== '') {
                $presented['title'] = trim((string) $articleOverride['title']);
            }

            if (is_string($articleOverride['excerpt'] ?? null) && trim((string) $articleOverride['excerpt']) !== '') {
                $presented['excerpt'] = trim((string) $articleOverride['excerpt']);
            }

            if (is_string($articleOverride['intro'] ?? null) && trim((string) $articleOverride['intro']) !== '') {
                $presented['intro'] = trim((string) $articleOverride['intro']);
            }

            if (is_array($articleOverride['article_body_paragraphs'] ?? null)) {
                $presented['article_body_paragraphs'] = array_values(array_filter(
                    $articleOverride['article_body_paragraphs'],
                    static fn (mixed $paragraph): bool => is_string($paragraph) && trim($paragraph) !== ''
                ));
            }

            if (($articleOverride['replace_sections'] ?? false) === true) {
                $presented['sections'] = [];
            }
        }

        return $presented;
    }

    /**
     * @param  array<string,mixed>  $override
     * @param  array<string,mixed>  $company
     * @return array<string,mixed>
     */
    private function hydrateSeoOverride(array $override, array $company): array
    {
        if (($override['generic_template'] ?? false) !== true) {
            return $override;
        }

        $brand = trim((string) ($override['brand'] ?? $company['brand_name'] ?? 'этой МФО'));

        if ($brand === '') {
            $brand = 'этой МФО';
        }

        if (! is_string($override['seo_title'] ?? null) || trim((string) ($override['seo_title'] ?? '')) === '') {
            $override['seo_title'] = "{$brand}: возврат денег, страховки и услуг";
        }

        if (! is_string($override['title'] ?? null) || trim((string) ($override['title'] ?? '')) === '') {
            $override['title'] = "Как вернуть деньги в {$brand}";
        }

        if (! is_string($override['excerpt'] ?? null) || trim((string) ($override['excerpt'] ?? '')) === '') {
            $override['excerpt'] = "Если у вас был займ в {$brand}, проверьте, можно ли вернуть переплату, страховку или навязанные услуги. Быстрая проверка без загрузки договора.";
        }

        if (! is_string($override['intro'] ?? null) || trim((string) ($override['intro'] ?? '')) === '') {
            $override['intro'] = "Если у вас был займ в {$brand}, возможно, у вас есть основания проверить возврат части денег. Многие думают, что после оформления займа уже ничего изменить нельзя, особенно если деньги уже списали, договор подписан, а услуга была подключена вместе с займом. Но на практике это не всегда так.";
        }

        return $override;
    }

    /**
     * @param  array<string,mixed>  $company
     * @return array<string,mixed>
     */
    private function seoArticleOverrideFor(array $company, ?string $requestedSlug = null): array
    {
        $article = $this->findSeoArticleForCompany($company, $requestedSlug);

        if ($article === null) {
            return [];
        }

        $paragraphs = array_values(array_filter(
            $article['paragraphs'] ?? [],
            static fn (mixed $paragraph): bool => is_string($paragraph) && trim((string) $paragraph) !== ''
        ));

        $intro = array_shift($paragraphs);

        return [
            'seo_title' => $article['seo_title'] ?? null,
            'title' => $article['title'] ?? null,
            'excerpt' => $article['excerpt'] ?? null,
            'intro' => $intro,
            'article_body_paragraphs' => $paragraphs,
            'replace_sections' => true,
        ];
    }

    /**
     * @param  array<string,mixed>  $company
     * @return array<string,mixed>|null
     */
    private function findSeoArticleForCompany(array $company, ?string $requestedSlug = null): ?array
    {
        $candidates = array_values(array_unique(array_filter([
            $this->normalizeSeoLookupKey((string) ($requestedSlug ?? '')),
            $this->normalizeSeoLookupKey((string) ($company['slug'] ?? '')),
            $this->normalizeSeoLookupKey((string) ($company['canonical_slug'] ?? '')),
            $this->normalizeSeoLookupKey((string) ($company['domain'] ?? '')),
            $this->normalizeSeoLookupKey((string) ($company['brand_name'] ?? '')),
            $this->normalizeSeoLookupKey((string) ($company['title'] ?? '')),
        ])));

        foreach ($candidates as $candidate) {
            $article = $this->seoArticles()[$candidate] ?? null;

            if (is_array($article)) {
                return $article;
            }
        }

        return null;
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function seoArticles(): array
    {
        if ($this->seoArticles !== null) {
            return $this->seoArticles;
        }

        $path = (string) config('mfo_catalog.seo_articles.source_path', '');

        if ($path === '' || ! File::exists($path)) {
            return $this->seoArticles = [];
        }

        return $this->seoArticles = $this->parseSeoArticleMarkdown((string) File::get($path));
    }

    /**
     * @return array<string,array<string,mixed>>
     */
    private function parseSeoArticleMarkdown(string $markdown): array
    {
        preg_match_all('/^##\s+\d+\.\s+(.+)$/m', $markdown, $matches, PREG_OFFSET_CAPTURE);

        $items = [];
        $headings = $matches[1] ?? [];

        foreach ($headings as $index => $headingMatch) {
            $brand = trim((string) ($headingMatch[0] ?? ''));
            $start = (int) ($matches[0][$index][1] ?? 0);
            $end = isset($matches[0][$index + 1][1])
                ? (int) $matches[0][$index + 1][1]
                : strlen($markdown);
            $chunk = trim(substr($markdown, $start, $end - $start));

            if ($brand === '' || $chunk === '') {
                continue;
            }

            $domain = $this->captureMarkdownField($chunk, 'Домен');
            $title = $this->captureMarkdownField($chunk, 'Title');
            $h1 = $this->captureMarkdownField($chunk, 'H1');
            $metaDescription = $this->captureMarkdownField($chunk, 'Meta description');
            $paragraphs = $this->extractArticleParagraphs($chunk);

            $article = array_filter([
                'brand' => $brand,
                'domain' => $domain,
                'seo_title' => $title,
                'title' => $h1,
                'excerpt' => $metaDescription,
                'paragraphs' => $paragraphs,
            ], static fn (mixed $value): bool => $value !== null && $value !== '');

            foreach (array_values(array_unique(array_filter([
                $this->normalizeSeoLookupKey($brand),
                $this->normalizeSeoLookupKey($domain ?? ''),
                $this->normalizeSeoLookupKey($h1 ?? ''),
                $this->normalizeSeoLookupKey($title ?? ''),
            ]))) as $key) {
                $items[$key] = $article;
            }
        }

        return $items;
    }

    private function captureMarkdownField(string $chunk, string $label): ?string
    {
        $pattern = '/\*\*'.preg_quote($label, '/').':\*\*\s*`?(.+?)`?\s*$/m';

        if (! preg_match($pattern, $chunk, $matches)) {
            return null;
        }

        $value = trim((string) ($matches[1] ?? ''));

        return $value !== '' ? $value : null;
    }

    /**
     * @return list<string>
     */
    private function extractArticleParagraphs(string $chunk): array
    {
        $lines = preg_split('/\R/u', $chunk) ?: [];
        $paragraphs = [];
        $buffer = [];
        $capture = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if (str_starts_with($trimmed, '**Meta description:**')) {
                $capture = true;
                $buffer = [];

                continue;
            }

            if (! $capture) {
                continue;
            }

            if ($trimmed === '' || $trimmed === '---') {
                if ($buffer !== []) {
                    $paragraph = trim(implode(' ', $buffer));

                    if ($paragraph !== '') {
                        $paragraphs[] = $paragraph;
                    }

                    $buffer = [];
                }

                continue;
            }

            if (
                str_starts_with($trimmed, 'Пройти быстрый тест без загрузки договора:')
                || str_starts_with($trimmed, 'Если есть документы, выписка или чек')
            ) {
                break;
            }

            if (str_starts_with($trimmed, '**Домен:**') || str_starts_with($trimmed, '**Title:**') || str_starts_with($trimmed, '**H1:**')) {
                continue;
            }

            $buffer[] = $trimmed;
        }

        if ($buffer !== []) {
            $paragraph = trim(implode(' ', $buffer));

            if ($paragraph !== '') {
                $paragraphs[] = $paragraph;
            }
        }

        return $paragraphs;
    }

    private function normalizeSeoLookupKey(string $value): string
    {
        $normalized = trim(mb_strtolower($value));

        if ($normalized === '') {
            return '';
        }

        $normalized = str_replace(['https://', 'http://', 'www.', 'online-ui.'], '', $normalized);
        $normalized = preg_replace('/\.(ru|com|su|рф)$/u', '', $normalized) ?? $normalized;
        $normalized = str_replace(['«', '»', '"', "'", '`'], '', $normalized);
        $normalized = preg_replace('/^как вернуть деньги в\s+/u', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/:\s*возврат.*$/u', '', $normalized) ?? $normalized;
        $normalized = str_replace('ё', 'е', $normalized);
        $normalized = preg_replace('/\s+/u', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/[^a-zа-я0-9]+/u', '', $normalized) ?? $normalized;

        return trim($normalized);
    }

    private function resolveSlug(string $slug): string
    {
        $normalized = trim(mb_strtolower($slug));

        if ($normalized === '') {
            return $slug;
        }

        $aliases = config('mfo_seo_overrides.aliases', []);

        if (! is_array($aliases)) {
            return $slug;
        }

        $resolved = $aliases[$normalized] ?? null;

        return is_string($resolved) && trim($resolved) !== '' ? trim($resolved) : $slug;
    }

    /**
     * @return array<string,mixed>
     */
    private function seoOverrideFor(string $slug): array
    {
        $companies = config('mfo_seo_overrides.companies', []);

        if (! is_array($companies)) {
            return [];
        }

        $override = $companies[$slug] ?? null;

        return is_array($override) ? $override : [];
    }

    /**
     * @param  array<string,mixed>  $override
     * @param  array<string,mixed>  $company
     * @return list<array<string,mixed>>
     */
    private function buildGenericSeoSections(array $override, array $company): array
    {
        $brand = trim((string) ($override['brand'] ?? $company['brand_name'] ?? 'этой МФО'));

        return $this->buildSections([
            [
                'title' => 'Что можно проверить на возврат',
                'paragraphs' => [
                    "Если у вас был займ в {$brand}, сначала стоит понять, есть ли основания проверить возврат части денег. Чаще всего спор возникает не по самому займу, а по переплате, страховкам, дополнительным услугам и платным сервисам, которые шли рядом с договором.",
                    'Самая частая ошибка — решать заранее, что “уже поздно” или “там, наверное, ничего нет”. На практике без проверки документов и списаний это почти всегда просто догадка.',
                ],
                'list' => [
                    'часть переплаты',
                    'дополнительные услуги',
                    'страховки',
                    'платные сервисы',
                    'отдельные спорные списания',
                ],
            ],
            [
                'title' => 'Почему люди теряют деньги',
                'paragraphs' => [
                    "Большинство людей не понимает, есть ли вообще основания для возврата по {$brand}. Документы выглядят обычными, списания привычными, а спорная сумма обнаруживается уже позже, когда разбираться морально тяжелее.",
                    'Из-за этого человек либо вообще ничего не делает, либо пытается разбираться в стрессе и быстро бросает. В итоге деньги так и остаются у компании.',
                ],
            ],
            [
                'title' => 'Почему самостоятельно разобраться трудно',
                'paragraphs' => [
                    'Когда у человека уже есть займ, кредит или другая финансовая нагрузка, сил на спокойный разбор бумаг обычно нет. Именно поэтому самостоятельная попытка часто заканчивается ощущением, что “ничего вернуть нельзя”, даже если шанс на возврат был.',
                    'Нормальный порядок здесь один: сначала получить понятную проверку ситуации, а уже потом решать, стоит ли идти дальше.',
                ],
            ],
            [
                'title' => 'Что подойдёт для проверки',
                'paragraphs' => [
                    'Для первичного разбора не нужен идеальный архив документов. Часто уже хватает того, что реально осталось после оформления займа.',
                ],
                'list' => [
                    'договор',
                    'выписка',
                    'чек',
                    'скрин списания',
                ],
            ],
            [
                'title' => 'Что делать, если деньги уже списали',
                'paragraphs' => [
                    'Сам факт списания не означает, что проверка бесполезна. Наоборот, именно после списаний чаще всего и становится видно, есть ли переплата или спорные услуги.',
                    "Если ситуация связана с {$brand}, сначала лучше спокойно проверить документы и платежи, а не строить выводы на ощущениях.",
                ],
            ],
        ], $company);
    }

    /**
     * @param  array<string,mixed>  $override
     * @param  array<string,mixed>  $company
     * @return list<array{question:string,answer:string}>
     */
    private function buildGenericSeoFaq(array $override, array $company): array
    {
        $brand = trim((string) ($override['brand'] ?? $company['brand_name'] ?? 'этой МФО'));

        return $this->buildFaq([
            [
                'question' => "Можно ли вернуть деньги, если займ в {$brand} уже оформлен?",
                'answer' => 'Да, сам факт оформления займа не закрывает вопрос по переплате, страховкам, дополнительным услугам и спорным списаниям.',
            ],
            [
                'question' => 'Есть ли шанс на возврат, если деньги уже списали?',
                'answer' => 'Да. Сам факт списания не означает, что ситуация бесперспективна. Сначала нужно понять, за что именно ушли деньги.',
            ],
            [
                'question' => 'Что делать, если нет договора под рукой?',
                'answer' => 'Можно начать с выписки, чека или скрина списания. Для первичного разбора этого часто уже достаточно.',
            ],
            [
                'question' => 'Можно ли начать проверку без документов?',
                'answer' => 'Да, можно начать с короткого теста, а потом уже собрать документы, если ситуация выглядит перспективной.',
            ],
        ], $company);
    }

    /**
     * @param  array<string,mixed>  $company
     * @return list<array<string,mixed>>
     */
    private function buildFacts(array $company): array
    {
        $facts = [
            ['label' => 'Бренд', 'value' => $company['brand_name'] ?? null],
            ['label' => 'Юрлицо', 'value' => $company['legal_name'] ?? null],
            ['label' => 'Тип', 'value' => $company['type'] ?? null],
            ['label' => 'Номер в реестре ЦБ', 'value' => $company['registry_number'] ?? null],
            ['label' => 'Домен', 'value' => $company['domain'] ?? null],
            ['label' => 'Телефон', 'value' => implode(', ', is_array($company['phones'] ?? null) ? array_slice($company['phones'], 0, 2) : [])],
            ['label' => 'Email', 'value' => implode(', ', is_array($company['emails'] ?? null) ? array_slice($company['emails'], 0, 2) : [])],
        ];

        return array_values(array_filter(
            $facts,
            static fn (array $item): bool => is_string($item['value'] ?? null) && trim((string) $item['value']) !== ''
        ));
    }

    /**
     * @param  array<string,mixed>  $company
     * @param  list<array<string,mixed>>  $cases
     * @return list<array<string,mixed>>
     */
    private function buildClusters(array $company, array $cases): array
    {
        $allowedTopics = array_values(array_filter(
            is_array($company['article_topics'] ?? null) ? $company['article_topics'] : [],
            static fn (mixed $topic): bool => is_string($topic) && trim($topic) !== ''
        ));

        $clusters = [];

        foreach (is_array(config('mfo_catalog.topics')) ? config('mfo_catalog.topics') : [] as $topic) {
            if (! is_array($topic)) {
                continue;
            }

            $slug = (string) ($topic['slug'] ?? '');

            if ($slug === '' || ($allowedTopics !== [] && ! in_array($slug, $allowedTopics, true))) {
                continue;
            }

            $clusters[] = [
                'slug' => $slug,
                'eyebrow' => $this->interpolate((string) ($topic['label'] ?? ''), $company),
                'title' => $this->interpolate((string) ($topic['title'] ?? ''), $company),
                'excerpt' => $this->interpolate((string) ($topic['excerpt'] ?? ''), $company),
                'intro' => $this->interpolate((string) ($topic['intro'] ?? ''), $company),
                'sections' => $this->buildSections(
                    is_array($topic['sections'] ?? null) ? $topic['sections'] : [],
                    $company
                ),
                'faq' => $this->buildFaq(
                    is_array($topic['faq'] ?? null) ? $topic['faq'] : [],
                    $company
                ),
                'cases' => $slug === 'cases' ? $cases : [],
            ];
        }

        return $clusters;
    }

    /**
     * @param  array<string,mixed>  $company
     * @return list<array<string,mixed>>
     */
    private function buildCases(array $company): array
    {
        $cases = [];

        foreach (is_array(config('mfo_catalog.case_templates')) ? config('mfo_catalog.case_templates') : [] as $template) {
            if (! is_array($template)) {
                continue;
            }

            $cases[] = [
                'slug' => (string) ($template['slug'] ?? ''),
                'title' => $this->interpolate((string) ($template['title'] ?? ''), $company),
                'excerpt' => $this->interpolate((string) ($template['excerpt'] ?? ''), $company),
                'lead' => $this->interpolate((string) ($template['lead'] ?? ''), $company),
                'sections' => $this->buildSections(
                    is_array($template['sections'] ?? null) ? $template['sections'] : [],
                    $company
                ),
            ];
        }

        return $cases;
    }

    /**
     * @param  list<mixed>  $sections
     * @param  array<string,mixed>  $company
     * @return list<array<string,mixed>>
     */
    private function buildSections(array $sections, array $company): array
    {
        $result = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }

            $paragraphs = [];

            foreach (is_array($section['paragraphs'] ?? null) ? $section['paragraphs'] : [] as $paragraph) {
                if (! is_string($paragraph)) {
                    continue;
                }

                $paragraphs[] = $this->interpolate($paragraph, $company);
            }

            $list = [];

            foreach (is_array($section['list'] ?? null) ? $section['list'] : [] as $item) {
                if (! is_string($item)) {
                    continue;
                }

                $list[] = $this->interpolate($item, $company);
            }

            $result[] = [
                'title' => $this->interpolate((string) ($section['title'] ?? ''), $company),
                'paragraphs' => $paragraphs,
                'list' => $list,
            ];
        }

        return $result;
    }

    /**
     * @param  list<mixed>  $faqItems
     * @param  array<string,mixed>  $company
     * @return list<array{question:string,answer:string}>
     */
    private function buildFaq(array $faqItems, array $company): array
    {
        $result = [];

        foreach ($faqItems as $item) {
            if (! is_array($item)) {
                continue;
            }

            $question = $this->interpolate((string) ($item['question'] ?? ''), $company);
            $answer = $this->interpolate((string) ($item['answer'] ?? ''), $company);

            if ($question === '' || $answer === '') {
                continue;
            }

            $result[] = [
                'question' => $question,
                'answer' => $answer,
            ];
        }

        return $result;
    }

    /**
     * @param  array<string,mixed>  $company
     */
    private function interpolate(string $value, array $company = []): string
    {
        $brand = (string) ($company['brand_name'] ?? 'МФО');
        $domain = (string) ($company['domain'] ?? 'официальный сайт');
        $legalName = (string) ($company['legal_name'] ?? 'юридическое лицо');
        $type = (string) ($company['type'] ?? 'МФО');

        return trim(strtr($value, [
            '{brand}' => $brand,
            '{domain}' => $domain,
            '{legal_name}' => $legalName,
            '{type}' => $type,
        ]));
    }

    private function updatedAtLabel(): string
    {
        $snapshotDate = (string) ($this->meta()['registry_snapshot_date'] ?? '');

        if ($snapshotDate !== '') {
            return 'По реестру ЦБ на '.$snapshotDate;
        }

        $generatedAt = (string) ($this->meta()['generated_at'] ?? '');

        return $generatedAt !== '' ? 'Обновлено '.$generatedAt : 'Обновлено';
    }
}
