<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class UploadDocumentPackageIntakeService
{
    /**
     * @var list<string>
     */
    private const SUPPORTED_DOCUMENT_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'doc', 'docx'];

    private const MAX_ARCHIVE_DOCUMENTS = 40;
    private const MAX_ARCHIVE_TOTAL_BYTES = 125829120; // 120 MB
    private const MAX_ARCHIVE_ENTRY_BYTES = 26214400; // 25 MB

    public function __construct(
        private readonly PrivateStorageService $storage,
        private readonly UploadIntakeSecurityService $uploadIntakeSecurity,
        private readonly UploadSourceDocumentClassifierService $classifier,
    ) {
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return list<array{
     *     disk:string,
     *     path:string,
     *     mime:string,
     *     original_name:string,
     *     size:int,
     *     role_key:string,
     *     role_label:string,
     *     source_archive:?string
     * }>
     */
    public function storeUploadedFiles(array $files, string $scope, string $uuid): array
    {
        $maxDocumentsPerRequest = max(1, (int) config('security.upload_intake.max_documents_per_request', 20));
        $normalizedDocuments = [];

        foreach ($files as $file) {
            if (! $file instanceof UploadedFile) {
                continue;
            }

            if ($this->isZipUpload($file)) {
                array_push($normalizedDocuments, ...$this->extractArchiveDocuments($file));

                continue;
            }

            $normalizedDocuments[] = [
                'mode' => 'uploaded',
                'uploaded_file' => $file,
                'original_name' => $file->getClientOriginalName(),
                'size' => (int) ($file->getSize() ?: 0),
                'mime' => $file->getClientMimeType() ?: ($file->getMimeType() ?: 'application/octet-stream'),
                'source_archive' => null,
            ];
        }

        if ($normalizedDocuments === []) {
            throw ValidationException::withMessages([
                'document' => ['В архиве не нашлось PDF, DOC, DOCX, JPG или PNG документов.'],
            ]);
        }

        if (count($normalizedDocuments) > $maxDocumentsPerRequest) {
            throw ValidationException::withMessages([
                'documents' => ["Можно загрузить не больше {$maxDocumentsPerRequest} файлов за один раз."],
            ]);
        }

        usort($normalizedDocuments, function (array $left, array $right): int {
            $leftMeta = $this->classifier->classify((string) ($left['original_name'] ?? ''));
            $rightMeta = $this->classifier->classify((string) ($right['original_name'] ?? ''));

            return [$leftMeta['sort_order'], mb_strtolower((string) ($left['original_name'] ?? ''))]
                <=> [$rightMeta['sort_order'], mb_strtolower((string) ($right['original_name'] ?? ''))];
        });

        $storedDocuments = [];

        foreach ($normalizedDocuments as $index => $document) {
            $originalName = (string) ($document['original_name'] ?? 'document');
            $role = $this->classifier->classify($originalName);
            $basename = Str::slug(pathinfo($originalName, PATHINFO_FILENAME));
            $extension = mb_strtolower((string) pathinfo($originalName, PATHINFO_EXTENSION));
            $storedNameBase = $basename !== '' ? $basename : 'document';
            $storedName = sprintf(
                '%02d-%s%s',
                $index + 1,
                $storedNameBase,
                $extension !== '' ? '.'.$extension : ''
            );

            if (($document['mode'] ?? '') === 'uploaded' && ($document['uploaded_file'] ?? null) instanceof UploadedFile) {
                $storedFile = $this->storage->storeUpload($document['uploaded_file'], $scope, $uuid, $storedName);
                $mime = (string) ($document['mime'] ?? 'application/octet-stream');
                $size = (int) ($document['size'] ?? 0);
            } else {
                $bytes = (string) ($document['bytes'] ?? '');
                $storedFile = $this->storage->storeUploadBytes($bytes, $scope, $uuid, $storedName);
                $mime = (string) ($document['mime'] ?? 'application/octet-stream');
                $size = (int) ($document['size'] ?? strlen($bytes));
            }

            $storedDocuments[] = [
                'disk' => $storedFile['disk'],
                'path' => $storedFile['path'],
                'mime' => $mime,
                'original_name' => $originalName,
                'size' => $size,
                'role_key' => $role['role_key'],
                'role_label' => $role['role_label'],
                'source_archive' => is_string($document['source_archive'] ?? null) ? $document['source_archive'] : null,
            ];
        }

        return $storedDocuments;
    }

    private function isZipUpload(UploadedFile $file): bool
    {
        return mb_strtolower((string) $file->getClientOriginalExtension()) === 'zip';
    }

    /**
     * @return list<array{
     *     mode:string,
     *     original_name:string,
     *     size:int,
     *     mime:string,
     *     bytes:string,
     *     source_archive:string
     * }>
     */
    private function extractArchiveDocuments(UploadedFile $archiveFile): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages([
                'document' => ['Сервер не смог открыть ZIP-архив. Загрузите PDF по отдельности или включите поддержку ZIP.'],
            ]);
        }

        $archive = new ZipArchive();
        $realPath = $archiveFile->getRealPath();

        if (! is_string($realPath) || $realPath === '' || $archive->open($realPath) !== true) {
            throw ValidationException::withMessages([
                'document' => ['Не удалось открыть ZIP-архив. Попробуйте загрузить его заново или распакуйте документы вручную.'],
            ]);
        }

        $documents = [];
        $totalBytes = 0;

        for ($index = 0; $index < $archive->numFiles; $index++) {
            $entryName = (string) $archive->getNameIndex($index);

            if ($this->shouldSkipArchiveEntry($entryName)) {
                continue;
            }

            $stat = $archive->statIndex($index) ?: [];
            $size = (int) ($stat['size'] ?? 0);

            if ($size <= 0) {
                continue;
            }

            if ($size > self::MAX_ARCHIVE_ENTRY_BYTES) {
                $archive->close();

                throw ValidationException::withMessages([
                    'document' => ['В архиве есть слишком большой файл. Лучше приложить документы по отдельности.'],
                ]);
            }

            $totalBytes += $size;
            if ($totalBytes > self::MAX_ARCHIVE_TOTAL_BYTES) {
                $archive->close();

                throw ValidationException::withMessages([
                    'document' => ['Архив получился слишком большим. Попробуйте убрать лишние файлы или загрузить документы частями.'],
                ]);
            }

            $baseName = basename($entryName);
            $extension = mb_strtolower((string) pathinfo($baseName, PATHINFO_EXTENSION));
            if (! in_array($extension, self::SUPPORTED_DOCUMENT_EXTENSIONS, true)) {
                continue;
            }

            $bytes = $archive->getFromIndex($index);
            if (! is_string($bytes) || $bytes === '') {
                continue;
            }

            $this->uploadIntakeSecurity->assertSafeExtractedArchiveEntry($baseName, $bytes);

            $documents[] = [
                'mode' => 'bytes',
                'original_name' => $baseName,
                'size' => $size,
                'mime' => $this->mimeByExtension($extension),
                'bytes' => $bytes,
                'source_archive' => $archiveFile->getClientOriginalName(),
            ];

            if (count($documents) > self::MAX_ARCHIVE_DOCUMENTS) {
                $archive->close();

                throw ValidationException::withMessages([
                    'document' => ['В архиве слишком много файлов. Оставьте только договор, полисы, приложения и подтверждения оплаты.'],
                ]);
            }
        }

        $archive->close();

        return $documents;
    }

    private function shouldSkipArchiveEntry(string $entryName): bool
    {
        $trimmed = trim(str_replace('\\', '/', $entryName), '/');
        if ($trimmed === '') {
            return true;
        }

        if (str_contains($trimmed, '__MACOSX/')) {
            return true;
        }

        $baseName = basename($trimmed);
        if ($baseName === '' || str_starts_with($baseName, '.')) {
            return true;
        }

        if (str_ends_with(mb_strtolower($baseName), '.sig')) {
            return true;
        }

        return str_ends_with($trimmed, '/');
    }

    private function mimeByExtension(string $extension): string
    {
        return match ($extension) {
            'pdf' => 'application/pdf',
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            default => 'application/octet-stream',
        };
    }
}
