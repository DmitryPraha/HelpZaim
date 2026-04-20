<?php

namespace Tests\Unit;

use App\Models\DocumentPackage;
use App\Models\Upload;
use App\Services\DocumentPackageRenderService;
use Tests\TestCase;

class DocumentPackageRenderServiceTest extends TestCase
{
    public function test_it_builds_final_render_payload_with_confirmed_sender_data(): void
    {
        $upload = new Upload([
            'uuid' => 'upload-uuid',
            'draft_payload' => [
                'template' => 'mfo_service_refund',
                'recipient_type' => 'mfo',
                'recipient_label' => 'ООО МФК TEST COMPANY',
                'delivery_channel' => 'Направьте заявление в МФО через e-mail',
                'strategy' => [
                    'key' => 'moneyman_health_bundle',
                    'label' => 'Медицинский пакет / health bundle',
                    'source' => 'known_service',
                ],
                'pattern_profile' => [
                    'brand_key' => 'moneyman',
                    'brand_label' => 'Moneyman',
                    'service_key' => 'online_doctor',
                    'service_label' => 'Онлайн доктор',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МФК TEST COMPANY',
                    'strategy_key' => 'moneyman_health_bundle',
                ],
                'legal_phrases' => [
                    'keys' => ['consumer_credit_relations'],
                    'blocks' => [
                        [
                            'key' => 'consumer_credit_relations',
                            'text' => 'Отношения, возникающие в связи с предоставлением потребительского кредита (займа), регулируются Федеральным законом от 21.12.2013 № 353-ФЗ «О потребительском кредите (займе)».',
                        ],
                    ],
                    'closing_intro' => 'На основании изложенного, руководствуясь положениями Гражданского кодекса РФ, Федерального закона о потребительском кредите (займе) и Закона РФ «О защите прав потребителей»,',
                ],
                'recipient_meta' => [
                    'source' => 'brand_profile',
                    'legal_address' => '121096, г. Москва, ул. Василисы Кожиной, д. 1, офис Д13',
                    'requisites' => 'ОГРН 1117746442670, рег. № 2110177000478',
                    'contact_points' => [
                        'Личный кабинет на moneyman.ru',
                        'Форма обращения на moneyman.ru',
                    ],
                ],
                'sections' => [
                    'header' => [
                        'recipient' => 'ООО МФК TEST COMPANY',
                        'recipient_type_label' => 'МФО',
                        'sender' => '[ФИО заявителя]',
                        'sender_contacts' => '[телефон, e-mail]',
                    ],
                    'title' => 'об отказе от платных сервисов медицинской поддержки и возврате денежных средств',
                    'summary' => 'Найдены дополнительные health-сервисы.',
                    'facts' => [
                        'contract_number' => '24-03-1158',
                        'services' => ['Онлайн доктор', 'Забота о здоровье'],
                        'refundable_amount' => '2 180 ₽',
                    ],
                    'demands' => [
                        'Прекратить предоставление сервиса «Онлайн доктор»',
                        'Вернуть уплаченные денежные средства в размере 2 180 ₽',
                    ],
                    'legal_basis' => [
                        'Отказ от навязанной дополнительной услуги и требование возврата уплаченных средств',
                    ],
                    'attachments' => [
                        'Копия договора',
                    ],
                ],
            ],
        ]);

        $package = new DocumentPackage([
            'sender_name' => 'Иванов Иван Иванович',
            'sender_contacts' => 'ivanov@example.test, +7 900 000-00-00',
            'sender_address' => 'г. Москва, ул. Тестовая, д. 1',
            'sender_identity' => 'Паспорт 1234 567890',
            'sender_postal_code' => '101000',
            'sender_document_series' => '1234',
            'sender_document_number' => '567890',
            'sender_document_issued_by' => 'ОВД Тестового района',
        ]);

        $payload = (new DocumentPackageRenderService())->build($upload, $package);

        $this->assertSame('legal-rf-2026.03-v5', $payload['template_version']);
        $this->assertSame('brand_moneyman_refund', $payload['template_key']);
        $this->assertSame('Иванов Иван Иванович', $payload['parties']['sender_name']);
        $this->assertSame('г. Москва, ул. Тестовая, д. 1', $payload['parties']['sender_address']);
        $this->assertSame('Паспорт 1234 567890', $payload['parties']['sender_identity']);
        $this->assertSame('Иванов Иван Иванович', $payload['sender_profile']['name']);
        $this->assertContains('Документ: Паспорт 1234 567890', $payload['sender_profile']['signature_block']);
        $this->assertContains('Кем выдан: ОВД Тестового района', $payload['sections']['signing']['signature_block']);
        $this->assertSame('ООО МФК TEST COMPANY', $payload['parties']['recipient']);
        $this->assertContains('Личный кабинет на moneyman.ru', $payload['parties']['recipient_contact_points']);
        $this->assertSame('Как отправить заявление', $payload['delivery_guide']['title']);
        $this->assertContains('Копия договора', $payload['delivery_guide']['what_to_attach']);
        $this->assertStringContainsString('24-03-1158', $payload['sections']['intro']);
        $this->assertSame('Заявление в ООО МФК «Мани Мен» о возврате средств за подключённые health-сервисы', $payload['sections']['subject']);
        $this->assertSame('Moneyman', $payload['pattern_profile']['brand_label']);
        $this->assertNotEmpty($payload['sections']['legal_arguments']);
        $this->assertStringContainsString('Гражданского кодекса', $payload['sections']['request_intro']);
        $this->assertContains('Ориентировочная сумма возврата: 2 180 ₽', $payload['sections']['circumstances']);
        $this->assertContains('Точки направления обращения: Личный кабинет на moneyman.ru; Форма обращения на moneyman.ru', $payload['sections']['circumstances']);
    }

