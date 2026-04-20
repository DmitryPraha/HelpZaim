<?php

namespace App\Services;

class CorpusKnowledgeService
{
    /**
     * @return array<string, mixed>
     */
    public function load(): array
    {
        $path = $this->path();

        if (! is_file($path)) {
            return [
                'generated_at' => null,
                'source_path' => null,
                'files' => [],
                'brands' => [],
            ];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : [
            'generated_at' => null,
            'source_path' => null,
            'files' => [],
            'brands' => [],
            'learned_services' => [],
        ];
    }

    /**
     * @return list<array{
     *     key:string,
     *     label:string,
     *     category:string,
     *     patterns:list<string>,
     *     template_strategy:?string,
     *     legal_basis:list<string>
     * }>
     */
    public function learnedKnownServices(): array
    {
        $catalog = $this->load();
        $items = is_array($catalog['learned_services'] ?? null) ? $catalog['learned_services'] : [];

        return array_values(array_filter($items, static function (mixed $item): bool {
            return is_array($item)
                && is_string($item['key'] ?? null)
                && trim((string) ($item['key'] ?? '')) !== ''
                && is_string($item['label'] ?? null)
                && trim((string) ($item['label'] ?? '')) !== '';
        }));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function brand(string $brandKey): ?array
    {
        $catalog = $this->load()['brands'] ?? [];

        return is_array($catalog) && is_array($catalog[$brandKey] ?? null)
            ? $catalog[$brandKey]
            : null;
    }

    /**
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @return list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>
     */
    public function enrichMatchedBrands(array $matchedBrands): array
    {
        return array_map(function (array $brand): array {
            $brandKey = isset($brand['key']) && is_string($brand['key']) ? $brand['key'] : null;

            if (! $brandKey) {
                return $brand;
            }

            $knowledge = $this->brand($brandKey);

            if (! is_array($knowledge)) {
                return $brand;
            }

            $defaultRecipient = is_array($knowledge['default_recipient'] ?? null) ? $knowledge['default_recipient'] : [];
            $learnedContactPoints = $this->stringList($knowledge['contact_points'] ?? []);
            $currentContactPoints = $this->stringList($brand['contact_points'] ?? []);
            if ($currentContactPoints === []) {
                $brand['contact_points'] = $learnedContactPoints;
            }

            $label = $this->stringOrNull($defaultRecipient['label'] ?? null);
            if (($this->stringOrNull($brand['default_recipient_label'] ?? null) === null) && $label !== null) {
                $brand['default_recipient_label'] = $label;
            }

            $channel = ($this->stringOrNull($brand['default_channel'] ?? null) === null)
                ? ($this->stringOrNull($defaultRecipient['channel'] ?? null) ?? $this->buildLearnedChannel($knowledge))
                : null;
            if ($channel !== null) {
                $brand['default_channel'] = $channel;
            }

            if ($this->stringOrNull($brand['legal_address'] ?? null) === null) {
                $brand['legal_address'] = $this->stringOrNull($defaultRecipient['legal_address'] ?? null)
                    ?? ($brand['legal_address'] ?? null);
            }

            if ($this->stringOrNull($brand['requisites'] ?? null) === null) {
                $brand['requisites'] = $this->stringOrNull($defaultRecipient['requisites'] ?? null)
                    ?? ($brand['requisites'] ?? null);
            }

            return $brand;
        }, $matchedBrands);
    }

    /**
     * @param  array<string, mixed>  $knowledge
     */
    private function buildLearnedChannel(array $knowledge): ?string
    {
        $emails = $this->stringList($knowledge['emails'] ?? []);
        $domains = $this->stringList($knowledge['domains'] ?? []);

        if ($emails === [] && $domains === []) {
            return null;
        }

        $parts = [];

        if ($emails !== []) {
            $parts[] = 'Направьте заявление на e-mail: '.implode(', ', $emails);
        }

        if ($domains !== []) {
            $parts[] = 'Продублируйте через сайт/личный кабинет: '.implode(', ', $domains);
        }

        return implode('. ', $parts).'.';
    }

    private function path(): string
    {
        return storage_path('app/private/knowledge/refund_corpus.json');
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    private function stringList(array $items): array
    {
        return array_values(array_filter($items, static fn ($item): bool => is_string($item) && trim($item) !== ''));
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @param  list<string>  $left
     * @param  list<string>  $right
     * @return list<string>
     */
    private function mergeLists(array $left, array $right): array
    {
        $merged = [];

        foreach (array_merge($left, $right) as $item) {
            if ($item === '' || isset($merged[$item])) {
                continue;
            }

            $merged[$item] = $item;
        }

        return array_values($merged);
    }
}
