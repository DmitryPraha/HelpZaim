<?php

namespace App\Services;

use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class PrivateStorageService
{
    public const UPLOADS_DISK = 'private_uploads';
    private const TMP_PROCESSING_DIR = 'app/private/tmp-processing';

    /**
     * @return array{disk:string,path:string}
     */
    public function storeUpload(UploadedFile $file, string $scope, string $uuid, string $storedName): array
    {
        $disk = self::UPLOADS_DISK;
        $path = trim($scope, '/').'/'.$uuid.'/'.$storedName;

        Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path));

        return [
            'disk' => $disk,
            'path' => $path,
        ];
    }

    /**
     * @return array{disk:string,path:string}
     */
    public function storeUploadBytes(string $contents, string $scope, string $uuid, string $storedName): array
    {
        $disk = self::UPLOADS_DISK;
        $path = trim($scope, '/').'/'.$uuid.'/'.$storedName;

        Storage::disk($disk)->put($path, $contents);

        return [
            'disk' => $disk,
            'path' => $path,
        ];
    }

    /**
     * @return array{disk:string,path:string,mime:string,original_name:string,size:int}
     */
    public function storeUploadAttachment(UploadedFile $file, Upload $upload, string $attachmentKey): array
    {
        $disk = is_string($upload->disk) && $upload->disk !== ''
            ? $upload->disk
            : self::UPLOADS_DISK;
        $baseDirectory = dirname($upload->path);
        $extension = mb_strtolower((string) $file->getClientOriginalExtension());
        $safeName = Str::slug(pathinfo($attachmentKey, PATHINFO_FILENAME));
        $storedName = ($safeName !== '' ? $safeName : 'attachment').($extension !== '' ? '.'.$extension : '');
        $path = trim($baseDirectory === '.' ? '' : $baseDirectory, '/').'/attachments/'.$storedName;
        $path = ltrim($path, '/');

        Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path));

        return [
            'disk' => $disk,
            'path' => $path,
            'mime' => $file->getClientMimeType() ?: ($file->getMimeType() ?: 'application/octet-stream'),
            'original_name' => $file->getClientOriginalName(),
            'size' => (int) ($file->getSize() ?: 0),
        ];
    }

    /**
     * @return array{disk:string,path:string,mime:string,original_name:string,size:int}
     */
    public function storeLeadRequestAttachment(UploadedFile $file, string $leadUuid, string $attachmentKey = 'lead-attachment'): array
    {
        $disk = self::UPLOADS_DISK;
        $extension = mb_strtolower((string) $file->getClientOriginalExtension());
        $safeName = Str::slug(pathinfo($attachmentKey, PATHINFO_FILENAME));
        $storedName = ($safeName !== '' ? $safeName : 'attachment').($extension !== '' ? '.'.$extension : '');
        $path = 'leads/'.now()->format('Y/m').'/'.$leadUuid.'/'.$storedName;

        Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path));

        return [
            'disk' => $disk,
            'path' => $path,
            'mime' => $file->getClientMimeType() ?: ($file->getMimeType() ?: 'application/octet-stream'),
            'original_name' => $file->getClientOriginalName(),
            'size' => (int) ($file->getSize() ?: 0),
        ];
    }

    public function uploadExists(Upload $upload): bool
    {
        if ($this->usesLegacyUploadStorage($upload)) {
            return is_file(storage_path('app/'.$upload->path));
        }

        return Storage::disk($upload->disk ?? self::UPLOADS_DISK)->exists($upload->path);
    }

    public function deleteUpload(Upload $upload): void
    {
        if ($this->usesLegacyUploadStorage($upload)) {
            $absolutePath = storage_path('app/'.$upload->path);
            File::delete($absolutePath);
            $directory = dirname($absolutePath);

            if (is_dir($directory) && count(File::files($directory)) === 0 && count(File::directories($directory)) === 0) {
                File::deleteDirectory($directory);
            }

            return;
        }

        $disk = $upload->disk ?? self::UPLOADS_DISK;
        Storage::disk($disk)->delete($upload->path);
        $directory = dirname($upload->path);

        if ($directory !== '.' && $this->diskDirectoryEmpty($disk, $directory)) {
            Storage::disk($disk)->deleteDirectory($directory);
        }
    }

    public function deleteStoredFile(string $disk, string $path): void
    {
        $disk = trim($disk);
        $path = ltrim(trim($path), '/');

        if ($disk === '' || $path === '') {
            return;
        }

        if ($this->isLocalDisk($disk)) {
            $absolutePath = Storage::disk($disk)->path($path);
            File::delete($absolutePath);
            $directory = dirname($absolutePath);

            if (is_dir($directory) && count(File::files($directory)) === 0 && count(File::directories($directory)) === 0) {
                File::deleteDirectory($directory);
            }

            return;
        }

        Storage::disk($disk)->delete($path);
        $directory = dirname($path);

        if ($directory !== '.' && $this->diskDirectoryEmpty($disk, $directory)) {
            Storage::disk($disk)->deleteDirectory($directory);
        }
    }

    public function uploadAbsolutePath(Upload $upload): string
    {
        if ($this->usesLegacyUploadStorage($upload)) {
            return storage_path('app/'.$upload->path);
        }

        $disk = $upload->disk ?? self::UPLOADS_DISK;
        if (! $this->isLocalDisk($disk)) {
            throw new RuntimeException('Use resolveUploadPathForProcessing() for non-local upload disks.');
        }

        return Storage::disk($disk)->path($upload->path);
    }

    /**
     * @return array{path:string,temporary:bool}
     */
    public function resolveUploadPathForProcessing(Upload $upload): array
    {
        if ($this->usesLegacyUploadStorage($upload)) {
            return [
                'path' => storage_path('app/'.$upload->path),
                'temporary' => false,
            ];
        }

        $disk = $upload->disk ?? self::UPLOADS_DISK;
        if ($this->isLocalDisk($disk)) {
            return [
                'path' => Storage::disk($disk)->path($upload->path),
                'temporary' => false,
            ];
        }

        $extension = pathinfo($upload->path, PATHINFO_EXTENSION);
        $tmpFile = storage_path(self::TMP_PROCESSING_DIR.'/'.$upload->uuid.'/'.uniqid('source_', true).($extension !== '' ? '.'.$extension : ''));
        $this->copyDiskFileToLocal($disk, $upload->path, $tmpFile);

        return [
            'path' => $tmpFile,
            'temporary' => true,
        ];
    }

    /**
     * @return array{path:string,temporary:bool}
     */
    public function resolveStoredFilePathForProcessing(string $disk, string $path, ?string $originalName = null): array
    {
        if ($this->isLocalDisk($disk)) {
            return [
                'path' => Storage::disk($disk)->path($path),
                'temporary' => false,
            ];
        }

        $extensionSource = $originalName !== null && $originalName !== '' ? $originalName : $path;
        $extension = pathinfo($extensionSource, PATHINFO_EXTENSION);
        $tmpFile = storage_path(self::TMP_PROCESSING_DIR.'/attachments/'.uniqid('attachment_', true).($extension !== '' ? '.'.$extension : ''));
        $this->copyDiskFileToLocal($disk, $path, $tmpFile);

        return [
            'path' => $tmpFile,
            'temporary' => true,
        ];
    }

    /**
     * @param  array{path:string,temporary:bool}  $resolved
     */
    public function cleanupResolvedUploadPath(array $resolved): void
    {
        if (! ($resolved['temporary'] ?? false)) {
            return;
        }

        $path = (string) ($resolved['path'] ?? '');
        if ($path === '') {
            return;
        }

        File::delete($path);
        $directory = dirname($path);

        if (is_dir($directory) && count(File::files($directory)) === 0 && count(File::directories($directory)) === 0) {
            File::deleteDirectory($directory);
        }
    }

    private function usesLegacyUploadStorage(Upload $upload): bool
    {
        return ! is_string($upload->disk) || $upload->disk === '';
    }

    private function diskDirectoryEmpty(string $disk, string $directory): bool
    {
        return Storage::disk($disk)->allFiles($directory) === []
            && Storage::disk($disk)->allDirectories($directory) === [];
    }

    private function isLocalDisk(string $disk): bool
    {
        return (string) config("filesystems.disks.{$disk}.driver", 'local') === 'local';
    }

    private function copyDiskFileToLocal(string $disk, string $remotePath, string $localPath): void
    {
        $stream = Storage::disk($disk)->readStream($remotePath);
        if ($stream === false) {
            throw new RuntimeException('Failed to open source stream from object storage.');
        }

        File::ensureDirectoryExists(dirname($localPath));
        $target = fopen($localPath, 'wb');
        if ($target === false) {
            if (is_resource($stream)) {
                fclose($stream);
            }
            throw new RuntimeException('Failed to prepare temporary processing file.');
        }

        try {
            stream_copy_to_stream($stream, $target);
        } finally {
            fclose($stream);
            fclose($target);
        }
    }
}
