<?php

namespace App\Services;

use App\Models\Upload;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class JavaExtractionBridgeService
{
    public function __construct(
        private readonly JavaRefundApiClient $javaRefundApi,
    ) {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function extractFromAbsolutePath(string $absolutePath): ?array
    {
        $driver = (string) config('security.document_analysis.driver', 'local');

        if (! in_array($driver, ['java_bridge', 'java_api'], true)) {
            return null;
        }

        if (! is_file($absolutePath)) {
            return [
                'status' => Upload::STATUS_FAILED,
                'extracted_text' => null,
                'reason' => 'Файл не найден во внутреннем хранилище.',
                'analysis_source' => null,
                'ocr_page_count' => 0,
            ];
        }

        if ($driver === 'java_api') {
            return $this->extractViaHttpApi($absolutePath);
        }

        return $this->extractViaCliRunner($absolutePath);
    }

    /**
     * @return array<string, mixed>
     */
    private function extractViaHttpApi(string $absolutePath): array
    {
        if ((bool) config('security.document_analysis.java_api.healthcheck_enabled', true)) {
            $healthy = $this->javaRefundApi->healthcheck();

            if (! $healthy) {
                $this->ensureLocalJavaApiAvailable();
                $healthy = $this->javaRefundApi->healthcheck();
            }

            if (! $healthy) {
                if ((bool) config('security.document_analysis.java_api.extraction_cli_fallback_enabled', true)) {
                    $fallback = $this->extractViaCliRunner(
                        $absolutePath,
                        (string) config('security.document_analysis.java_api.extraction_cli_runner', '')
                    );

                    if (($fallback['status'] ?? null) === Upload::STATUS_COMPLETED) {
                        return $fallback;
                    }

                    if ($this->shouldExposeFallbackFailureReason($fallback)) {
                        return $fallback;
                    }
                }

                return $this->failedExtraction($this->unavailableMessage());
            }
        }

        try {
            $payload = $this->javaRefundApi->extractFromPath(
                $absolutePath,
                basename($absolutePath),
                $this->detectMime($absolutePath),
            );
        } catch (\Throwable $exception) {
            if ((bool) config('security.document_analysis.java_api.extraction_cli_fallback_enabled', true)) {
                $fallback = $this->extractViaCliRunner(
                    $absolutePath,
                    (string) config('security.document_analysis.java_api.extraction_cli_runner', '')
                );

                if (($fallback['status'] ?? null) === Upload::STATUS_COMPLETED) {
                    return $fallback;
                }

                if ($this->shouldExposeFallbackFailureReason($fallback)) {
                    return $fallback;
                }
            }

            return $this->failedExtraction($this->normalizeFailureReason($exception->getMessage()));
        }

        return [
            'status' => Upload::STATUS_COMPLETED,
            'extracted_text' => is_string($payload['rawText'] ?? null) ? $payload['rawText'] : null,
            'reason' => null,
            'analysis_source' => $this->mapAnalysisSource($payload['source'] ?? null),
            'ocr_page_count' => $this->mapOcrPageCount($payload['source'] ?? null, $payload['pageCount'] ?? null),
            'page_count' => (int) ($payload['pageCount'] ?? 0),
            'confidence' => isset($payload['confidence']) ? (float) $payload['confidence'] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function extractViaCliRunner(string $absolutePath, ?string $configuredRunner = null): array
    {
        $runner = (string) ($configuredRunner !== null && $configuredRunner !== ''
            ? $configuredRunner
            : config('security.document_analysis.java_bridge.runner', ''));

        if ($runner === '' || ! is_file($runner)) {
            return $this->failedExtraction('Java extraction runner не найден.');
        }

        $tmpDir = storage_path('app/private/tmp-processing/java-extraction');
        File::ensureDirectoryExists($tmpDir);
        $resultPath = $tmpDir.'/'.uniqid('result_', true).'.json';

        $timeout = max(
            1,
            (int) (
                $configuredRunner !== null && $configuredRunner !== ''
                    ? config('security.document_analysis.java_api.extraction_cli_timeout_seconds', 180)
                    : config('security.document_analysis.java_bridge.timeout_seconds', 180)
            )
        );

        $process = new Process([$runner, $absolutePath, $resultPath], base_path());
        $process->setTimeout($timeout);

        try {
            $process->mustRun();
        } catch (ProcessTimedOutException) {
            File::delete($resultPath);

            return $this->failedExtraction('Java extraction превысил допустимое время обработки файла.');
        } catch (\Throwable $exception) {
            File::delete($resultPath);

            return $this->failedExtraction($this->normalizeFailureReason($exception->getMessage()));
        }

        if (! is_file($resultPath)) {
            return $this->failedExtraction('Java extraction runner завершился без результата.');
        }

        try {
            $decoded = json_decode((string) file_get_contents($resultPath), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $exception) {
            return $this->failedExtraction($this->normalizeFailureReason($exception->getMessage()));
        } finally {
            File::delete($resultPath);
        }

        if (! is_array($decoded)) {
            return $this->failedExtraction('Java extraction runner вернул некорректный JSON.');
        }

        return [
            'status' => (($decoded['status'] ?? null) === 'completed') ? Upload::STATUS_COMPLETED : Upload::STATUS_FAILED,
            'extracted_text' => is_string($decoded['extracted_text'] ?? null) ? $decoded['extracted_text'] : null,
            'reason' => is_string($decoded['reason'] ?? null) ? $decoded['reason'] : null,
            'analysis_source' => is_string($decoded['analysis_source'] ?? null) ? $decoded['analysis_source'] : null,
            'ocr_page_count' => (int) ($decoded['ocr_page_count'] ?? 0),
            'page_count' => (int) ($decoded['page_count'] ?? 0),
            'confidence' => isset($decoded['confidence']) ? (float) $decoded['confidence'] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function failedExtraction(string $reason): array
    {
        return [
            'status' => Upload::STATUS_FAILED,
            'extracted_text' => null,
            'reason' => $reason,
            'analysis_source' => null,
            'ocr_page_count' => 0,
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
            || str_contains($transportLower, 'could not connect to server')
            || str_contains($transportLower, 'could not resolve host')
            || str_contains($transportLower, 'timed out')
            || str_contains($transportLower, 'curl error')
            || str_contains($transportLower, 'http request returned status code 5')
        ) {
            return $this->unavailableMessage();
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
     * @param  array<string, mixed>  $fallback
     */
    private function shouldExposeFallbackFailureReason(array $fallback): bool
    {
        if (! app()->environment(['local', 'testing'])) {
            return false;
        }

        if (($fallback['status'] ?? null) !== Upload::STATUS_FAILED) {
            return false;
        }

        $reason = trim((string) ($fallback['reason'] ?? ''));
        if ($reason === '') {
            return false;
        }

        return $reason !== $this->unavailableMessage();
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
