<?php

namespace Tests\Unit;

use App\Services\RefundableServicesAnalysisService;
use App\Services\UploadSourceDocumentClassifierService;
use Tests\TestCase;

class RefundableServicesAnalysisServiceTest extends TestCase
{
    private RefundableServicesAnalysisService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new RefundableServicesAnalysisService(
            new UploadSourceDocumentClassifierService(),
        );
    }

    public function test_it_finds_separate_insurance_when_main_contract_has_no_services(): void
    {
        $result = $this->service->analyze(
            'ООО МКК «Пример». Индивидуальные условия договора займа № 13-1965543-2026. '
            .'Платные услуги в основном договоре не указаны. '
            .'Заявление на добровольное оформление дополнительной услуги. '
            .'К генеральному договору страхования. Стоимость страхования составляет 1200 рублей.',
            ['contract_number' => '13-1965543-2026'],
            [
                ['original_name' => 'dogovor-zajma.pdf', 'role_key' => 'contract_document'],
                ['original_name' => 'additional_service_policy.pdf', 'role_key' => 'insurance_document'],
            ],
        );

        $this->assertTrue($result['loan_contract_found']);
        $this->assertSame('13-1965543-2026', $result['loan_contract_number']);
        $this->assertSame('mfo_loan', $result['contract_family']);
        $this->assertSame(1200, $result['totals']['strict_refund_amount']);
        $this->assertSame(1200, $result['totals']['max_possible_refund_amount']);
        $this->assertCount(1, $result['services_found']);
        $this->assertSame('insurance', $result['services_found'][0]['type']);
        $this->assertSame('optional', $result['services_found'][0]['mandatory_status']);
        $this->assertSame('other', $result['services_found'][0]['insurance_type']);
        $this->assertSame('high', $result['confidence_level']);
    }

    public function test_it_finds_software_license_fee_from_certificate_bundle(): void
    {
        $result = $this->service->analyze(
            'Сертификат. Лицензионный ключ доступа к https://cashmed.ru/login № MmA769c4acf1N9P6TqdrqtGA. '
            .'Количество токенов (полученных): 13600 шт. '
            .'Стоимость лицензионного ключа: 6800.00 руб. Сервис ВитаМед.',
            [],
            [
                ['original_name' => 'vitamed_certificate.pdf', 'role_key' => 'document_other'],
                ['original_name' => 'individualnie_usloviya.pdf', 'role_key' => 'contract_document'],
            ],
        );

        $this->assertSame(6800, $result['totals']['strict_refund_amount']);
        $this->assertSame(6800, $result['totals']['max_possible_refund_amount']);
        $this->assertCount(1, $result['services_found']);
        $this->assertSame('software', $result['services_found'][0]['type']);
        $this->assertSame('software_license', $result['services_found'][0]['source_document_type']);
    }

    public function test_it_sums_multiple_services_from_additional_services_statement(): void
    {
        $result = $this->service->analyze(
            'Заявление о предоставлении дополнительных услуг. '
            .'Стоимость составляет 500 рублей по программе страхования. '
            .'Стоимость составляет 500 рублей по программе коллективного страхования. '
            .'Стоимость составляет 1900 рублей согласно Тарифу "Телемедицина". '
            .'Стоимость составляет 1800 рублей согласно Тарифному плану "Юрист Лайт".',
            [],
            [
                ['original_name' => 'zayavlenie-na-dopuslugi.pdf', 'role_key' => 'add_services_application'],
            ],
        );

        $this->assertCount(4, $result['services_found']);
        $this->assertSame(4700, $result['totals']['strict_refund_amount']);
        $this->assertSame(4700, $result['totals']['max_possible_refund_amount']);
    }

    public function test_it_ignores_loan_metrics_when_statement_contains_real_service_prices(): void
    {
        $result = $this->service->analyze(
            'Индивидуальные условия договора займа. '
            .'Полная стоимость займа в процентах годовых 292,000. '
            .'Полная стоимость займа в денежном выражении 720,00 руб. '
            .'Сумма предоставляемого займа составляет: 3000.00 рублей. '
            .'Страховая сумма 15 000,00 рублей. '
            .'Заявление о предоставлении дополнительных услуг. '
            .'Стоимость составляет 500 рублей по программе страхования. '
            .'Стоимость составляет 500 рублей по программе коллективного страхования. '
            .'Стоимость составляет 1900 рублей согласно Тарифу "Телемедицина". '
            .'Стоимость составляет 1800 рублей согласно Тарифному плану "Юрист Лайт".',
            [],
            [
                ['original_name' => 'loan-contract.pdf', 'role_key' => 'contract_document'],
                ['original_name' => 'services-statement.pdf', 'role_key' => 'add_services_application'],
            ],
        );

        $this->assertSame(4700, $result['totals']['strict_refund_amount']);
        $this->assertSame(4700, $result['totals']['max_possible_refund_amount']);
        $this->assertSame([1900, 1800, 500, 500], array_column($result['services_found'], 'amount'));
        $this->assertNotContains(15000, array_column($result['services_found'], 'amount'));
        $this->assertNotContains(3000, array_column($result['services_found'], 'amount'));
        $this->assertNotContains(720, array_column($result['services_found'], 'amount'));
        $this->assertNotContains(292, array_column($result['services_found'], 'amount'));
    }

    public function test_it_never_uses_loan_or_full_repayment_amount_as_refundable_fee(): void
    {
        $result = $this->service->analyze(
            'Договор займа. Сумма займа 26288 рублей. '
            .'Полная стоимость кредита 36500 рублей. '
            .'Ежемесячный платеж 4200 рублей. '
            .'Дополнительные услуги отсутствуют.',
            ['contract_number' => '26288-001'],
            [
                ['original_name' => 'dogovor-zajma.pdf', 'role_key' => 'contract_document'],
            ],
        );

        $this->assertSame(0, $result['totals']['strict_refund_amount']);
        $this->assertSame(0, $result['totals']['max_possible_refund_amount']);
        $this->assertSame([], $result['services_found']);
    }

    public function test_it_ignores_known_service_amounts_from_address_and_postbox_context(): void
    {
        $result = $this->service->analyze(
            'Сертификат «Виртуальная Клиника Забота от Соседа». '
            .'ООО «Национальная Юридическая Служба». '
            .'Для направления корреспонденции: 127051, г. Москва, а/я 109. '
            .'Активировать сертификат можно через amulex.ru/lk.',
            [
                'known_services' => [
                    [
                        'label' => 'Юридическая услуга',
                        'category' => 'legal',
                        'excerpt' => 'Для направления корреспонденции: 127051, г. Москва, а/я 109. amulex.ru/lk',
                        'observed_amounts' => ['127 051 ₽', '109 ₽'],
                    ],
                ],
            ],
            [
                ['original_name' => 'sertifikat.pdf', 'role_key' => 'document_other'],
            ],
        );

        $this->assertSame(0, $result['totals']['strict_refund_amount']);
        $this->assertSame(0, $result['totals']['max_possible_refund_amount']);
        $this->assertSame([], $result['services_found']);
    }

    public function test_it_keeps_strict_amount_lower_than_max_when_claim_mentions_only_one_service(): void
    {
        $result = $this->service->analyze(
            'Заявление о предоставлении дополнительных услуг. '
            .'Стоимость страхования составляет 3500 рублей. '
            .'Стоимость лицензионного ключа составляет 3150 рублей. '
            .'Претензия: прошу вернуть 3500 рублей за страховку.',
            [],
            [
                ['original_name' => 'dogovor-zajma.pdf', 'role_key' => 'contract_document'],
                ['original_name' => 'strahovoi-polis.pdf', 'role_key' => 'insurance_document'],
                ['original_name' => 'licenzia-vitamed.pdf', 'role_key' => 'document_other'],
                ['original_name' => 'pretenzia.docx', 'role_key' => 'document_other'],
            ],
        );

        $this->assertSame(3500, $result['totals']['strict_refund_amount']);
        $this->assertSame(6650, $result['totals']['max_possible_refund_amount']);
        $this->assertNotEmpty($result['warnings']);
    }

    public function test_it_finds_velstar_and_standard_packages_in_38705486_bundle(): void
    {
        $result = $this->service->analyze(
            'Индивидуальные условия договора займа № 38705486-1. Полная стоимость займа 29058.63 руб. П.15 Не применимо. '
            .'Договор № 38705486-4. Полная стоимость займа 27092.32 руб. '
            .'АО «КИТ». Пакет: Velstar VIP. Стоимость: 8991 руб. '
            .'clickservice.com/cabinet Пакет: Стандарт. Стоимость: 5994 руб.',
            ['contract_number' => '38705486'],
            [
                ['original_name' => '38705486_1.pdf', 'role_key' => 'contract_document'],
                ['original_name' => '38705486_2.pdf', 'role_key' => 'contract_document'],
                ['original_name' => '38705486_3.pdf', 'role_key' => 'contract_document'],
                ['original_name' => '38705486_4.pdf', 'role_key' => 'contract_document'],
                ['original_name' => '38705486_additional_service_policy.pdf', 'role_key' => 'add_services_application'],
                ['original_name' => '38705486_additional_service_policy 2.pdf', 'role_key' => 'add_services_application'],
            ],
        );

        $labels = array_column($result['services_found'], 'name');

        $this->assertSame(14985, $result['totals']['strict_refund_amount']);
        $this->assertSame(14985, $result['totals']['max_possible_refund_amount']);
        $this->assertContains('Пакет "Velstar VIP"', $labels);
        $this->assertContains('Пакет "Стандарт" (Clickservice)', $labels);
        $this->assertSame('high', $result['confidence_level']);
    }

    public function test_it_ignores_legal_article_numbers_and_percentages_in_kid_like_text(): void
    {
        $result = $this->service->analyze(
            'Ключевой информационный документ об условиях добровольного страхования. '
            .'Страховой случай (п. 1 ст. 958 ГК РФ). '
            .'Сумма возврата стоимости страхования: 100 % стоимости страхования. '
            .'Полное досрочное погашение кредита (займа): 100 % страховой премии.',
            [],
            [
                ['original_name' => 'vlasova-kid.pdf', 'role_key' => 'contract_document'],
            ],
        );

        $this->assertSame(0, $result['totals']['strict_refund_amount']);
        $this->assertSame(0, $result['totals']['max_possible_refund_amount']);
        $this->assertSame([], $result['services_found']);
    }

    public function test_it_keeps_total_insurance_cost_and_skips_partial_risk_premium_in_kid_text(): void
    {
        $result = $this->service->analyze(
            'Ключевой информационный документ об условиях добровольного страхования. '
            .'Стоимость страхования составляет 5000 рублей. '
            .'Страховая премия по дополнительным страховым рискам 35 рублей.',
            [],
            [
                ['original_name' => 'kid-strahovanie.pdf', 'role_key' => 'insurance_document'],
            ],
        );

        $this->assertSame(5000, $result['totals']['strict_refund_amount']);
        $this->assertSame([5000], array_column($result['services_found'], 'amount'));
        $this->assertNotContains(35, array_column($result['services_found'], 'amount'));
    }

    public function test_it_classifies_mortgage_insurance_programs_without_making_property_insurance_mandatory_by_default(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/contracts/mortgage_bundle_sample.txt'));
        $this->assertIsString($text);

        $result = $this->service->analyze(
            $text,
            [],
            [
                ['original_name' => '643377574_10020510003_IUPS_Власова.pdf', 'role_key' => 'mortgage_contract'],
            ],
        );

        $this->assertSame('mortgage_credit', $result['contract_family']);
        $this->assertSame(849933, $result['totals']['strict_refund_amount']);
        $this->assertSame([789933, 20000, 20000, 20000], array_column($result['services_found'], 'amount'));

        $insuranceItems = $result['insurance_items'];
        $this->assertNotEmpty($insuranceItems);

        $propertyItem = collect($insuranceItems)->first(fn (array $item): bool => ($item['insurance_type'] ?? null) === 'property');
        $this->assertIsArray($propertyItem);
        $this->assertSame('unknown', $propertyItem['mandatory_status']);
        $this->assertStringContainsString('Страхование имущества', (string) $propertyItem['evidence_span']);

        $optionalItem = collect($insuranceItems)->first(fn (array $item): bool => ($item['name'] ?? null) === 'Расширенный полис страхования');
        $this->assertIsArray($optionalItem);
        $this->assertSame('optional', $optionalItem['mandatory_status']);
        $this->assertStringContainsString('добровольно', (string) $optionalItem['evidence_span']);
    }

    public function test_it_marks_discount_linked_consumer_credit_insurance_as_optional_not_mandatory(): void
    {
        $result = $this->service->analyze(
            'Договор потребительского кредита. '
            .'При заключении добровольного договора страхования процентная ставка снижается. '
            .'Стоимость страхования составляет 5000 рублей.',
            [],
            [
                ['original_name' => 'consumer-credit.pdf', 'role_key' => 'credit_contract'],
                ['original_name' => 'insurance-app.pdf', 'role_key' => 'insurance_document'],
            ],
        );

        $this->assertSame('consumer_credit', $result['contract_family']);
        $this->assertCount(1, $result['insurance_items']);
        $this->assertSame('optional', $result['insurance_items'][0]['mandatory_status']);
        $this->assertSame('insurance_premium', $result['insurance_items'][0]['amount_type']);
        $this->assertStringContainsString('процентная ставка снижается', (string) $result['insurance_items'][0]['evidence_span']);
    }
}
