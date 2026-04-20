<?php

namespace App\Services\StatementTemplates;

class InsuranceRefundTemplate extends AbstractStatementTemplate
{
    protected function templateKey(): string
    {
        return 'insurance_refund';
    }

    protected function recipientType(): string
    {
        return 'insurer';
    }

    protected function recipientTypeLabel(): string
    {
        return 'Страховая компания';
    }

    protected function statementTitle(): string
    {
        return 'об отказе от страхового продукта и возврате страховой премии';
    }

    protected function demands(string $refundableAmount, array $services): array
    {
        return [
            'Прекратить действие страхового продукта и зафиксировать отказ от него',
            'Прекратить оказание услуг: '.implode(', ', $services),
            'Исключить дальнейшие списания по данным услугам',
            'Вернуть уплаченные денежные средства в размере '.$refundableAmount,
        ];
    }
}
