<?php

namespace App\Services\DocumentTemplates;

class ScoreServiceRefundDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'score_service_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате средств за платный скоринговый сервис';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть заявление по договору № '.$contractNumber.'. Платный скоринговый сервис был подключён как дополнительная услуга и не является обязательным условием договора займа. '.$summary;
    }
}
