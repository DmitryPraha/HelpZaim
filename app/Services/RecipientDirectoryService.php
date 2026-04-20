<?php

namespace App\Services;

class RecipientDirectoryService
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array{
     *     label:?string,
     *     channel:?string,
     *     contact_points:list<string>,
     *     legal_address:?string,
     *     requisites:?string
     * }
     */
    public function resolve(?string $directoryKey, array $overrides = []): array
    {
        $catalog = config('recipient_directory.catalog', []);
        $entry = is_string($directoryKey) && $directoryKey !== '' && is_array($catalog)
            ? ($catalog[$directoryKey] ?? [])
            : [];

        $contactPoints = $this->stringList($entry['contact_points'] ?? []);
        $overridePoints = $this->stringList($overrides['contact_points'] ?? []);

        if ($overridePoints !== []) {
            $contactPoints = $overridePoints;
        }

        return [
            'label' => $this->stringOrNull($overrides['label'] ?? null) ?? $this->stringOrNull($entry['label'] ?? null),
            'channel' => $this->stringOrNull($overrides['channel'] ?? null) ?? $this->stringOrNull($entry['channel'] ?? null),
            'contact_points' => $contactPoints,
            'legal_address' => $this->stringOrNull($overrides['legal_address'] ?? null) ?? $this->stringOrNull($entry['legal_address'] ?? null),
            'requisites' => $this->stringOrNull($overrides['requisites'] ?? null) ?? $this->stringOrNull($entry['requisites'] ?? null),
        ];
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    private function stringList(array $items): array
    {
        return array_values(array_filter($items, static fn ($item): bool => is_string($item) && trim($item) !== ''));
    }
}
