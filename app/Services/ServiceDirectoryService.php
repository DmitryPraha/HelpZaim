<?php

namespace App\Services;

class ServiceDirectoryService
{
    /**
     * @param  array<string, mixed>  $overrides
     * @return array{
     *     label:?string,
     *     category:?string
     * }
     */
    public function resolve(?string $directoryKey, array $overrides = []): array
    {
        $catalog = config('service_directory.catalog', []);
        $entry = is_string($directoryKey) && $directoryKey !== '' && is_array($catalog)
            ? ($catalog[$directoryKey] ?? [])
            : [];

        return [
            'label' => $this->stringOrNull($overrides['label'] ?? null) ?? $this->stringOrNull($entry['label'] ?? null),
            'category' => $this->stringOrNull($overrides['category'] ?? null) ?? $this->stringOrNull($entry['category'] ?? null),
        ];
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
