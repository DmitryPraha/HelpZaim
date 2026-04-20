<?php

namespace App\Console\Commands;

use App\Services\MfoCatalogBuilder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use JsonException;
use RuntimeException;

class SyncMfoCatalogCommand extends Command
{
    protected $signature = 'mfo:sync-catalog
        {--skip-download : Use the existing official registry file}
        {--official-path= : Local path to the official registry XLSX}
        {--seed-path= : Local path to the seed catalog (PHP, JSON or legacy XLSX)}
        {--output= : Output JSON path}';

    protected $description = 'Download the official CBR MFO registry, enrich it with the seed catalog, and build the content catalog.';

    public function handle(MfoCatalogBuilder $builder): int
    {
        $officialPath = (string) ($this->option('official-path') ?: config('mfo_catalog.official_registry.download_path'));
        $seedPath = (string) ($this->option('seed-path') ?: config('mfo_catalog.seed.path'));
        $outputPath = (string) ($this->option('output') ?: config('mfo_catalog.catalog_path'));

        try {
            if (! $this->option('skip-download')) {
                $this->downloadOfficialRegistry($officialPath);
            }

            if (! is_file($officialPath)) {
                throw new RuntimeException('Official registry file not found: '.$officialPath);
            }

            $catalog = $builder->build($officialPath, is_file($seedPath) ? $seedPath : null);
            $encodedCatalog = json_encode(
                $catalog,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR
            );

            File::ensureDirectoryExists(dirname($outputPath));
            File::put($outputPath, $encodedCatalog.PHP_EOL);

            $meta = $catalog['meta'] ?? [];

            $this->info('MFO catalog synced.');
            $this->line('Catalog: '.$outputPath);
            $this->line('Official registry: '.$officialPath);
            $this->line('Registry snapshot: '.((string) ($meta['registry_snapshot_date'] ?? 'unknown')));
            $this->line('Companies: '.((string) ($meta['companies_count'] ?? '0')));
            $this->line('Seed rows: '.((string) ($meta['seed_rows_count'] ?? '0')));
            $this->line('Seed matched: '.((string) ($meta['seed_matches_count'] ?? '0')));
            $this->line('Seed unmatched: '.((string) ($meta['seed_unmatched_count'] ?? '0')));

            return self::SUCCESS;
        } catch (JsonException $exception) {
            $this->error('Unable to encode MFO catalog to JSON: '.$exception->getMessage());

            return self::FAILURE;
        } catch (\Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }

    private function downloadOfficialRegistry(string $path): void
    {
        $url = (string) config('mfo_catalog.official_registry.url');

        File::ensureDirectoryExists(dirname($path));

        $response = Http::timeout(120)
            ->retry(2, 500)
            ->withHeaders([
                'User-Agent' => 'HelpZaim MFO Catalog Sync',
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('Unable to download the official registry from '.$url);
        }

        File::put($path, $response->body());
    }
}
