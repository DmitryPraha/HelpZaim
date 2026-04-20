<?php

namespace App\Services\StatementTemplates;

class PartnerServiceRefundTemplate extends AbstractStatementTemplate
{
    protected function templateKey(): string
    {
        return 'partner_service_refund';
    }

    protected function recipientType(): string
    {
        return 'partner_service';
    }

    protected function recipientTypeLabel(): string
    {
        return 'Партнёрский сервис';
    }

    protected function statementTitle(): string
    {
        return 'об отказе от партнёрской услуги и возврате денежных средств';
    }

    protected function demands(string $refundableAmount, array $services): array
    {
        return [
            'Прекратить предоставление услуг: '.implode(', ', $services),
            'Аннулировать доступы, лицензии или подписки по указанным услугам',
            'Вернуть уплаченные денежные средства в размере '.$refundableAmount,
            'Подтвердить прекращение оказания услуги в письменной форме',
        ];
    }
}
