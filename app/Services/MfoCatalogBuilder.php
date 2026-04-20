<?php

namespace App\Services;

use Illuminate\Support\Str;

class MfoCatalogBuilder
{
    public function __construct(
        private readonly SpreadsheetXmlWorkbookReader $reader,
    ) {
    }

    /**
     * @return array{meta:array<string,mixed>,companies:list<array<string,mixed>>}
     */
    public function build(string $officialRegistryPath, ?string $seedPath = null): array
    {
        $officialRows = $this->reader->readSheet($officialRegistryPath, 'Действующие');
        $registryDate = $this->extractRegistryDate($officialRows);
        $seedEntries = $this->loadSeedEntries($seedPath);
        $topics = array_values(array_map(
            static fn (array $topic): string => (string) $topic['slug'],
            config('mfo_catalog.topics', [])
        ));

        $companies = [];
        $usedSlugs = [];

        foreach ($officialRows as $row) {
            if (($row['number'] ?? 0) <= 5) {
                continue;
            }

            $cells = $row['cells'] ?? [];
            $legalName = $this->stringOrNull($cells['G'] ?? null);

            if ($legalName === null) {
                continue;
            }

            $officialUrls = $this->extractUrls($cells['J'] ?? '');
            $officialDomains = $this->extractDomainsFromUrls($officialUrls);
            $brandName = $this->extractBrandName(
                $this->stringOrNull($cells['H'] ?? null),
                $legalName,
            );
            $primaryDomain = $officialDomains[0] ?? null;

            $companies[] = [
                'registry_number' => (string) ($cells['B'] ?? ''),
                'registry_date' => (string) ($cells['C'] ?? ''),
                'brand_name' => $brandName,
                'domain' => $primaryDomain,
                'slug' => '',
                'legal_name' => $legalName,
                'short_name' => $this->stringOrNull($cells['H'] ?? null),
                'type' => $this->normalizeType($cells['D'] ?? ''),
                'aliases' => [],
                'article_topics' => $topics,
                'official_urls' => $officialUrls,
                'official_domains' => $officialDomains,
                'address' => $this->stringOrNull($cells['I'] ?? null),
                'phones' => $this->splitMultiValue($cells['K'] ?? ''),
                'emails' => $this->splitMultiValue($cells['L'] ?? ''),
                'ogrn' => $this->stringOrNull($cells['E'] ?? null),
                'inn' => $this->stringOrNull($cells['F'] ?? null),
                'seed_aliases' => [],
                'seed_matches' => [],
                'is_seed' => false,
            ];
        }

        $seedReport = $this->applySeedEntries($companies, $seedEntries);

        foreach ($companies as &$company) {
            $aliases = $this->buildAliases($company);
            $company['aliases'] = $aliases;
            $company['slug'] = $this->makeUniqueSlug($company, $usedSlugs);
        }
        unset($company);

        usort($companies, static fn (array $left, array $right): int => strcmp(
            (string) ($left['brand_name'] ?? $left['legal_name'] ?? ''),
            (string) ($right['brand_name'] ?? $right['legal_name'] ?? '')
        ));

        return [
            'meta' => [
                'generated_at' => now()->toIso8601String(),
                'official_registry_url' => (string) config('mfo_catalog.official_registry.url'),
                'official_registry_path' => $officialRegistryPath,
                'seed_path' => ($seedPath !== null && is_file($seedPath)) ? $seedPath : null,
                'registry_snapshot_date' => $registryDate,
                'companies_count' => count($companies),
                'seed_rows_count' => count($seedEntries),
                'seed_matches_count' => $seedReport['matched'],
                'seed_unmatched_count' => $seedReport['unmatched'],
                'article_topics' => $topics,
            ],
            'companies' => $companies,
        ];
    }

    /**
     * @param  list<array{number:int,cells:array<string,string>}>  $rows
     */
    private function extractRegistryDate(array $rows): ?string
    {
        foreach ($rows as $row) {
            $headline = (string) ($row['cells']['A'] ?? '');

            if (preg_match('/по состоянию на (\d{2}\.\d{2}\.\d{4})/u', $headline, $matches) === 1) {
                return $matches[1];
            }
        }

        return null;
    }

    /**
     * @return list<array{raw:string,domain:?string,aliases:list<string>,brand_name:?string,legal_name:?string,type:?string,article_topics:list<string>,slug:?string,is_seed:bool}>
     */
    private function loadSeedEntries(?string $seedPath): array
    {
        if ($seedPath === null || ! is_file($seedPath)) {
            return [];
        }

        $extension = mb_strtolower(pathinfo($seedPath, PATHINFO_EXTENSION));

        return match ($extension) {
            'php' => $this->parseSeedCatalog(require $seedPath),
            'json' => $this->parseSeedCatalog(json_decode((string) file_get_contents($seedPath), true)),
            default => $this->parseLegacySeedRows($this->reader->readSheet($seedPath, 'Лист1')),
        };
    }

