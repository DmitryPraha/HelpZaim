<?php

namespace Tests\Unit;

use App\Services\UploadBorrowerFieldsExtractorService;
use Tests\TestCase;

class UploadBorrowerFieldsExtractorServiceTest extends TestCase
{
    public function test_it_extracts_borrower_identity_fields_from_contract_text_fixture(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/contracts/borrower_fields_sample.txt'));

        $service = new UploadBorrowerFieldsExtractorService();
        $result = $service->extract(is_string($text) ? $text : null);

        $this->assertSame('Власова Анастасия Игоревна', $result['name']);
        $this->assertSame('6512', $result['document_series']);
        $this->assertSame('345678', $result['document_number']);
        $this->assertSame('6512 345678', $result['passport']);
        $this->assertSame('16.04.2025', $result['document_issued_at']);
        $this->assertSame('ОТДЕЛЕНИЕМ УФМС РОССИИ ПО СВЕРДЛОВСКОЙ ОБЛАСТИ', $result['document_issued_by']);
        $this->assertSame('620000, г. Екатеринбург, ул. Ленина, д. 15, кв. 42', $result['address']);
    }

    public function test_it_extracts_fields_from_statement_style_text(): void
    {
        $text = <<<'TEXT'
Заявление о предоставлении дополнительных услуг

Настоящим я, Власова Анастасия Ивановна, подтверждаю, что ознакомлен(на) с условиями предоставления дополнительных услуг,
размещенными на официальном сайте ООО МКК «Финафор» (далее – Компания) по адресу: https://nadodeneg.ru

Клиент
Ф.И.О.: Власова Анастасия Ивановна
Дата рождения: 2000-07-11
Паспорт № 7125000135 Выдан: 16.04.2025 , УМВД РОССИИ ПО ТЮМЕНСКОЙ ОБЛАСТИ
Адрес регистрации: обл. Тюменская Область, г. г Тюмень, ул. ул Виктора Тимофеева, д. 10, кв. 141
TEXT;

        $service = new UploadBorrowerFieldsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('Власова Анастасия Ивановна', $result['name']);
        $this->assertSame('7125', $result['document_series']);
        $this->assertSame('000135', $result['document_number']);
        $this->assertSame('7125 000135', $result['passport']);
        $this->assertSame('16.04.2025', $result['document_issued_at']);
        $this->assertSame('УМВД РОССИИ ПО ТЮМЕНСКОЙ ОБЛАСТИ', $result['document_issued_by']);
        $this->assertSame('обл. Тюменская Область, г. г Тюмень, ул. ул Виктора Тимофеева, д. 10, кв. 141', $result['address']);
    }

    public function test_it_extracts_fields_from_contract_style_text(): void
    {
        $text = <<<'TEXT'
Я, Власова Анастасия Ивановна 11.07.2000 года рождения, паспорт гражданина Российской Федерации
7125000135, код подразделения 720002, выдан УМВД РОССИИ ПО ТЮМЕНСКОЙ ОБЛАСТИ, дата выдачи
16.04.2025 , зарегистрированный по адресу (место нахождения): обл. Тюменская Область, г. г Тюмень, ул. ул
Виктора Тимофеева, д. 10, кв. 141 именуемый(-ая) в дальнейшем «Заемщик»
TEXT;

        $service = new UploadBorrowerFieldsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('Власова Анастасия Ивановна', $result['name']);
        $this->assertSame('7125', $result['document_series']);
        $this->assertSame('000135', $result['document_number']);
        $this->assertSame('7125 000135', $result['passport']);
        $this->assertSame('16.04.2025', $result['document_issued_at']);
        $this->assertSame('УМВД РОССИИ ПО ТЮМЕНСКОЙ ОБЛАСТИ', $result['document_issued_by']);
        $this->assertSame('обл. Тюменская Область, г. г Тюмень, ул. ул Виктора Тимофеева, д. 10, кв. 141', $result['address']);
    }
}
