<?php

namespace Tests\Unit;

use Tests\TestCase;

class RefundGoldenDatasetDefinitionTest extends TestCase
{
    public function test_it_keeps_expected_real_world_cases_in_refund_golden_dataset(): void
    {
        $dataset = require base_path('tests/Fixtures/refund_golden_dataset.php');

        $this->assertIsArray($dataset);
        $this->assertCount(10, $dataset);

        foreach ($dataset as $case) {
            $this->assertIsString($case['case_id'] ?? null);
            $this->assertArrayHasKey('expected_refund_amount', $case);
            $this->assertIsArray($case['expected_services'] ?? null);
            $this->assertIsArray($case['must_include_amounts'] ?? null);
            $this->assertIsArray($case['must_exclude_amounts'] ?? null);
            $this->assertIsArray($case['expected_document_types'] ?? null);
            $this->assertArrayHasKey('expected_paid_services_present', $case);
            $this->assertIsString($case['expected_contract_family'] ?? null);
        }

        $caseIds = array_column($dataset, 'case_id');

        $this->assertContains('individualnie_usloviya.pdf', $caseIds);
        $this->assertContains('dogovor2.pdf', $caseIds);
        $this->assertContains('academic_bundle', $caseIds);
        $this->assertContains('stratosfera_bundle', $caseIds);
        $this->assertContains('vitamed_certificate.pdf', $caseIds);
        $this->assertContains('38705486_additional_service_policy.pdf', $caseIds);
        $this->assertContains('38705486_additional_service_policy-2.pdf', $caseIds);
        $this->assertContains('kid_k_2_10t', $caseIds);
        $this->assertContains('mortgage_bundle_optional_programs', $caseIds);
        $this->assertContains('mfo_voluntary_insurance_statement', $caseIds);
    }
}