    /**
     * @param  mixed  $data
     * @return list<array{raw:string,domain:?string,aliases:list<string>,brand_name:?string,legal_name:?string,type:?string,article_topics:list<string>,slug:?string,is_seed:bool}>
     */
    private function parseSeedCatalog(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }

        $entries = [];

        foreach ($data as $row) {
            if (! is_array($row)) {
                continue;
            }

            $brandName = $this->stringOrNull($row['brand_name'] ?? null);
            $legalName = $this->stringOrNull($row['legal_name'] ?? null);
            $domain = $this->normalizeDomain((string) ($row['domain'] ?? ''));
            $raw = $brandName ?? $legalName ?? $domain ?? $this->stringOrNull($row['slug'] ?? null);

            if ($raw === null) {
                continue;
            }

            $aliases = is_array($row['aliases'] ?? null) ? $row['aliases'] : [];
            $topics = is_array($row['article_topics'] ?? null) ? $row['article_topics'] : [];

            $entries[] = [
                'raw' => $raw,
                'domain' => $domain,
                'aliases' => $this->mergeStringLists($aliases, array_values(array_filter([
                    $brandName,
                    $legalName,
                    $domain,
                    $domain !== null ? $this->toUnicodeHost($domain) : null,
                ]))),
                'brand_name' => $brandName,
                'legal_name' => $legalName,
                'type' => $this->stringOrNull($row['type'] ?? null),
                'article_topics' => array_values(array_filter(array_map(
                    fn (mixed $topic): ?string => $this->stringOrNull($topic),
                    $topics
                ))),
                'slug' => $this->stringOrNull($row['slug'] ?? null),
                'is_seed' => (bool) ($row['is_seed'] ?? true),
            ];
        }

