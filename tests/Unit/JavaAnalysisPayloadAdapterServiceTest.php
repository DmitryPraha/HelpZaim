<?php

namespace Tests\Unit;

use App\Services\BrandRefundProfileService;
use App\Services\DomainResolutionService;
use App\Services\JavaAnalysisPayloadAdapterService;
use App\Services\RefundableServicesAnalysisService;
use App\Services\TemplateStrategyResolverService;
use App\Services\UploadBorrowerFieldsExtractorService;
use App\Services\UploadContractFactsExtractorService;
use App\Services\UploadSourceDocumentClassifierService;
use Tests\TestCase;

class JavaAnalysisPayloadAdapterServiceTest extends TestCase
{
    private function makeAdapter(): JavaAnalysisPayloadAdapterService
    {
        return new JavaAnalysisPayloadAdapterService(
            new BrandRefundProfileService(),
            new DomainResolutionService(),
            new TemplateStrategyResolverService(),
            new UploadBorrowerFieldsExtractorService(),
            new UploadContractFactsExtractorService(),
            new RefundableServicesAnalysisService(new UploadSourceDocumentClassifierService()),
        );
    }

    public function test_it_prefers_public_sender_email_and_vivus_recipient_email_from_raw_text(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора потребительского займа № 9829161077-КЛ-001
г. Москва "26" марта 2026 г.
ООО МКК «СМСФИНАНС»
E-mail: info@vivus.ru
Заемщик: poppett@mail.ru
Услуга ООО «ЮНИТИМ» в размере 1779 рублей.
Услуга по программе "Мой психолог" в размере 1800 рублей.
Услуга по программе "Мой доктор онлайн" в размере 1300 рублей.
TEXT,
            'analysisPayload' => [
                'documentType' => 'MFO_LOAN',
                'company' => [
                    'name' => 'ООО МКК «СМСФИНАНС»',
                    'domain' => 'vivus.ru',
                ],
                'contractNumber' => '1029509',
                'contractDate' => '2025-11-13',
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('9829161077-КЛ-001', $payload['contract_number']);
        $this->assertSame('2026-03-26', $payload['contract_date']);
        $this->assertSame('poppett@mail.ru', $payload['borrower']['email']);
        $this->assertSame('info@vivus.ru', $payload['domain']['recipient_email']);
        $this->assertSame('4 879 ₽', $payload['domain']['refundable_amount']);
    }

    public function test_it_extracts_company_address_without_crashing_and_cleans_requisites_tail(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора потребительского займа № 9829161077-КЛ-001
ООО МКК «СМСФИНАНС»
Юридический адрес: 123112, г. Москва, Пресненская наб., д. 12, этаж 45 ИНН 7736317497 ОГРН 1127746022030
E-mail: info@vivus.ru
TEXT,
            'analysisPayload' => [
                'documentType' => 'MFO_LOAN',
                'company' => [
                    'name' => 'ООО МКК «СМСФИНАНС»',
                    'domain' => 'vivus.ru',
                ],
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertNotNull($payload['company_address']);
        $this->assertNotNull($payload['company']['address']);
        $this->assertNotNull($payload['domain']['recipient_legal_address']);
        $this->assertStringNotContainsString('ИНН', (string) $payload['company_address']);
        $this->assertStringNotContainsString('ОГРН', (string) $payload['company_address']);
    }

    public function test_it_excludes_declined_webzaim_service_from_refund_amount(): void
    {
        $adapter = $this->makeAdapter();

        $rawText = <<<'TEXT'
Заявление о предоставлении дополнительных услуг

1. Я, Майорова Полина Александровна, согласен / не согласен на оказание услуги по подключению к «Программе коллективного добровольного страхования от несчастного случая № К-1.3» в соответствии с Договором добровольного коллективного страхования № 01-АП заключенным между ООО «Альфа Партнер» (Страхователь) и АО «Д2 Страхование» (Страховщик). Стоимость составляет 500 (пятьсот) рублей.
2. Я, Майорова Полина Александровна, согласен / не согласен на оказание услуги по подключению к «Программе коллективного добровольного страхования от несчастного случая» в соответствии с Договором коллективного страхования от несчастных случаев № 260H3NZI3200000000 от 31.05.2023 г., заключенным между САО «ВСК» и ООО «Альфа Партнер». Стоимость составляет 500 (пятьсот) рублей.
3. Я, Майорова Полина Александровна, согласен / не согласен на оказание услуги по подключению к Договору публичной оферты оказания дистанционных информационных услуг медицинского характера» в соответствии с Субагентским договором № 01062025 заключенным между ООО «Альфа Партнер» и ООО «Цифромарс». Стоимость составляет 1 900 (тысяча девятьсот) рублей.
4. Я, Майорова Полина Александровна, согласен / не согласен на оказание услуги по подключению к «Правилам предоставления продуктов ООО «ЕЮС»» в соответствии с Агентским договором о содействии в реализации услуг № АП-31-2023-3823 заключенным между ООО «Альфа Партнер» и ООО «ЕЮС». Стоимость составляет 1800 (одна тысяча восемьсот) рублей.

Согласие на обработку персональных данных

Заявление о включении в Договор коллективного страхования от несчастных случаев № 260H3NZI3200000000 от 31.05.2023 г.
Страховщик: Страховое акционерное общество «ВСК».

Заявление на оказание дистанционных информационных услуг медицинского характера
ООО «Цифромарс», ООО «Теледоктор 24».

Заявление на получение консультационно-юридических услуг ООО «ЕЮС»
ООО «ЕЮС».
TEXT;

        $response = [
            'rawText' => $rawText,
            'analysisPayload' => [
                'version' => 'java-analysis-test',
                'documentType' => 'MFO_LOAN',
                'company' => [
                    'name' => 'ООО МКК «Академическая»',
                    'inn' => '5407973316',
                    'ogrn' => '1195476007605',
                    'domain' => 'web-zaim.ru',
                ],
                'contractNumber' => '26100508027',
                'contractDate' => '2026-02-01',
                'detectedServices' => [
                    [
                        'name' => 'программе коллективного добровольного страхования от несчастного случая № к-1.3',
                        'type' => 'insurance',
                        'amount' => 500,
                        'context' => 'Д2 Страхование',
                    ],
                    [
                        'name' => 'программе коллективного добровольного страхования от несчастного случая',
                        'type' => 'insurance',
                        'amount' => 500,
                        'context' => 'САО «ВСК» 260H3NZI3200000000',
                    ],
                    [
                        'name' => 'телемедицина',
                        'type' => 'medical',
                        'amount' => 1900,
                        'context' => 'ООО «Цифромарс»',
                    ],
                    [
                        'name' => 'юрист лайт',
                        'type' => 'legal',
                        'amount' => 1800,
                        'context' => 'ООО «ЕЮС»',
                    ],
                ],
                'refundAmount' => 4700,
                'detectedServicesTotalAmount' => 4700,
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('4 200 ₽', $payload['domain']['refundable_amount']);
        $this->assertCount(3, $payload['known_services']);
        $this->assertNotContains(
            'программе коллективного добровольного страхования от несчастного случая № к-1.3',
            array_column($payload['known_services'], 'label')
        );
        $this->assertContains(
            'программе коллективного добровольного страхования от несчастного случая',
            array_column($payload['known_services'], 'label')
        );
    }

    public function test_it_discards_invalid_contract_number_and_birth_date_like_contract_date(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора займа
Дата рождения: 11.07.2000
Паспорт выдан 16.04.2025
Кредитор: ООО МКК «Экофинанс»
TEXT,
            'analysisPayload' => [
                'documentType' => 'MFO_LOAN',
                'company' => [
                    'name' => 'ООО МКК «Экофинанс»',
                    'domain' => 'creditplus.ru',
                ],
                'contractNumber' => 'Условие',
                'contractDate' => '2000-07-11',
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertNull($payload['contract_number']);
        $this->assertNull($payload['contract_date']);
    }

    public function test_it_ignores_token_quantity_and_keeps_only_ruble_price_in_trusted_refund_analysis(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора потребительского займа № КЛ-РР-0003951
25.03.2026. ООО «Микрокредитная компания «Рейзор»
Сертификат ВитаМед
Количество токенов (полученных): 13600 шт;
Стоимость лицензионного ключа: 6800.00 руб.
Дата оплаты: 26.03.2026
TEXT,
            'analysisPayload' => [
                'documentType' => 'MFO_LOAN',
                'company' => [
                    'name' => 'ООО «Микрокредитная компания «Рейзор»',
                    'domain' => 'reizor.ru',
                ],
                'contractNumber' => 'КЛ-РР-0003951',
                'contractDate' => '2026-03-25',
                'detectedServices' => [
                    [
                        'name' => 'ВитаМед',
                        'type' => 'software',
                        'amount' => 13600,
                        'context' => 'Количество токенов (полученных): 13600 шт;',
                    ],
                    [
                        'name' => 'ВитаМед',
                        'type' => 'software',
                        'amount' => 6800,
                        'context' => 'Стоимость лицензионного ключа: 6800.00 руб.',
                    ],
                ],
                'refundAmount' => 13600,
                'detectedServicesTotalAmount' => 13600,
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('6 800 ₽', $payload['domain']['refundable_amount']);
        $this->assertSame(6800, $payload['totals']['strict_refund_amount']);
        $this->assertCount(1, $payload['services_found']);
        $this->assertSame(6800, $payload['services_found'][0]['amount']);
    }

    public function test_it_falls_back_to_contract_facts_extractor_when_java_fields_are_missing(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Я, Власова Анастасия Ивановна 11.07.2000 года рождения, паспорт гражданина Российской Федерации
7125000135, код подразделения 720002, выдан УМВД РОССИИ ПО ТЮМЕНСКОЙ ОБЛАСТИ, дата выдачи
16.04.2025 , зарегистрированный по адресу (место нахождения): обл. Тюменская Область, г. г Тюмень, ул. ул
Виктора Тимофеева, д. 10, кв. 141 именуемый(-ая) в дальнейшем «Заемщик» выражает ООО МКК «Финафор»
в дальнейшем «Кредитор».

Договор № 51553721 от «23» марта 2026
TEXT,
            'analysisPayload' => [
                'documentType' => 'MFO_LOAN',
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('ООО МКК «Финафор»', $payload['company_name']);
        $this->assertSame('51553721', $payload['contract_number']);
        $this->assertSame('2026-03-23', $payload['contract_date']);
    }

    public function test_it_preserves_structured_refund_analysis_from_java_bundle_payload(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора займа № 51553721 от 23.03.2026
ООО МКК «Финафор»
Сумма займа: 15000 рублей
п.15 Не применимо

Сертификат доступа к сервису ВитаМед
Стоимость лицензионного ключа: 3500 рублей
TEXT,
            'analysisPayload' => [
                'version' => '2026.04.07-java-bundle-v1',
                'document_type' => 'loan_bundle_analysis',
                'company' => [
                    'name' => 'ООО МКК «Финафор»',
                    'domain' => 'finafor.ru',
                ],
                'contractNumber' => '51553721',
                'contractDate' => '2026-03-23',
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => true,
                    'loan_contract_number' => '51553721',
                    'services_found' => [
                        [
                            'type' => 'software',
                            'name' => 'ВитаМед',
                            'amount' => 3500,
                            'source_document_type' => 'software_license',
                            'source_file_name' => 'vitamed-certificate.pdf',
                            'source_page' => 1,
                            'evidence_text' => 'Стоимость лицензионного ключа: 3500 рублей',
                            'confidence' => 0.94,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 3500,
                        'max_possible_refund_amount' => 3500,
                    ],
                    'explanation' => [
                        'В основном договоре услуги за отдельную плату не указаны',
                        'Дополнительные услуги найдены в отдельных лицензиях',
                    ],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
                'loan_contract_found' => true,
                'loan_contract_number' => '51553721',
                'refundAmount' => 3500,
                'detectedServicesTotalAmount' => 3500,
                'detectedServices' => [
                    [
                        'name' => 'ВитаМед',
                        'type' => 'software',
                        'amount' => 3500,
                        'context' => 'Стоимость лицензионного ключа: 3500 рублей',
                    ],
                ],
                'services_found' => [
                    [
                        'type' => 'software',
                        'name' => 'ВитаМед',
                        'amount' => 3500,
                        'source_document_type' => 'software_license',
                        'source_file_name' => 'vitamed-certificate.pdf',
                        'source_page' => 1,
                        'evidence_text' => 'Стоимость лицензионного ключа: 3500 рублей',
                        'confidence' => 0.94,
                    ],
                ],
                'totals' => [
                    'strict_refund_amount' => 3500,
                    'max_possible_refund_amount' => 3500,
                ],
                'explanation' => [
                    'В основном договоре услуги за отдельную плату не указаны',
                    'Дополнительные услуги найдены в отдельных лицензиях',
                ],
                'warnings' => [],
                'confidence_level' => 'high',
                'manual_review_required' => false,
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('3 500 ₽', $payload['domain']['refundable_amount']);
        $this->assertTrue($payload['loan_contract_found']);
        $this->assertSame('51553721', $payload['loan_contract_number']);
        $this->assertSame('high', $payload['confidence_level']);
        $this->assertFalse($payload['manual_review_required']);
        $this->assertSame(3500, $payload['totals']['strict_refund_amount']);
        $this->assertSame(3500, $payload['totals']['max_possible_refund_amount']);
        $this->assertCount(1, $payload['services_found']);
        $this->assertSame('software', $payload['services_found'][0]['type']);
        $this->assertSame('3 500 ₽', $payload['known_services'][0]['observed_amounts'][0]);
        $this->assertSame('3 500 ₽', $payload['amounts'][0]);
        $this->assertSame('loan_bundle_analysis', $payload['refund_analysis']['document_type']);
    }

    public function test_it_recalculates_refund_analysis_instead_of_trusting_inflated_java_total(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора займа № 38705486-1 от 24.03.2026
ООО МКК «Мартин»
Полная стоимость займа 29058.63 руб.
П.15 Не применимо.

АО «КИТ»
Пакет: Velstar VIP
Стоимость: 8991 руб.

clickservice.com/cabinet
Пакет: Стандарт
Стоимость: 5994 руб.
TEXT,
            'analysisPayload' => [
                'company' => [
                    'name' => 'ООО МКК «Мартин»',
                ],
                'contractNumber' => '38705486',
                'contractDate' => '2026-03-24',
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => true,
                    'loan_contract_number' => '38705486',
                    'services_found' => [],
                    'totals' => [
                        'strict_refund_amount' => 372954,
                        'max_possible_refund_amount' => 372954,
                    ],
                    'explanation' => [],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response, [
            ['original_name' => '38705486_1.pdf', 'role_key' => 'contract_document'],
            ['original_name' => '38705486_additional_service_policy.pdf', 'role_key' => 'add_services_application'],
            ['original_name' => '38705486_additional_service_policy 2.pdf', 'role_key' => 'add_services_application'],
        ]);

        $this->assertSame('14 985 ₽', $payload['domain']['refundable_amount']);
        $this->assertSame(14985, $payload['totals']['strict_refund_amount']);
        $this->assertSame('partner_service', $payload['domain']['recipient_type']);
    }

    public function test_it_drops_credit_limit_amount_when_plain_loan_contract_says_point_15_not_applicable(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора потребительского займа с лимитом кредитования
Договор № 202604170001
ООО МКК «Пример»
Лимит кредитования составляет 30000.00 руб.
Полная стоимость займа составляет 3360.00 руб.
292 процентов годовых.
П.15 Оказываемые услуги, оказываемые кредитором заемщику за отдельную плату и необходимые для заключения договора, их цена или порядок ее определения, а также подтверждение согласия заемщика на их оказание: Не применимо.
TEXT,
            'analysisPayload' => [
                'documentType' => 'MFO_LOAN',
                'company' => [
                    'name' => 'ООО МКК «Пример»',
                    'domain' => 'primer.ru',
                ],
                'contractNumber' => '202604170001',
                'contractDate' => '2026-04-17',
                'refundAmount' => 30000,
                'detectedServicesTotalAmount' => 30000,
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => true,
                    'loan_contract_number' => '202604170001',
                    'services_found' => [],
                    'totals' => [
                        'strict_refund_amount' => 30000,
                        'max_possible_refund_amount' => 30000,
                    ],
                    'explanation' => [],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response, [
            ['original_name' => 'individualnie_usloviya.pdf', 'role_key' => 'contract_document'],
        ]);

        $this->assertNull($payload['domain']['refundable_amount'] ?? null);
        $this->assertSame(0, $payload['totals']['strict_refund_amount']);
        $this->assertSame(0, $payload['totals']['max_possible_refund_amount']);
        $this->assertSame([], $payload['services_found']);
    }

    public function test_it_adds_contract_family_and_optional_mfo_insurance_metadata_to_adapted_payload(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора займа № 13-1965543-2026
ООО МКК «Пример»
Заявление на добровольное оформление дополнительной услуги.
К генеральному договору страхования.
Стоимость страхования составляет 1200 рублей.
TEXT,
            'analysisPayload' => [
                'documentType' => 'MFO_LOAN',
                'company' => [
                    'name' => 'ООО МКК «Пример»',
                    'domain' => 'primer.ru',
                ],
                'contractNumber' => '13-1965543-2026',
            ],
        ];

        $payload = $adapter->adapt($response, [
            ['original_name' => 'dogovor-zajma.pdf', 'role_key' => 'contract_document'],
            ['original_name' => 'additional_service_policy.pdf', 'role_key' => 'insurance_document'],
        ]);

        $this->assertSame('mfo_loan', $payload['contract_family']);
        $this->assertCount(1, $payload['insurance_items']);
        $this->assertSame('optional', $payload['insurance_items'][0]['mandatory_status']);
        $this->assertSame('other', $payload['insurance_items'][0]['insurance_type']);
        $this->assertSame('optional', $payload['refund_analysis']['services_found'][0]['mandatory_status']);
    }

    public function test_it_filters_ocr_metadata_and_declined_services_from_java_refund_analysis(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
ЗАЯВЛЕНИЕ НА ПРЕДОСТАВЛЕНИЕ УСЛУГИ «ОНЛАЙН ДОКТОР»
Я согласен получить услугу «Онлайн доктор».
Стоимость услуги «Онлайн доктор» – 1390.0 руб.
Плату за оказание услуги «Онлайн доктор» прошу удержать из суммы займа.

ЗАЯВЛЕНИЕ НА ПРЕДОСТАВЛЕНИЕ УСЛУГИ «ЗАЩИТА ПЛАТЕЖЕЙ»
Я не согласен получить услугу «Защита платежей».
Стоимость услуги «Защита платежей» – 490 руб.

Дата подписания: 21.03.2026
Подписано электронной подписью с указанием полученного кода: 9114
Россия, 119034, г. Москва, Нащокинский переулок, д. 12, стр. 2
адрес регистрации Тюменская область, город Тюмень, улица Виктора Тимофеева, д. 10, кв. 141
8-800-77-555-76, support@moneyman.ru
TEXT,
            'analysisPayload' => [
                'document_type' => 'loan_bundle_analysis',
                'company' => [
                    'name' => 'ООО МФК «Мани Мен»',
                    'domain' => 'moneyman.ru',
                ],
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => false,
                    'loan_contract_number' => null,
                    'services_found' => [
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 119034,
                            'evidenceText' => 'Россия, 119034, г. Москва, Нащокинский переулок, д. 12, стр. 2',
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 9114,
                            'evidenceText' => 'Подписано электронной подписью с указанием полученного кода: 9114',
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 2026,
                            'evidenceText' => 'Дата подписания: 21.03.2026',
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'medical',
                            'name' => 'Медицинская услуга',
                            'amount' => 1390,
                            'evidenceText' => 'Стоимость услуги «Онлайн доктор» – 1390.0 руб.',
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 490,
                            'evidenceText' => 'Я не согласен получить услугу «Защита платежей». Стоимость услуги «Защита платежей» – 490 руб.',
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 141,
                            'evidenceText' => 'адрес регистрации Тюменская область, город Тюмень, улица Виктора Тимофеева, д. 10, кв. 141',
                            'confidence' => 0.58,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 134222,
                        'max_possible_refund_amount' => 134222,
                    ],
                    'explanation' => [
                        'Итоговая сумма собрана из нескольких документов.',
                    ],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('1 390 ₽', $payload['domain']['refundable_amount']);
        $this->assertSame(1390, $payload['totals']['strict_refund_amount']);
        $this->assertCount(1, $payload['services_found']);
        $this->assertSame('Онлайн доктор', $payload['services_found'][0]['name']);
        $this->assertTrue($payload['manual_review_required']);
        $this->assertContains(
            'Подозрительные OCR-значения и служебные числа исключены из расчёта.',
            $payload['warnings']
        );
    }

    public function test_it_deduplicates_online_doctor_aliases_with_same_amount(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Стоимость услуги «Онлайн доктор» – 1390.0 руб.
Стоимость предоставления права на использование программы «Электронный доктор» – 1390.0 руб.
TEXT,
            'analysisPayload' => [
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => false,
                    'loan_contract_number' => null,
                    'services_found' => [
                        [
                            'type' => 'medical',
                            'name' => 'Онлайн доктор',
                            'amount' => 1390,
                            'sourceFileName' => 'offer.pdf',
                            'sourcePage' => 1,
                            'evidenceText' => 'Стоимость услуги «Онлайн доктор» – 1390.0 руб.',
                            'confidence' => 0.82,
                        ],
                        [
                            'type' => 'medical',
                            'name' => 'Электронный доктор',
                            'amount' => 1390,
                            'sourceFileName' => 'offer.pdf',
                            'sourcePage' => 2,
                            'evidenceText' => 'Стоимость предоставления права на использование программы «Электронный доктор» – 1390.0 руб.',
                            'confidence' => 0.74,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 2780,
                        'max_possible_refund_amount' => 2780,
                    ],
                    'explanation' => [],
                    'warnings' => [],
                    'confidence_level' => 'medium',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('1 390 ₽', $payload['domain']['refundable_amount']);
        $this->assertSame(1390, $payload['totals']['strict_refund_amount']);
        $this->assertCount(1, $payload['services_found']);
        $this->assertSame('Онлайн доктор', $payload['services_found'][0]['name']);
    }

    public function test_it_reduces_contract_pdf_to_real_service_fees_instead_of_addresses_and_duplicates(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Индивидуальные условия договора потребительского займа № 1029509 от 13.11.2025
ООО МКК «СМСФИНАНС»
Почтовый адрес: 125130, г. Москва, ул. Проезд Старопетровский, д. 7а, строение 25, эт. 3, пом. 8
ООО «СК «Ренессанс Жизнь», информация может быть получена по адресу 121614, г. Москва

Я поручаю удержать из суммы транша денежные средства в размере 1300 рублей
в счет оплаты услуги по программе "Мой доктор онлайн".

Я поручаю удержать из суммы транша денежные средства в размере 1779 рублей
в счет оплаты информационно-технологических услуг с применением искусственного интеллекта
в юридической сфере.

Я поручаю удержать из суммы транша денежные средства в размере 1800 рублей
в счет оплаты услуги страхования по программе "Мой психолог".
TEXT,
            'analysisPayload' => [
                'company' => [
                    'name' => 'ООО «СК «Ренессанс Жизнь»',
                ],
                'contractNumber' => '1029509',
                'contractDate' => '2025-11-13',
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => true,
                    'loan_contract_number' => '1029509',
                    'services_found' => [
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 125130,
                            'evidenceText' => 'Почтовый адрес: 125130, г. Москва, ул. Проезд Старопетровский, д. 7а, строение 25, эт. 3, пом. 8',
                            'sourceFileName' => 'contract.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 121614,
                            'evidenceText' => 'ООО «СК «Ренессанс Жизнь», информация может быть получена по адресу 121614, г. Москва',
                            'sourceFileName' => 'contract.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 1300,
                            'evidenceText' => 'удержать из суммы транша денежные средства в размере 1300 рублей в счет оплаты услуги по программе "Мой доктор онлайн"',
                            'sourceFileName' => 'contract.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'medical',
                            'name' => 'Мой доктор онлайн',
                            'amount' => 1300,
                            'evidenceText' => 'удержать из суммы транша денежные средства в размере 1300 рублей в счет оплаты услуги по программе "Мой доктор онлайн"',
                            'sourceFileName' => 'contract.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.74,
                        ],
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 1779,
                            'evidenceText' => 'удержать из суммы транша денежные средства в размере 1779 рублей в счет оплаты информационно-технологических услуг с применением искусственного интеллекта в юридической сфере',
                            'sourceFileName' => 'contract.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 1800,
                            'evidenceText' => 'удержать из суммы транша денежные средства в размере 1800 рублей в счет оплаты услуги страхования по программе "Мой психолог"',
                            'sourceFileName' => 'contract.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.58,
                        ],
                        [
                            'type' => 'medical',
                            'name' => 'Мой психолог',
                            'amount' => 1800,
                            'evidenceText' => 'удержать из суммы транша денежные средства в размере 1800 рублей в счет оплаты услуги страхования по программе "Мой психолог"',
                            'sourceFileName' => 'contract.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.83,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 254723,
                        'max_possible_refund_amount' => 254723,
                    ],
                    'explanation' => [
                        'Собрана предварительная сумма только по найденным дополнительным услугам.',
                    ],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('4 879 ₽', $payload['domain']['refundable_amount']);
        $this->assertSame(4879, $payload['totals']['strict_refund_amount']);
        $this->assertCount(3, $payload['services_found']);
        $this->assertSame(
            ['Мой психолог', 'Юридическая услуга', 'Мой доктор'],
            array_column($payload['services_found'], 'name')
        );
        $this->assertTrue($payload['manual_review_required']);
        $this->assertContains(
            'Подозрительные OCR-значения и служебные числа исключены из расчёта.',
            $payload['warnings']
        );
    }

    public function test_it_reduces_vitamed_certificate_to_single_license_fee(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Сертификат на лицензионный ключ
ПО для ЭВМ ВитаМед
https://cashmed.ru/login
Количество токенов (полученных): 13600 шт;
Стоимость лицензионного ключа: 6800.00 руб.
Дата оплаты: 26.03.2026

Свидетельство No 2024612050, выданное Федеральной службой по интеллектуальной собственности 27.01.2024.
Реестровая запись в Реестре отечественного ПО No 22192 от 17.04.2024.
Стоимость одной единицы лекарства превышает или равно 10 000 рублей.
Ред.1203 26
TEXT,
            'analysisPayload' => [
                'company' => [
                    'name' => 'Кредитор уточнится после проверки',
                ],
                'contractNumber' => '2024612050',
                'contractDate' => '2024-04-17',
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => false,
                    'loan_contract_number' => null,
                    'services_found' => [
                        [
                            'type' => 'software',
                            'name' => 'Дополнительная услуга',
                            'amount' => 6800,
                            'evidenceText' => 'Стоимость лицензионного ключа: 6800.00 руб.',
                            'sourceFileName' => 'vitamed_certificate.pdf',
                            'sourcePage' => 6,
                            'confidence' => 0.9,
                        ],
                        [
                            'type' => 'software',
                            'name' => 'Дополнительная услуга',
                            'amount' => 6800,
                            'evidenceText' => 'Стоимость лицензионного ключа: 6800.00 руб.',
                            'sourceFileName' => 'vitamed_certificate.pdf',
                            'sourcePage' => 22,
                            'confidence' => 0.9,
                        ],
                        [
                            'type' => 'software',
                            'name' => 'ВитаМед',
                            'amount' => 22192,
                            'evidenceText' => 'Реестровая запись в Реестре отечественного ПО No 22192 от 17.04.2024.',
                            'sourceFileName' => 'vitamed_certificate.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.9,
                        ],
                        [
                            'type' => 'software',
                            'name' => 'ВитаМед',
                            'amount' => 2024,
                            'evidenceText' => 'Свидетельство No 2024612050, выданное Федеральной службой по интеллектуальной собственности 27.01.2024.',
                            'sourceFileName' => 'vitamed_certificate.pdf',
                            'sourcePage' => 9,
                            'confidence' => 0.9,
                        ],
                        [
                            'type' => 'software',
                            'name' => 'Дополнительная услуга',
                            'amount' => 10000,
                            'evidenceText' => 'Стоимость одной единицы лекарства превышает или равно 10 000 рублей.',
                            'sourceFileName' => 'vitamed_certificate.pdf',
                            'sourcePage' => 12,
                            'confidence' => 0.9,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 56642,
                        'max_possible_refund_amount' => 56642,
                    ],
                    'explanation' => [],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertNull($payload['contract_number']);
        $this->assertNull($payload['contract_date']);
        $this->assertSame('6 800 ₽', $payload['domain']['refundable_amount']);
        $this->assertSame(6800, $payload['totals']['strict_refund_amount']);
        $this->assertCount(1, $payload['services_found']);
        $this->assertSame('ВитаМед', $payload['services_found'][0]['name']);
        $this->assertContains(
            'Подозрительные OCR-значения и служебные числа исключены из расчёта.',
            $payload['warnings']
        );
    }

    public function test_it_drops_certificate_address_numbers_instead_of_turning_them_into_refund_amount(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Сертификат «Виртуальная Клиника Забота от Соседа»
ООО «Национальная Юридическая Служба»
Для направления корреспонденции: 127051, г. Москва, а/я 109
Активировать сертификат можно в личном кабинете amulex.ru/lk
TEXT,
            'analysisPayload' => [
                'documentType' => 'SERVICE_CERTIFICATE',
                'company' => [
                    'name' => 'ООО «Национальная Юридическая Служба»',
                    'domain' => 'amulex.ru',
                ],
                'detectedServices' => [
                    [
                        'name' => 'Юридическая услуга',
                        'type' => 'legal',
                        'amount' => 127051,
                        'context' => 'Для направления корреспонденции: 127051, г. Москва, а/я 109',
                    ],
                    [
                        'name' => 'Юридическая услуга',
                        'type' => 'legal',
                        'amount' => 109,
                        'context' => 'Для направления корреспонденции: 127051, г. Москва, а/я 109',
                    ],
                ],
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => false,
                    'loan_contract_number' => null,
                    'services_found' => [
                        [
                            'type' => 'legal',
                            'name' => 'Юридическая услуга',
                            'amount' => 127051,
                            'evidenceText' => 'Для направления корреспонденции: 127051, г. Москва, а/я 109',
                            'source_document_type' => 'service_certificate',
                            'source_file_name' => 'Сертификат.pdf',
                            'confidence' => 0.92,
                        ],
                        [
                            'type' => 'legal',
                            'name' => 'Юридическая услуга',
                            'amount' => 109,
                            'evidenceText' => 'Для направления корреспонденции: 127051, г. Москва, а/я 109',
                            'source_document_type' => 'service_certificate',
                            'source_file_name' => 'Сертификат.pdf',
                            'confidence' => 0.92,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 127160,
                        'max_possible_refund_amount' => 127160,
                    ],
                    'explanation' => [],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertNull($payload['domain']['refundable_amount'] ?? null);
        $this->assertSame(0, $payload['totals']['strict_refund_amount']);
        $this->assertSame(0, $payload['totals']['max_possible_refund_amount']);
        $this->assertSame([], $payload['services_found']);
    }

    public function test_it_ignores_duration_values_and_declined_optional_service_blocks(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Я проинформирован о том, что подписывая заявление на страхование.
Стоимость страховой услуги:5000 рублей
Срок страхования: 90 дней

✔ Я соглашаюсь с получением дополнительной услуги и в целях её получения мною будет оформлено отдельное заявление.
Я отказываюсь от получения дополнительных услуг.
Крайняя дата для отказа от услуги: 22.04.2026

Я проинформирован о том, что вправе подключить услугу «Будь в курсе».
Стоимость услуги: 200 рублей 0 копеек
Я соглашаюсь с получением дополнительной услуги и в целях их получения мною будет оформлено отдельное заявление.
✔ Я отказываюсь от получения дополнительной услуги.
Крайняя дата для отказа от услуги: 22.04.2026
TEXT,
            'analysisPayload' => [
                'company' => [
                    'name' => 'ООО МКК «Финафор»',
                ],
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => true,
                    'loan_contract_number' => null,
                    'services_found' => [
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 5000,
                            'evidenceText' => 'Стоимость страховой услуги:5000 рублей',
                            'confidence' => 0.88,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 90,
                            'evidenceText' => 'Срок страхования: 90 дней',
                            'confidence' => 0.88,
                        ],
                        [
                            'type' => 'service',
                            'name' => 'Дополнительная услуга',
                            'amount' => 200,
                            'evidenceText' => 'Стоимость услуги: 200 рублей 0 копеек ✔ Я отказываюсь от получения дополнительной услуги.',
                            'confidence' => 0.88,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 5290,
                        'max_possible_refund_amount' => 5290,
                    ],
                    'explanation' => [],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame('5 000 ₽', $payload['domain']['refundable_amount']);
        $this->assertSame(5000, $payload['totals']['strict_refund_amount']);
        $this->assertSame(5000, $payload['totals']['max_possible_refund_amount']);
        $this->assertCount(1, $payload['services_found']);
        $this->assertSame('Страхование', $payload['services_found'][0]['name']);
    }

    public function test_it_ignores_insurance_breakdown_subamounts_in_kid_like_text(): void
    {
        $adapter = $this->makeAdapter();

        $response = [
            'rawText' => <<<'TEXT'
Ключевой информационный документ об условиях добровольного страхования.
Стоимость страхования: 5 000.00 рублей, из них:
958 рублей - страховая премия за основные страховые риски.
100 рублей - страховая премия за дополнительные страховые риски.
TEXT,
            'analysisPayload' => [
                'company' => [
                    'name' => 'ООО МКК «Финафор»',
                ],
                'refund_analysis' => [
                    'document_type' => 'loan_bundle_analysis',
                    'loan_contract_found' => true,
                    'loan_contract_number' => null,
                    'services_found' => [
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 5000,
                            'evidenceText' => 'Стоимость страхования: 5 000.00 рублей',
                            'confidence' => 0.88,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 958,
                            'evidenceText' => '958 рублей - страховая премия за основные страховые риски.',
                            'confidence' => 0.81,
                        ],
                        [
                            'type' => 'insurance',
                            'name' => 'Страхование',
                            'amount' => 100,
                            'evidenceText' => '100 рублей - страховая премия за дополнительные страховые риски.',
                            'confidence' => 0.81,
                        ],
                    ],
                    'totals' => [
                        'strict_refund_amount' => 6058,
                        'max_possible_refund_amount' => 6058,
                    ],
                    'explanation' => [],
                    'warnings' => [],
                    'confidence_level' => 'high',
                    'manual_review_required' => false,
                ],
            ],
        ];

        $payload = $adapter->adapt($response);

        $this->assertSame(5000, $payload['totals']['strict_refund_amount']);
        $this->assertSame(5000, $payload['totals']['max_possible_refund_amount']);
        $this->assertCount(1, $payload['services_found']);
        $this->assertSame('Страхование', $payload['services_found'][0]['name']);
    }
}
