<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\PsychServiceRefundDocumentTemplate;

class SmsFinanceBrandDocumentTemplate extends PsychServiceRefundDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_smsfinance_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление в ООО «СМСФИНАНС» МФК о возврате платы за психологический сервис';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу ООО «СМСФИНАНС» МФК рассмотреть настоящее заявление по договору № '.$contractNumber.'. Дополнительный сервис психологической поддержки был подключён одновременно с займом как платная опция, от которой заявитель отказывается и по которой требует возврат денежных средств. '.$summary;
    }
}