        return $entries;
    }

    /**
     * @param  list<array{number:int,cells:array<string,string>}>  $rows
     * @return list<array{raw:string,domain:?string,aliases:list<string>,brand_name:?string,legal_name:?string,type:?string,article_topics:list<string>,slug:?string,is_seed:bool}>
     */
    private function parseLegacySeedRows(array $rows): array
    {
        $entries = [];

        foreach ($rows as $row) {
            if (($row['number'] ?? 0) <= 1) {
                continue;
            }

            $raw = $this->stringOrNull($row['cells']['A'] ?? null);

            if ($raw === null) {
                continue;
            }

            $domain = $this->extractDomainFromValue($raw);

            $entries[] = [
                'raw' => $raw,
                'domain' => $domain,
                'aliases' => array_values(array_filter([
                    $raw,
                    $domain,
                    $domain !== null ? $this->toUnicodeHost($domain) : null,
                ])),
                'brand_name' => null,
                'legal_name' => null,
                'type' => null,
                'article_topics' => [],
                'slug' => null,
                'is_seed' => true,
            ];
        }

        return $entries;
    }

    /**
     * @param  list<array<string,mixed>>  $companies
     * @param  list<array{raw:string,domain:?string,aliases:list<string>,brand_name:?string,legal_name:?string,type:?string,article_topics:list<string>,slug:?string,is_seed:bool}>  $seedEntries
     * @return array{matched:int,unmatched:int}
     */
    private function applySeedEntries(array &$companies, array $seedEntries): array
    {
        $domainMap = [];
        $aliasMap = [];

        foreach ($companies as $index => $company) {
            foreach (($company['official_domains'] ?? []) as $domain) {
                $normalizedDomain = $this->normalizeDomain($domain);

                if ($normalizedDomain !== null) {
                    $domainMap[$normalizedDomain][] = $index;
                }
            }

            foreach ($this->candidateCompanyAliases($company) as $alias) {
                $key = $this->normalizeAliasKey($alias);

                if ($key !== '') {
                    $aliasMap[$key][] = $index;
                }
            }
        }

        $matched = 0;
        $unmatched = 0;

        foreach ($seedEntries as $seedEntry) {
            $matchedIndex = null;

            if ($seedEntry['domain'] !== null) {
                $domainKey = $this->normalizeDomain($seedEntry['domain']);
                $indexes = $domainKey !== null ? ($domainMap[$domainKey] ?? []) : [];

                if (count($indexes) === 1) {
                    $matchedIndex = $indexes[0];
                }
            }

            if ($matchedIndex === null) {
                foreach ($seedEntry['aliases'] as $alias) {
                    $aliasKey = $this->normalizeAliasKey($alias);
                    $indexes = $aliasKey !== '' ? ($aliasMap[$aliasKey] ?? []) : [];

                    if (count($indexes) === 1) {
                        $matchedIndex = $indexes[0];
                        break;
                    }
                }
            }

            if ($matchedIndex === null) {
                $unmatched++;
                continue;
            }

            $matched++;

            $companies[$matchedIndex]['seed_aliases'] = $this->mergeStringLists(
                $companies[$matchedIndex]['seed_aliases'] ?? [],
                $seedEntry['aliases'],
            );
            $companies[$matchedIndex]['seed_matches'][] = $seedEntry['raw'];
            $companies[$matchedIndex]['is_seed'] = (bool) ($seedEntry['is_seed'] ?? true);

            if (($companies[$matchedIndex]['domain'] ?? null) === null && $seedEntry['domain'] !== null) {
                $companies[$matchedIndex]['domain'] = $seedEntry['domain'];
            }

            if ($seedEntry['brand_name'] !== null) {
                $companies[$matchedIndex]['brand_name'] = $seedEntry['brand_name'];
            }

            if (($companies[$matchedIndex]['legal_name'] ?? null) === null && $seedEntry['legal_name'] !== null) {
                $companies[$matchedIndex]['legal_name'] = $seedEntry['legal_name'];
            }

            if (($companies[$matchedIndex]['type'] ?? null) === null && $seedEntry['type'] !== null) {
                $companies[$matchedIndex]['type'] = $seedEntry['type'];
            }

            if ($seedEntry['article_topics'] !== []) {
                $companies[$matchedIndex]['article_topics'] = $seedEntry['article_topics'];
            }

            if ($seedEntry['domain'] !== null) {
                $companies[$matchedIndex]['official_domains'] = $this->mergeStringLists(
                    $companies[$matchedIndex]['official_domains'] ?? [],
                    [$seedEntry['domain']]
                );
            }
        }

        return [
            'matched' => $matched,
            'unmatched' => $unmatched,
        ];
    }

    /**
     * @param  array<string,mixed>  $company
     * @return list<string>
     */
    private function buildAliases(array $company): array
    {
        $aliases = [];

        foreach ($this->candidateCompanyAliases($company) as $candidate) {
            foreach ($this->expandAliasVariants($candidate) as $variant) {
                $normalized = $this->stringOrNull($variant);

                if ($normalized !== null) {
                    $aliases[$normalized] = $normalized;
                }
            }
        }

        return array_values($aliases);
    }

    /**
     * @param  array<string,mixed>  $company
     * @return list<string>
     */
    private function candidateCompanyAliases(array $company): array
    {
        return array_values(array_filter([
            $company['brand_name'] ?? null,
            $company['short_name'] ?? null,
            $company['legal_name'] ?? null,
            ...($company['official_domains'] ?? []),
            ...($company['seed_aliases'] ?? []),
        ], static fn (mixed $value): bool => is_string($value) && trim($value) !== ''));
    }

    /**
     * @return list<string>
     */
    private function expandAliasVariants(string $value): array
    {
        $variants = [$value];

        if (preg_match("/[«\"'](.*?)[»\"']/u", $value, $matches) === 1) {
            $variants[] = trim($matches[1]);
        }

        $cleaned = preg_replace(
            '/\b(ООО|АО|ПАО|НАО|АНО|НКО|МФК|МКК|микрофинансовая компания|микрокредитная компания|общество с ограниченной ответственностью|акционерное общество)\b/iu',
            ' ',
            $value
        );
        $cleaned = preg_replace("/[()«»\",']/u", ' ', (string) $cleaned);
        $cleaned = preg_replace('/\s+/u', ' ', (string) $cleaned);
        $cleaned = trim((string) $cleaned, " -'\"«»");

        if ($cleaned !== '') {
            $variants[] = $cleaned;
        }

        $domain = $this->extractDomainFromValue($value);

        if ($domain !== null) {
            $variants[] = $domain;
            $unicodeDomain = $this->toUnicodeHost($domain);

            if ($unicodeDomain !== null) {
                $variants[] = $unicodeDomain;
            }
        }

        return array_values(array_unique(array_filter($variants, static fn (string $item): bool => $item !== '')));
    }

    private function extractBrandName(?string $shortName, string $legalName): string
    {
        foreach ([$shortName, $legalName] as $candidate) {
            if ($candidate === null) {
                continue;
            }

            if (preg_match("/[«\"'](.*?)[»\"']/u", $candidate, $matches) === 1) {
                return trim($matches[1], " -'\"«»");
            }
        }

        foreach ([$shortName, $legalName] as $candidate) {
            if ($candidate === null) {
                continue;
            }

            $cleaned = preg_replace(
                '/\b(ООО|АО|ПАО|НАО|АНО|НКО|МФК|МКК|микрофинансовая компания|микрокредитная компания|общество с ограниченной ответственностью|акционерное общество)\b/iu',
                ' ',
                $candidate
            );
            $cleaned = preg_replace("/[()«»\",']/u", ' ', (string) $cleaned);
            $cleaned = preg_replace('/\s+/u', ' ', (string) $cleaned);
            $cleaned = trim((string) $cleaned, " -'\"«»");

            if ($cleaned !== '') {
                return $cleaned;
            }
        }

        return $legalName;
    }

    private function normalizeType(string $value): ?string
    {
        $value = mb_strtolower(trim($value));

        return match (true) {
            str_contains($value, 'микрофинансовая компания') => 'МФК',
            str_contains($value, 'микрокредитная компания') => 'МКК',
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private function extractUrls(string $value): array
    {
        $parts = preg_split('/[,;\n]+/u', $value) ?: [];
        $urls = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part === '') {
                continue;
            }

            $url = $this->normalizeUrl($part);

            if ($url !== null) {
                $urls[$url] = $url;
            }
        }

        return array_values($urls);
    }

    /**
     * @param  list<string>  $urls
     * @return list<string>
     */
    private function extractDomainsFromUrls(array $urls): array
    {
        $domains = [];

        foreach ($urls as $url) {
            $domain = $this->extractDomainFromValue($url);

            if ($domain !== null) {
                $domains[$domain] = $domain;
            }
        }

        return array_values($domains);
    }

    /**
     * @return list<string>
     */
    private function splitMultiValue(string $value): array
    {
        $parts = preg_split('/[,;\n]+/u', $value) ?: [];

        return array_values(array_unique(array_values(array_filter(array_map(
            fn (string $item): ?string => $this->stringOrNull($item),
            $parts
        )))));
    }

    private function extractDomainFromValue(string $value): ?string
    {
        $url = $this->normalizeUrl($value);

        if ($url === null) {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);

        return is_string($host) ? $this->normalizeDomain($host) : null;
    }

    private function normalizeUrl(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (! preg_match('#^https?://#iu', $value)) {
            $value = 'https://'.$value;
        }

        return filter_var($value, FILTER_VALIDATE_URL) ? $value : null;
    }

    private function normalizeDomain(string $host): ?string
    {
        $host = trim(mb_strtolower($host));

        if ($host === '') {
            return null;
        }

        $host = preg_replace('/^https?:\/\//u', '', $host) ?? $host;
        $host = preg_replace('/^www\./u', '', $host) ?? $host;
        $host = trim($host, '/');

        if ($host === '') {
            return null;
        }

        if (str_contains($host, '/')) {
            $host = (string) strstr($host, '/', true);
        }

        $asciiHost = $host;

        if (function_exists('idn_to_ascii')) {
            $converted = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

            if (is_string($converted) && $converted !== '') {
                $asciiHost = mb_strtolower($converted);
            }
        }

        $segments = array_values(array_filter(explode('.', $asciiHost), static fn (string $segment): bool => $segment !== ''));

        if (count($segments) >= 2) {
            $asciiHost = $segments[count($segments) - 2].'.'.$segments[count($segments) - 1];
        }

        if (function_exists('idn_to_utf8')) {
            $unicode = idn_to_utf8($asciiHost, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

            if (is_string($unicode) && $unicode !== '') {
                return mb_strtolower($unicode);
            }
        }

        return $asciiHost;
    }

    private function toUnicodeHost(string $host): ?string
    {
        if (! function_exists('idn_to_utf8')) {
            return $host;
        }

        $unicode = idn_to_utf8($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);

        return is_string($unicode) && $unicode !== '' ? mb_strtolower($unicode) : $host;
    }

    private function normalizeAliasKey(string $value): string
    {
        $value = trim(mb_strtolower($value));
        $value = preg_replace('/[^[:alnum:]\p{Cyrillic}]+/u', '', $value) ?? $value;

        return $value;
    }

    /**
     * @param  array<string,mixed>  $company
     * @param  list<string>  $usedSlugs
     */
    private function makeUniqueSlug(array $company, array &$usedSlugs): string
    {
        $base = $company['brand_name']
            ?? $company['domain']
            ?? $company['short_name']
            ?? $company['legal_name']
            ?? 'mfo';

        $slug = Str::slug((string) $base);

        if ($slug === '') {
            $slug = 'mfo-'.($company['registry_number'] ?? Str::random(6));
        }

        $candidate = $slug;
        $suffix = 2;

        while (in_array($candidate, $usedSlugs, true)) {
            $candidate = $slug.'-'.$suffix;
            $suffix++;
        }

        $usedSlugs[] = $candidate;

        return $candidate;
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $right
     * @return list<string>
     */
    private function mergeStringLists(array $left, array $right): array
    {
        $merged = [];

        foreach (array_merge($left, $right) as $item) {
            $normalized = $this->stringOrNull($item);

            if ($normalized === null) {
                continue;
            }

            $merged[$normalized] = $normalized;
        }

        return array_values($merged);
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
