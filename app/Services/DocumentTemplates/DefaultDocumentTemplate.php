<?php

namespace App\Services\DocumentTemplates;

class DefaultDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'default';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате денежных средств по дополнительным услугам';
    }
}
