<?php

namespace App\Services\DocumentTemplates;

class SoftwareAccessDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'software_access_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате средств за платный цифровой доступ';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть заявление по договору № '.$contractNumber.'. Оплаченный доступ к программному сервису был оформлен как дополнительная услуга, поэтому требую прекратить доступ и вернуть денежные средства. '.$summary;
    }
}
