<?php

namespace App\Services\DocumentTemplates;

class AncillaryBundleDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'ancillary_bundle_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате средств за пакет дополнительных услуг';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть заявление по договору № '.$contractNumber.'. Подключённый пакет дополнительных услуг носил добровольный характер и подлежит отключению по заявлению клиента. '.$summary;
    }
}
