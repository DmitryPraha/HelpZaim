<?php

namespace Tests\Unit;

use App\Models\Upload;
use App\Services\StatementDraftService;
use Tests\TestCase;

class StatementDraftServiceTest extends TestCase
{
    public function test_it_builds_structured_payload_and_renders_statement(): void
    {
        $upload = new Upload(['uuid' => 'test-upload-uuid']);
        $service = new StatementDraftService();

        $analysisPayload = [
            'summary' => 'Найден номер договора и признаки страхования.',
            'contract_number' => '24-03-1158',
            'known_services' => [
                [
                    'key' => 'online_doctor',
                    'label' => 'Онлайн доктор',
                    'category' => 'health_service',
                    'template_strategy' => 'moneyman_health_bundle',
                    'excerpt' => '...',
                    'legal_basis' => [
                        'Отказ от медицинского/информационного сервиса, подключённого вместе с займом',
                    ],
                    'demands' => [
                        'Прекратить предоставление сервиса «Онлайн доктор»',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'recipient_contact_points' => ['Личный кабинет на moneyman.ru'],
                ],
            ],
            'template_strategy' => [
                'key' => 'moneyman_health_bundle',
                'label' => 'Медицинский пакет / health bundle',
                'source' => 'known_service',
            ],
            'matched_brands' => [
                [
                    'key' => 'moneyman',
                    'label' => 'Moneyman',
                    'default_template_strategy' => 'moneyman_health_bundle',
                    'default_recipient_type' => 'mfo',
                    'default_recipient_label' => 'ООО МФК TEST COMPANY',
                    'contact_points' => ['Личный кабинет на moneyman.ru'],
                ],
            ],
            'services' => [
                ['type' => 'insurance', 'label' => 'Страхование', 'excerpt' => '...'],
                ['type' => 'notifications', 'label' => 'Уведомления', 'excerpt' => '...'],
            ],
            'domain' => [
                'recipient_type' => 'mfo',
                'recipient_label' => 'ООО МФК TEST COMPANY',
                'mfo' => 'ООО МФК TEST COMPANY',
                'insurer' => null,
                'recipient_contact_points' => ['Личный кабинет на moneyman.ru'],
                'refundable_amount' => '2 180 ₽',
                'recommended_channel' => 'Направьте заявление в МФО через e-mail',
                'legal_basis' => [
                    'Отказ от навязанной дополнительной услуги и требование возврата уплаченных средств',
                ],
            ],
        ];

        $payload = $service->buildPayload($upload, $analysisPayload);
        $rendered = $service->render($payload);

        $this->assertSame('2026.03.02-draft-v3', $payload['version']);
        $this->assertSame('mfo_service_refund', $payload['template']);
        $this->assertSame('ООО МФК TEST COMPANY', $payload['recipient_label']);
        $this->assertSame('moneyman_health_bundle', $payload['strategy']['key']);
        $this->assertSame('moneyman', $payload['pattern_profile']['brand_key']);
        $this->assertSame('online_doctor', $payload['pattern_profile']['service_key']);
        $this->assertContains('consumer_credit_relations', $payload['legal_phrases']['keys']);
        $this->assertContains('moneyman_brand_notice', $payload['legal_phrases']['keys']);
        $this->assertContains('online_doctor_service_notice', $payload['legal_phrases']['keys']);
        $this->assertNotEmpty($payload['legal_phrases']['blocks']);
        $this->assertContains('Личный кабинет на moneyman.ru', $payload['recipient_meta']['contact_points']);
        $this->assertContains('Личный кабинет на moneyman.ru', $payload['delivery_actions']['where_to_send']);
        $this->assertContains('Копия кредитного договора', $payload['delivery_actions']['what_to_attach']);
        $this->assertStringContainsString('медицинской поддержки', mb_strtolower($payload['sections']['title']));
        $this->assertContains('Онлайн доктор', $payload['sections']['facts']['services']);
        $this->assertContains('Прекратить предоставление сервиса «Онлайн доктор»', $payload['sections']['demands']);
        $this->assertNotEmpty($payload['sections']['demands']);
        $this->assertStringContainsString('ЗАЯВЛЕНИЕ', $rendered);
        $this->assertStringContainsString('2 180 ₽', $rendered);
        $this->assertStringContainsString('test-upload-uuid', $rendered);
    }
}
