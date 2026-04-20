<?php

namespace Tests\Unit;

use App\Models\Upload;
use App\Services\BrandRefundProfileService;
use App\Services\UploadCustomerEstimateService;
use App\Services\CoolingPeriodCalculator;
use App\Services\CorpusKnowledgeService;
use App\Services\DocumentAnalysisService;
use App\Services\DomainResolutionService;
use App\Services\ExtractorService;
use App\Services\RefundableServicesAnalysisService;
use App\Services\TemplateStrategyResolverService;
use Mockery;
use Tests\TestCase;

class UploadCustomerEstimateServiceTest extends TestCase
{
    private UploadCustomerEstimateService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $analysisService = new DocumentAnalysisService(
            new DomainResolutionService(),
            new BrandRefundProfileService(),
            new TemplateStrategyResolverService(),
            new CorpusKnowledgeService(),
            new CoolingPeriodCalculator()
        );

        $this->service = new UploadCustomerEstimateService(
            Mockery::mock(ExtractorService::class),
            $analysisService,
            new RefundableServicesAnalysisService(new \App\Services\UploadSourceDocumentClassifierService()),
        );
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_it_extracts_smsfinance_service_bundle_amounts_from_text(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'ООО МКК «СМСФИНАНС». Дополнительная услуга ООО «ЮНИТИМ» в размере 1779 рублей. '
                .'Услуга по программе "Мой психолог" в размере 1800 рублей. '
                .'Услуга по программе "Мой доктор онлайн" в размере 1300 рублей.',
            'analysis_payload' => [],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);
        $labels = implode(' | ', array_column($estimate['services'], 'label'));

