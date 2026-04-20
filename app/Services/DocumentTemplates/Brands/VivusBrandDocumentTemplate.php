<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\PsychServiceRefundDocumentTemplate;

class VivusBrandDocumentTemplate extends PsychServiceRefundDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_vivus_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление в Vivus об отказе от психологического сервиса и возврате денежных средств';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу сервис Vivus рассмотреть настоящее заявление по договору № '.$contractNumber.'. Подключённая услуга психологической поддержки была оформлена как добровольная дополнительная опция, от которой заявитель отказывается и требует возврата списанных денежных средств. '.$summary;
    }
}
