<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class AdminContentMediaService
{
    public function storeArticleImage(UploadedFile $file): string
    {
        return $this->store($file, 'uploads/admin-content/articles');
    }

    public function storeCaseImage(UploadedFile $file): string
    {
        return $this->store($file, 'uploads/admin-content/cases');
    }

    public function delete(?string $publicPath): void
    {
        $publicPath = trim((string) $publicPath);

        if ($publicPath === '' || ! str_starts_with($publicPath, '/uploads/admin-content/')) {
            return;
        }

        $fullPath = public_path(ltrim($publicPath, '/'));

        if (File::exists($fullPath)) {
            File::delete($fullPath);
        }
    }

    private function store(UploadedFile $file, string $directory): string
    {
        File::ensureDirectoryExists(public_path($directory));

        $filename = now()->format('Ymd_His').'_'.Str::random(8).'.'.$file->getClientOriginalExtension();
        $file->move(public_path($directory), $filename);

        return '/'.$directory.'/'.$filename;
    }
}
