<?php

namespace App\Services\StatementTemplates;

abstract class AbstractStatementTemplate implements StatementTemplateInterface
{
    public function build(string $technicalReference, array $context): array
    {
        return [
            'template' => $this->templateKey(),
            'recipient_type' => $this->recipientType(),
            'recipient_label' => $context['recipient'],
            'delivery_channel' => $context['delivery_channel'],
            'sections' => [
                'header' => [
                    'recipient' => $context['recipient'],
                    'recipient_type_label' => $this->recipientTypeLabel(),
                    'sender' => '[ФИО заявителя]',
                    'sender_contacts' => '[телефон, e-mail]',
                ],
                'title' => $this->statementTitle(),
                'summary' => $context['summary'],
                'facts' => [
                    'contract_number' => $context['contract_number'],
                    'services' => $context['services'],
                    'refundable_amount' => $context['refundable_amount'],
                ],
                'demands' => $this->demands($context['refundable_amount'], $context['services']),
                'legal_basis' => $context['legal_basis'],
                'attachments' => [
                    'Копия договора',
                    'Подтверждение оплаты услуг (если есть)',
                    'Иные подтверждающие документы при наличии',
                ],
                'footer' => [
                    'date_placeholder' => '[дата подачи]',
                    'signature_placeholder' => '____________',
                    'technical_reference' => $technicalReference,
                ],
            ],
        ];
    }

    abstract protected function templateKey(): string;

    abstract protected function recipientType(): string;

    abstract protected function recipientTypeLabel(): string;

    abstract protected function statementTitle(): string;

    /**
     * @param  list<string>  $services
     * @return list<string>
     */
    abstract protected function demands(string $refundableAmount, array $services): array;
}
