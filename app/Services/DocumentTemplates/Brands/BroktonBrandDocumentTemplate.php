<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\AncillaryBundleDocumentTemplate;

class BroktonBrandDocumentTemplate extends AncillaryBundleDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_brokton_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление в ООО «БРОКТОН» об отказе от партнёрской услуги и возврате денежных средств';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу ООО «БРОКТОН» рассмотреть настоящее заявление по договору № '.$contractNumber.'. Партнёрская услуга была подключена как сопутствующий платный сервис при оформлении займа, заявитель отказывается от её дальнейшего оказания и требует возврата денежных средств. '.$summary;
    }
}
