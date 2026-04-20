<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\AncillaryBundleDocumentTemplate;

class LunaBrandDocumentTemplate extends AncillaryBundleDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_luna_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление в ООО МКК «Луна» об отказе от дополнительной услуги и возврате денежных средств';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу ООО МКК «Луна» рассмотреть настоящее заявление по договору № '.$contractNumber.'. Подключённая дополнительная услуга для клиентов МКК была оформлена как добровольная и не обязательна для выдачи займа, поэтому прошу прекратить её оказание и вернуть денежные средства. '.$summary;
    }
}
