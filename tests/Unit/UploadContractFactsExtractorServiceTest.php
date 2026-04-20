<?php

namespace Tests\Unit;

use App\Services\UploadContractFactsExtractorService;
use Tests\TestCase;

class UploadContractFactsExtractorServiceTest extends TestCase
{
    public function test_it_extracts_company_contract_number_and_date_from_mfo_contract_text(): void
    {
        $text = <<<'TEXT'
Я, Власова Анастасия Ивановна 11.07.2000 года рождения, паспорт гражданина Российской Федерации
7125000135, код подразделения 720002, выдан УМВД РОССИИ ПО ТЮМЕНСКОЙ ОБЛАСТИ, дата выдачи
16.04.2025 , зарегистрированный по адресу (место нахождения): обл. Тюменская Область, г. г Тюмень, ул. ул
Виктора Тимофеева, д. 10, кв. 141 именуемый(-ая) в дальнейшем «Заемщик» выражает ООО МКК «Финафор»
(ОГРН: 1227700586740, адрес места нахождения: 109380, г. Москва, вн.тер.г. муниципальный округ Люблино, ул.
Чагинская, д. 4 стр. 13, помещ. 9/3, в лице генерального директора Кузнецовой Ольги Михайловны, действующего
на основании Устава, именуемое в дальнейшем «Кредитор», согласие на заключение со мной договора
потребительского займа (далее - Договор) на указанных ниже Индивидуальных условиях договора
потребительского займа.

Договор № 51553721 от «23» марта 2026
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МКК «Финафор»', $result['company_name']);
        $this->assertSame('ООО МКК «Финафор»', $result['recipient_name']);
        $this->assertSame('51553721', $result['contract_number']);
        $this->assertSame('2026-03-23', $result['contract_date']);
        $this->assertNull($result['refundable_amount']);
    }

    public function test_it_extracts_company_date_and_refundable_amount_from_statement_text(): void
    {
        $text = <<<'TEXT'
Заявление о предоставлении дополнительных услуг

Настоящим я, Власова Анастасия Ивановна, подтверждаю, что ознакомлен(на) с условиями предоставления дополнительных услуг,
размещенными на официальном сайте ООО МКК «Финафор» (далее – Компания) по адресу: https://nadodeneg.ru

Стоимость страховой услуги:5000 рублей
Крайняя дата для отказа от услуги: 22.04.2026

Стоимость услуги: 200 рублей 0 копеек

Клиент
Ф.И.О.: Власова Анастасия Ивановна
дата: 23.03.2026
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МКК «Финафор»', $result['company_name']);
        $this->assertSame('ООО МКК «Финафор»', $result['recipient_name']);
        $this->assertNull($result['contract_number']);
        $this->assertSame('2026-03-23', $result['contract_date']);
        $this->assertSame('5 200 ₽', $result['refundable_amount']);
    }

    public function test_it_ignores_credit_limit_full_loan_cost_and_rate_when_point_15_is_not_applicable(): void
    {
        $text = <<<'TEXT'
Индивидуальные условия договора потребительского займа с лимитом кредитования
Договор № 202604170001
ООО МКК «Пример»

Лимит кредитования составляет 30000.00 руб.
Полная стоимость займа составляет 3360.00 руб.
292 процентов годовых.
П.15 Оказываемые услуги, оказываемые кредитором заемщику за отдельную плату и необходимые для заключения договора, их цена или порядок ее определения, а также подтверждение согласия заемщика на их оказание: Не применимо.
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МКК «Пример»', $result['company_name']);
        $this->assertSame('202604170001', $result['contract_number']);
        $this->assertNull($result['refundable_amount']);
    }

    public function test_it_collapses_split_contract_family_and_sums_large_service_amounts(): void
    {
        $text = <<<'TEXT'
Индивидуальные условия договора займа № 38705486-1
г. Москва «24»-Мар-2026 г.
Дополнительные платные услуги подключены в отдельном документе.
Стоимость: 5994 руб.
Стоимость: 8991 руб.
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('38705486', $result['contract_number']);
        $this->assertSame('2026-03-24', $result['contract_date']);
        $this->assertSame('14 985 ₽', $result['refundable_amount']);
    }

    public function test_it_extracts_vivus_contract_header_date_and_total_refund_from_multiple_services(): void
    {
        $text = <<<'TEXT'
Дата принятия заявления к рассмотрению: "26" марта 2026 г.
Индивидуальные условия договора потребительского займа № 9829161077-КЛ-001
г. Москва "26" марта 2026 г.
ООО МКК «СМСФИНАНС»
Дополнительная услуга ООО «ЮНИТИМ» в размере 1779 рублей.
Услуга по программе "Мой психолог" в размере 1800 рублей.
Услуга по программе "Мой доктор онлайн" в размере 1300 рублей.
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МКК «СМСФИНАНС»', $result['company_name']);
        $this->assertSame('9829161077-КЛ-001', $result['contract_number']);
        $this->assertSame('2026-03-26', $result['contract_date']);
        $this->assertSame('4 879 ₽', $result['refundable_amount']);
    }

    public function test_it_prefers_loan_contract_number_and_date_over_insurance_master_contract_for_zaym_online(): void
    {
        $text = <<<'TEXT'
Индивидуальные условия договора потребительского займа № 13-1965543-2026
г. Москва "26" марта 2026 г.
Общество с ограниченной ответственностью Микрокредитная компания «Займ Онлайн»

Заявление на добровольное оформление дополнительной услуги
К генеральному договору страхования от рисков, связанных с использованием банковских карт №03432/232/Г00001/4 от 22.08.2024
АО «АльфаСтрахование»
Стоимость страхования составляет 1200.00 руб.
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МКК «Займ Онлайн»', $result['company_name']);
        $this->assertSame('13-1965543-2026', $result['contract_number']);
        $this->assertSame('2026-03-26', $result['contract_date']);
        $this->assertSame('1 200 ₽', $result['refundable_amount']);
    }

    public function test_it_extracts_reizor_bundle_date_number_and_cashmed_amount(): void
    {
        $text = <<<'TEXT'
Индивидуальные условия договора потребительского займа № КЛ-РР-0003951
Дата формирования документа 25.03.2026
ООО «Микрокредитная компания «Рейзор»

Сертификат
Лицензионный ключ доступа к https://cashmed.ru/login № MmA769c4acf1N9P6TqdrqtGA
Стоимость лицензионного ключа: 6800.00 руб.
Дата оплаты: 26.03.2026
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО «Микрокредитная компания «Рейзор»', $result['company_name']);
        $this->assertSame('КЛ-РР-0003951', $result['contract_number']);
        $this->assertSame('2026-03-25', $result['contract_date']);
        $this->assertSame('6 800 ₽', $result['refundable_amount']);
    }

    public function test_it_extracts_online_doctor_program_amount_from_moneyman_offer(): void
    {
        $text = <<<'TEXT'
Оферта о заключении сублицензионного договора
Лицензиар — ООО "Сириус".
Лицензиат – ООО МФК «Мани Мен».

Приложение № 1 к Оферте о заключении сублицензионного договора
Стоимость предоставления права использования Программы
Наименование и состав Программы
ПЭВМ «Программно-аппаратный комплекс «Электронный доктор»
1390.00
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МФК «Мани Мен»', $result['company_name']);
        $this->assertSame('1 390 ₽', $result['refundable_amount']);
    }

    public function test_it_extracts_only_vitamed_license_cost_without_registry_or_token_noise(): void
    {
        $text = <<<'TEXT'
Сертификат на лицензионный ключ
ПО для ЭВМ ВитаМед
Лицензионный ключ доступа к https://cashmed.ru/login № MmA769c4acf1N9P6TqdrqtGA
Количество токенов (полученных): 13600 шт;
Стоимость лицензионного ключа: 6800.00 руб.
Дата оплаты: 26.03.2026

Свидетельство No 2024612050, выданное Федеральной службой по интеллектуальной собственности 27.01.2024.
Реестровая запись в Реестре отечественного ПО No 22192 от 17.04.2024.
Стоимость одной единицы лекарства превышает или равно 10 000 рублей.
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertNull($result['company_name']);
        $this->assertNull($result['contract_number']);
        $this->assertNull($result['contract_date']);
        $this->assertSame('6 800 ₽', $result['refundable_amount']);
    }

    public function test_it_ignores_registry_date_and_returns_no_refund_for_plain_ecofinance_loan_contract(): void
    {
        $text = <<<'TEXT'
Индивидуальные условия договора потребительского займа
ООО МФК «Экофинанс»
включено в государственный реестр микрофинансовых организаций 13.05.2015

Сумма займа: 41 000 рублей
Общая сумма платежей заемщика: 35 504 рублей
Ежемесячный доход: 15 000 рублей
Условия отказа от дополнительных услуг разъяснены заемщику.
Дополнительные услуги не подключались.
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МФК «Экофинанс»', $result['company_name']);
        $this->assertNull($result['contract_date']);
        $this->assertNull($result['refundable_amount']);
    }

    public function test_it_ignores_law_number_and_keeps_triumvirat_contract_number(): void
    {
        $text = <<<'TEXT'
Индивидуальные условия договора потребительского займа с лимитом кредитования
Договор № 2026032600888948
г. Москва "26" марта 2026 г.
ООО МКК «Триумвират»

Услуга подключена в соответствии с Федеральным законом № 353-ФЗ.
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МКК «Триумвират»', $result['company_name']);
        $this->assertSame('2026032600888948', $result['contract_number']);
        $this->assertSame('2026-03-26', $result['contract_date']);
    }

    public function test_it_prefers_main_mfo_header_over_embedded_insurance_block_in_full_contract_bundle(): void
    {
        $text = <<<'TEXT'
Дата принятия заявления к рассмотрению: "26" марта 2026 г.
Электронная подпись: Подписано простой электронной подписью с использованием номера мобильного телефона:
9829161077
Дата/Время 26.03.2026 / 06:23 / Власова Анастасия Ивановна

Индивидуальные условия договора
потребительского микрозайма с лимитом кредитования

№ 9829161077-КЛ-001
г. Москва "26" марта 2026 г.

ООО МКК «СМСФИНАНС»
регистрационный номер записи о внесении сведений в государственный реестр микрофинансовых организаций

Я поручаю удержать из суммы транша денежные средства в размере 1779 рублей
в счет оплаты информационно-технологических услуг посредством кроссплатформенного приложения
с применением искусственного интеллекта в юридической сфере.

Я поручаю удержать из суммы транша денежные средства в размере 1800 рублей
в счет оплаты услуги страхования по программе "Мой психолог"
в соответствии с Агентским договором №1029509 от 13.11.2025 г.
(заключенного между страхователем - Кредитором и Страховщиком – ООО «СК «Ренессанс Жизнь»)

Я поручаю удержать из суммы транша денежные средства в размере 1300 рублей
в счет оплаты услуги по программе "Мой доктор онлайн".
TEXT;

        $service = new UploadContractFactsExtractorService();
        $result = $service->extract($text);

        $this->assertSame('ООО МКК «СМСФИНАНС»', $result['company_name']);
        $this->assertSame('9829161077-КЛ-001', $result['contract_number']);
        $this->assertSame('2026-03-26', $result['contract_date']);
    }
}
