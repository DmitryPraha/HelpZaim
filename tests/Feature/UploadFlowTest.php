<?php

namespace Tests\Feature;

use App\Services\PrivateStorageService;
use App\Models\Upload;
use App\Services\DocumentAnalysisService;
use App\Services\ImageOcrService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class UploadFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_upload_a_contract_and_is_redirected_to_status_page(): void
    {
        $response = $this->post(route('upload.store'), [
            'document' => UploadedFile::fake()->createWithContent(
                'contract.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № 24-03-1158)\n(ООО МФК TEST COMPANY)\n(Страховой пакет 1490 руб)\n(Услуга уведомлений 690 руб)\nendstream\nendobj\n%%EOF"
            ),
            'email' => 'user@example.test',
            'contract_number' => '24-03-1158',
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->first();
        $location = $response->headers->get('Location');
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
        $accessToken = $query['access'] ?? null;

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');

        $this->assertNotNull($upload);
        $this->assertIsString($accessToken);
        $this->assertNotEmpty($accessToken);
        $this->assertNotNull($upload->access_token_hash);
        $this->assertNotNull($upload->access_token_issued_at);
        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertNotEmpty($upload->extracted_text);
        $this->assertNull($upload->reason);
        $this->assertIsArray($upload->analysis_payload);
        $this->assertSame(DocumentAnalysisService::VERSION, $upload->analysis_version);
        $this->assertGreaterThan(0.5, $upload->analysis_confidence);
        $this->assertSame('24-03-1158', $upload->analysis_payload['contract_number']);
        $this->assertSame('text_layer', $upload->analysis_payload['analysis_source']);
        $this->assertSame(0, $upload->analysis_payload['ocr_page_count']);
        $this->assertIsArray($upload->analysis_payload['amounts']);
        $this->assertTrue($upload->analysis_payload['signals']['has_insurance']);
        $this->assertSame('mfo', $upload->analysis_payload['domain']['recipient_type']);
        $this->assertSame('2 180 ₽', $upload->analysis_payload['domain']['refundable_amount']);
        $this->assertSame(PrivateStorageService::UPLOADS_DISK, $upload->disk);
        $this->assertTrue(Storage::disk($upload->disk)->exists($upload->path));

        session()->flush();

        $this->get(route('upload.show', $upload->uuid))
            ->assertForbidden();

        $statusResponse = $this->get(route('upload.show', [
            'uuid' => $upload->uuid,
            'access' => $accessToken,
        ]));

        $statusResponse->assertOk();
        $statusResponse->assertHeader('Referrer-Policy', 'no-referrer');
        $this->assertStringContainsString('no-store', (string) $statusResponse->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', (string) $statusResponse->headers->get('Cache-Control'));
        $statusResponse->assertSee('По этим документам можно вернуть');
        $statusResponse->assertSee('Написать мне');

        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_nothing_found_status_page_uses_result_template_layout(): void
    {
        $response = $this->post(route('upload.store'), [
            'document' => UploadedFile::fake()->createWithContent(
                'contract.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № NF-2026)\n(ООО МКК TEST COMPANY)\n(Оказываемые услуги за отдельную плату: Не применимо)\n(Договор займа не связан с заключением других договоров)\nendstream\nendobj\n%%EOF"
            ),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->firstOrFail();
        $location = $response->headers->get('Location');
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
        $accessToken = $query['access'] ?? null;

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');
        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertIsString($accessToken);
        $this->assertNotEmpty($accessToken);

        $statusResponse = $this->get(route('upload.show', [
            'uuid' => $upload->uuid,
            'access' => $accessToken,
        ]));

        $statusResponse->assertOk();
        $statusResponse->assertSee('result-template-card', false);
        $statusResponse->assertDontSee('result-compact-card', false);
        $statusResponse->assertSee('Если сумма не нашлась автоматически');

        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_guest_access_token_expires_after_ttl(): void
    {
        config()->set('security.upload_access.ttl_minutes', 5);
        config()->set('security.upload_access.rotate_after_minutes', 2);

        $response = $this->post(route('upload.store'), [
            'document' => UploadedFile::fake()->createWithContent(
                'contract.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № 24-03-9999)\n(ООО МФК TEST COMPANY)\nendstream\nendobj\n%%EOF"
            ),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->firstOrFail();
        $location = $response->headers->get('Location');
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);
        $accessToken = $query['access'] ?? null;

        $this->assertIsString($accessToken);
        $this->assertNotEmpty($accessToken);

        $upload->forceFill([
            'access_token_issued_at' => now()->subMinutes(6),
        ])->save();

        session()->flush();

        $this->get(route('upload.show', [
            'uuid' => $upload->uuid,
            'access' => $accessToken,
        ]))->assertForbidden();

        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_pipeline_processes_image_upload_through_ocr_and_builds_draft(): void
    {
        $this->mock(ImageOcrService::class, function ($mock): void {
            $mock->shouldReceive('extract')
                ->once()
                ->andReturn('Договор № IMG-2026 между ООО МФК TEST COMPANY. Страховой пакет 3 500 руб и услуга уведомлений 500 руб.');
        });

        $response = $this->post(route('upload.store'), [
            'document' => UploadedFile::fake()->image('scan.png'),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->first();
        $location = $response->headers->get('Location');
        parse_str((string) parse_url((string) $location, PHP_URL_QUERY), $query);

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');

        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertNotEmpty($query['access'] ?? null);
        $this->assertStringContainsString('IMG-2026', $upload->extracted_text);
        $this->assertNull($upload->reason);
        $this->assertSame('IMG-2026', $upload->analysis_payload['contract_number']);
        $this->assertSame('ocr', $upload->analysis_payload['analysis_source']);
        $this->assertSame(1, $upload->analysis_payload['ocr_page_count']);
        $this->assertSame('4 000 ₽', $upload->analysis_payload['domain']['refundable_amount']);
        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_pipeline_processes_jpg_upload_through_ocr_and_builds_draft(): void
    {
        $this->mock(ImageOcrService::class, function ($mock): void {
            $mock->shouldReceive('extract')
                ->once()
                ->andReturn('Договор № JPG-2026 между ООО МФК TEST COMPANY. Страховой пакет 1 490 руб и услуга уведомлений 690 руб.');
        });

        $response = $this->post(route('upload.store'), [
            'document' => UploadedFile::fake()->image('scan.jpg'),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->firstOrFail();

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');
        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertSame('JPG-2026', $upload->analysis_payload['contract_number']);
        $this->assertSame('ocr', $upload->analysis_payload['analysis_source']);
        $this->assertSame(1, $upload->analysis_payload['ocr_page_count']);
        $this->assertSame('2 180 ₽', $upload->analysis_payload['domain']['refundable_amount']);

        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_guest_can_upload_docx_contract_and_analysis_completes(): void
    {
        $response = $this->post(route('upload.store'), [
            'document' => $this->makeOfficeUpload('docx', "Договор № DOCX-2026\nООО МФК TEST COMPANY\nСтраховой пакет 1490 руб\nУслуга уведомлений 690 руб"),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->firstOrFail();

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');
        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertSame('DOCX-2026', $upload->analysis_payload['contract_number']);
        $this->assertSame('2 180 ₽', $upload->analysis_payload['domain']['refundable_amount']);

        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_guest_can_upload_doc_contract_and_analysis_completes(): void
    {
        $response = $this->post(route('upload.store'), [
            'document' => $this->makeOfficeUpload('doc', "Договор № DOC-2026\nООО МФК TEST COMPANY\nСтраховой пакет 1490 руб\nУслуга уведомлений 690 руб"),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->firstOrFail();

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');
        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertSame('DOC-2026', $upload->analysis_payload['contract_number']);
        $this->assertSame('2 180 ₽', $upload->analysis_payload['domain']['refundable_amount']);

        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_guest_can_upload_two_contract_files_for_one_loan(): void
    {
        $response = $this->post(route('upload.store'), [
            'documents' => [
                UploadedFile::fake()->createWithContent(
                    'contract-part-1.pdf',
                    "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № 24-03-7777)\n(ООО МФК TEST COMPANY)\n(Страховой пакет 1490 руб)\nendstream\nendobj\n%%EOF"
                ),
                UploadedFile::fake()->createWithContent(
                    'contract-part-2.pdf',
                    "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Услуга уведомлений 690 руб)\n(Дополнительные услуги по договору займа)\nendstream\nendobj\n%%EOF"
                ),
            ],
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->firstOrFail();

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');
        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertCount(2, $upload->sourceDocuments());
        $this->assertSame('24-03-7777', $upload->analysis_payload['contract_number']);
        $this->assertSame('2 180 ₽', $upload->analysis_payload['domain']['refundable_amount']);
        $this->assertStringContainsString('contract-part-1.pdf', (string) $upload->extracted_text);
        $this->assertStringContainsString('contract-part-2.pdf', (string) $upload->extracted_text);

        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_guest_can_upload_more_than_five_documents_in_one_request(): void
    {
        $documents = [
            UploadedFile::fake()->createWithContent(
                'contract-part-1.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № 24-03-8888)\n(ООО МФК TEST COMPANY)\nendstream\nendobj\n%%EOF"
            ),
        ];

        for ($index = 2; $index <= 6; $index++) {
            $documents[] = UploadedFile::fake()->createWithContent(
                "contract-part-{$index}.pdf",
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Дополнительные услуги {$index})\n(Услуга {$index} 100 руб)\nendstream\nendobj\n%%EOF"
            );
        }

        $response = $this->post(route('upload.store'), [
            'documents' => $documents,
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->firstOrFail();

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');
        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertCount(6, $upload->sourceDocuments());

        Storage::disk($upload->disk)->deleteDirectory(dirname($upload->path));
    }

    public function test_upload_rejects_more_than_maximum_documents_with_friendly_message(): void
    {
        $documents = [];
        for ($index = 1; $index <= 21; $index++) {
            $documents[] = UploadedFile::fake()->createWithContent(
                "contract-part-{$index}.pdf",
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № 24-03-9999)\nendstream\nendobj\n%%EOF"
            );
        }

        $response = $this->from(route('check.index'))->post(route('upload.store'), [
            'documents' => $documents,
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $response->assertRedirect(route('check.index'));
        $response->assertSessionHasErrors([
            'documents' => 'Можно загрузить не больше 20 файлов за один раз.',
        ]);
        $this->assertSame(0, Upload::query()->count());
    }

    public function test_upload_requires_explicit_personal_data_consent(): void
    {
        $response = $this->from(route('check.index'))->post(route('upload.store'), [
            'document' => UploadedFile::fake()->createWithContent(
                'contract.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № 24-03-5555)\nendstream\nendobj\n%%EOF"
            ),
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $response->assertRedirect(route('check.index'));
        $response->assertSessionHasErrors('consent_personal_data');
    }

    public function test_upload_shows_friendly_message_when_php_rejects_oversize_file(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'helpzaim_oversize_');
        file_put_contents($path, 'oversize');

        $response = $this->from(route('check.index'))->post(route('upload.store'), [
            'document' => new UploadedFile(
                $path,
                'too-big.png',
                'image/png',
                UPLOAD_ERR_INI_SIZE,
                true
            ),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $response->assertRedirect(route('check.index'));
        $response->assertSessionHasErrors([
            'document' => 'Не удалось загрузить документ. Проверьте размер файла и попробуйте снова.',
        ]);
        $this->assertSame(0, Upload::query()->count());
    }

    public function test_upload_honeypot_blocks_bot_submission(): void
    {
        $response = $this->from(route('check.index'))->post(route('upload.store'), [
            'document' => UploadedFile::fake()->createWithContent(
                'contract.pdf',
                "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № 24-03-6666)\nendstream\nendobj\n%%EOF"
            ),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => 'https://spam.example.test',
        ]);

        $response->assertRedirect(route('check.index'));
        $response->assertSessionHasErrors('document');
        $this->assertSame(0, Upload::query()->count());
    }

    private function makeOfficeUpload(string $format, string $text): UploadedFile
    {
        $txtPath = tempnam(sys_get_temp_dir(), 'helpzaim_office_source_');
        $outputPath = sys_get_temp_dir().'/helpzaim_office_'.bin2hex(random_bytes(6)).'.'.$format;

        file_put_contents($txtPath, $text);

        $process = new Process([
            'textutil',
            '-convert',
            $format,
            '-output',
            $outputPath,
            $txtPath,
        ]);
        $process->run();

        if (! $process->isSuccessful() || ! is_file($outputPath)) {
            $this->markTestSkipped('textutil is unavailable for office-document upload test.');
        }

        @unlink($txtPath);

        $mime = $format === 'docx'
            ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
            : 'application/msword';

        return new UploadedFile($outputPath, 'contract.'.$format, $mime, null, true);
    }
}
