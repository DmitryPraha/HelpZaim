<?php

namespace App\Services\DocumentTemplates;

class JobLossBundleDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'job_loss_bundle_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате средств за страховой пакет защиты от потери работы';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть заявление по договору № '.$contractNumber.'. Отказываюсь от страхового пакета, связанного с риском потери работы, а также от связанных дополнительных услуг. '.$summary;
    }
}
