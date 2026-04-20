<?php

namespace App\Services\DocumentTemplates\Brands;

use App\Services\DocumentTemplates\SoftwareAccessDocumentTemplate;

class CentavrBrandDocumentTemplate extends SoftwareAccessDocumentTemplate
{
    protected function templateKey(): string
    {
        return 'brand_centavr_refund';
    }

    protected function subject(array $services): string
    {
        return 'Заявление по кейсу ЦЕНТАВР об аннулировании цифрового доступа и возврате денежных средств';
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть настоящее заявление по договору № '.$contractNumber.'. В рамках кейса ЦЕНТАВР заявителю был оформлен платный лицензионный доступ к цифровому сервису, который не относится к обязательным условиям займа, в связи с чем требую аннулировать доступ и вернуть уплаченные средства. '.$summary;
    }
}
