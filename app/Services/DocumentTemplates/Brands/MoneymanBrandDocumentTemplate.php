<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\MoneymanHealthBundleDocumentTemplate;

class MoneymanBrandDocumentTemplate extends MoneymanHealthBundleDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_moneyman_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление в ООО МФК «Мани Мен» о возврате средств за подключённые health-сервисы';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу ООО МФК «Мани Мен» рассмотреть настоящее заявление по договору № '.$contractNumber.'. Подключённые вместе с займом сервисы медицинской поддержки и связанные платные пакеты не являлись обязательным условием заключения договора, в связи с чем прошу прекратить их предоставление и вернуть уплаченные средства. '.$summary;
    }
}
