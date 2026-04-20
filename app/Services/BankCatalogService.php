<?php

namespace App\Services;

use Illuminate\Support\Facades\File;

class BankCatalogService
{
    /**
     * @var array{meta:array<string,mixed>,banks:list<array<string,mixed>>}|null
     */
    private ?array $catalog = null;

    /**
     * @var list<array<string,mixed>>|null
     */
    private ?array $presentedBanks = null;

    /**
     * @return list<array<string,mixed>>
     */
    public function all(): array
    {
        if ($this->presentedBanks !== null) {
            return $this->presentedBanks;
        }

        $this->presentedBanks = array_map(
            fn (array $bank): array => $this->presentBank($bank),
            $this->rawBanks()
        );

        return $this->presentedBanks;
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        foreach ($this->all() as $bank) {
            if ((string) ($bank['slug'] ?? '') === $slug) {
                return $bank;
            }
        }

        return null;
    }

    /**
     * @return array{meta:array<string,mixed>,banks:list<array<string,mixed>>}
     */
    private function catalog(): array
    {
        if ($this->catalog !== null) {
            return $this->catalog;
        }

        $path = (string) config('bank_catalog.path', '');

        if ($path === '' || ! File::exists($path)) {
            return $this->catalog = ['meta' => [], 'banks' => []];
        }

        $decoded = json_decode((string) File::get($path), true);

        if (! is_array($decoded)) {
            return $this->catalog = ['meta' => [], 'banks' => []];
        }

        return $this->catalog = [
            'meta' => is_array($decoded['meta'] ?? null) ? $decoded['meta'] : [],
            'banks' => array_values(array_filter(
                is_array($decoded['banks'] ?? null) ? $decoded['banks'] : [],
                static fn (mixed $bank): bool => is_array($bank)
            )),
        ];
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function rawBanks(): array
    {
        return $this->catalog()['banks'];
    }

    /**
     * @param  array<string,mixed>  $bank
     * @return array<string,mixed>
     */
    private function presentBank(array $bank): array
    {
        $template = is_array(config('bank_catalog.page_template')) ? config('bank_catalog.page_template') : [];
        $brand = (string) ($bank['brand_name'] ?? '');

        return array_merge($bank, [
            'title' => $this->interpolate((string) ($template['title'] ?? '{brand}'), $brand),
            'excerpt' => $this->interpolate((string) ($template['excerpt'] ?? ''), $brand),
            'intro' => $this->interpolate((string) ($template['intro'] ?? ''), $brand),
            'sections' => $this->buildSections(
                is_array($template['sections'] ?? null) ? $template['sections'] : [],
                $brand
            ),
            'faq' => $this->buildFaq(
                is_array($template['faq'] ?? null) ? $template['faq'] : [],
                $brand
            ),
            'topics' => $this->buildTopics(),
            'url' => route('banks.show', ['slug' => $bank['slug']]),
        ]);
    }

    /**
     * @param  list<mixed>  $sections
     * @return list<array<string,mixed>>
     */
    private function buildSections(array $sections, string $brand): array
    {
        $result = [];

        foreach ($sections as $section) {
            if (! is_array($section)) {
                continue;
            }

            $result[] = [
                'title' => $this->interpolate((string) ($section['title'] ?? ''), $brand),
                'paragraphs' => array_values(array_map(
                    fn (string $paragraph): string => $this->interpolate($paragraph, $brand),
                    array_values(array_filter(
                        is_array($section['paragraphs'] ?? null) ? $section['paragraphs'] : [],
                        static fn (mixed $paragraph): bool => is_string($paragraph) && trim($paragraph) !== ''
                    ))
                )),
                'list' => array_values(array_map(
                    fn (string $item): string => $this->interpolate($item, $brand),
                    array_values(array_filter(
                        is_array($section['list'] ?? null) ? $section['list'] : [],
                        static fn (mixed $item): bool => is_string($item) && trim($item) !== ''
                    ))
                )),
            ];
        }

        return $result;
    }

    /**
     * @param  list<mixed>  $faq
     * @return list<array<string,mixed>>
     */
    private function buildFaq(array $faq, string $brand): array
    {
        $result = [];

        foreach ($faq as $item) {
            if (! is_array($item)) {
                continue;
            }

            $result[] = [
                'question' => $this->interpolate((string) ($item['question'] ?? ''), $brand),
                'answer' => $this->interpolate((string) ($item['answer'] ?? ''), $brand),
            ];
        }

        return $result;
    }

    /**
     * @return list<array<string,mixed>>
     */
    private function buildTopics(): array
    {
        $topics = [];

        foreach (is_array(config('bank_catalog.topics')) ? config('bank_catalog.topics') : [] as $topic) {
            if (! is_array($topic)) {
                continue;
            }

            $topics[] = [
                'slug' => (string) ($topic['slug'] ?? ''),
                'title' => (string) ($topic['title'] ?? ''),
                'description' => (string) ($topic['description'] ?? ''),
                'href' => (string) ($topic['href'] ?? '/check'),
            ];
        }

        return $topics;
    }

    private function interpolate(string $text, string $brand): string
    {
        return str_replace('{brand}', $brand, $text);
    }
}
