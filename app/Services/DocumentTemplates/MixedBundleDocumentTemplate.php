<?php

namespace App\Services\DocumentTemplates;

class MixedBundleDocumentTemplate extends AbstractDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'mixed_bundle_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление о возврате средств за смешанный пакет услуг';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть заявление по договору № '.$contractNumber.'. Вместе с договором был подключён смешанный пакет страховых и сервисных услуг, от которого заявитель отказывается в полном объёме. '.$summary;
    }
}
