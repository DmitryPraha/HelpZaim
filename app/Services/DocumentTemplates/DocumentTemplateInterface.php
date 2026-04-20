<?php

namespace App\Services\DocumentTemplates;

use App\Models\DocumentPackage;
use App\Models\Upload;

interface DocumentTemplateInterface
{
    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    public function build(string $templateVersion, Upload $upload, DocumentPackage $package, array $draft): array;
}
