<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\AncillaryBundleDocumentTemplate;

class WebzaimBrandDocumentTemplate extends AncillaryBundleDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_webzaim_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление по договору Web-zaim об отказе от дополнительной услуги и возврате денежных средств';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть настоящее заявление по договору № '.$contractNumber.', оформленному через Web-zaim. Подключённая дополнительная услуга не относится к обязательным условиям получения займа, поэтому прошу прекратить её оказание и вернуть уплаченные суммы. '.$summary;
    }
}
