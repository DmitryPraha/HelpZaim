<?php

namespace Tests\Unit;

use App\Services\BankDetailsAutofillService;
use App\Services\JavaExtractionBridgeService;
use Tests\TestCase;

class BankDetailsAutofillServiceTest extends TestCase
{
    public function test_extracts_inn_with_spaced_digits_and_latin_h_ocr_noise(): void
    {
        $service = new BankDetailsAutofillService(
            $this->createMock(JavaExtractionBridgeService::class)
        );

        $text = <<<TEXT
Реквизиты счета
Получатель
Майорова Полина Александровна
Номер счета
4081 7810 0001 3218 6932
БИК
044 525 974
Банк-получатель
AO "TBank"
Корр. счет
3010 1810 1452 5000 0974
ИHH
7710 1406 79
КПП
771 301 001
TEXT;

        $fields = $service->extractFromText($text);

        $this->assertSame('7710140679', $fields['bank_inn']);
        $this->assertSame('771301001', $fields['bank_kpp']);
        $this->assertSame('044525974', $fields['bank_bik']);
        $this->assertSame('АО "Т-Банк"', $fields['bank_name']);
    }

    public function test_falls_back_to_bank_inn_when_label_is_noisy(): void
    {
        $service = new BankDetailsAutofillService(
            $this->createMock(JavaExtractionBridgeService::class)
        );

        $text = <<<TEXT
Реквизиты счета
Получатель
Майорова Полина Александровна
Номер счета
40817810000132186932
БИК
044525974
Банк-получатель
АО "ТБанк"
Корр. счет
30101810145250000974
ИПП
771301001
7710140679
TEXT;

        $fields = $service->extractFromText($text);

        $this->assertSame('7710140679', $fields['bank_inn']);
    }

    public function test_extracts_bik_when_screen_uses_plain_bik_label(): void
    {
        $service = new BankDetailsAutofillService(
            $this->createMock(JavaExtractionBridgeService::class)
        );

        $text = <<<TEXT
Получатель
Майорова Полина Александровна
БИК
044 525 974
ИНН
7710 1406 79
TEXT;

        $fields = $service->extractFromText($text);

        $this->assertSame('044525974', $fields['bank_bik']);
        $this->assertSame('7710140679', $fields['bank_inn']);
    }

    public function test_extracts_bik_when_screen_uses_bik_banka_label(): void
    {
        $service = new BankDetailsAutofillService(
            $this->createMock(JavaExtractionBridgeService::class)
        );

        $text = <<<TEXT
Реквизиты
БИК банка
045004763
КПП при необходимости
544543001
TEXT;

        $fields = $service->extractFromText($text);

        $this->assertSame('045004763', $fields['bank_bik']);
        $this->assertSame('544543001', $fields['bank_kpp']);
    }

    public function test_extracts_inn_when_screen_uses_plain_inn_label(): void
    {
        $service = new BankDetailsAutofillService(
            $this->createMock(JavaExtractionBridgeService::class)
        );

        $text = <<<TEXT
Наименование банка получателя
ФИЛИАЛ "ЦЕНТРАЛЬНЫЙ" ПАО "СОВКОМБАНК"
ИНН
4401116480
TEXT;

        $fields = $service->extractFromText($text);

        $this->assertSame('4401116480', $fields['bank_inn']);
    }

    public function test_extracts_inn_when_screen_uses_inn_pri_neobhodimosti_label(): void
    {
        $service = new BankDetailsAutofillService(
            $this->createMock(JavaExtractionBridgeService::class)
        );

        $text = <<<TEXT
ИНН при необходимости
7710140679
КПП при необходимости
771301001
TEXT;

        $fields = $service->extractFromText($text);

        $this->assertSame('7710140679', $fields['bank_inn']);
        $this->assertSame('771301001', $fields['bank_kpp']);
    }

    public function test_discards_company_or_prompt_text_in_bank_recipient_field(): void
    {
        $service = new BankDetailsAutofillService(
            $this->createMock(JavaExtractionBridgeService::class)
        );

        $companyFields = $service->extractFromText(<<<TEXT
Получатель
ООО "Ромашка"
Номер счета
40817810000000000001
TEXT);

        $promptFields = $service->extractFromText(<<<TEXT
Получатель
Отчество ИВАНОВНА
Номер счета
40817810000000000001
TEXT);

        $this->assertNull($companyFields['bank_recipient']);
        $this->assertNull($promptFields['bank_recipient']);
    }
}