        $this->assertSame(4879, $estimate['refund_amount_value']);
        $this->assertSame(3, $estimate['services_count']);
        $this->assertStringContainsString('Дополнительная услуга', $labels);
        $this->assertStringContainsString('Мой психолог', $labels);
        $this->assertStringContainsString('Мой доктор', $labels);
    }

    public function test_it_extracts_ecodigital_license_service_amount_from_text(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'Дополнительные платные услуги, подключённые при заключении договора займа лицензионного ключа ООО "ЭКОДИДЖИТАЛ" #824405. '
                .'Стоимостью 6150 рублей.',
            'analysis_payload' => [],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);
        $labels = implode(' | ', array_column($estimate['services'], 'label'));

        $this->assertSame(6150, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertStringContainsString('ЭКОДИДЖИТАЛ', $labels);
    }

    public function test_it_extracts_zaym_online_insurance_amount_from_separate_service_document(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'Заявление на добровольное оформление дополнительной услуги. '
                .'К генеральному договору страхования АО «АльфаСтрахование». '
                .'Стоимость страхования составляет 1200.00 руб.',
            'analysis_payload' => [],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);
        $labels = implode(' | ', array_column($estimate['services'], 'label'));

        $this->assertSame(1200, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertStringContainsString('Страх', $labels);
    }

    public function test_it_extracts_cashmed_license_amount_for_reizor(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'Сертификат. Лицензионный ключ доступа к https://cashmed.ru/login № MmA769c4acf1N9P6TqdrqtGA. '
                .'Стоимость лицензионного ключа: 6800.00 руб. '
                .'Сервис ВитаМед.',
            'analysis_payload' => [],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);
        $labels = implode(' | ', array_column($estimate['services'], 'label'));

        $this->assertSame(6800, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertStringContainsString('cashmed.ru', $labels);
    }

    public function test_it_ignores_polluted_known_services_from_loan_totals_dates_and_coverage_amounts(): void
    {
        $text = 'ИНДИВИДУАЛЬНЫЕ УСЛОВИЯ ДОГОВОРА ЗАЙМА. '
            .'Полная стоимость займа в процентах годовых 292,000. '
            .'Полная стоимость займа в денежном выражении 720,00 руб. '
            .'Сумма предоставляемого займа составляет: 3000.00 рублей. '
            .'Страховая сумма 15 000,00 рублей на дату включения в качестве застрахованного лица. '
            .'Заявление о предоставлении дополнительных услуг. '
            .'Стоимость составляет 500 (пятьсот) рублей по программе коллективного страхования от несчастного случая от 31.05.2023 г. '
            .'Стоимость составляет 1 900 (тысяча девятьсот) рублей согласно Тарифу "Телемедицина". '
            .'Стоимость составляет 1 800 (одна тысяча восемьсот) рублей согласно Тарифному плану "Юрист Лайт".';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'known_services' => [
                    [
                        'label' => 'Страхование',
                        'excerpt' => 'страховой 15 000,00 рублей на дату включения в качестве Застрахованного лица',
                        'observed_amounts' => ['15 000 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'Сумма предоставляемого займа составляет: 3000.00 рублей.',
                        'observed_amounts' => ['3 000 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'ПОЛНАЯ СТОИМОСТЬ ЗАЙМА В ДЕНЕЖНОМ ВЫРАЖЕНИИ 720,00 РУБ.',
                        'observed_amounts' => ['720 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'ПОЛНАЯ СТОИМОСТЬ ЗАЙМА В ПРОЦЕНТАХ ГОДОВЫХ 292,000',
                        'observed_amounts' => ['292 ₽'],
                    ],
                    [
                        'label' => 'Страхование',
                        'excerpt' => 'Договор коллективного страхования от несчастных случаев № 260H3NZI3200000000 от 31.05.2023 г. Стоимость составляет 500 рублей.',
                        'observed_amounts' => ['2 023 ₽', '500 ₽'],
                    ],
                    [
                        'label' => 'Телемедицина',
                        'excerpt' => 'Стоимость составляет 1 900 рублей согласно Тарифу "Телемедицина".',
                        'observed_amounts' => ['1 900 ₽'],
                    ],
                    [
                        'label' => 'Юридическая услуга',
                        'excerpt' => 'Стоимость составляет 1 800 рублей согласно Тарифному плану "Юрист Лайт".',
                        'observed_amounts' => ['1 800 ₽'],
                    ],
                ],
            ],
            'source_documents' => [
                ['original_name' => 'file.pdf', 'role_key' => 'document_other'],
            ],
        ]);

        $estimate = $this->service->estimate($claimCase);
        $this->assertSame(4200, $estimate['refund_amount_value']);
        $this->assertSame([1900, 1800, 500], array_column($estimate['services'], 'amount_value'));
        $this->assertSame(['Телемедицина', 'Юридическая услуга', 'Страховая услуга'], array_column($estimate['services'], 'label'));
    }

    public function test_it_ignores_token_counts_dates_and_duplicate_license_rows_for_vitamed_payload(): void
    {
        $text = 'Сертификат ВитаМед. '
            .'Количество токенов (полученных): 13600 шт; '
            .'Стоимость лицензионного ключа: 6800.00 руб. '
            .'Дата оплаты: 26.03.2026';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'refund_analysis_schema_version' => 7,
                'refund_analysis' => [
                    'services_found' => [
                        [
                            'type' => 'software',
                            'name' => 'ВитаМед',
                            'amount' => 13600,
                            'evidence_text' => 'Количество токенов (полученных): 13600 шт;',
                        ],
                        [
                            'type' => 'software',
                            'name' => 'Доступ к сервису VitaMed',
                            'amount' => 6800,
                            'evidence_text' => 'Стоимость лицензионного ключа: 6800.00 руб.',
                        ],
                        [
                            'type' => 'software',
                            'name' => 'Дополнительная услуга',
                            'amount' => 2026,
                            'evidence_text' => 'Дата оплаты: 26.03.2026',
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 22426,
                        'max_possible_refund_amount' => 22426,
                    ],
                    'warnings' => [],
                    'explanation' => [],
                    'confidence_level' => 'medium',
                ],
                'known_services' => [
                    [
                        'label' => 'ВитаМед',
                        'excerpt' => 'Стоимость лицензионного ключа: 6800.00 руб.',
                        'observed_amounts' => ['6 800 ₽'],
                    ],
                ],
                'domain' => [
                    'refundable_amount' => '6 800 ₽',
                ],
            ],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(6800, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertSame('ВитаМед', $estimate['services'][0]['label']);
        $this->assertSame(6800, $estimate['services'][0]['amount_value']);
    }

    public function test_it_does_not_mix_trusted_refund_analysis_with_polluted_fallback_services(): void
    {
        $text = 'ИНДИВИДУАЛЬНЫЕ УСЛОВИЯ ДОГОВОРА ЗАЙМА. '
            .'Полная стоимость займа в процентах годовых 292,000. '
            .'Полная стоимость займа в денежном выражении 720,00 руб. '
            .'Сумма предоставляемого займа составляет: 3000.00 рублей. '
            .'Страховая сумма 15 000,00 рублей. '
            .'Заявление о предоставлении дополнительных услуг. '
            .'Стоимость составляет 500 рублей по программе страхования. '
            .'Стоимость составляет 1 900 рублей согласно Тарифу "Телемедицина". '
            .'Стоимость составляет 1 800 рублей согласно Тарифному плану "Юрист Лайт".';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'refund_analysis_schema_version' => 9,
                'refund_analysis' => [
                    'documents' => [
                        ['type' => 'additional_services_statement'],
                        ['type' => 'insurance_policy'],
                    ],
                    'services_found' => [
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 500,
                            'source_document_type' => 'additional_services_statement',
                            'evidence_text' => 'Стоимость составляет 500 рублей по программе страхования.',
                        ],
                        [
                            'type' => 'medical',
                            'name' => 'Телемедицина',
                            'amount' => 1900,
                            'source_document_type' => 'additional_services_statement',
                            'evidence_text' => 'Стоимость составляет 1 900 рублей согласно Тарифу "Телемедицина".',
                        ],
                        [
                            'type' => 'legal',
                            'name' => 'Юридическая услуга',
                            'amount' => 1800,
                            'source_document_type' => 'additional_services_statement',
                            'evidence_text' => 'Стоимость составляет 1 800 рублей согласно Тарифному плану "Юрист Лайт".',
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 4200,
                        'max_possible_refund_amount' => 4200,
                    ],
                    'warnings' => [],
                    'explanation' => [],
                    'confidence_level' => 'medium',
                    'manual_review_required' => false,
                ],
                'known_services' => [
                    [
                        'label' => 'Страхование',
                        'excerpt' => 'страховая сумма 15 000,00 рублей',
                        'observed_amounts' => ['15 000 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'Сумма предоставляемого займа составляет: 3000.00 рублей.',
                        'observed_amounts' => ['3 000 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'Полная стоимость займа в денежном выражении 720,00 руб.',
                        'observed_amounts' => ['720 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'Полная стоимость займа в процентах годовых 292,000',
                        'observed_amounts' => ['292 ₽'],
                    ],
                ],
            ],
            'source_documents' => [
                ['original_name' => 'academic-services.pdf', 'role_key' => 'add_services_application'],
            ],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(4200, $estimate['refund_amount_value']);
        $this->assertSame([1900, 1800, 500], array_column($estimate['services'], 'amount_value'));
        $this->assertNotContains(15000, array_column($estimate['services'], 'amount_value'));
        $this->assertNotContains(3000, array_column($estimate['services'], 'amount_value'));
        $this->assertNotContains(720, array_column($estimate['services'], 'amount_value'));
        $this->assertNotContains(292, array_column($estimate['services'], 'amount_value'));
    }

    public function test_it_extracts_online_doctor_license_fee_from_sublicense_offer_text(): void
    {
        $text = 'Оферта о заключении сублицензионного договора. '
            .'ПЭВМ «Программно-аппаратный комплекс «Электронный доктор». '
            .'Приложение № 1 к Оферте о заключении сублицензионного договора. '
            .'Стоимость предоставления права использования Программы. '
            .'ПЭВМ «Программно-аппаратный комплекс «Электронный доктор» в составе модулей. '
            .'Стоимость предоставления права на использование Программы (вознаграждение Лицензиата) в руб. 1390.00.';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'company_name' => 'ООО МФК «Мани Мен»',
                'domain' => [
                    'refundable_amount' => '2 780 ₽',
                ],
                'refund_services_signature' => $this->estimateSignatureFor($text, [
                    'company_name' => 'ООО МФК «Мани Мен»',
                    'domain' => [
                        'refundable_amount' => '2 780 ₽',
                    ],
                ]),
                'refund_services_schema_version' => 1,
                'refund_services' => [
                    'product_type' => 'mfo',
                    'refund_amount' => '2 780 ₽',
                    'refund_amount_value' => 2780,
                    'services' => [],
                    'services_count' => 0,
                    'summary' => 'Сумма рассчитана по загруженным документам займа.',
                    'service_fee_display' => '500 ₽',
                    'service_fee_value' => 500,
                    'service_fee_note' => '',
                    'strict_refund_amount_value' => null,
                    'max_possible_refund_amount_value' => null,
                    'confidence_level' => 'low',
                    'manual_review_required' => false,
                    'warnings' => [],
                    'explanation' => [],
                ],
            ],
            'source_documents' => [
                ['original_name' => 'Услуга «Онлайн-доктор» №11584743.pdf', 'role_key' => 'add_services_application'],
            ],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(1390, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertSame('Онлайн доктор', $estimate['services'][0]['label']);
        $this->assertSame(1390, $estimate['services'][0]['amount_value']);
    }

    public function test_it_shows_mfo_fee_preview_for_mfo_bundle(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'ООО МКК «СМСФИНАНС». Дополнительная услуга ООО «ЮНИТИМ» в размере 1779 рублей. '
                .'Услуга по программе "Мой психолог" в размере 1800 рублей. '
                .'Услуга по программе "Мой доктор онлайн" в размере 1300 рублей.',
            'analysis_payload' => [],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame('mfo', $estimate['product_type']);
        $this->assertSame('750 ₽', $estimate['service_fee_display']);
        $this->assertSame(750, $estimate['service_fee_value']);
    }

    public function test_it_defers_fee_for_standalone_license_documents(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'Сертификат на дополнительную услугу при оформлении кредита. '
                .'Сервис ВитаМед. Стоимость лицензионного ключа: 6800.00 руб.',
            'analysis_payload' => [
                'document_type' => 'software_license',
            ],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(6800, $estimate['refund_amount_value']);
        $this->assertSame('после проверки', $estimate['service_fee_display']);
        $this->assertNull($estimate['service_fee_value']);
        $this->assertSame('Точную стоимость подтвержу после ручной проверки.', $estimate['service_fee_note']);
    }

    public function test_it_extracts_velstar_and_standard_packages_for_38705486_bundle(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'Индивидуальные условия договора займа № 38705486-1. Полная стоимость займа 29058.63 руб. П.15 Не применимо. '
                .'Договор № 38705486-4. Полная стоимость займа 27092.32 руб. '
                .'АО «КИТ». Пакет: Velstar VIP. Стоимость: 8991 руб. '
                .'clickservice.com/cabinet Пакет: Стандарт. Стоимость: 5994 руб.',
            'analysis_payload' => [],
            'source_documents' => [
                ['original_name' => '38705486_1.pdf', 'role_key' => 'contract_document'],
                ['original_name' => '38705486_additional_service_policy.pdf', 'role_key' => 'add_services_application'],
                ['original_name' => '38705486_additional_service_policy 2.pdf', 'role_key' => 'add_services_application'],
            ],
        ]);

        $estimate = $this->service->estimate($claimCase);
        $labels = implode(' | ', array_column($estimate['services'], 'label'));

        $this->assertSame(14985, $estimate['refund_amount_value']);
        $this->assertSame(2, $estimate['services_count']);
        $this->assertStringContainsString('Velstar VIP', $labels);
        $this->assertStringContainsString('Стандарт', $labels);
    }

    public function test_it_does_not_show_credit_limit_as_refundable_amount_for_plain_loan_contract(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'Индивидуальные условия договора потребительского займа с лимитом кредитования. '
                .'Лимит кредитования составляет 30000.00 руб. '
                .'Полная стоимость займа составляет 3360.00 руб. '
                .'292 процентов годовых. '
                .'П.15 Оказываемые услуги, оказываемые кредитором заемщику за отдельную плату и необходимые для заключения договора, их цена или порядок ее определения, а также подтверждение согласия заемщика на их оказание: Не применимо.',
            'analysis_payload' => [
                'domain' => [
                    'refundable_amount' => '30 000 ₽',
                ],
            ],
            'source_documents' => [
                ['original_name' => 'individualnie_usloviya.pdf', 'role_key' => 'contract_document'],
            ],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertNull($estimate['refund_amount_value']);
        $this->assertSame([], $estimate['services']);
        $this->assertSame(0, $estimate['services_count']);
        $this->assertSame('По текущим документам возвратные допуслуги не обнаружены.', $estimate['summary']);
    }

    public function test_it_does_not_show_loan_amount_or_schedule_principal_as_refundable_services_for_table_style_contract(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'Индивидуальные условия договора потребительского займа № 38705486-2 от 24.03.2026. '
                .'ООО МКК «Мартин». '
                .'1 Сумма займа или лимит кредитования и порядок его изменения 15 000.00 рублей. '
                .'4 Проценты, применяемые для расчета суммы задолженности за пользование займом, будут начисляться по ставке 292.000% процентов годовых. '
                .'6 Общая сумма платежей заемщика в течение срока действия договора займа: 29058.63 руб. '
                .'График платежей: 1. 08.04.2026 2 421.55 621.55 1 800.00. '
                .'15 Оказываемые услуги (выполняемые работы, реализуемые товары) кредитором заемщику за отдельную плату и необходимые для заключения договора потребительского кредита (займа), их цена или порядок ее определения, а также подтверждение согласия заемщика на их оказание: Не применимо.',
            'analysis_payload' => [
                'domain' => [
                    'refundable_amount' => '29 059 ₽',
                ],
            ],
            'source_documents' => [
                ['original_name' => 'dogovor2.pdf', 'role_key' => 'contract_document'],
            ],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertNull($estimate['refund_amount_value']);
        $this->assertSame([], $estimate['services']);
        $this->assertSame(0, $estimate['services_count']);
        $this->assertSame('По текущим документам возвратные допуслуги не обнаружены.', $estimate['summary']);
    }

    public function test_it_exposes_explainable_mfo_insurance_metadata_in_ui_payload(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'ООО МКК «Пример». Индивидуальные условия договора займа № 13-1965543-2026. '
                .'Платные услуги в основном договоре не указаны. '
                .'Заявление на добровольное оформление дополнительной услуги. '
                .'К генеральному договору страхования. Стоимость страхования составляет 1200 рублей.',
            'analysis_payload' => [],
            'source_documents' => [
                ['disk' => 'private_uploads', 'path' => 'uploads/testing/dogovor-zajma.pdf', 'mime' => 'application/pdf', 'original_name' => 'dogovor-zajma.pdf', 'size' => 1000, 'role_key' => 'contract_document'],
                ['disk' => 'private_uploads', 'path' => 'uploads/testing/additional_service_policy.pdf', 'mime' => 'application/pdf', 'original_name' => 'additional_service_policy.pdf', 'size' => 1000, 'role_key' => 'insurance_document'],
            ],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame('mfo_loan', $estimate['contract_family']);
        $this->assertTrue($estimate['paid_services_present']);
        $this->assertCount(1, $estimate['insurance_items']);
        $this->assertSame('optional', $estimate['insurance_items'][0]['mandatory_status']);
        $this->assertSame('insurance_premium', $estimate['services'][0]['amount_type']);
        $this->assertSame('other', $estimate['services'][0]['insurance_type']);
        $this->assertSame('optional', $estimate['services'][0]['mandatory_status']);
        $this->assertNotSame('', $estimate['services'][0]['include_reason']);
        $this->assertNotSame('', $estimate['services'][0]['evidence_span']);
    }

    public function test_it_keeps_mortgage_optional_programs_explainable_in_ui_payload(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/contracts/mortgage_bundle_sample.txt'));
        $this->assertIsString($text);

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [],
            'source_documents' => [[
                'disk' => 'private_uploads',
                'path' => 'uploads/testing/mortgage-contract.pdf',
                'mime' => 'application/pdf',
                'original_name' => '643377574_10020510003_IUPS_Власова.pdf',
                'size' => 1000,
                'role_key' => 'mortgage_contract',
            ]],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame('mortgage_credit', $estimate['contract_family']);
        $this->assertSame(849933, $estimate['refund_amount_value']);
        $this->assertSame(4, $estimate['services_count']);
        $this->assertSame('optional', $estimate['services'][0]['mandatory_status']);
        $this->assertSame('mortgage_credit', $estimate['services'][0]['contract_family']);
        $this->assertNotSame('', $estimate['services'][0]['evidence_span']);
        $this->assertCount(6, $estimate['insurance_items']);
    }

    public function test_it_reconciles_cached_total_with_visible_services_sum(): void
    {
        $text = 'ООО МКК «СМСФИНАНС». Дополнительная услуга ООО «ЮНИТИМ» в размере 1779 рублей. '
            .'Услуга по программе "Мой психолог" в размере 1800 рублей. '
            .'Услуга по программе "Мой доктор онлайн" в размере 1300 рублей.';

        $analysisPayload = [];
        $signaturePayload = $analysisPayload;
        unset(
            $signaturePayload['refund_services'],
            $signaturePayload['refund_services_signature'],
            $signaturePayload['refund_decision'],
            $signaturePayload['document_facts'],
            $signaturePayload['estimate_cache_signature']
        );

        $signature = sha1(implode('|', [
            '',
            '',
            sha1(json_encode($signaturePayload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}'),
            sha1(json_encode([], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '[]'),
            sha1($text),
        ]));

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'refund_services_signature' => $signature,
                'refund_services' => [
                    'product_type' => 'mfo',
                    'refund_amount' => '7 979 ₽',
                    'refund_amount_value' => 7979,
                    'services' => [
                        ['label' => 'Мой психолог', 'amount_label' => '1 800 ₽', 'amount_value' => 1800, 'source' => 'analysis'],
                        ['label' => 'Дополнительная услуга', 'amount_label' => '1 779 ₽', 'amount_value' => 1779, 'source' => 'analysis'],
                        ['label' => 'Мой доктор', 'amount_label' => '1 300 ₽', 'amount_value' => 1300, 'source' => 'analysis'],
                    ],
                    'services_count' => 3,
                    'summary' => '',
                    'service_fee_display' => '750 ₽',
                    'service_fee_value' => 750,
                    'service_fee_note' => '',
                    'strict_refund_amount_value' => 7979,
                    'max_possible_refund_amount_value' => 7979,
                    'confidence_level' => 'medium',
                    'manual_review_required' => false,
                    'warnings' => [],
                    'explanation' => [],
                ],
            ],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(4879, $estimate['refund_amount_value']);
        $this->assertSame('4 879 ₽', $estimate['refund_amount']);
        $this->assertSame(4879, $estimate['strict_refund_amount_value']);
    }

    public function test_it_skips_declined_optional_service_blocks_in_explicit_consent_text(): void
    {
        $claimCase = new Upload([
            'extracted_text' => 'Стоимость страховой услуги:5000 рублей. '
                .'Срок страхования: 90 дней. '
                .'✔ Я соглашаюсь с получением дополнительной услуги и в целях её получения мною будет оформлено отдельное заявление. '
                .'Я отказываюсь от получения дополнительных услуг. '
                .'Стоимость услуги: 200 рублей 0 копеек. '
                .'Я соглашаюсь с получением дополнительной услуги и в целях их получения мною будет оформлено отдельное заявление. '
                .'✔ Я отказываюсь от получения дополнительной услуги.',
            'analysis_payload' => [],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(5000, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertSame('Страховая услуга', $estimate['services'][0]['label']);
    }

    public function test_it_rebuilds_stale_refund_analysis_for_existing_upload_payload(): void
    {
        $text = 'Ключевой информационный документ об условиях добровольного страхования. '
            .'Стоимость страхования: 5 000.00 рублей, из них: 0 рублей - страховая премия за основные страховые риски. '
            .'35.00 рублей - страховая премия за дополнительные страховые риски.';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'refund_analysis' => [
                    'services_found' => [
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 5000,
                            'source_document_type' => 'unknown',
                            'source_file_name' => null,
                            'confidence' => 0.76,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 958,
                            'source_document_type' => 'unknown',
                            'source_file_name' => null,
                            'confidence' => 0.51,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 100,
                            'source_document_type' => 'unknown',
                            'source_file_name' => null,
                            'confidence' => 0.51,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 6058,
                        'max_possible_refund_amount' => 6058,
                    ],
                    'warnings' => [],
                    'explanation' => [],
                    'confidence_level' => 'medium',
                ],
            ],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(5000, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertSame('Страховая услуга', $estimate['services'][0]['label']);
        $this->assertSame(5000, $estimate['services'][0]['amount_value']);
    }

    public function test_it_filters_insurance_breakdown_subamounts_even_from_current_refund_analysis(): void
    {
        $text = 'Ключевой информационный документ об условиях добровольного страхования. '
            .'Стоимость страхования: 5 000.00 рублей, из них: '
            .'958 рублей - страховая премия за основные страховые риски. '
            .'100 рублей - страховая премия за дополнительные страховые риски.';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'refund_analysis_schema_version' => 4,
                'refund_analysis' => [
                    'services_found' => [
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 5000,
                            'source_document_type' => 'insurance_policy',
                            'source_file_name' => null,
                            'confidence' => 0.9,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 958,
                            'source_document_type' => 'insurance_policy',
                            'source_file_name' => null,
                            'confidence' => 0.52,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 100,
                            'source_document_type' => 'insurance_policy',
                            'source_file_name' => null,
                            'confidence' => 0.52,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 6058,
                        'max_possible_refund_amount' => 6058,
                    ],
                    'warnings' => [],
                    'explanation' => [],
                    'confidence_level' => 'medium',
                ],
            ],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(5000, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertSame('Страховая услуга', $estimate['services'][0]['label']);
        $this->assertSame(5000, $estimate['services'][0]['amount_value']);
    }

    public function test_it_supplements_missing_known_services_and_drops_generic_duplicates_for_same_amounts(): void
    {
        $text = 'ООО МКК «СМСФИНАНС». Дополнительная услуга ООО «ЮНИТИМ» в размере 1779 рублей. '
            .'Услуга по программе "Мой психолог" в размере 1800 рублей. '
            .'Услуга по программе "Мой доктор онлайн" в размере 1300 рублей.';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'refund_analysis_schema_version' => 5,
                'refund_analysis' => [
                    'services_found' => [
                        [
                            'type' => 'medical',
                            'name' => 'Мой психолог',
                            'amount' => 1800,
                            'source_document_type' => 'loan_contract',
                            'source_file_name' => 'contract.pdf',
                            'confidence' => 0.83,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Услуга по программе "Мой психолог"',
                            'amount' => 1800,
                            'source_document_type' => 'loan_contract',
                            'source_file_name' => 'contract.pdf',
                            'confidence' => 0.76,
                        ],
                        [
                            'type' => 'medical',
                            'name' => 'Мой доктор',
                            'amount' => 1300,
                            'source_document_type' => 'loan_contract',
                            'source_file_name' => 'contract.pdf',
                            'confidence' => 0.83,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Услуга по программе "Мой доктор онлайн"',
                            'amount' => 1300,
                            'source_document_type' => 'loan_contract',
                            'source_file_name' => 'contract.pdf',
                            'confidence' => 0.76,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 6200,
                        'max_possible_refund_amount' => 6200,
                    ],
                    'warnings' => [],
                    'explanation' => [],
                    'confidence_level' => 'medium',
                ],
                'known_services' => [
                    [
                        'label' => 'Мой психолог',
                        'observed_amounts' => ['1 800 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'observed_amounts' => ['1 779 ₽'],
                    ],
                    [
                        'label' => 'Мой доктор',
                        'observed_amounts' => ['1 300 ₽'],
                    ],
                ],
            ],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);
        $labels = array_column($estimate['services'], 'label');

        $this->assertSame(4879, $estimate['refund_amount_value']);
        $this->assertSame(3, $estimate['services_count']);
        $this->assertSame(['Мой психолог', 'Дополнительная услуга', 'Мой доктор'], $labels);
    }

    public function test_it_ignores_loan_limit_year_and_tranche_amounts_in_smsfinance_contract_bundle(): void
    {
        $text = 'ООО МКК «СМСФИНАНС». '
            .'Кредитный лимит 49900 рублей. '
            .'Дата/Время 26.03.2026 / 06:24. Код подтверждения: 9588. '
            .'Минимальный размер транша – 2000,00 руб. '
            .'Услуга по программе "Мой психолог" в размере 1800 рублей. '
            .'Дополнительная услуга в размере 1779 рублей. '
            .'Услуга по программе "Мой доктор онлайн" в размере 1300 рублей.';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'refund_analysis_schema_version' => 7,
                'refund_analysis' => [
                    'services_found' => [
                        [
                            'type' => 'medical',
                            'name' => 'Мой психолог',
                            'amount' => 1800,
                            'source_document_type' => 'loan_contract',
                            'source_file_name' => 'contract.pdf',
                            'confidence' => 0.83,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Услуга по программе "Мой психолог"',
                            'amount' => 1800,
                            'source_document_type' => 'loan_contract',
                            'source_file_name' => 'contract.pdf',
                            'confidence' => 0.76,
                        ],
                        [
                            'type' => 'medical',
                            'name' => 'Мой доктор',
                            'amount' => 1300,
                            'source_document_type' => 'loan_contract',
                            'source_file_name' => 'contract.pdf',
                            'confidence' => 0.83,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Услуга по программе "Мой доктор онлайн"',
                            'amount' => 1300,
                            'source_document_type' => 'loan_contract',
                            'source_file_name' => 'contract.pdf',
                            'confidence' => 0.76,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 6200,
                        'max_possible_refund_amount' => 6200,
                    ],
                    'warnings' => [],
                    'explanation' => [],
                    'confidence_level' => 'medium',
                ],
                'known_services' => [
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'Кредитный лимит 49900 рублей. Изменение условий.',
                        'observed_amounts' => ['49 900 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'Дата/Время 26.03.2026 / 06:24. Код подтверждения: 9588.',
                        'observed_amounts' => ['2 026 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'Минимальный размер транша – 2000,00 руб.',
                        'observed_amounts' => ['2 000 ₽'],
                    ],
                    [
                        'label' => 'Мой психолог',
                        'excerpt' => 'стоимостью, оказываемой мне услуги, в размере 1800 рублей.',
                        'observed_amounts' => ['1 800 ₽'],
                    ],
                    [
                        'label' => 'Дополнительная услуга',
                        'excerpt' => 'стоимостью, оказываемой мне услуги, в размере 1779 рублей.',
                        'observed_amounts' => ['1 779 ₽'],
                    ],
                    [
                        'label' => 'Мой доктор',
                        'excerpt' => 'стоимостью, оказываемой мне услуги, в размере 1300 рублей.',
                        'observed_amounts' => ['1 300 ₽'],
                    ],
                ],
            ],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(4879, $estimate['refund_amount_value']);
        $this->assertSame(3, $estimate['services_count']);
        $this->assertSame(
            ['Мой психолог', 'Дополнительная услуга', 'Мой доктор'],
            array_column($estimate['services'], 'label')
        );
        $this->assertSame(
            [1800, 1779, 1300],
            array_column($estimate['services'], 'amount_value')
        );
    }

    public function test_it_ignores_stale_cached_estimate_when_consent_logic_has_changed(): void
    {
        $text = 'Стоимость страховой услуги:5000 рублей. '
            .'Срок страхования: 90 дней. '
            .'✔ Я соглашаюсь с получением дополнительной услуги и в целях её получения мною будет оформлено отдельное заявление. '
            .'Я отказываюсь от получения дополнительной услуги. '
            .'Стоимость услуги: 200 рублей 0 копеек. '
            .'Я соглашаюсь с получением дополнительной услуги и в целях их получения мною будет оформлено отдельное заявление. '
            .'✔ Я отказываюсь от получении дополнительной услуги.';

        $claimCase = new Upload([
            'extracted_text' => $text,
            'analysis_payload' => [
                'refund_analysis_schema_version' => 2,
                'refund_analysis' => [
                    'services_found' => [
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 200,
                            'source_document_type' => 'additional_services_statement',
                            'source_file_name' => null,
                            'confidence' => 0.7,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 200,
                        'max_possible_refund_amount' => 200,
                    ],
                    'warnings' => [],
                    'explanation' => [],
                    'confidence_level' => 'medium',
                ],
                'refund_services_schema_version' => 1,
                'refund_services' => [
                    'product_type' => 'mfo',
                    'refund_amount' => '200 ₽',
                    'refund_amount_value' => 200,
                    'services' => [
                        [
                            'label' => 'Дополнительная услуга',
                            'amount_label' => '200 ₽',
                            'amount_value' => 200,
                            'source' => 'analysis',
                        ],
                    ],
                    'services_count' => 1,
                    'summary' => 'По этим файлам нашлась одна платная услуга на 200 ₽.',
                    'service_fee_display' => '500 ₽',
                    'service_fee_value' => 500,
                    'service_fee_note' => '',
                    'strict_refund_amount_value' => 200,
                    'max_possible_refund_amount_value' => 200,
                    'confidence_level' => 'medium',
                    'manual_review_required' => false,
                    'warnings' => [],
                    'explanation' => [],
                ],
                'refund_services_signature' => $this->estimateSignatureFor($text, []),
            ],
            'source_documents' => [],
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertSame(5000, $estimate['refund_amount_value']);
        $this->assertSame(1, $estimate['services_count']);
        $this->assertSame('Страховая услуга', $estimate['services'][0]['label']);
        $this->assertSame(5000, $estimate['services'][0]['amount_value']);
    }

    public function test_it_invalidates_stale_positive_cached_loan_only_result_when_document_stops_say_no_paid_services(): void
    {
        $text = 'Индивидуальные условия договора потребительского займа № 38705486-2 от 24.03.2026. '
            .'ООО МКК «Мартин». '
            .'1 Сумма займа или лимит кредитования и порядок его изменения 15 000.00 рублей. '
            .'4 Проценты, применяемые для расчета суммы задолженности за пользование займом, будут начисляться по ставке 292.000% процентов годовых. '
            .'6 Общая сумма платежей заемщика в течение срока действия договора займа: 29058.63 руб. '
            .'График платежей: 1. 08.04.2026 2 421.55 621.55 1 800.00. '
            .'15 Оказываемые услуги (выполняемые работы, реализуемые товары) кредитором заемщику за отдельную плату и необходимые для заключения договора потребительского кредита (займа), их цена или порядок ее определения, а также подтверждение согласия заемщика на их оказание: Не применимо. '
            .'21 Заключение настоящего договора займа не зависит и не связано с заключением других договоров и соглашений (в том числе, но не ограничиваясь: страховых, комиссионных соглашений).';

        $sourceDocuments = [
            ['original_name' => 'dogovor2.pdf', 'role_key' => 'contract_document'],
        ];
        $analysisPayload = [
            'refund_analysis_schema_version' => 10,
            'known_services' => [
                [
                    'label' => 'Дополнительная услуга',
                    'excerpt' => '15: 15 000.00 рублей',
                    'observed_amounts' => ['15 000 ₽'],
                ],
                [
                    'label' => 'Дополнительная услуга',
                    'excerpt' => '1. 08.04.2026 2 421.55 621.55 1 800.00',
                    'observed_amounts' => ['1 800 ₽'],
                ],
                [
                    'label' => 'Дополнительная услуга',
                    'excerpt' => '1. 08.04.2026 2 421.55 621.55 1 800.00',
                    'observed_amounts' => ['621 ₽'],
                ],
            ],
            'services' => [
                ['type' => 'partner_service', 'label' => 'Дополнительная услуга', 'excerpt' => '15: 15 000.00 рублей'],
                ['type' => 'partner_service', 'label' => 'Дополнительная услуга', 'excerpt' => '1. 08.04.2026 2 421.55 621.55 1 800.00'],
            ],
            'domain' => [
                'refundable_amount' => '15 000 ₽',
            ],
            'refund_analysis' => [
                'document_type' => 'loan_bundle_analysis',
                'documents' => [
                    ['type' => 'loan_contract', 'source_file_name' => 'dogovor2.pdf', 'role_key' => 'contract_document'],
                ],
                'services_found' => [
                    [
                        'type' => 'software',
                        'name' => 'Дополнительная услуга',
                        'amount' => 15000,
                        'source_document_type' => 'loan_contract',
                        'source_file_name' => 'dogovor2.pdf',
                        'confidence' => 0.83,
                    ],
                ],
                'totals' => [
                    'strict_refund_amount' => 15000,
                    'max_possible_refund_amount' => 15000,
                ],
                'warnings' => [
                    'В основном договоре услуги могут быть не указаны. Анализ нужно продолжать по приложениям, полисам, лицензиям и чекам.',
                ],
                'explanation' => [
                    'В основном договоре услуги не указаны.',
                    'Основной договор не связан с заключением других договоров или страховок.',
                    'Собрана предварительная сумма только по найденным дополнительным услугам.',
                ],
                'confidence_level' => 'medium',
                'paid_services_present' => true,
                'document_level_stops' => [
                    'loan_contract_services_not_applicable',
                    'loan_contract_not_linked_to_other_contracts',
                ],
                'manual_review_required' => true,
            ],
            'refund_services_schema_version' => 15,
            'refund_services' => [
                'product_type' => 'mfo',
                'refund_amount' => '17 421 ₽',
                'refund_amount_value' => 17421,
                'services' => [
                    ['label' => 'Дополнительная услуга', 'amount_label' => '15 000 ₽', 'amount_value' => 15000, 'source' => 'loan_contract'],
                    ['label' => 'Дополнительная услуга', 'amount_label' => '1 800 ₽', 'amount_value' => 1800, 'source' => 'known_service'],
                    ['label' => 'Дополнительная услуга', 'amount_label' => '621 ₽', 'amount_value' => 621, 'source' => 'known_service'],
                ],
                'services_count' => 3,
                'summary' => 'Система собрала несколько платных услуг и сложила их в один расчёт.',
                'service_fee_display' => '1 000 ₽',
                'service_fee_value' => 1000,
                'service_fee_note' => '',
                'strict_refund_amount_value' => 17421,
                'max_possible_refund_amount_value' => 17421,
                'confidence_level' => 'medium',
                'manual_review_required' => true,
                'warnings' => [],
                'explanation' => [],
            ],
        ];
        $analysisPayload['refund_services_signature'] = $this->estimateSignatureFor($text, $analysisPayload, $sourceDocuments);

        $claimCase = new Upload([
            'status' => 'completed',
            'original_name' => 'dogovor2.pdf',
            'extracted_text' => $text,
            'analysis_payload' => $analysisPayload,
            'source_documents' => $sourceDocuments,
        ]);

        $estimate = $this->service->estimate($claimCase);

        $this->assertNull($estimate['refund_amount_value']);
        $this->assertSame([], $estimate['services']);
        $this->assertSame(0, $estimate['services_count']);
        $this->assertSame('По текущим документам возвратные допуслуги не обнаружены.', $estimate['summary']);
        $this->assertSame([
            'loan_contract_services_not_applicable',
            'loan_contract_not_linked_to_other_contracts',
        ], $claimCase->analysis_payload['refund_analysis']['document_level_stops'] ?? []);
        $this->assertFalse((bool) ($claimCase->analysis_payload['refund_analysis']['paid_services_present'] ?? true));
    }

    private function estimateSignatureFor(string $text, array $analysis = [], array $sourceDocuments = []): string
    {
        $method = new \ReflectionMethod($this->service, 'estimateSignature');
        $method->setAccessible(true);

        $upload = new Upload([
            'status' => 'completed',
            'analysis_version' => null,
            'analysis_payload' => $analysis,
            'source_documents' => $sourceDocuments,
            'extracted_text' => $text,
        ]);

        /** @var string */
        return $method->invoke($this->service, $upload);
    }
}
