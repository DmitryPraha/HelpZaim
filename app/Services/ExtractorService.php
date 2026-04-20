<?php

namespace App\Services;

use App\Models\Upload;
use Symfony\Component\Process\Process;
use Throwable;
use ZipArchive;

class ExtractorService
{
    public function __construct(
        private readonly JavaExtractionBridgeService $javaExtraction,
        private readonly ImageOcrService $imageOcr,
        private readonly PrivateStorageService $storage,
        private readonly PdfPageRenderService $pdfPages,
    ) {
    }

    /**
     * Extract text or return a meaningful failure reason.
     *
     * @return array<string, mixed>
     */
    public function extract(Upload $upload): array
    {
        $resolved = $this->storage->resolveUploadPathForProcessing($upload);

        if (! is_array($resolved) || ! isset($resolved['path']) || ! is_string($resolved['path'])) {
            return $this->extractFromAbsolutePath($this->storage->uploadAbsolutePath($upload));
        }

        try {
            return $this->extractFromAbsolutePath($resolved['path']);
        } finally {
            $this->storage->cleanupResolvedUploadPath($resolved);
        }
    }

    /**
     * @param  array<int, array{disk:string,path:string,mime:string,original_name:string,size:int,role_key?:?string,role_label?:?string,source_archive?:?string}>  $documents
     * @return array<string, mixed>
     */
    public function extractStoredDocuments(array $documents): array
    {
        $texts = [];
        $sources = [];
        $ocrPageCount = 0;
        $firstFailure = null;

        foreach ($documents as $index => $document) {
            $disk = is_string($document['disk'] ?? null) ? trim((string) $document['disk']) : '';
            $path = is_string($document['path'] ?? null) ? trim((string) $document['path']) : '';
            $originalName = is_string($document['original_name'] ?? null) ? trim((string) $document['original_name']) : '';

            if ($disk === '' || $path === '') {
                continue;
            }

            $resolved = $this->storage->resolveStoredFilePathForProcessing($disk, $path, $originalName !== '' ? $originalName : null);

            try {
                $result = $this->extractFromAbsolutePath((string) ($resolved['path'] ?? ''));
            } finally {
                $this->storage->cleanupResolvedUploadPath($resolved);
            }

            if (($result['status'] ?? null) !== Upload::STATUS_COMPLETED || ! is_string($result['extracted_text'] ?? null) || trim((string) $result['extracted_text']) === '') {
                $firstFailure ??= $result;
                continue;
            }

            $roleLabel = is_string($document['role_label'] ?? null) ? trim((string) $document['role_label']) : '';
            $label = match (true) {
                $roleLabel !== '' && $originalName !== '' => $roleLabel.' | '.$originalName,
                $roleLabel !== '' => $roleLabel,
                $originalName !== '' => $originalName,
                default => 'Документ '.($index + 1),
            };
            $texts[] = "=== {$label} ===\n".trim((string) $result['extracted_text']);
            $sources[] = is_string($result['analysis_source'] ?? null) ? (string) $result['analysis_source'] : null;
            $ocrPageCount += (int) ($result['ocr_page_count'] ?? 0);
        }

        if ($texts === []) {
            return is_array($firstFailure)
                ? $firstFailure
                : $this->failure('Не удалось надёжно прочитать загруженные файлы. Попробуйте PDF или изображения лучшего качества.');
        }

        $uniqueSources = array_values(array_unique(array_filter($sources, static fn (?string $source): bool => $source !== null && $source !== '')));
        $analysisSource = count($uniqueSources) === 1 ? $uniqueSources[0] : 'mixed';

        return $this->success($this->cleanupText(implode("\n\n", $texts)), $analysisSource, $ocrPageCount);
    }

