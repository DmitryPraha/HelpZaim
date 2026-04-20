<?php

namespace Tests\Unit;

use App\Services\BrandRefundProfileService;
use App\Services\CoolingPeriodCalculator;
use App\Services\CorpusKnowledgeService;
use App\Services\DomainResolutionService;
use App\Services\DocumentAnalysisService;
use App\Services\TemplateStrategyResolverService;
use DateTimeImmutable;
use Tests\TestCase;

class DocumentAnalysisServiceTest extends TestCase
{
    private DocumentAnalysisService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new DocumentAnalysisService(
            new DomainResolutionService(),
            new BrandRefundProfileService(),
            new TemplateStrategyResolverService(),
            new CorpusKnowledgeService(),
            new CoolingPeriodCalculator()
        );
    }

    public function test_it_extracts_core_entities_from_text(): void
    {
        $result = $this->service->analyze(
            'Договор № 24-03-1158 между ООО МФК TEST COMPANY и заемщиком. '
            .'Сайт обслуживания moneyman.ru. '
            .'Подключены услуги Онлайн доктор 1 490 руб и забота о здоровье 4 990 руб.'
        );

        $payload = $result->toArray();

        $this->assertSame(DocumentAnalysisService::VERSION, $payload['version']);
        $this->assertGreaterThan(0.5, $payload['confidence']);
        $this->assertSame('24-03-1158', $payload['contract_number']);
        $this->assertContains('ООО МФК TEST COMPANY', $payload['organizations']);
        $this->assertContains('1 490 ₽', $payload['amounts']);
        $this->assertContains('Moneyman', $payload['known_sites']);
        $this->assertContains('Moneyman', array_column($payload['matched_brands'], 'label'));
        $this->assertContains('Онлайн доктор', array_column($payload['known_services'], 'label'));
        $this->assertTrue($payload['signals']['has_known_site']);
        $this->assertTrue($payload['signals']['has_brand_profile']);
        $this->assertTrue($payload['signals']['has_known_service']);
        $this->assertNotEmpty($payload['known_services']);
        $this->assertArrayHasKey('cooling_period_days_left', $payload);
        $this->assertArrayHasKey('cooling_period_valid', $payload);
        $this->assertSame('moneyman_health_bundle', $payload['template_strategy']['key']);
        $this->assertNotEmpty($payload['summary']);
        $this->assertSame('mfo', $payload['domain']['recipient_type']);
        $this->assertContains('Личный кабинет на moneyman.ru', $payload['domain']['recipient_contact_points']);
        $this->assertSame('6 480 ₽', $payload['domain']['refundable_amount']);
    }

    public function test_it_resolves_partner_service_recipient_and_software_strategy(): void
    {
        $result = $this->service->analyze(
            'Договор № ЦТ26-0014576 между ООО МКК «ЦЕНТАВР» и заемщиком. '
            .'Подключён лицензионный ключ доступа к https://cashmed.ru стоимостью 9 200 руб.'
        );

        $payload = $result->toArray();

        $this->assertContains('ЦЕНТАВР', array_column($payload['matched_brands'], 'label'));
        $this->assertContains('cashmed.ru', array_column($payload['known_services'], 'label'));
        $this->assertSame('software_access_refund', $payload['template_strategy']['key']);
        $this->assertSame('partner_service', $payload['domain']['recipient_type']);
        $this->assertSame('cashmed.ru', $payload['domain']['recipient_label']);
        $this->assertContains('Сайт сервиса cashmed.ru', $payload['domain']['recipient_contact_points']);
        $this->assertSame('9 200 ₽', $payload['domain']['refundable_amount']);
    }

    public function test_it_prefers_legal_entity_and_detected_email_for_webzaim_case(): void
    {
        $result = $this->service->analyze(
            'Общество с ограниченной ответственностью Микрокредитная компания «Академическая» '
            .'(ОГРН 1195476007605, ИНН 5407973316), именуемое в дальнейшем Займодавец. '
            .'https://web-zaim.ru/, E-mail: info@web-zaim.ru. '
            .'Я согласен на оказание услуги по подключению к Программе коллективного добровольного страхования. '
            .'Стоимость составляет 500 рублей. '
            .'Стоимость составляет 500 рублей. '
            .'Стоимость составляет 1900 рублей согласно Тарифу «Телемедицина». '
            .'Стоимость составляет 1800 рублей согласно Тарифного плана «Юрист Лайт».'
        );

        $payload = $result->toArray();

        $this->assertContains('Web-zaim', $payload['known_sites']);
        $this->assertSame('mfo', $payload['domain']['recipient_type']);
        $this->assertSame('ООО МКК «Академическая»', $payload['domain']['recipient_label']);
        $this->assertContains('info@web-zaim.ru', $payload['domain']['detected_emails']);
        $this->assertContains('E-mail: info@web-zaim.ru', $payload['domain']['recipient_contact_points']);
        $this->assertStringContainsString('info@web-zaim.ru', $payload['domain']['recommended_channel']);
        $this->assertNotNull($payload['domain']['refundable_amount']);
    }

    public function test_it_calculates_cooling_period_from_contract_date(): void
    {
        $contractDate = (new DateTimeImmutable())->modify('-10 days');
        $dateString = $contractDate->format('d.m.Y');

        $result = $this->service->analyze(
            'Индивидуальные условия договора займа № 26100508027 от '.$dateString.'. '
            .'Заемщик подключил страховую услугу стоимостью 500 руб.'
        );

        $payload = $result->toArray();

        $this->assertSame($contractDate->format('Y-m-d'), $payload['contract_date']);
        $this->assertSame(20, $payload['cooling_period_days_left']);
        $this->assertTrue($payload['cooling_period_valid']);
    }

    public function test_it_prefers_vivus_header_number_date_and_official_email(): void
    {
        $result = $this->service->analyze(
            'ООО МКК «СМСФИНАНС». E-mail: info@vivus.ru. poppett@mail.ru. '
            .'Дата принятия заявления к рассмотрению: "26" марта 2026 г. '
            .'Индивидуальные условия договора потребительского займа № 9829161077-КЛ-001. '
            .'г. Москва "26" марта 2026 г. '
            .'Услуга по программе "Мой психолог" в размере 1800 рублей.'
        );

        $payload = $result->toArray();

        $this->assertSame('9829161077-КЛ-001', $payload['contract_number']);
        $this->assertSame('2026-03-26', $payload['contract_date']);
        $this->assertContains('info@vivus.ru', $payload['domain']['detected_emails']);
        $this->assertSame('ООО МКК «СМСФИНАНС»', $payload['domain']['recipient_label']);
    }

    public function test_it_collapses_split_contract_number_family_for_bundle_cases(): void
    {
        $result = $this->service->analyze(
            'Индивидуальные условия договора займа № 38705486-1 от 24-Мар-2026. '
            .'Дополнительные условия. Договор № 38705486-2. '
            .'Договор № 38705486-3. Договор № 38705486-4.'
        );

        $payload = $result->toArray();

        $this->assertSame('38705486', $payload['contract_number']);
        $this->assertSame('2026-03-24', $payload['contract_date']);
    }

    public function test_it_uses_zaym_online_lender_profile_and_service_amount_from_separate_policy(): void
    {
        $result = $this->service->analyze(
            'Индивидуальные условия договора потребительского займа № 13-1965543-2026. '
            .'г. Москва "26" марта 2026 г. '
            .'Общество с ограниченной ответственностью Микрокредитная компания «Займ Онлайн». '
            .'payps.ru. '
            .'Заявление на добровольное оформление дополнительной услуги. '
            .'К генеральному договору страхования №03432/232/Г00001/4 от 22.08.2024. '
            .'АО «АльфаСтрахование». Стоимость страхования составляет 1200.00 руб. '
            .'https://www.alfastrah.ru/docs/rules_clients_financial_org.pdf'
        );

        $payload = $result->toArray();
        $contacts = implode(' | ', $payload['domain']['recipient_contact_points'] ?? []);

        $this->assertSame('13-1965543-2026', $payload['contract_number']);
        $this->assertSame('2026-03-26', $payload['contract_date']);
        $this->assertSame('ООО МКК «Займ Онлайн»', $payload['domain']['recipient_label']);
        $this->assertSame('1 200 ₽', $payload['domain']['refundable_amount']);
        $this->assertStringContainsString('payps.ru', $contacts);
        $this->assertStringNotContainsString('alfastrah.ru', $contacts);
    }

    public function test_it_uses_reizor_lender_profile_and_cashmed_amount_without_moneyman_leakage(): void
    {
        $result = $this->service->analyze(
            'Индивидуальные условия договора потребительского займа № КЛ-РР-0003951. '
            .'25.03.2026. ООО «Микрокредитная компания «Рейзор». '
            .'https://reizor.ru/. '
            .'Сертификат. Лицензионный ключ доступа к https://cashmed.ru/login № MmA769c4acf1N9P6TqdrqtGA. '
            .'Количество токенов (полученных): 13600 шт. '
            .'Стоимость лицензионного ключа: 6800.00 руб. '
            .'Дата оплаты: 26.03.2026. ВитаМед.'
        );

        $payload = $result->toArray();
        $contacts = implode(' | ', $payload['domain']['recipient_contact_points'] ?? []);

        $this->assertSame('КЛ-РР-0003951', $payload['contract_number']);
        $this->assertSame('ООО «Микрокредитная компания «Рейзор»', $payload['domain']['recipient_label']);
        $this->assertSame('6 800 ₽', $payload['domain']['refundable_amount']);
        $this->assertNotContains('13 600 ₽', $payload['amounts']);
        $this->assertStringContainsString('reizor.ru', $contacts);
        $this->assertStringNotContainsString('moneyman', mb_strtolower($contacts, 'UTF-8'));
        $this->assertStringNotContainsString('tcpdf.org', mb_strtolower($contacts, 'UTF-8'));
    }

    public function test_it_keeps_triumvirat_contract_number_and_official_contacts(): void
    {
        $result = $this->service->analyze(
            'Заявление об установлении суммы транша. Договор № 2026032600888948. '
            .'Индивидуальные условия договора потребительского займа с лимитом кредитования. '
            .'г. Москва "26" марта 2026 г. ООО МКК «Триумвират». '
            .'E-mail: office@privsosed.ru. E-mail: ce@privsosed.ru. https://privsosed.ru/. https://triymvirat.ru/. '
            .'Федеральный закон № 353-ФЗ. '
            .'Сертификат. Виртуальная Клиника Забота от Соседа. https://amulex.ru/lk.'
        );

        $payload = $result->toArray();
        $contacts = implode(' | ', $payload['domain']['recipient_contact_points'] ?? []);

        $this->assertSame('2026032600888948', $payload['contract_number']);
        $this->assertSame('2026-03-26', $payload['contract_date']);
        $this->assertSame('ООО МКК «Триумвират»', $payload['domain']['recipient_label']);
        $this->assertStringContainsString('office@privsosed.ru', $contacts);
        $this->assertStringContainsString('ce@privsosed.ru', $contacts);
        $this->assertStringNotContainsString('amulex.ru/lk', $contacts);
    }

    public function test_it_prefers_kit_partner_service_and_package_amounts_for_38705486_bundle(): void
    {
        $result = $this->service->analyze(
            'Индивидуальные условия договора займа № 38705486-1 от 24.03.2026. '
            .'Полная стоимость займа 29058.63 руб. П.15 Не применимо. '
            .'Договор № 38705486-2. Полная стоимость займа 29058.63 руб. '
            .'Договор № 38705486-3. Полная стоимость займа 29058.63 руб. '
            .'Договор № 38705486-4. Полная стоимость займа 27092.32 руб. '
            .'АО «КИТ». Пакет: Velstar VIP. Стоимость: 8991 руб. '
            .'clickservice.com/cabinet Пакет: Стандарт. Стоимость: 5994 руб.'
        );

        $payload = $result->toArray();

        $this->assertSame('38705486', $payload['contract_number']);
        $this->assertSame('partner_service', $payload['domain']['recipient_type']);
        $this->assertSame('АО «КИТ»', $payload['domain']['recipient_label']);
        $this->assertSame('14 985 ₽', $payload['domain']['refundable_amount']);
        $this->assertNotContains('29058.63 ₽', $payload['amounts']);
        $this->assertNotContains('27092.32 ₽', $payload['amounts']);
        $this->assertContains('8 991 ₽', $payload['amounts']);
        $this->assertContains('5 994 ₽', $payload['amounts']);
    }

    public function test_it_does_not_treat_plain_loan_contract_amounts_as_services_when_point_15_is_not_applicable(): void
    {
        $result = $this->service->analyze(
            'Индивидуальные условия договора потребительского займа № 38705486-2 от 24.03.2026. '
            .'ООО МКК «Мартин». '
            .'Сумма займа или лимит кредитования и порядок его изменения: 15 000.00 рублей. '
            .'Проценты, применяемые для расчета суммы задолженности за пользование займом, будут начисляться по ставке 292.000% процентов годовых. '
            .'Общая сумма платежей заемщика в течение срока действия договора займа: 29058.63 руб. '
            .'График платежей: 1. 08.04.2026 2 421.55 621.55 1 800.00. '
            .'15 Оказываемые услуги (выполняемые работы, реализуемые товары) кредитором заемщику за отдельную плату и необходимые для заключения договора потребительского кредита (займа), их цена или порядок ее определения, а также подтверждение согласия заемщика на их оказание: Не применимо.'
        );

        $payload = $result->toArray();

        $this->assertNull($payload['domain']['refundable_amount'] ?? null);
        $this->assertSame([], $payload['services']);
        $this->assertSame([], $payload['known_services']);
        $this->assertNotContains('29 058.63 ₽', $payload['amounts']);
        $this->assertNotContains('15 000 ₽', $payload['amounts']);
    }

    public function test_it_uses_learned_services_from_corpus_file(): void
    {
        $path = base_path('storage/app/private/knowledge/refund_corpus.json');
        $original = is_file($path) ? (string) file_get_contents($path) : null;

        $fixture = [
            'generated_at' => now()->toIso8601String(),
            'source_path' => 'test',
            'files' => [],
            'brands' => [],
            'learned_services' => [
                [
                    'key' => 'learned_yunitim',
                    'label' => 'ЮНИТИМ',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['юнитим', 'ооо юнитим'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'legal_basis' => ['Отказ от дополнительной платной услуги, подключённой вместе с займом'],
                ],
            ],
        ];

        file_put_contents($path, json_encode($fixture, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        try {
            $result = $this->service->analyze(
                'ООО МКК «СМСФИНАНС». Дополнительная услуга ООО «ЮНИТИМ» в размере 1779 рублей.'
            );

            $payload = $result->toArray();

            $this->assertContains('ЮНИТИМ', array_column($payload['known_services'], 'label'));
        } finally {
            if ($original !== null) {
                file_put_contents($path, $original);
            }
        }
    }
}
