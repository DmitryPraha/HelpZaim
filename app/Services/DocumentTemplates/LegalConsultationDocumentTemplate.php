<?php

namespace App\Services\DocumentTemplates;

class LegalConsultationDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'legal_consultation_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате средств за услугу правовой консультации';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть заявление по договору № '.$contractNumber.'. Услуга правовой консультации была оформлена как дополнительная и не относится к обязательным условиям займа. '.$summary;
    }
}
