<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\JobLossBundleDocumentTemplate;

class ZaymigoBrandDocumentTemplate extends JobLossBundleDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_zaymigo_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление в ООО «Займиго МФК» о возврате средств за страховой пакет и смежные услуги';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу ООО «Займиго МФК» рассмотреть настоящее заявление по договору № '.$contractNumber.'. Страховой пакет и связанные с ним дополнительные платные услуги были оформлены как сопутствующие продукты к займу, при этом заявитель реализует право на отказ от них и требует возврата уплаченных средств. '.$summary;
    }
}
