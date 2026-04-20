<?php

namespace Tests\Unit;

use App\Models\Upload;
use App\Services\DocumentAnalysisService;
use App\Services\UploadCustomerEstimateService;
use Tests\TestCase;

class OcrQualityRegressionTest extends TestCase
{
    public function test_single_mfo_contract_fixture_keeps_refundable_amount_detection(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/contracts/mfo_single_contract.txt'));
        $this->assertIsString($text);

        $analysis = app(DocumentAnalysisService::class)->analyze($text);

        $upload = new Upload([
            'status' => Upload::STATUS_COMPLETED,
            'extracted_text' => $text,
            'analysis_payload' => $analysis->toArray(),
            'source_documents' => [[
                'disk' => 'private_uploads',
                'path' => 'uploads/testing/mfo-contract.pdf',
                'mime' => 'application/pdf',
                'original_name' => 'contract.pdf',
                'size' => strlen($text),
                'role_key' => 'loan_contract',
                'role_label' => 'Договор займа',
                'source_archive' => null,
            ]],
        ]);

        $estimate = app(UploadCustomerEstimateService::class)->estimate($upload);

        $this->assertSame('mfo', $estimate['product_type']);
        $this->assertSame('2 180 ₽', $estimate['refund_amount']);
        $this->assertSame(2180, $estimate['refund_amount_value']);
    }

    public function test_mortgage_fixture_keeps_optional_program_detection(): void
    {
        $text = file_get_contents(base_path('tests/Fixtures/contracts/mortgage_bundle_sample.txt'));
        $this->assertIsString($text);

        $analysis = app(DocumentAnalysisService::class)->analyze($text);

        $upload = new Upload([
            'status' => Upload::STATUS_COMPLETED,
            'extracted_text' => $text,
            'analysis_payload' => $analysis->toArray(),
            'source_documents' => [[
                'disk' => 'private_uploads',
                'path' => 'uploads/testing/mortgage-contract.pdf',
                'mime' => 'application/pdf',
                'original_name' => '643377574_10020510003_IUPS_Власова.pdf',
                'size' => 1000,
                'role_key' => 'mortgage_contract',
                'role_label' => 'Договор ипотеки',
                'source_archive' => 'mortgage-docs.zip',
            ], [
                'disk' => 'private_uploads',
                'path' => 'uploads/testing/add-services.pdf',
                'mime' => 'application/pdf',
                'original_name' => 'Власова_Заявление о предоставлении дополнительных услуг.pdf',
                'size' => 1000,
                'role_key' => 'add_services_application',
                'role_label' => 'Заявление на допуслуги',
                'source_archive' => 'mortgage-docs.zip',
            ]],
        ]);

        $estimate = app(UploadCustomerEstimateService::class)->estimate($upload);

        $this->assertSame('mortgage', $estimate['product_type']);
        $this->assertSame(849933, $estimate['refund_amount_value']);
        $this->assertSame(4, $estimate['services_count']);
        $labels = implode(' | ', array_column($estimate['services'], 'label'));
        $this->assertStringContainsString('Расширенный полис', $labels);
        $this->assertStringContainsString('Будь здоров', $labels);
        $this->assertStringContainsString('АльфаЗащитник', $labels);
        $this->assertStringContainsString('Забота о здоровье', $labels);
    }
}
