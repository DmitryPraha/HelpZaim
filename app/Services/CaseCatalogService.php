<?php

namespace App\Services;

use App\Models\ContentCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class CaseCatalogService
{
    /**
     * @var array{meta:array<string,mixed>,cases:list<array<string,mixed>>}|null
     */
    private ?array $catalog = null;

    /**
     * @var list<array<string,mixed>>|null
     */
    private ?array $presentedCases = null;

    /**
     * @var list<array<string,mixed>>|null
     */
    private ?array $supplementalCases = null;

    /**
     * @var list<array<string,mixed>>|null
     */
    private ?array $managedCases = null;

    /**
     * @var list<string>|null
     */
    private ?array $managedHiddenSlugs = null;

    /**
     * @var list<array<string,mixed>>|null
     */
    private ?array $supplementalGalleryCases = null;

    /**
     * @return list<array<string,mixed>>
     */
    public function all(): array
    {
        if ($this->presentedCases !== null) {
            return $this->presentedCases;
        }

        $this->presentedCases = array_map(
            fn (array $case): array => $this->presentCase($case),
            $this->rawCases()
        );

        return $this->presentedCases;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        foreach ($this->all() as $case) {
            if ((string) ($case['slug'] ?? '') === $slug) {
                return $case;
            }

            foreach (($case['legacy_slugs'] ?? []) as $legacySlug) {
                if ((string) $legacySlug === $slug) {
                    return $case;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function previewBySlug(string $slug): ?array
    {
        $slug = trim($slug);

        if ($slug === '') {
            return null;
        }

        if (Schema::hasTable('content_cases')) {
            $managed = ContentCase::query()
                ->with('images')
                ->where('slug', $slug)
                ->first();

            if ($managed instanceof ContentCase) {
                return $this->presentCase($this->mapManagedCase($managed));
            }
        }

        return $this->findBySlug($slug);
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function featured(?int $limit = null): array
    {
        $limit ??= (int) config('case_catalog.featured_limit', 6);

        return array_slice($this->all(), 0, max(1, $limit));
    }

    /**
     * @param  list<string>  $slugs
     * @return list<array<string,mixed>>
     */
    public function pickBySlugs(array $slugs, ?int $limit = null): array
    {
        $catalog = [];

        foreach ($this->all() as $case) {
            $catalog[(string) ($case['slug'] ?? '')] = $case;

            foreach (($case['legacy_slugs'] ?? []) as $legacySlug) {
                $legacySlug = (string) $legacySlug;

                if ($legacySlug !== '' && ! isset($catalog[$legacySlug])) {
                    $catalog[$legacySlug] = $case;
                }
            }
        }

        $picked = [];

        foreach ($slugs as $slug) {
            if (isset($catalog[$slug])) {
                $picked[] = $catalog[$slug];
            }
        }

        if ($limit !== null) {
            return array_slice($picked, 0, max(1, $limit));
        }

        return $picked;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function forCompanyBrand(string $brand, ?string $excludeSlug = null, int $limit = 3): array
    {
        $normalizedBrand = $this->normalize($brand);
        $matches = array_values(array_filter(
            $this->all(),
            fn (array $case): bool => $this->normalize((string) ($case['company_brand'] ?? '')) === $normalizedBrand
                && (string) ($case['slug'] ?? '') !== $excludeSlug
        ));

        return array_slice($matches, 0, max(1, $limit));
    }

    /**
     * @return array{meta:array<string,mixed>,cases:list<array<string,mixed>>}
     */
    private function catalog(): array
    {
        if ($this->catalog !== null) {
            return $this->catalog;
        }

        $path = (string) config('case_catalog.path', '');

        if ($path === '' || ! File::exists($path)) {
            return $this->catalog = ['meta' => [], 'cases' => []];
        }

        $decoded = json_decode((string) File::get($path), true);

        if (! is_array($decoded)) {
            return $this->catalog = ['meta' => [], 'cases' => []];
        }

        return $this->catalog = [
            'meta' => is_array($decoded['meta'] ?? null) ? $decoded['meta'] : [],
            'cases' => array_values(array_filter(
                is_array($decoded['cases'] ?? null) ? $decoded['cases'] : [],
                static fn (mixed $case): bool => is_array($case)
            )),
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function rawCases(): array
    {
        $cases = [];

        foreach ($this->managedCases() as $case) {
            $slug = (string) ($case['slug'] ?? '');

            if ($slug === '') {
                continue;
            }

            $cases[$slug] = $case;
        }

        $hidden = array_fill_keys($this->managedHiddenSlugs(), true);

        foreach (array_merge($this->catalog()['cases'], $this->supplementalCases()) as $case) {
            $slug = (string) ($case['slug'] ?? '');

            if ($slug === '' || isset($cases[$slug]) || isset($hidden[$slug])) {
                continue;
            }

            $cases[$slug] = $case;
        }

        return array_values($cases);
    }

    /**
     * @param  array<string,mixed>  $case
     * @return array<string,mixed>
     */
    private function presentCase(array $case): array
    {
        $amountDisputed = $this->formatMoney($case['amount_disputed'] ?? null);
        $amountRefunded = $this->formatMoney($case['amount_refunded'] ?? null);
        $extraFee = $this->formatMoney($case['extra_fee'] ?? null);
        $netResult = $this->formatMoney($case['net_result'] ?? null);
        $gallery = $this->normalizeGallery(is_array($case['gallery'] ?? null) ? $case['gallery'] : []);

        if ($gallery === []) {
            $gallery = $this->resolveFallbackGallery($case);
        }

        $breakdown = array_values(array_filter(
            array_map(function (mixed $item): ?array {
                if (! is_array($item)) {
                    return null;
                }

                $amount = $this->formatMoney($item['amount'] ?? null);

                if ($amount === null) {
                    return null;
                }

                return [
                    'amount' => $item['amount'] ?? null,
                    'amount_label' => $amount,
                    'label' => (string) ($item['label'] ?? ''),
                ];
            }, is_array($case['breakdown'] ?? null) ? $case['breakdown'] : []),
            static fn (?array $item): bool => is_array($item)
        ));

        return array_merge($case, [
            'url' => route('cases.show', ['slug' => $case['slug']]),
            'eyebrow' => $this->eyebrow($case),
            'amount_disputed_label' => $amountDisputed,
            'amount_refunded_label' => $amountRefunded,
            'extra_fee_label' => $extraFee,
            'net_result_label' => $netResult,
            'breakdown' => $breakdown,
            'timeline_label' => isset($case['timeline_days']) ? ((int) $case['timeline_days']).' дней' : null,
            'gallery' => $gallery,
        ]);
    }

    /**
     * @param  list<array<string,mixed>>  $images
     * @return list<array<string,string>>
     */
    private function normalizeGallery(array $images): array
    {
        return array_values(array_filter(
            array_map(function (mixed $image): ?array {
                if (! is_array($image)) {
                    return null;
                }

                $path = trim((string) ($image['image'] ?? $image['image_path'] ?? ''));

                if ($path === '') {
                    return null;
                }

                return [
                    'image' => $path,
                    'alt' => trim((string) ($image['alt'] ?? $image['caption'] ?? 'Кейс возврата денег')),
                    'eyebrow' => trim((string) ($image['eyebrow'] ?? '')),
                    'caption' => trim((string) ($image['caption'] ?? '')),
                    'company_name' => trim((string) ($image['company_name'] ?? '')),
                    'refund_date' => trim((string) ($image['refund_date'] ?? '')),
                ];
            }, $images),
            static fn (?array $image): bool => is_array($image)
        ));
    }

    /**
     * @param  array<string,mixed>  $case
     * @return list<array<string,string>>
     */
    private function resolveFallbackGallery(array $case): array
    {
        $slug = trim((string) ($case['slug'] ?? ''));
        $title = $this->normalize((string) ($case['title'] ?? ''));

        foreach ($this->supplementalGalleryCases() as $candidate) {
            $candidateSlug = trim((string) ($candidate['slug'] ?? ''));
            $candidateTitle = $this->normalize((string) ($candidate['title'] ?? ''));
            $legacySlugs = array_values(array_filter(array_map(
                static fn (mixed $legacy): string => trim((string) $legacy),
                is_array($candidate['legacy_slugs'] ?? null) ? $candidate['legacy_slugs'] : []
            )));

            if ($slug !== '' && ($candidateSlug === $slug || in_array($slug, $legacySlugs, true))) {
                return $this->normalizeGallery(is_array($candidate['gallery'] ?? null) ? $candidate['gallery'] : []);
            }

            if ($title !== '' && $candidateTitle !== '' && $candidateTitle === $title) {
                return $this->normalizeGallery(is_array($candidate['gallery'] ?? null) ? $candidate['gallery'] : []);
            }
        }

        $breakdownGallery = $this->resolveFallbackGalleryByAmounts($this->extractBreakdownAmounts($case), $case);

        if ($breakdownGallery !== []) {
            return $breakdownGallery;
        }

        return $this->resolveFallbackGalleryByAmounts(array_values(array_filter([
            $this->numericAmount($case['amount_refunded'] ?? null),
            $this->numericAmount($case['amount_disputed'] ?? null),
        ], static fn (?float $amount): bool => $amount !== null)), $case);
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function supplementalGalleryCases(): array
    {
        if ($this->supplementalGalleryCases !== null) {
            return $this->supplementalGalleryCases;
        }

        return $this->supplementalGalleryCases = array_values(array_filter(
            $this->supplementalCases(),
            fn (array $case): bool => $this->normalizeGallery(is_array($case['gallery'] ?? null) ? $case['gallery'] : []) !== []
        ));
    }

    /**
     * @param  list<float>  $amounts
     * @param  array<string,mixed>  $case
     * @return list<array<string,string>>
     */
    private function resolveFallbackGalleryByAmounts(array $amounts, array $case): array
    {
        $gallery = [];
        $usedSlugs = [];

        foreach ($amounts as $amount) {
            $matches = array_values(array_filter(
                $this->supplementalGalleryCases(),
                fn (array $candidate): bool => $this->matchesSupplementalAmount($candidate, $amount)
                    && ! in_array((string) ($candidate['slug'] ?? ''), $usedSlugs, true)
            ));

            if ($matches === []) {
                continue;
            }

            if (count($matches) === 1) {
                $candidate = $matches[0];
                $normalizedGallery = $this->normalizeGallery(is_array($candidate['gallery'] ?? null) ? $candidate['gallery'] : []);

                if ($normalizedGallery !== []) {
                    $gallery[] = $normalizedGallery[0];
                    $usedSlugs[] = (string) ($candidate['slug'] ?? '');
                }

                continue;
            }

            $filtered = $this->filterFallbackGalleryMatches($matches, $case);
            $candidate = $filtered[0] ?? null;

            if (is_array($candidate)) {
                $normalizedGallery = $this->normalizeGallery(is_array($candidate['gallery'] ?? null) ? $candidate['gallery'] : []);

                if ($normalizedGallery !== []) {
                    $gallery[] = $normalizedGallery[0];
                    $usedSlugs[] = (string) ($candidate['slug'] ?? '');
                }
            }
        }

        return $gallery;
    }

    /**
     * @param  list<array<string,mixed>>  $matches
     * @param  array<string,mixed>  $case
     * @return list<array<string,mixed>>
     */
    private function filterFallbackGalleryMatches(array $matches, array $case): array
    {
        $productType = trim((string) ($case['product_type'] ?? ''));
        $marker = $this->normalize((string) ($case['marker'] ?? ''));
        $brand = $this->normalize((string) ($case['company_brand'] ?? ''));

        $byProduct = array_values(array_filter(
            $matches,
            static fn (array $candidate): bool => trim((string) ($candidate['product_type'] ?? '')) === $productType
        ));

        if (count($byProduct) === 1) {
            return $byProduct;
        }

        $pool = $byProduct !== [] ? $byProduct : $matches;

        if ($marker !== '') {
            $byMarker = array_values(array_filter(
                $pool,
                fn (array $candidate): bool => $this->normalize((string) ($candidate['marker'] ?? '')) === $marker
            ));

            if (count($byMarker) === 1) {
                return $byMarker;
            }

            if ($byMarker !== []) {
                $pool = $byMarker;
            }
        }

        if ($brand !== '') {
            $byBrand = array_values(array_filter(
                $pool,
                fn (array $candidate): bool => $this->normalize((string) ($candidate['company_brand'] ?? '')) === $brand
            ));

            if (count($byBrand) === 1) {
                return $byBrand;
            }
        }

        return $pool;
    }

    /**
     * @param  array<string,mixed>  $candidate
     */
    private function matchesSupplementalAmount(array $candidate, float $amount): bool
    {
        $candidateAmount = $this->numericAmount($candidate['amount_refunded'] ?? $candidate['amount_disputed'] ?? null);

        return $candidateAmount !== null && abs($candidateAmount - $amount) < 1.01;
    }

    /**
     * @param  array<string,mixed>  $case
     * @return list<float>
     */
    private function extractBreakdownAmounts(array $case): array
    {
        $amounts = [];

        foreach (is_array($case['breakdown'] ?? null) ? $case['breakdown'] : [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $amount = $this->numericAmount($item['amount'] ?? null);

            if ($amount !== null) {
                $amounts[] = $amount;
            }
        }

        return $amounts;
    }

    private function numericAmount(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /**
     * @param  array<string,mixed>  $case
     */
    private function eyebrow(array $case): string
    {
        $product = match ((string) ($case['product_type'] ?? '')) {
            'mortgage' => 'Ипотека',
            'credit' => 'Кредит',
            'auto' => 'Автокредит',
            default => 'МФО',
        };

        $brand = trim((string) ($case['company_brand'] ?? ''));

        return trim($product.($brand !== '' ? ' / '.$brand : ''));
    }

    private function formatMoney(mixed $value): ?string
    {
        if (! is_numeric($value)) {
            return null;
        }

        return number_format((float) $value, 0, ',', ' ').' ₽';
    }

    private function normalize(string $value): string
    {
        return mb_strtolower(trim($value));
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function supplementalCases(): array
    {
        if ($this->supplementalCases !== null) {
            return $this->supplementalCases;
        }

        $path = (string) config('case_catalog.supplemental_markdown_path', '');

        if ($path === '' || ! File::exists($path)) {
            return $this->supplementalCases = [];
        }

        $markdown = (string) File::get($path);

        if (trim($markdown) === '') {
            return $this->supplementalCases = [];
        }

        preg_match_all('/^##\s+(.+)$/m', $markdown, $matches, PREG_OFFSET_CAPTURE);

        if (($matches[0] ?? []) === [] || ($matches[1] ?? []) === []) {
            return $this->supplementalCases = [];
        }

        $cases = [];
        $headingCount = count($matches[0]);

        for ($index = 0; $index < $headingCount; $index++) {
            $heading = trim((string) ($matches[1][$index][0] ?? ''));
            $chunkStart = (int) ($matches[0][$index][1] ?? 0);
            $chunkEnd = $index + 1 < $headingCount
                ? (int) ($matches[0][$index + 1][1] ?? strlen($markdown))
                : strlen($markdown);

            $chunk = substr($markdown, $chunkStart, max(0, $chunkEnd - $chunkStart));
            $case = $this->parseSupplementalCaseChunk($heading, $chunk, $index + 1);

            if ($case !== null) {
                $cases[] = $case;
            }
        }

        return $this->supplementalCases = $this->finalizeSupplementalCases($cases);
    }

    /**
     * @return array<string,mixed>|null
     */
    private function parseSupplementalCaseChunk(string $heading, string $chunk, int $index): ?array
    {
        $headingLower = $this->normalize($heading);

        if ($headingLower === '' || str_contains($headingLower, 'вступление')) {
            return null;
        }

        $body = $this->extractMarkdownCodeBlock($chunk);

        if ($body === null) {
            return null;
        }

        $cleanBody = $this->normalizeSupplementalBody($body);
        $totalAmount = $this->detectSupplementalTotalAmount($heading, $cleanBody);

        if ($totalAmount === null) {
            return null;
        }

        $imageBasename = $this->extractSupplementalImageBasename($chunk);
        $slugSource = $imageBasename !== null
            ? pathinfo($imageBasename, PATHINFO_FILENAME)
            : 'supplemental-case-'.$index;
        $productType = $this->inferSupplementalProductType($heading.' '.$cleanBody);
        $companyBrand = $this->inferSupplementalCompanyBrand($heading.' '.$cleanBody);
        $marker = $this->inferSupplementalMarker($heading.' '.$cleanBody);
        $title = $this->buildSupplementalTitle($heading, $cleanBody, $totalAmount, $marker, $companyBrand);
        $breakdownAmounts = $this->extractSupplementalBreakdownAmounts($cleanBody, $totalAmount);
        $breakdown = array_map(
            static fn (float $amount, int $position): array => [
                'amount' => $amount,
                'label' => 'поступление '.($position + 1),
            ],
            $breakdownAmounts,
            array_keys($breakdownAmounts)
        );

        $legacySlug = $this->buildSupplementalLegacySlug($slugSource, $index);

        return [
            'slug' => $legacySlug,
            'title' => $title,
            'product_type' => $productType,
            'company_type' => $productType === 'mfo' ? 'mfo' : 'bank',
            'company_brand' => $companyBrand,
            'amount_disputed' => $totalAmount,
            'amount_refunded' => $totalAmount,
            'timeline_days' => null,
            'situation' => $this->summarizeSupplementalBody($cleanBody),
            'hidden_pattern' => 'supplemental_case',
            'marker' => $marker,
            'what_we_did' => [
                'Собрали документы и платежи по одной истории, а не смотрели на один скрин отдельно.',
                'Отделили спорную сумму от займа, процентов и обычных обязательных платежей.',
                'Подготовили обращение по возврату уже по существу, а не общими словами.',
            ],
            'result' => count($breakdown) > 1
                ? 'По этой истории деньги вернулись несколькими отдельными поступлениями на '.$this->formatMoney($totalAmount).'.'
                : 'По этой истории клиенту вернули '.$this->formatMoney($totalAmount).'.',
            'cta' => 'Проверить похожий договор',
            'breakdown' => $breakdown,
            'source_image_name' => $imageBasename,
            'legacy_slugs' => [$legacySlug],
            'gallery' => $this->buildSupplementalGallery($imageBasename, $title, $companyBrand),
        ];
    }

    private function extractMarkdownCodeBlock(string $chunk): ?string
    {
        if (! preg_match('/```text\s*(.*?)```/su', $chunk, $matches)) {
            return null;
        }

        return trim((string) ($matches[1] ?? ''));
    }

    private function normalizeSupplementalBody(string $body): string
    {
        $lines = preg_split('/\R/u', $body) ?: [];
        $filtered = [];

        foreach ($lines as $line) {
            $trimmed = trim((string) $line);

            if ($trimmed === '') {
                continue;
            }

            $lower = $this->normalize($trimmed);

            if (
                str_contains($lower, '@vozvrat_uslug_bot')
                || str_contains($lower, '@vozvratmfo')
                || str_contains($lower, 'пройдите быстрый тест')
                || str_contains($lower, 'или напишите мне')
                || str_contains($lower, 'напишите мне:')
                || str_contains($lower, 'напишите мне лично')
                || str_contains($lower, 'посмотрю вашу ситуацию')
                || str_contains($lower, 'разберу вашу ситуацию')
                || str_starts_with($trimmed, '👉')
            ) {
                continue;
            }

            $filtered[] = $trimmed;
        }

        return trim(preg_replace('/\s+/u', ' ', implode(' ', $filtered)) ?? '');
    }

    private function extractSupplementalImageBasename(string $chunk): ?string
    {
        if (preg_match('/\/([^\/`]+\.(?:jpg|jpeg|png))`/iu', $chunk, $matches)) {
            return trim((string) ($matches[1] ?? ''));
        }

        return null;
    }

    private function detectSupplementalTotalAmount(string $heading, string $body): ?float
    {
        if (preg_match('/Итого:\s*([\d\s]+(?:[.,]\d{1,2})?)\s*₽/ui', $body, $matches)) {
            return $this->parseMoneyValue($matches[1] ?? null);
        }

        if (preg_match('/(?:возврат|вернули|вернулось|итого|на)\s*([\d\s]+(?:[.,]\d{1,2})?)\s*₽/ui', $heading, $matches)) {
            return $this->parseMoneyValue($matches[1] ?? null);
        }

        $plusAmounts = $this->extractSupplementalBreakdownAmounts($body);

        if ($plusAmounts !== []) {
            return array_sum($plusAmounts);
        }

        if (preg_match('/([\d\s]+(?:[.,]\d{1,2})?)\s*₽/u', $body, $matches)) {
            return $this->parseMoneyValue($matches[1] ?? null);
        }

        return null;
    }

    /**
     * @return list<float>
     */
    private function extractSupplementalBreakdownAmounts(string $body, ?float $totalAmount = null): array
    {
        preg_match_all('/\+\s*([\d\s]+(?:[.,]\d{1,2})?)\s*₽/u', $body, $matches);

        $amounts = array_values(array_filter(array_map(
            fn (mixed $value): ?float => $this->parseMoneyValue($value),
            $matches[1] ?? []
        ), static fn (?float $value): bool => $value !== null));

        if ($amounts === []) {
            return [];
        }

        if ($totalAmount !== null && count($amounts) === 1 && abs($amounts[0] - $totalAmount) < 0.01) {
            return [];
        }

        return $amounts;
    }

    private function parseMoneyValue(mixed $value): ?float
    {
        if (! is_string($value) && ! is_numeric($value)) {
            return null;
        }

        $normalized = str_replace([' ', "\xc2\xa0"], '', trim((string) $value));
        $normalized = str_replace(',', '.', $normalized);

        if ($normalized === '' || ! is_numeric($normalized)) {
            return null;
        }

        return (float) $normalized;
    }

    private function inferSupplementalProductType(string $text): string
    {
        $lower = $this->normalize($text);

        if (str_contains($lower, 'ипотек')) {
            return 'mortgage';
        }

        if (str_contains($lower, 'кредит')) {
            return 'credit';
        }

        return 'mfo';
    }

    private function inferSupplementalCompanyBrand(string $text): string
    {
        $lower = $this->normalize($text);

        return match (true) {
            str_contains($lower, 'moneyman') => 'MoneyMan',
            str_contains($lower, 'займер') => 'Займер',
            str_contains($lower, 'екапуст') => 'еКапуста',
            str_contains($lower, 'webbankir'), str_contains($lower, 'веббанкир') => 'Webbankir',
            str_contains($lower, 'vivus'), str_contains($lower, 'смсфинанс') => 'Vivus / СМСФИНАНС',
            str_contains($lower, 'росгосстрах') => 'РОСГОССТРАХ',
            str_contains($lower, 'альфа партнер') => 'Альфа Партнер',
            str_contains($lower, 'альфа') => 'Альфа',
            str_contains($lower, 'русзаймсервис') => 'РусЗаймСервис',
            str_contains($lower, 'привет, сосед'), str_contains($lower, 'привет сосед') => 'Привет, сосед!',
            str_contains($lower, 'луна') => 'Луна',
            default => 'Разные кейсы',
        };
    }

    private function inferSupplementalMarker(string $text): string
    {
        $lower = $this->normalize($text);

        return match (true) {
            str_contains($lower, 'чарджбек') => 'чарджбек',
            str_contains($lower, 'сбп') => 'возврат через СБП',
            str_contains($lower, 'периоду охлаждения') => 'период охлаждения',
            str_contains($lower, 'страхов') || str_contains($lower, 'росгосстрах') => 'страховка',
            str_contains($lower, 'дополнительн'), str_contains($lower, 'допуслуг'), str_contains($lower, 'пакет услуг') => 'дополнительные услуги',
            str_contains($lower, 'излишне перечислен') => 'излишне перечисленная сумма',
            str_contains($lower, 'переплат') => 'переплата',
            str_contains($lower, 'претензи') || str_contains($lower, 'заявлен') => 'претензия',
            default => 'возврат по договору',
        };
    }

    private function buildSupplementalTitle(
        string $heading,
        string $body,
        float $amount,
        string $marker,
        string $companyBrand
    ): string {
        if (preg_match('/^Ключевой кейс\s+\d+\.\s*(.+)$/u', $heading, $matches)) {
            return trim((string) ($matches[1] ?? ''));
        }

        $amountLabel = $this->formatMoney($amount) ?? '';
        $prefix = $companyBrand !== 'Разные кейсы' ? $companyBrand.': ' : '';

        $title = $prefix.match ($marker) {
            'страховка' => 'возврат '.$amountLabel.' по страховке',
            'дополнительные услуги' => 'возврат '.$amountLabel.' по допуслугам',
            'чарджбек' => 'чарджбек на '.$amountLabel,
            'возврат через СБП' => 'возврат '.$amountLabel.' через СБП',
            'период охлаждения' => 'возврат '.$amountLabel.' по периоду охлаждения',
            'излишне перечисленная сумма' => 'возврат '.$amountLabel.' по излишне перечисленной сумме',
            'переплата' => 'возврат '.$amountLabel.' по переплате',
            'претензия' => 'возврат '.$amountLabel.' после претензии',
            default => 'возврат '.$amountLabel.' по договору',
        };

        return mb_strtoupper(mb_substr($title, 0, 1)).mb_substr($title, 1);
    }

    private function summarizeSupplementalBody(string $body): string
    {
        $summary = trim($body);

        if ($summary === '') {
            return 'По этой истории была собрана отдельная позиция по возврату денег.';
        }

        if (mb_strlen($summary) <= 320) {
            return $summary;
        }

        return rtrim(mb_substr($summary, 0, 317)).'...';
    }

    /**
     * @param  list<array<string,mixed>>  $cases
     * @return list<array<string,mixed>>
     */
    private function finalizeSupplementalCases(array $cases): array
    {
        $seenSlugs = [];

        foreach ($cases as $index => $case) {
            $baseSlug = $this->slugifySupplementalTitle((string) ($case['title'] ?? ''));

            if ($baseSlug === '') {
                $baseSlug = 'case-'.($index + 1);
            }

            $seenSlugs[$baseSlug] = ($seenSlugs[$baseSlug] ?? 0) + 1;
            $slug = $seenSlugs[$baseSlug] > 1
                ? $baseSlug.'-'.$seenSlugs[$baseSlug]
                : $baseSlug;

            $legacySlugs = array_values(array_filter(array_map(
                static fn (mixed $legacy): string => trim((string) $legacy),
                is_array($case['legacy_slugs'] ?? null) ? $case['legacy_slugs'] : []
            )));

            $case['slug'] = $slug;
            $case['legacy_slugs'] = array_values(array_unique(array_filter(
                $legacySlugs,
                static fn (string $legacySlug): bool => $legacySlug !== ''
            )));
            $cases[$index] = $case;
        }

        return $cases;
    }

    private function slugifySupplementalTitle(string $title): string
    {
        return trim((string) Str::slug($title), '-');
    }

    /**
     * @return list<array<string,string>>
     */
    private function buildSupplementalGallery(?string $imageBasename, string $title, string $companyBrand): array
    {
        $imageBasename = is_string($imageBasename) ? trim($imageBasename) : '';

        if ($imageBasename === '') {
            return [];
        }

        $companyLine = $companyBrand !== '' && $companyBrand !== 'Разные кейсы'
            ? $companyBrand
            : '';

        return [[
            'image' => '/images/blog/cases/'.$imageBasename,
            'alt' => $title !== '' ? $title : 'Кейс возврата денег',
            'eyebrow' => 'Подтверждение возврата',
            'caption' => 'Скрин по кейсу подтверждает итоговый результат.',
            'company_name' => $companyLine,
            'refund_date' => '',
        ]];
    }

    private function buildSupplementalLegacySlug(string $source, int $index): string
    {
        $slug = preg_replace('/[^a-z0-9]+/i', '-', strtolower($source)) ?? '';
        $slug = trim($slug, '-');

        if ($slug === '') {
            $slug = 'supplemental-case-'.$index;
        }

        return $slug.'-'.$index;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function managedCases(): array
    {
        if ($this->managedCases !== null) {
            return $this->managedCases;
        }

        if (! Schema::hasTable('content_cases')) {
            return $this->managedCases = [];
        }

        return $this->managedCases = ContentCase::query()
            ->where('is_published', true)
            ->with('images')
            ->orderBy('sort_order')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (ContentCase $case): array => $this->mapManagedCase($case))
            ->all();
    }

    /**
     * @return list<string>
     */
    private function managedHiddenSlugs(): array
    {
        if ($this->managedHiddenSlugs !== null) {
            return $this->managedHiddenSlugs;
        }

        if (! Schema::hasTable('content_cases')) {
            return $this->managedHiddenSlugs = [];
        }

        return $this->managedHiddenSlugs = ContentCase::query()
            ->where('is_published', false)
            ->pluck('slug')
            ->filter(fn (mixed $slug): bool => is_string($slug) && trim($slug) !== '')
            ->values()
            ->all();
    }

    /**
     * @return array<string,mixed>
     */
    private function mapManagedCase(ContentCase $case): array
    {
        $gallery = [];

        foreach ($case->images as $image) {
            $gallery[] = [
                'image' => (string) $image->image_path,
                'alt' => trim((string) ($image->alt ?: $image->caption ?: $case->title)),
                'eyebrow' => trim((string) ($image->eyebrow ?? '')),
                'caption' => trim((string) ($image->caption ?? '')),
                'company_name' => trim((string) ($image->company_name ?? '')),
                'refund_date' => trim((string) ($image->refund_date ?? '')),
            ];
        }

        return [
            'slug' => $case->slug,
            'title' => $case->title,
            'product_type' => (string) ($case->product_type ?? 'mfo'),
            'company_type' => (string) ($case->company_type ?? 'mfo'),
            'company_brand' => (string) ($case->company_brand ?? ''),
            'amount_disputed' => $case->amount_disputed !== null ? (float) $case->amount_disputed : null,
            'amount_refunded' => $case->amount_refunded !== null ? (float) $case->amount_refunded : null,
            'extra_fee' => $case->extra_fee !== null ? (float) $case->extra_fee : null,
            'net_result' => $case->net_result !== null ? (float) $case->net_result : null,
            'timeline_days' => $case->timeline_days,
            'situation' => trim((string) ($case->situation ?? '')),
            'hidden_pattern' => 'managed_case',
            'marker' => trim((string) ($case->marker ?? '')),
            'what_we_did' => array_values(array_filter(
                array_map(static fn (mixed $item): ?string => is_scalar($item) ? trim((string) $item) : null, is_array($case->what_we_did) ? $case->what_we_did : []),
                static fn (?string $item): bool => $item !== null && $item !== ''
            )),
            'result' => trim((string) ($case->result ?? '')),
            'cta' => trim((string) ($case->cta ?? 'Проверить похожий договор')),
            'breakdown' => is_array($case->breakdown) ? $case->breakdown : [],
            'proof_dates' => array_values(array_filter(
                array_map(static fn (mixed $item): ?string => is_scalar($item) ? trim((string) $item) : null, is_array($case->proof_dates) ? $case->proof_dates : []),
                static fn (?string $item): bool => $item !== null && $item !== ''
            )),
            'gallery' => $gallery,
        ];
    }
}
