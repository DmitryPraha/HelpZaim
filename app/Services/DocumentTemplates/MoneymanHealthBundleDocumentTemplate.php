<?php

namespace App\Services\DocumentTemplates;

class MoneymanHealthBundleDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'moneyman_health_bundle';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате средств за сервисы медицинской поддержки';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть заявление по договору № '.$contractNumber.'. Отказываюсь от подключённых вместе с займом health-сервисов и прошу вернуть оплаченные денежные средства. '.$summary;
    }
}
