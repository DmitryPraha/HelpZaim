<?php

namespace Tests\Unit;

use App\Services\LegalPhraseLibraryService;
use Tests\TestCase;

class LegalPhraseLibraryServiceTest extends TestCase
{
    public function test_it_resolves_strategy_specific_phrase_blocks(): void
    {
        $payload = (new LegalPhraseLibraryService())->resolve([
            'strategy' => [
                'key' => 'software_access_refund',
            ],
            'recipient_type' => 'partner_service',
            'known_services' => [
                [
                    'key' => 'cashmed_access',
                    'label' => 'cashmed.ru',
                    'category' => 'software_access',
                ],
            ],
        ]);

        $this->assertContains('software_access_optional', $payload['keys']);
        $this->assertContains('partner_service_notice', $payload['keys']);
        $this->assertNotEmpty($payload['blocks']);
        $this->assertStringContainsString('Гражданского кодекса', (string) $payload['closing_intro']);
    }

    public function test_it_adds_brand_specific_phrase_blocks(): void
    {
        $payload = (new LegalPhraseLibraryService())->resolve([
            'strategy' => [
                'key' => 'psych_service_refund',
            ],
            'recipient_type' => 'mfo',
            'pattern_profile' => [
                'brand_key' => 'vivus',
            ],
            'known_services' => [
                [
                    'key' => 'vivus_my_psychologist',
                    'label' => 'Мой психолог',
                    'category' => 'psych_service',
                ],
            ],
        ]);

        $this->assertContains('vivus_brand_notice', $payload['keys']);
    }

    public function test_it_adds_brand_and_service_specific_phrase_blocks(): void
    {
        $payload = (new LegalPhraseLibraryService())->resolve([
            'strategy' => [
                'key' => 'moneyman_health_bundle',
            ],
            'recipient_type' => 'mfo',
            'pattern_profile' => [
                'brand_key' => 'moneyman',
                'service_key' => 'online_doctor',
            ],
            'known_services' => [
                [
                    'key' => 'online_doctor',
                    'label' => 'Онлайн доктор',
                    'category' => 'health_service',
                ],
            ],
        ]);

        $this->assertContains('moneyman_brand_notice', $payload['keys']);
        $this->assertContains('online_doctor_service_notice', $payload['keys']);
    }
}
