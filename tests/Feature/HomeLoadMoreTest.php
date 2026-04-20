<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomeLoadMoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_more_endpoint_returns_case_cards_chunk(): void
    {
        $response = $this->getJson('/home/more/cases?offset=0&limit=3');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'html',
                'next_offset',
                'has_more',
            ]);

        $this->assertNotSame('', trim((string) $response->json('html')));
        $this->assertStringContainsString('Открыть кейс', (string) $response->json('html'));
    }

    public function test_home_more_endpoint_returns_article_cards_chunk(): void
    {
        $response = $this->getJson('/home/more/articles?offset=0&limit=3');

        $response
            ->assertOk()
            ->assertJsonStructure([
                'html',
                'next_offset',
                'has_more',
            ]);

        $this->assertNotSame('', trim((string) $response->json('html')));
        $this->assertStringContainsString('Читать статью', (string) $response->json('html'));
    }
}
