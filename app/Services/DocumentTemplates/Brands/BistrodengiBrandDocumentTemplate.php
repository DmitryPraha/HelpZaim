<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\ScoreServiceRefundDocumentTemplate;

class BistrodengiBrandDocumentTemplate extends ScoreServiceRefundDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_bistrodengi_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление в ООО «Быстроденьги» МФК о возврате платы за скоринговый сервис';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу ООО «Быстроденьги» МФК рассмотреть настоящее заявление по договору № '.$contractNumber.'. Платный скоринговый сервис был предложен как дополнительный продукт и не является обязательным условием предоставления займа, поэтому требую его отключения и возврата удержанных денежных средств. '.$summary;
    }
}
