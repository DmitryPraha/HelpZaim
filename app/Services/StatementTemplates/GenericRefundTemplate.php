<?php

namespace App\Services\StatementTemplates;

class GenericRefundTemplate extends AbstractStatementTemplate
{
    protected function templateKey(): string
    {
        return 'generic_refund';
    }

    protected function recipientType(): string
    {
        return 'unknown';
    }

    protected function recipientTypeLabel(): string
    {
        return 'Не определён';
    }

    protected function statementTitle(): string
    {
        return 'об отказе от дополнительной услуги и возврате денежных средств';
    }

    protected function demands(string $refundableAmount, array $services): array
    {
        return [
            'Прекратить оказание услуг: '.implode(', ', $services),
            'Исключить дальнейшие списания по данным услугам',
            'Вернуть уплаченные денежные средства в размере '.$refundableAmount,
        ];
    }
}
