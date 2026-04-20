<?php

namespace App\Services\DocumentTemplates;

class PsychServiceRefundDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'psych_service_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате средств за психологический сервис';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть заявление по договору № '.$contractNumber.'. Отказываюсь от дополнительной услуги психологической поддержки и прошу вернуть уплаченные денежные средства. '.$summary;
    }
}
