<?php

namespace App\Services;

use App\Models\Upload;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

class JavaAnalysisBridgeService
{
    public function __construct(
        private readonly JavaRefundApiClient $javaRefundApi,
        private readonly JavaAnalysisPayloadAdapterService $adapter,
        private readonly PrivateStorageService $storage,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function analyze(Upload $upload): ?array
    {
        $driver = (string) config('security.document_analysis.driver', 'local');

        if ($driver !== 'java_api') {
            return null;
        }

        $sourceDocuments = $upload->sourceDocuments();
        if (count($sourceDocuments) > 1) {
            return $this->analyzeStoredDocuments($sourceDocuments);
        }

        $resolved = $this->storage->resolveUploadPathForProcessing($upload);
        $path = is_array($resolved) && isset($resolved['path']) && is_string($resolved['path'])
            ? $resolved['path']
            : $this->storage->uploadAbsolutePath($upload);

        try {
            return $this->analyzeFromAbsolutePath($path);
        } finally {
            if (is_array($resolved)) {
                $this->storage->cleanupResolvedUploadPath($resolved);
            }
        }
    }

    /**
     * @param  list<array{disk:string,path:string,mime:string,original_name:string,size:int,role_key?:?string,role_label?:?string,source_archive?:?string}>  $documents
     * @return array<string, mixed>
     */
    public function analyzeStoredDocuments(array $documents): array
    {
        if ($documents === []) {
            return $this->failure('Не удалось собрать пакет документов для анализа.');
        }

        $resolvedDocuments = [];

        try {
            foreach ($documents as $document) {
                $disk = is_string($document['disk'] ?? null) ? trim((string) $document['disk']) : '';
                $path = is_string($document['path'] ?? null) ? trim((string) $document['path']) : '';
                $originalName = is_string($document['original_name'] ?? null) ? trim((string) $document['original_name']) : basename($path);

                if ($disk === '' || $path === '') {
                    continue;
                }

                $resolved = $this->storage->resolveStoredFilePathForProcessing($disk, $path, $originalName !== '' ? $originalName : null);
                $resolvedDocuments[] = [
                    'resolved' => $resolved,
                    'path' => (string) ($resolved['path'] ?? ''),
                    'original_name' => $originalName !== '' ? $originalName : basename($path),
                    'mime' => is_string($document['mime'] ?? null) ? (string) $document['mime'] : null,
                    'role_key' => is_string($document['role_key'] ?? null) ? (string) $document['role_key'] : null,
                    'role_label' => is_string($document['role_label'] ?? null) ? (string) $document['role_label'] : null,
                ];
            }

            if ($resolvedDocuments === []) {
                return $this->failure('Не удалось подготовить документы к анализу.');
            }

            if ((bool) config('security.document_analysis.java_api.healthcheck_enabled', true)) {
                $healthy = $this->javaRefundApi->healthcheck();

                if (! $healthy) {
                    $this->ensureLocalJavaApiAvailable();
                    $healthy = $this->javaRefundApi->healthcheck();
                }

                if (! $healthy && (bool) config('security.document_analysis.java_api.healthcheck_fail_closed', true)) {
                    $cliFallback = $this->analyzeStoredDocumentsViaCliFallback($resolvedDocuments);
                    if ($cliFallback !== null) {
                        return $cliFallback;
                    }

                    return $this->failure($this->unavailableMessage());
                }
            }

            try {
                $response = $this->javaRefundApi->analyzeBundleFromPaths(array_map(
                    static fn (array $document): array => [
                        'path' => (string) $document['path'],
                        'original_name' => (string) $document['original_name'],
                        'mime' => $document['mime'],
                    ],
                    $resolvedDocuments
                ));
            } catch (\Throwable $exception) {
                $cliFallback = $this->analyzeStoredDocumentsViaCliFallback($resolvedDocuments);
                if ($cliFallback !== null) {
                    return $cliFallback;
                }

                return $this->failure($this->normalizeFailureReason($exception->getMessage()));
            }

            $analysisPayload = $this->adapter->adapt($response, array_map(
                static fn (array $document): array => [
                    'original_name' => $document['original_name'],
                    'role_key' => $document['role_key'],
                    'role_label' => $document['role_label'],
                    'mime' => $document['mime'],
                ],
                $resolvedDocuments
            ));

            return [
                'status' => Upload::STATUS_COMPLETED,
                'extracted_text' => is_string($response['rawText'] ?? null) ? $response['rawText'] : null,
                'reason' => null,
                'analysis_source' => $this->mapAnalysisSource($response['source'] ?? null),
                'ocr_page_count' => $this->mapOcrPageCount($response['source'] ?? null, $response['pageCount'] ?? null),
                'page_count' => (int) ($response['pageCount'] ?? 0),
                'confidence' => isset($response['extractionConfidence']) ? (float) $response['extractionConfidence'] : null,
                'analysis_payload' => $analysisPayload,
                'analysis_version' => $analysisPayload['version'] ?? null,
                'analysis_confidence' => isset($analysisPayload['confidence']) ? (float) $analysisPayload['confidence'] : null,
            ];
        } finally {
            foreach ($resolvedDocuments as $document) {
                if (is_array($document['resolved'] ?? null)) {
                    $this->storage->cleanupResolvedUploadPath($document['resolved']);
                }
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function analyzeFromAbsolutePath(string $absolutePath): array
    {
        if (! is_file($absolutePath)) {
            return $this->failure('Файл не найден во внутреннем хранилище.');
        }

        if ((bool) config('security.document_analysis.java_api.healthcheck_enabled', true)) {
            $healthy = $this->javaRefundApi->healthcheck();

            if (! $healthy) {
                $this->ensureLocalJavaApiAvailable();
                $healthy = $this->javaRefundApi->healthcheck();
            }

            if (! $healthy && (bool) config('security.document_analysis.java_api.healthcheck_fail_closed', true)) {
                $cliFallback = $this->analyzeViaCliFallback($absolutePath);
                if ($cliFallback !== null) {
                    return $cliFallback;
                }

                return $this->failure($this->unavailableMessage());
            }
        }

        try {
            $response = $this->javaRefundApi->analyzeFromPath(
                $absolutePath,
                basename($absolutePath),
                $this->detectMime($absolutePath),
            );
        } catch (\Throwable $exception) {
            $cliFallback = $this->analyzeViaCliFallback($absolutePath);
            if ($cliFallback !== null) {
                return $cliFallback;
            }

            return $this->failure($this->normalizeFailureReason($exception->getMessage()));
        }

        $analysisPayload = $this->adapter->adapt($response);

        return [
            'status' => Upload::STATUS_COMPLETED,
            'extracted_text' => is_string($response['rawText'] ?? null) ? $response['rawText'] : null,
            'reason' => null,
            'analysis_source' => $this->mapAnalysisSource($response['source'] ?? null),
            'ocr_page_count' => $this->mapOcrPageCount($response['source'] ?? null, $response['pageCount'] ?? null),
            'page_count' => (int) ($response['pageCount'] ?? 0),
            'confidence' => isset($response['extractionConfidence']) ? (float) $response['extractionConfidence'] : null,
            'analysis_payload' => $analysisPayload,
            'analysis_version' => $analysisPayload['version'] ?? null,
            'analysis_confidence' => isset($analysisPayload['confidence']) ? (float) $analysisPayload['confidence'] : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function analyzeViaCliFallback(string $absolutePath): ?array
    {
        if (! (bool) config('security.document_analysis.java_api.cli_fallback_enabled', false)) {
            return null;
        }

        $runner = (string) config('security.document_analysis.java_api.cli_runner', '');
        if ($runner === '' || ! is_file($runner)) {
            return null;
        }

        $outputPath = tempnam(sys_get_temp_dir(), 'helpzaim_java_analysis_');
        if (! is_string($outputPath) || $outputPath === '') {
            return null;
        }

        $jsonOutputPath = $outputPath.'.json';
        @unlink($outputPath);

        $process = new Process([$runner, $absolutePath, $jsonOutputPath], base_path());
        $process->setTimeout((float) config('security.document_analysis.java_api.cli_timeout_seconds', 240));

        try {
            $process->mustRun();

            if (! is_file($jsonOutputPath)) {
                return null;
            }

            $decoded = json_decode((string) file_get_contents($jsonOutputPath), true);
            if (! is_array($decoded) || isset($decoded['error'])) {
                return null;
            }

            $analysisPayload = $this->adapter->adapt($decoded);

            return [
                'status' => Upload::STATUS_COMPLETED,
                'extracted_text' => is_string($decoded['rawText'] ?? null) ? $decoded['rawText'] : null,
                'reason' => null,
                'analysis_source' => $this->mapAnalysisSource($decoded['source'] ?? null),
                'ocr_page_count' => $this->mapOcrPageCount($decoded['source'] ?? null, $decoded['pageCount'] ?? null),
                'page_count' => (int) ($decoded['pageCount'] ?? 0),
                'confidence' => isset($decoded['extractionConfidence']) ? (float) $decoded['extractionConfidence'] : null,
                'analysis_payload' => $analysisPayload,
                'analysis_version' => $analysisPayload['version'] ?? null,
                'analysis_confidence' => isset($analysisPayload['confidence']) ? (float) $analysisPayload['confidence'] : null,
            ];
        } catch (\Throwable) {
            return null;
        } finally {
            if (is_file($jsonOutputPath)) {
                @unlink($jsonOutputPath);
            }
        }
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
            'page_count' => 0,
            'confidence' => null,
            'analysis_payload' => null,
            'analysis_version' => null,
            'analysis_confidence' => null,
        ];
    }

    private function normalizeFailureReason(?string $message): string
    {
        $normalized = trim((string) $message);
        if ($normalized === '') {
            return $this->unavailableMessage();
        }

        $transportLower = mb_strtolower($normalized);
        if (
            str_contains($transportLower, 'connection refused')
            || str_contains($transportLower, 'failed to connect')
            || str_contains($transportLower, 'could not resolve host')
            || str_contains($transportLower, 'timed out')
            || str_contains($transportLower, 'curl error')
            || str_contains($transportLower, 'http request returned status code 5')
        ) {
            return $this->unavailableMessage();
        }

        if (
            str_contains($transportLower, 'for input string')
            || str_contains($transportLower, 'numberformatexception')
            || str_contains($transportLower, 'internal_error')
            || str_contains($transportLower, 'java refund api request failed')
        ) {
            return 'Не удалось автоматически разобрать часть полей документа. Попробуйте загрузить более читаемые файлы или добавить дополнительные документы.';
        }

        return mb_substr($normalized, 0, 600);
    }

    private function unavailableMessage(): string
    {
        return (string) config(
            'security.document_analysis.java_api.unavailable_message',
            'Сервис анализа временно недоступен. Повторите загрузку через несколько минут.'
        );
    }

    /**
     * @param  list<array{
     *     resolved:array{path:string,temporary:bool},
     *     path:string,
     *     original_name:string,
     *     mime:?string,
     *     role_key:?string,
     *     role_label:?string
     * }>  $resolvedDocuments
     * @return array<string, mixed>|null
     */
    private function analyzeStoredDocumentsViaCliFallback(array $resolvedDocuments): ?array
    {
        $runner = (string) config('security.document_analysis.java_api.bundle_cli_runner', '');
        if ($runner === '' || ! is_file($runner)) {
            return null;
        }

        $manifestPath = tempnam(sys_get_temp_dir(), 'helpzaim_java_bundle_manifest_');
        $outputPath = tempnam(sys_get_temp_dir(), 'helpzaim_java_bundle_analysis_');
        if (! is_string($manifestPath) || ! is_string($outputPath)) {
            return null;
        }

        $manifestJson = $manifestPath.'.json';
        $jsonOutputPath = $outputPath.'.json';
        @unlink($manifestPath);
        @unlink($outputPath);

        file_put_contents($manifestJson, json_encode(array_map(
            static fn (array $document): array => [
                'path' => $document['path'],
                'original_name' => $document['original_name'],
                'mime' => $document['mime'],
                'role_key' => $document['role_key'],
                'role_label' => $document['role_label'],
            ],
            $resolvedDocuments
        ), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        $process = new Process([$runner, $manifestJson, $jsonOutputPath], base_path());
        $process->setTimeout((float) config('security.document_analysis.java_api.cli_timeout_seconds', 240));

        try {
            $process->mustRun();

            if (! is_file($jsonOutputPath)) {
                return null;
            }

            $decoded = json_decode((string) file_get_contents($jsonOutputPath), true);
            if (! is_array($decoded) || isset($decoded['error'])) {
                return null;
            }

            $analysisPayload = $this->adapter->adapt($decoded, array_map(
                static fn (array $document): array => [
                    'original_name' => $document['original_name'],
                    'role_key' => $document['role_key'],
                    'role_label' => $document['role_label'],
                    'mime' => $document['mime'],
                ],
                $resolvedDocuments
            ));

            return [
                'status' => Upload::STATUS_COMPLETED,
                'extracted_text' => is_string($decoded['rawText'] ?? null) ? $decoded['rawText'] : null,
                'reason' => null,
                'analysis_source' => $this->mapAnalysisSource($decoded['source'] ?? null),
                'ocr_page_count' => $this->mapOcrPageCount($decoded['source'] ?? null, $decoded['pageCount'] ?? null),
                'page_count' => (int) ($decoded['pageCount'] ?? 0),
                'confidence' => isset($decoded['extractionConfidence']) ? (float) $decoded['extractionConfidence'] : null,
                'analysis_payload' => $analysisPayload,
                'analysis_version' => $analysisPayload['version'] ?? null,
                'analysis_confidence' => isset($analysisPayload['confidence']) ? (float) $analysisPayload['confidence'] : null,
            ];
        } catch (\Throwable) {
            return null;
        } finally {
            if (is_file($manifestJson)) {
                @unlink($manifestJson);
            }
            if (is_file($jsonOutputPath)) {
                @unlink($jsonOutputPath);
            }
        }
    }

    private function ensureLocalJavaApiAvailable(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        if (! (bool) config('security.document_analysis.java_api.auto_start_local', false)) {
            return;
        }

        if ($this->javaRefundApi->healthcheck()) {
            return;
        }

        $lockKey = 'security:java_api_local_autostart';
        if (Cache::add($lockKey, 1, now()->addSeconds(15))) {
            $workdir = base_path('java-refund-service');
            $logPath = (string) config('security.document_analysis.java_api.auto_start_log', '/tmp/helpzaim_java_bridge.log');
            $mavenBin = $this->resolveMavenBinary();
            if ($mavenBin === null) {
                return;
            }
            $command = sprintf(
                'nohup %s -DskipTests -Dspring-boot.run.profiles=bridge-local spring-boot:run > %s 2>&1 &',
                escapeshellarg($mavenBin),
                escapeshellarg($logPath)
            );

            try {
                Process::fromShellCommandline($command, $workdir)->run();
            } catch (\Throwable) {
                return;
            }
        }

        $waitSeconds = max(1, (int) config('security.document_analysis.java_api.auto_start_wait_seconds', 12));
        $deadline = microtime(true) + $waitSeconds;

        do {
            usleep(300000);

            if ($this->javaRefundApi->healthcheck()) {
                return;
            }
        } while (microtime(true) < $deadline);
    }

    private function detectMime(string $absolutePath): ?string
    {
        return match (strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc' => 'application/msword',
            'rtf' => 'application/rtf',
            default => null,
        };
    }

    private function mapAnalysisSource(mixed $source): ?string
    {
        if (! is_string($source) || $source === '') {
            return null;
        }

        return match (strtoupper($source)) {
            'PDF_TEXT' => 'text_layer',
            'OCR' => 'ocr',
            'TIKA' => 'tika',
            default => strtolower($source),
        };
    }

    private function mapOcrPageCount(mixed $source, mixed $pageCount): int
    {
        if (! is_string($source) || strtoupper($source) !== 'OCR') {
            return 0;
        }

        return max(0, (int) $pageCount);
    }

    private function resolveMavenBinary(): ?string
    {
        foreach (['/opt/homebrew/bin/mvn', '/usr/local/bin/mvn'] as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                return $candidate;
            }
        }

        $process = new Process(['/bin/zsh', '-lc', 'command -v mvn || true'], base_path());
        $process->run();

        $resolved = trim($process->getOutput());

        if ($resolved !== '' && is_file($resolved) && is_executable($resolved)) {
            return $resolved;
        }

        return null;
    }
}
