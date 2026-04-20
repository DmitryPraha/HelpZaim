<?php

namespace App\Services\StatementTemplates;

class InsuranceOrMfoRefundTemplate extends AbstractStatementTemplate
{
    protected function templateKey(): string
    {
        return 'insurance_or_mfo_refund';
    }

    protected function recipientType(): string
    {
        return 'insurer_or_mfo';
    }

    protected function recipientTypeLabel(): string
    {
        return 'Страховая компания или МФО';
    }

    protected function statementTitle(): string
    {
        return 'об отказе от страхового продукта или связанной услуги и возврате денежных средств';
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
