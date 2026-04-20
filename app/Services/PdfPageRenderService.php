<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class PdfPageRenderService
{
    /**
     * @return array{directory:string,pages:list<string>}
     */
    public function render(string $path, ?int $maxPages = null): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('PDF для рендеринга не найден во внутреннем хранилище.');
        }

        $script = base_path('scripts/render_pdf_pages.swift');

        if (! is_file($script)) {
            throw new RuntimeException('Скрипт рендеринга PDF-страниц отсутствует в проекте.');
        }

        $outputDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR
            .'helpzaim_pdf_pages_'.bin2hex(random_bytes(8));
        $moduleCacheDirectory = rtrim(sys_get_temp_dir(), DIRECTORY_SEPARATOR)
            .DIRECTORY_SEPARATOR
            .'helpzaim_swift_module_cache';

        if (! @mkdir($outputDirectory, 0775, true) && ! is_dir($outputDirectory)) {
            throw new RuntimeException('Не удалось подготовить временную папку для OCR PDF.');
        }

        if (! @mkdir($moduleCacheDirectory, 0775, true) && ! is_dir($moduleCacheDirectory)) {
            $this->cleanup($outputDirectory);

            throw new RuntimeException('Не удалось подготовить sandbox-кеш для PDF-рендеринга.');
        }

        $process = new Process(array_filter([
            'swift',
            '-module-cache-path',
            $moduleCacheDirectory,
            $script,
            '--input',
            $path,
            '--output-dir',
            $outputDirectory,
            '--target-width',
            (string) config('security.document_analysis.ocr_resample_width', 2480),
            $maxPages !== null ? '--max-pages' : null,
            $maxPages !== null ? (string) $maxPages : null,
        ], static fn (mixed $item): bool => $item !== null));
        $process->setTimeout(max(1, (int) config('security.document_analysis.pdf_render_timeout_seconds', 45)));
        $process->setEnv([
            'CLANG_MODULE_CACHE_PATH' => $moduleCacheDirectory,
        ]);
        $process->run();

        if (! $process->isSuccessful()) {
            $this->cleanup($outputDirectory);

            throw new RuntimeException('Не удалось подготовить страницы PDF для OCR.');
        }

        $pages = glob($outputDirectory.DIRECTORY_SEPARATOR.'page-*.png') ?: [];
        sort($pages);

        if ($pages === []) {
            $this->cleanup($outputDirectory);

            throw new RuntimeException('PDF не удалось преобразовать в изображения для OCR.');
        }

        return [
            'directory' => $outputDirectory,
            'pages' => array_values(array_map(static fn (string $page): string => $page, $pages)),
        ];
    }

    public function cleanup(string $directory): void
    {
        if (! is_dir($directory)) {
            return;
        }

        $items = scandir($directory) ?: [];

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory.DIRECTORY_SEPARATOR.$item;

            if (is_file($path)) {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
