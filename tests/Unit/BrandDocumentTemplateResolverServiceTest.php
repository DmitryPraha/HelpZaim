<?php

namespace Tests\Unit;

use App\Services\BrandDocumentTemplateResolverService;
use Tests\TestCase;

class BrandDocumentTemplateResolverServiceTest extends TestCase
{
    public function test_it_resolves_registered_brand_templates(): void
    {
        $resolver = new BrandDocumentTemplateResolverService();

        $this->assertNotNull($resolver->resolve('moneyman'));
        $this->assertNotNull($resolver->resolve('bistrodengi'));
        $this->assertNotNull($resolver->resolve('smsfinance'));
        $this->assertNotNull($resolver->resolve('zaymigo'));
        $this->assertNotNull($resolver->resolve('webzaim'));
        $this->assertNotNull($resolver->resolve('brokton'));
        $this->assertNotNull($resolver->resolve('vivus'));
        $this->assertNotNull($resolver->resolve('centavr'));
        $this->assertNotNull($resolver->resolve('veritas'));
        $this->assertNotNull($resolver->resolve('luna'));
        $this->assertNotNull($resolver->resolve('kit'));
    }

    public function test_it_returns_null_for_unknown_brand(): void
    {
        $this->assertNull((new BrandDocumentTemplateResolverService())->resolve('unknown-brand'));
    }
}
