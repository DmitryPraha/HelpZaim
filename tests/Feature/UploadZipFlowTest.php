<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Services\PrivateStorageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class UploadZipFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_upload_zip_archive_and_system_unpacks_documents_for_analysis(): void
    {
        $zipPath = sys_get_temp_dir().'/helpzaim_zip_'.bin2hex(random_bytes(6)).'.zip';
        $zip = new ZipArchive();
        $opened = $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        $this->assertTrue($opened === true, 'Unable to create test ZIP archive.');

        $zip->addFromString(
            '643377574_10020510003_IUPS_Власова.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Индивидуальные условия ипотечного кредита)\n(Договор № 10020510003)\n(АО «АЛЬФА-БАНК»)\nendstream\nendobj\n%%EOF"
        );
        $zip->addFromString(
            'Власова_Заявление о предоставлении дополнительных услуг.pdf',
            "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Сумма платежа: 789933.82 руб., назначение платежа: по договору ILIBNMP3G10020510003 по программе Расширенный полис страхования)\n(Сумма платежа: 20000.00 руб., назначение платежа: по программе Будь здоров!)\n(Сумма платежа: 20000.00 руб., назначение платежа: по программе АльфаЗащитник)\n(Сумма платежа: 20000.00 руб., назначение платежа: по программе Забота о здоровье)\nendstream\nendobj\n%%EOF"
        );
        $zip->close();

        $response = $this->post(route('upload.store'), [
            'document' => new UploadedFile($zipPath, 'mortgage-docs.zip', 'application/zip', null, true),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $upload = Upload::query()->latest('id')->firstOrFail();

        $response->assertRedirectContains('/upload/'.$upload->uuid.'?access=');
        $this->assertSame(Upload::STATUS_COMPLETED, $upload->status);
        $this->assertCount(2, $upload->sourceDocuments());
        $this->assertSame('mortgage-docs.zip', $upload->sourceDocuments()[0]['source_archive']);
        $this->assertSame('10020510003', $upload->analysis_payload['contract_number']);
        $this->assertStringContainsString('643377574_10020510003_IUPS_Власова.pdf', (string) $upload->extracted_text);
        $this->assertStringContainsString('Власова_Заявление о предоставлении дополнительных услуг.pdf', (string) $upload->extracted_text);

        Storage::disk(PrivateStorageService::UPLOADS_DISK)->deleteDirectory(dirname($upload->path));
        @unlink($zipPath);
    }
}
