<?php

namespace Tests\Unit;

use App\Services\ServiceDirectoryService;
use Tests\TestCase;

class ServiceDirectoryServiceTest extends TestCase
{
    public function test_it_resolves_known_service_entries(): void
    {
        $resolved = (new ServiceDirectoryService())->resolve('cashmed');

        $this->assertSame('cashmed.ru', $resolved['label']);
        $this->assertSame('software_access', $resolved['category']);
    }

    public function test_it_allows_override_values(): void
    {
        $resolved = (new ServiceDirectoryService())->resolve('cashmed', [
            'label' => 'cashmed custom',
        ]);

        $this->assertSame('cashmed custom', $resolved['label']);
        $this->assertSame('software_access', $resolved['category']);
    }
}
