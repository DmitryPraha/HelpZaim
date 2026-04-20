<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;

class UploadIntakeSecurityService
{
    /**
     * @var array<string, list<string>>
     */
    private const MIME_BY_EXTENSION = [
        'pdf' => ['application/pdf'],
        'zip' => [
            'application/zip',
            'application/x-zip-compressed',
            'multipart/x-zip',
            'application/octet-stream',
        ],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'doc' => [
            'application/msword',
            'application/x-ole-storage',
            'application/octet-stream',
        ],
        'docx' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/zip',
            'application/x-zip-compressed',
            'application/octet-stream',
        ],
    ];

    public function assertSafeUpload(UploadedFile $file, string $field = 'document'): void
    {
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (! array_key_exists($extension, self::MIME_BY_EXTENSION)) {
            $this->fail('Недопустимый тип файла.', $field);
        }

        $detectedMime = strtolower((string) ($file->getMimeType() ?? ''));
        $clientMime = strtolower((string) ($file->getClientMimeType() ?? ''));
        $allowedMimes = self::MIME_BY_EXTENSION[$extension];

        if (! $this->isMimeAllowed($detectedMime, $allowedMimes) && ! $this->isMimeAllowed($clientMime, $allowedMimes)) {
            $this->fail('Тип файла не совпадает с содержимым.', $field);
        }

        if ((bool) config('security.upload_intake.magic_signature_check', true)) {
            $this->assertMagicSignature($file, $extension, $field);
        }

        $this->scanWithClamAvIfEnabled($file, $field);
    }

    public function assertSafeExtractedArchiveEntry(string $originalName, string $contents, string $field = 'document'): void
    {
        $extension = mb_strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
        if ($extension === '' || ! array_key_exists($extension, self::MIME_BY_EXTENSION) || $extension === 'zip') {
            $this->fail('В архиве есть неподдерживаемый файл.', $field);
        }

        $this->assertMagicSignatureForBytes($contents, $extension, $field);
    }

    private function assertMagicSignature(UploadedFile $file, string $extension, string $field): void
    {
        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            $this->fail('Не удалось проверить загруженный файл.', $field);
        }

        $bytes = @file_get_contents($realPath, false, null, 0, 16);
        if (! is_string($bytes) || $bytes === '') {
            $this->fail('Не удалось проверить сигнатуру файла.', $field);
        }

        $this->assertMagicSignatureForBytes($bytes, $extension, $field);
    }

    private function assertMagicSignatureForBytes(string $bytes, string $extension, string $field): void
    {
        $hex = strtoupper(bin2hex(substr($bytes, 0, 16)));

        $valid = match ($extension) {
            'pdf' => str_starts_with($bytes, '%PDF-'),
            'png' => str_starts_with($hex, '89504E470D0A1A0A'),
            'jpg', 'jpeg' => str_starts_with($hex, 'FFD8FF'),
            'docx', 'zip' => str_starts_with($hex, '504B0304'),
            'doc' => str_starts_with($hex, 'D0CF11E0A1B11AE1'),
            default => false,
        };

        if (! $valid) {
            $this->fail('Сигнатура файла не соответствует заявленному типу.', $field);
        }
    }

    private function scanWithClamAvIfEnabled(UploadedFile $file, string $field): void
    {
        if (! (bool) config('security.upload_intake.clamav.enabled', false)) {
            return;
        }

        $binary = trim((string) config('security.upload_intake.clamav.binary', 'clamscan'));
        if ($binary === '') {
            $this->fail('Антивирусная проверка не сконфигурирована.', $field);
        }

        $realPath = $file->getRealPath();
        if (! is_string($realPath) || $realPath === '' || ! is_file($realPath)) {
            $this->fail('Не удалось проверить файл антивирусом.', $field);
        }

        $result = Process::timeout((int) config('security.upload_intake.clamav.timeout_seconds', 20))
            ->run([$binary, '--no-summary', '--stdout', $realPath]);

        if ($result->successful()) {
            return;
        }

        if ($result->exitCode() === 1) {
            $this->fail('Файл отклонён антивирусной проверкой.', $field);
        }

        if ((bool) config('security.upload_intake.clamav.fail_open', true)) {
            Log::warning('ClamAV scan failed in fail-open mode', [
                'exit_code' => $result->exitCode(),
                'error' => mb_substr((string) $result->errorOutput(), 0, 512),
            ]);

            return;
        }

        $this->fail('Не удалось завершить антивирусную проверку.', $field);
    }

    /**
     * @param  list<string>  $allowedMimes
     */
    private function isMimeAllowed(string $mime, array $allowedMimes): bool
    {
        if ($mime === '') {
            return false;
        }

        foreach ($allowedMimes as $allowedMime) {
            if ($mime === strtolower($allowedMime)) {
                return true;
            }
        }

        return false;
    }

    private function fail(string $message, string $field): never
    {
        throw ValidationException::withMessages([
            $field => [$message],
        ]);
    }
}
