<?php

namespace Tests\Feature;

use App\Models\LeadRequest;
use App\Services\PrivateStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LeadRequestFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_submit_lead_request_without_amount_and_with_attachment(): void
    {
        Storage::fake(PrivateStorageService::UPLOADS_DISK);

        $response = $this->from(route('home').'#lead-start')->post(route('lead-request.store'), [
            'service' => 'mfo_overpayment',
            'amount' => '',
            'contact' => '+7 999 123-45-67',
            'comment' => 'Не понимаю, какие услуги подключили по займу и сколько могли списать.',
            'attachment' => UploadedFile::fake()->createWithContent(
                'contract.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор займа)\nendstream\nendobj\n%%EOF"
            ),
            'source_page' => route('service.mfo-overpayment'),
            'return_to' => route('home').'#lead-start',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $response->assertRedirectContains('#lead-start');
        $response->assertSessionHas('lead_request_submitted', true);

        $leadRequest = LeadRequest::query()->firstOrFail();

        $this->assertSame('mfo_overpayment', $leadRequest->service_type);
        $this->assertNull($leadRequest->estimated_amount);
        $this->assertSame('+7 999 123-45-67', $leadRequest->contact_value);
        $this->assertTrue($leadRequest->hasAttachment());
        $this->assertTrue(Storage::disk(PrivateStorageService::UPLOADS_DISK)->exists((string) $leadRequest->attachment_path));
    }
}
