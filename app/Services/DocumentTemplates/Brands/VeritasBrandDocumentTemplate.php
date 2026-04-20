<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\SoftwareAccessDocumentTemplate;

class VeritasBrandDocumentTemplate extends SoftwareAccessDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_veritas_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление по кейсу Веритас об отказе от цифрового сервиса и возврате денежных средств';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть настоящее заявление по договору № '.$contractNumber.'. По кейсу Веритас платный цифровой сервис был подключён как сопутствующая услуга по лицензионному ключу, поэтому заявитель требует прекращения доступа и возврата уплаченных денежных средств. '.$summary;
    }
}
