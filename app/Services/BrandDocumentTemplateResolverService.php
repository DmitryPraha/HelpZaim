<?php

namespace App\Services;

use App\Services\DocumentTemplates\DocumentTemplateInterface;

class BrandDocumentTemplateResolverService
{
    public function resolve(?string $brandKey): ?DocumentTemplateInterface
    {
        if (! is_string($brandKey) || $brandKey === '') {
            return null;
        }

        $className = config('refund_pattern_matrix.catalog.'.$brandKey.'.document_template');

        if (! is_string($className) || $className === '' || ! class_exists($className)) {
            return null;
        }

        $template = new $className();

        return $template instanceof DocumentTemplateInterface ? $template : null;
    }
}