    public function test_it_falls_back_to_strategy_template_when_brand_template_is_not_registered(): void
    {
        $upload = new Upload([
            'uuid' => 'upload-uuid',
            'draft_payload' => [
                'template' => 'mfo_service_refund',
                'recipient_type' => 'mfo',
                'recipient_label' => 'ООО МФК TEST COMPANY',
                'delivery_channel' => 'Направьте заявление в МФО через e-mail',
                'strategy' => [
                    'key' => 'score_service_refund',
                    'label' => 'Скоринговый сервис',
                    'source' => 'known_service',
                ],
                'pattern_profile' => [
                    'brand_key' => 'unknown-brand',
                    'brand_label' => 'Unknown',
                    'service_key' => 'score',
                    'service_label' => 'Скоринговый сервис',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МФК TEST COMPANY',
                    'strategy_key' => 'score_service_refund',
                ],
                'sections' => [
                    'header' => [
                        'recipient' => 'ООО МФК TEST COMPANY',
                        'recipient_type_label' => 'МФО',
                        'sender' => '[ФИО заявителя]',
                        'sender_contacts' => '[телефон, e-mail]',
                    ],
                    'title' => 'об отказе от скорингового сервиса',
                    'summary' => 'Найден скоринговый сервис.',
                    'facts' => [
                        'contract_number' => '24-03-1158',
                        'services' => ['EQScorePlus'],
                        'refundable_amount' => '1 100 ₽',
                    ],
                    'demands' => [
                        'Отключить сервис',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги',
                    ],
                    'attachments' => [
                        'Копия договора',
                    ],
                ],
            ],
        ]);

        $package = new DocumentPackage([
            'sender_name' => 'Иванов Иван Иванович',
            'sender_contacts' => 'ivanov@example.test, +7 900 000-00-00',
        ]);

        $payload = (new DocumentPackageRenderService())->build($upload, $package);

        $this->assertSame('score_service_refund', $payload['template_key']);
        $this->assertSame('Заявление о возврате средств за платный скоринговый сервис', $payload['sections']['subject']);
    }

    public function test_it_applies_review_recipient_override_from_directory_selector(): void
    {
        $upload = new Upload([
            'uuid' => 'upload-uuid',
            'draft_payload' => [
                'recipient_type' => 'mfo',
                'recipient_label' => 'ООО МФК TEST COMPANY',
                'delivery_channel' => 'Автоканал',
                'strategy' => [
                    'key' => 'default',
                    'label' => 'Базовый возврат',
                    'source' => 'default',
                ],
                'sections' => [
                    'header' => [
                        'recipient' => 'ООО МФК TEST COMPANY',
                        'recipient_type_label' => 'МФО',
                        'sender' => '[ФИО заявителя]',
                        'sender_contacts' => '[телефон, e-mail]',
                    ],
                    'title' => 'об отказе от дополнительных услуг',
                    'summary' => 'Тестовое summary',
                    'facts' => [
                        'contract_number' => '24-03-1158',
                        'services' => ['Страхование'],
                        'refundable_amount' => '2 180 ₽',
                    ],
                    'demands' => ['Вернуть средства'],
                    'legal_basis' => ['Основание'],
                    'attachments' => ['Копия договора'],
                ],
                'delivery_actions' => [
                    'channel_summary' => 'Автоканал',
                    'where_to_send' => ['Автоканал'],
                    'what_to_attach' => ['Копия договора'],
                    'what_to_duplicate' => [],
                ],
                'recipient_meta' => [
                    'source' => 'brand_profile',
                    'contact_points' => ['Автоканал'],
                ],
            ],
        ]);

        $package = new DocumentPackage([
            'sender_name' => 'Иванов Иван Иванович',
            'sender_contacts' => 'ivanov@example.test',
            'recipient_override_directory_key' => 'partner.ao_kit',
        ]);

        $payload = (new DocumentPackageRenderService())->build($upload, $package);

        $this->assertSame('partner_service', $payload['recipient_type']);
        $this->assertSame('АО «КИТ»', $payload['parties']['recipient']);
        $this->assertSame('Партнёрский сервис', $payload['parties']['recipient_role']);
        $this->assertStringContainsString('АО «КИТ»', $payload['delivery_channel']);
        $this->assertContains('Прямое обращение в АО «КИТ»', $payload['delivery_guide']['where_to_send']);
        $this->assertContains('Продублировать уведомление кредитору по договору займа', $payload['delivery_guide']['what_to_duplicate']);
    }
}
