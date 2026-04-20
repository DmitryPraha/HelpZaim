<?php

namespace App\Console\Commands;

use App\Services\RefundCorpusTrainerService;
use Illuminate\Console\Command;

class LearnRefundCorpusCommand extends Command
{
    protected $signature = 'corpus:learn-refund
        {paths* : One or more files or directories with contracts, claims, scans}
        {--output= : Output JSON path for the learned corpus}';

    protected $description = 'Build refund corpus knowledge from real contracts, service documents and claim templates.';

    public function handle(RefundCorpusTrainerService $trainer): int
    {
        $paths = array_values(array_filter(
            array_map(static fn (mixed $item): string => trim((string) $item), (array) $this->argument('paths')),
            static fn (string $item): bool => $item !== ''
        ));

        if ($paths === []) {
            $this->error('Укажите хотя бы один путь к файлу или каталогу.');

            return self::FAILURE;
        }

        $outputPath = $this->option('output');
        $combinedReport = null;
        $lastPath = null;

        foreach ($paths as $index => $path) {
            $result = $trainer->ingest(
                $path,
                $index === array_key_last($paths) && is_string($outputPath) && trim($outputPath) !== ''
                    ? trim($outputPath)
                    : null
            );

            if ($combinedReport === null) {
                $combinedReport = $result['report'];
                $lastPath = $result['path'];
                continue;
            }

            $combinedReport['files'] = array_values(array_merge(
                $combinedReport['files'] ?? [],
                $result['report']['files'] ?? []
            ));
            $combinedReport['learned_services'] = array_values(array_unique(array_merge(
                is_array($combinedReport['learned_services'] ?? null) ? $combinedReport['learned_services'] : [],
                is_array($result['report']['learned_services'] ?? null) ? $result['report']['learned_services'] : []
            ), SORT_REGULAR));

            foreach (($result['report']['brands'] ?? []) as $brandKey => $brandData) {
                $existing = is_array($combinedReport['brands'][$brandKey] ?? null)
                    ? $combinedReport['brands'][$brandKey]
                    : [];
                $incoming = is_array($brandData) ? $brandData : [];

                $combinedReport['brands'][$brandKey] = array_merge($existing, $incoming);

                foreach ([
                    'brand_labels',
                    'sample_files',
                    'emails',
                    'domains',
                    'contact_points',
                    'legal_entities',
                    'partners',
                    'insurers',
                    'service_providers',
                    'service_items',
                ] as $listKey) {
                    $left = is_array($existing[$listKey] ?? null) ? $existing[$listKey] : [];
                    $right = is_array($incoming[$listKey] ?? null) ? $incoming[$listKey] : [];
                    $combinedReport['brands'][$brandKey][$listKey] = array_values(array_unique(array_merge($left, $right), SORT_REGULAR));
                }
            }

            $combinedReport['generated_at'] = now()->toIso8601String();
            $combinedReport['source_path'] = implode(' | ', $paths);
            $lastPath = $result['path'];
        }

        if ($combinedReport !== null && $lastPath !== null) {
            file_put_contents(
                $lastPath,
                json_encode($combinedReport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        }

        $filesTotal = is_array($combinedReport['files'] ?? null) ? count($combinedReport['files']) : 0;
        $brandsTotal = is_array($combinedReport['brands'] ?? null) ? count($combinedReport['brands']) : 0;

        $this->info('Refund corpus learned.');
        $this->line('Corpus: '.($lastPath ?? 'unknown'));
        $this->line('Sources: '.implode(', ', $paths));
        $this->line('Files: '.(string) $filesTotal);
        $this->line('Brands: '.(string) $brandsTotal);

        return self::SUCCESS;
    }
}
