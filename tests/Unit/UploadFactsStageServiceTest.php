<?php

namespace Tests\Unit;

use App\Models\Upload;
use App\Services\CoolingPeriodCalculator;
use App\Services\RefundableServicesAnalysisService;
use App\Services\UploadPipeline\UploadFactsStageService;
use App\Services\UploadSourceDocumentClassifierService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UploadFactsStageServiceTest extends TestCase
{
    public function test_it_prefers_explicit_license_expiry_date_over_contract_date_for_deadline(): void
    {
        Carbon::setTestNow('2026-04-17 12:00:00');

        $service = new UploadFactsStageService(
            new RefundableServicesAnalysisService(new UploadSourceDocumentClassifierService()),
            new CoolingPeriodCalculator(),
        );

        $upload = new Upload([
            'extracted_text' => <<<'TEXT'
Лицензия: № 2026 26261624921
Территория действия: Российская Федерация.
Стоимость: 8991 руб
Срок действия лицензии: до 23.04.2026

Лицензионное соглашение по пакету Velstar VIP от 25.10.2025.
TEXT,
            'analysis_payload' => [
                'company_name' => 'АО «КИТ»',
                'contract_number' => '38705486',
                'contract_date' => '2025-10-25',
            ],
            'source_documents' => [],
        ]);

        $facts = $service->buildFactsFromPayload(
            is_array($upload->analysis_payload) ? $upload->analysis_payload : [],
            $upload,
            (string) $upload->extracted_text,
        );

        $this->assertSame('2025-10-25', $facts->contractDate);
        $this->assertSame('2026-04-23', $facts->actionDeadlineDate);
        $this->assertSame(6, $facts->coolingDaysLeft);
        $this->assertTrue($facts->coolingPeriodValid);
    }
}
