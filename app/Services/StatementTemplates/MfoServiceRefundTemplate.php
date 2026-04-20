<?php

namespace App\Services\StatementTemplates;

class MfoServiceRefundTemplate extends AbstractStatementTemplate
{
    protected function templateKey(): string
    {
        return 'mfo_service_refund';
    }

    protected function recipientType(): string
    {
        return 'mfo';
    }

    protected function recipientTypeLabel(): string
    {
        return 'МФО';
    }

    protected function statementTitle(): string
    {
        return 'об отказе от дополнительных услуг и возврате денежных средств';
    }

    protected function demands(string $refundableAmount, array $services): array
    {
        return [
            'Прекратить оказание услуг: '.implode(', ', $services),
            'Исключить дальнейшие списания по данным услугам',
            'Вернуть уплаченные денежные средства в размере '.$refundableAmount,
            'Подтвердить исключение дополнительных услуг из дальнейшего обслуживания договора',
        ];
    }
}