    /**
     * Extract text from any local file path using the same production pipeline.
     *
     * @return array<string, mixed>
     */
    public function extractFromAbsolutePath(string $absolutePath): array
    {
        if (! is_file($absolutePath)) {
            return $this->failure('Файл не найден во внутреннем хранилище. Повторите загрузку.');
        }

        $javaResult = $this->javaExtraction->extractFromAbsolutePath($absolutePath);
        if (is_array($javaResult)) {
            if (($javaResult['status'] ?? null) === Upload::STATUS_COMPLETED) {
                return $javaResult;
            }

            if (! (bool) config('security.document_analysis.java_bridge.allow_php_fallback', false)) {
                return $javaResult;
            }
        }

        $extension = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));

        return match ($extension) {
            'pdf' => $this->extractPdf($absolutePath),
            'docx' => $this->extractDocx($absolutePath) ?? $this->extractOfficeDocumentText($absolutePath, 'DOCX', true),
            'doc' => $this->extractOfficeDocumentText($absolutePath, 'DOC', false),
            'jpg', 'jpeg', 'png' => $this->extractImage($absolutePath),
            default => $this->failure('Формат файла не поддерживается текущим конвейером анализа.'),
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function extractPdf(string $path): array
    {
        $analysisSource = 'text_layer';
        $ocrPageCount = 0;
        $fastModeLocal = app()->environment(['local', 'testing'])
            && (bool) config('security.document_analysis.fast_mode_local', false);

        $text = $this->extractPdfViaPdftotext($path) ?? '';
        if ($this->looksLikePdfSyntaxArtifacts($text)) {
            $text = '';
        }

        if (! $this->looksReadable($text)) {
            $contents = file_get_contents($path);

            if ($contents === false) {
                return $this->failure('Не удалось прочитать PDF-файл из хранилища.');
            }

            $maxBytes = max(1, (int) config('security.document_analysis.pdf_text_stream_scan_max_bytes', 6291456));
            if (strlen($contents) > $maxBytes) {
                $contents = substr($contents, 0, $maxBytes);
            }

            $text = $this->extractPdfTextFromStreams($contents);
            if ($this->looksLikePdfSyntaxArtifacts($text)) {
                $text = '';
            }
        }

        if ($fastModeLocal) {
            $fastText = $this->cleanupText($text);
            if ($fastText !== '' && mb_strlen($fastText) >= 220 && $this->hasMinimalContractSignals($fastText)) {
                return $this->success($fastText, 'text_layer', 0);
            }
        }

        if (! $this->looksReadable($text)) {
            $ocrResult = $this->extractPdfViaOcr($path);

            if (is_array($ocrResult)) {
                $text = $ocrResult['text'];
                $analysisSource = 'ocr';
                $ocrPageCount = $ocrResult['ocr_page_count'];
            } else {
                $text = '';
            }
        }

        if (! $this->looksReadable($text)) {
            return $this->failure('Не удалось надёжно прочитать PDF. Попробуйте более качественный PDF или загрузите скан как изображение.');
        }

        return $this->success($this->cleanupText($text), $analysisSource, $ocrPageCount);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractDocx(string $path): ?array
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $archive = new ZipArchive();
        $opened = $archive->open($path);

        if ($opened !== true) {
            return null;
        }

        $documentXml = $archive->getFromName('word/document.xml');
        $archive->close();

        if ($documentXml === false) {
            return null;
        }

        $normalizedXml = str_replace(
            ['</w:p>', '</w:tr>', '</w:tc>', '<w:tab/>', '<w:br/>', '<w:br />'],
            ["\n", "\n", ' ', "\t", "\n", "\n"],
            $documentXml
        );

        $text = strip_tags($normalizedXml);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $text = $this->cleanupText($text);

        if ($text === '') {
            return null;
        }

        return $this->success($text, 'text_layer', 0);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractOfficeDocumentText(string $path, string $label, bool $isDocx): array
    {
        $strategies = [
            fn (): ?string => $this->extractOfficeDocumentViaTextutil($path),
            fn (): ?string => $this->extractOfficeDocumentViaLibreOffice($path, 'soffice'),
            fn (): ?string => $this->extractOfficeDocumentViaLibreOffice($path, 'libreoffice'),
        ];

        if (! $isDocx) {
            $strategies[] = fn (): ?string => $this->extractOfficeDocumentViaAntiword($path);
        }

        foreach ($strategies as $strategy) {
            try {
                $text = $strategy();
            } catch (Throwable) {
                $text = null;
            }

            $text = is_string($text) ? $this->cleanupText($text) : '';
            if ($this->looksReadable($text)) {
                return $this->success($text, 'text_layer', 0);
            }
        }

        return $this->failure(sprintf(
            'Не удалось прочитать %s. Проверьте, что файл открывается локально и не повреждён.',
            $label
        ));
    }

    private function extractOfficeDocumentViaTextutil(string $path): ?string
    {
        $process = new Process(['textutil', '-convert', 'txt', '-stdout', $path], base_path());
        $process->setTimeout((float) config('security.document_analysis.office_text_timeout_seconds', 20));

        try {
            $process->run();
        } catch (Throwable) {
            return null;
        }

        if (! $process->isSuccessful()) {
            return null;
        }

        return (string) $process->getOutput();
    }

    private function extractOfficeDocumentViaLibreOffice(string $path, string $binary): ?string
    {
        $tempDir = sys_get_temp_dir().'/helpzaim_office_text_'.bin2hex(random_bytes(6));

        if (! @mkdir($tempDir, 0777, true) && ! is_dir($tempDir)) {
            return null;
        }

        try {
            $process = new Process([
                $binary,
                '--headless',
                '--convert-to',
                'txt:Text',
                '--outdir',
                $tempDir,
                $path,
            ], base_path());
            $process->setTimeout((float) config('security.document_analysis.office_text_timeout_seconds', 20));
            $process->run();

            if (! $process->isSuccessful()) {
                return null;
            }

            $txtPath = $tempDir.'/'.pathinfo($path, PATHINFO_FILENAME).'.txt';
            if (! is_file($txtPath)) {
                return null;
            }

            $contents = @file_get_contents($txtPath);

            return $contents === false ? null : $contents;
        } catch (Throwable) {
            return null;
        } finally {
            $this->deleteDirectory($tempDir);
        }
    }

    private function extractOfficeDocumentViaAntiword(string $path): ?string
    {
        $process = new Process(['antiword', $path], base_path());
        $process->setTimeout((float) config('security.document_analysis.office_text_timeout_seconds', 20));

        try {
            $process->run();
        } catch (Throwable) {
            return null;
        }

        if (! $process->isSuccessful()) {
            return null;
        }

        return (string) $process->getOutput();
    }

    private function deleteDirectory(string $path): void
    {
        if (! is_dir($path)) {
            return;
        }

        $items = scandir($path);
        if ($items === false) {
            @rmdir($path);

            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $childPath = $path.DIRECTORY_SEPARATOR.$item;
            if (is_dir($childPath)) {
                $this->deleteDirectory($childPath);
            } else {
                @unlink($childPath);
            }
        }

        @rmdir($path);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractImage(string $path): array
    {
        try {
            $text = $this->imageOcr->extract($path);
        } catch (Throwable $exception) {
            return $this->failure($exception->getMessage());
        }

        if ($text === '') {
            return $this->failure('OCR завершился без текста. Попробуйте более чёткий скан.');
        }

        return $this->success($text, 'ocr', 1);
    }

    private function cleanupText(string $text): string
    {
        $text = preg_replace('/\s+/', ' ', $text) ?? '';
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        return mb_substr($text, 0, 300000);
    }

    private function extractPdfTextFromStreams(string $contents): string
    {
        $chunks = [];
        $seen = [];
        $minCharsForOcrStop = max(1, (int) config('security.document_analysis.pdf_text_min_chars_for_ocr_stop', 500));
        $currentLength = 0;

        $rootLiterals = $this->extractPdfStringLiterals($contents);
        if ($rootLiterals !== []) {
            $rootLiterals = $this->filterUniquePdfTextFragments($rootLiterals, $seen);
            if ($rootLiterals !== []) {
                $rootChunk = implode("\n", $rootLiterals);
                $chunks[] = $rootChunk;
                $currentLength += mb_strlen($rootChunk);
            }
        }

        foreach ($this->extractPdfStreams($contents) as $stream) {
            $strings = array_merge(
                $this->extractPdfStringLiterals($stream),
                $this->extractPdfHexStrings($stream),
            );
            $strings = $this->filterUniquePdfTextFragments($strings, $seen);

            if ($strings !== []) {
                $chunk = implode("\n", $strings);
                $chunks[] = $chunk;
                $currentLength += mb_strlen($chunk);
            }

            if ($currentLength >= $minCharsForOcrStop) {
                break;
            }
        }

        return trim(implode("\n", array_filter($chunks)));
    }

    /**
     * @param  list<string>  $fragments
     * @param  array<string, true>  $seen
     * @return list<string>
     */
    private function filterUniquePdfTextFragments(array $fragments, array &$seen): array
    {
        $unique = [];

        foreach ($fragments as $fragment) {
            $normalized = trim($fragment);
            if ($normalized === '') {
                continue;
            }

            if (isset($seen[$normalized])) {
                continue;
            }

            $seen[$normalized] = true;
            $unique[] = $fragment;
        }

        return $unique;
    }

    /**
     * @return list<string>
     */
    private function extractPdfStreams(string $contents): array
    {
        preg_match_all('/<<(.*?)>>\s*stream\r?\n(.*?)\r?\nendstream/s', $contents, $matches, PREG_SET_ORDER);

        $streams = [];
        $maxStreams = max(1, (int) config('security.document_analysis.pdf_text_stream_scan_max_streams', 350));
        $maxSingleStreamBytes = max(1024, (int) config('security.document_analysis.pdf_text_max_single_stream_bytes', 2097152));

        foreach ($matches as $match) {
            if (count($streams) >= $maxStreams) {
                break;
            }

            $dictionary = $match[1] ?? '';
            $payload = $match[2] ?? '';

            if ($payload === '' || strlen($payload) > $maxSingleStreamBytes) {
                continue;
            }

            $stream = $payload;

            if (str_contains($dictionary, 'FlateDecode')) {
                $stream = $this->inflatePdfStream($payload);
            }

            if (! is_string($stream) || trim($stream) === '') {
                continue;
            }

            if (strlen($stream) > $maxSingleStreamBytes) {
                $stream = substr($stream, 0, $maxSingleStreamBytes);
            }

            $streams[] = $stream;
        }

        return $streams;
    }

    private function inflatePdfStream(string $payload): ?string
    {
        $candidates = [
            @gzuncompress($payload),
            @gzdecode($payload),
            @gzinflate($payload),
        ];

        $trimmed = ltrim($payload);
        if (strlen($trimmed) > 2) {
            $candidates[] = @gzinflate(substr($trimmed, 2));
        }

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $candidate !== '') {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function extractPdfStringLiterals(string $contents): array
    {
        preg_match_all('/\((?:\\\\.|[^\\\\()])+\)/s', $contents, $matches);

        $result = [];

        foreach ($matches[0] ?? [] as $match) {
            $decoded = $this->decodePdfLiteral(trim($match, '()'));

            if ($this->looksReadable($decoded)) {
                $result[] = $decoded;
            }
        }

        return array_values(array_unique($result));
    }

    /**
     * @return list<string>
     */
    private function extractPdfHexStrings(string $contents): array
    {
        preg_match_all('/<([0-9A-Fa-f\s]{8,})>/', $contents, $matches);

        $result = [];

        foreach ($matches[1] ?? [] as $hex) {
            $normalized = preg_replace('/\s+/', '', $hex) ?? '';

            if ($normalized === '' || strlen($normalized) % 2 !== 0) {
                continue;
            }

            $binary = @hex2bin($normalized);

            if (! is_string($binary) || $binary === '') {
                continue;
            }

            $decoded = $binary;

            if (str_starts_with($normalized, 'FEFF')) {
                $decoded = mb_convert_encoding(substr($binary, 2), 'UTF-8', 'UTF-16BE');
            } elseif (str_starts_with($normalized, 'FFFE')) {
                $decoded = mb_convert_encoding(substr($binary, 2), 'UTF-8', 'UTF-16LE');
            }

            $decoded = $this->cleanupText($decoded);

            if ($this->looksReadable($decoded)) {
                $result[] = $decoded;
            }
        }

        return array_values(array_unique($result));
    }

    private function decodePdfLiteral(string $value): string
    {
        $value = preg_replace_callback('/\\\\([0-7]{1,3})/', static function (array $match): string {
            return chr(octdec($match[1]));
        }, $value) ?? $value;

        $value = str_replace(
            ['\\(', '\\)', '\\n', '\\r', '\\t', '\\b', '\\f', '\\\\'],
            ['(', ')', ' ', ' ', ' ', ' ', ' ', '\\'],
            $value
        );

        if (str_starts_with(bin2hex($value), 'feff')) {
            $value = mb_convert_encoding(substr($value, 2), 'UTF-8', 'UTF-16BE');
        } elseif (str_starts_with(bin2hex($value), 'fffe')) {
            $value = mb_convert_encoding(substr($value, 2), 'UTF-8', 'UTF-16LE');
        }

        return $this->cleanupText($value);
    }

    private function looksReadable(?string $text): bool
    {
        if (! is_string($text)) {
            return false;
        }

        $normalized = $this->cleanupText($text);

        if ($normalized === '' || mb_strlen($normalized) < 8) {
            return false;
        }

        $lettersAndDigits = preg_match_all('/[\p{L}\p{N}]/u', $normalized);
        $suspicious = preg_match_all('/[^\p{L}\p{N}\s\.\,\:\;\-\(\)\/%№«»"\']+/u', $normalized);
        $length = max(1, mb_strlen($normalized));
        $alphaRatio = $lettersAndDigits / $length;
        $suspiciousRatio = $suspicious / $length;
        $hasContractSignals = preg_match('/\b(договор|займ|заем|кредит|мфо|мкк|инн|огрн|страхов)\b/iu', $normalized) === 1;

        if ($lettersAndDigits >= 6 && $alphaRatio >= 0.3 && $suspiciousRatio <= 0.15) {
            return true;
        }

        return $hasContractSignals
            && $lettersAndDigits >= 40
            && $length >= 120
            && $suspiciousRatio <= 0.35;
    }

    private function looksLikePdfSyntaxArtifacts(?string $text): bool
    {
        if (! is_string($text)) {
            return false;
        }

        $normalized = $this->cleanupText($text);
        if ($normalized === '') {
            return false;
        }

        $patternMatches = preg_match_all(
            '/\b(endobj|obj|stream|endstream|xref|trailer|FlateDecode|\/Type\s*\/Page|\/Contents|\/Resources|wkhtmltopdf)\b/ui',
            $normalized
        );

        if (is_int($patternMatches) && $patternMatches >= 6) {
            return true;
        }

        $cyrillic = preg_match_all('/\p{Cyrillic}/u', $normalized);
        $latin = preg_match_all('/[A-Za-z]/u', $normalized);
        $letters = max(1, preg_match_all('/\p{L}/u', $normalized));
        $cyrillicRatio = $cyrillic / $letters;
        $latinRatio = $latin / $letters;

        if ($cyrillicRatio <= 0.03 && $latinRatio >= 0.35 && is_int($patternMatches) && $patternMatches >= 3) {
            return true;
        }

        return false;
    }

    /**
     * @return array{text:string,ocr_page_count:int}|null
     */
    private function extractPdfViaOcr(string $path): ?array
    {
        try {
            $rendered = $this->pdfPages->render(
                $path,
                (int) config('security.document_analysis.pdf_ocr_max_pages', 8)
            );
        } catch (Throwable) {
            return null;
        }

        try {
            $chunks = [];
            $ocrPageCount = 0;
            $minCharsForOcrStop = max(1, (int) config('security.document_analysis.pdf_text_min_chars_for_ocr_stop', 500));
            $minPagesBeforeStop = max(1, (int) config('security.document_analysis.pdf_ocr_min_pages_before_stop', 4));
            $currentLength = 0;
            $processedPages = 0;

            foreach ($rendered['pages'] as $pagePath) {
                try {
                    $pageText = $this->imageOcr->extract($pagePath);
                } catch (Throwable) {
                    continue;
                }

                $processedPages++;
                $pageText = $this->cleanupText($pageText);

                if ($this->shouldKeepOcrChunk($pageText)) {
                    $chunks[] = $pageText;
                    $ocrPageCount++;
                    $currentLength += mb_strlen($pageText);
                }

                $combinedNow = trim(implode("\n", $chunks));

                if (
                    $processedPages >= $minPagesBeforeStop
                    &&
                    $currentLength >= $minCharsForOcrStop
                    && $this->hasContractResolutionSignals($combinedNow)
                ) {
                    break;
                }
            }

            $combined = trim(implode("\n", $chunks));

            return $this->looksReadable($combined)
                ? [
                    'text' => $combined,
                    'ocr_page_count' => $ocrPageCount,
                ]
                : null;
        } catch (Throwable) {
            return null;
        } finally {
            if (isset($rendered['directory']) && is_string($rendered['directory'])) {
                $this->pdfPages->cleanup($rendered['directory']);
            }
        }
    }

    private function shouldKeepOcrChunk(string $text): bool
    {
        if ($text === '' || mb_strlen($text) < 20) {
            return false;
        }

        if ($this->looksReadable($text)) {
            return true;
        }

        if (preg_match('/(?:договор|займ|кредит|инн|огрн|№|\d{2}\.\d{2}\.\d{4}|(?:руб|₽)|https?:\/\/|www\.|\.ru)/iu', $text) === 1) {
            return true;
        }

        $lettersAndDigits = preg_match_all('/[\p{L}\p{N}]/u', $text);
        $length = max(1, mb_strlen($text));
        $alphaRatio = $lettersAndDigits / $length;

        return $lettersAndDigits >= 25 && $alphaRatio >= 0.18;
    }

    private function hasMinimalContractSignals(string $text): bool
    {
        return preg_match('/(?:договор|заем|займ|кредит|инн|огрн|№\s*[A-ZА-Я0-9\-\/]{4,}|https?:\/\/|\.ru)/iu', $text) === 1;
    }

    private function hasContractResolutionSignals(string $text): bool
    {
        if (! $this->looksReadable($text)) {
            return false;
        }

        $hasCounterparty = preg_match('/(?:\b(?:ООО|АО|ПАО|МКК|МФК|МФО)\b|(?:ИНН|ОГРН)\s*[:№]?\s*\d{6,}|[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/iu', $text) === 1;
        $hasContractMeta = preg_match('/(?:договор|заем|займ|кредит|№\s*[A-ZА-Я0-9\-\/]{5,}|\d{2}\.\d{2}\.\d{4})/iu', $text) === 1;
        $hasMoney = preg_match('/(?:\d{1,3}(?:[ \x{00A0}]\d{3})+|\d+)(?:[.,]\d{1,2})?\s*(?:руб(?:\.|лей|ля)?|₽)/iu', $text) === 1;
        $hasServiceContext = preg_match('/(?:дополнительн|услуг|страхов|стоимост|преми|подключени|телемед|юридическ)/iu', $text) === 1;

        return $hasCounterparty && $hasContractMeta && $hasMoney && $hasServiceContext;
    }

    /**
     * @return array<string, mixed>
     */
    private function success(string $text, string $analysisSource, int $ocrPageCount): array
    {
        return [
            'status' => Upload::STATUS_COMPLETED,
            'extracted_text' => $text,
            'reason' => null,
            'analysis_source' => $analysisSource,
            'ocr_page_count' => $ocrPageCount,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $reason): array
    {
        return [
            'status' => Upload::STATUS_FAILED,
            'extracted_text' => null,
            'reason' => $reason,
            'analysis_source' => null,
            'ocr_page_count' => 0,
        ];
    }

    private function extractPdfViaPdftotext(string $path): ?string
    {
        if (! (bool) config('security.document_analysis.pdf_text_try_pdftotext', true)) {
            return null;
        }

        try {
            $maxPages = max(1, (int) config('security.document_analysis.pdf_text_pdftotext_max_pages', 12));
            $timeoutSeconds = max(1, (int) config('security.document_analysis.pdf_text_pdftotext_timeout_seconds', 8));

            $process = new Process([
                'pdftotext',
                '-f',
                '1',
                '-l',
                (string) $maxPages,
                '-enc',
                'UTF-8',
                '-nopgbrk',
                $path,
                '-',
            ]);
            $process->setTimeout($timeoutSeconds);
            $process->run();

            if (! $process->isSuccessful()) {
                return null;
            }

            $text = $this->cleanupText($process->getOutput());

            return $text !== '' ? $text : null;
        } catch (Throwable) {
            return null;
        }
    }
}
