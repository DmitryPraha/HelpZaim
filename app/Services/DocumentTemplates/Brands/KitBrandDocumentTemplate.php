<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\AncillaryBundleDocumentTemplate;

class KitBrandDocumentTemplate extends AncillaryBundleDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_kit_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление в АО «КИТ» об отказе от партнёрской услуги и возврате денежных средств';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу АО «КИТ» рассмотреть настоящее заявление по договору № '.$contractNumber.'. Услуга АО «КИТ» была подключена как внешний партнёрский сервис, не обязательный для получения займа, в связи с чем заявитель отказывается от её дальнейшего оказания и требует возврата денежных средств. '.$summary;
    }
}
