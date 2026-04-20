<?php

namespace Tests\Feature;

use App\Models\Upload;
use App\Services\PrivateStorageService;
use App\Services\UploadAccessService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class AntiAbuseMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_queue_guard_blocks_upload_when_analysis_queue_is_over_threshold(): void
    {
        config()->set('security.anti_abuse.enabled', true);
        config()->set('security.anti_abuse.queue_guard.enabled', true);
        config()->set('security.anti_abuse.queue_guard.analysis_queue_max_depth', 1);
        config()->set('security.queue.connection', 'database');
        config()->set('security.queue.analysis_queue', 'document-analysis');

        DB::table('jobs')->insert([
            'queue' => 'document-analysis',
            'payload' => '{}',
            'attempts' => 0,
            'reserved_at' => null,
            'available_at' => now()->timestamp,
            'created_at' => now()->timestamp,
        ]);

        $response = $this->from(route('check.index'))->post(route('upload.store'), [
            'document' => UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n(Договор № 1)\n%%EOF"),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $response->assertRedirect(route('check.index'));
        $response->assertSessionHasErrors('document');
        $this->assertSame(0, Upload::query()->count());
    }

    public function test_suspicious_user_agent_is_blocked_by_abuse_score(): void
    {
        config()->set('security.anti_abuse.enabled', true);
        config()->set('security.anti_abuse.queue_guard.enabled', false);
        config()->set('security.anti_abuse.scoring.block_threshold', 10);
        config()->set('security.anti_abuse.scoring.suspicious_user_agent_penalty', 25);
        config()->set('security.anti_abuse.scoring.suspicious_user_agents', ['curl']);

        $response = $this->withHeaders([
            'User-Agent' => 'curl/8.6.0',
        ])->from(route('check.index'))->post(route('upload.store'), [
            'document' => UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n(Договор № 1)\n%%EOF"),
            'consent_personal_data' => '1',
            'form_started_at' => now()->subSeconds(5)->timestamp,
            'website' => '',
        ]);

        $response->assertRedirect(route('check.index'));
        $response->assertSessionHasErrors('document');
        $this->assertSame(0, Upload::query()->count());
    }

    public function test_upload_status_polling_is_not_blocked_by_repeated_action_score(): void
    {
        config()->set('security.anti_abuse.enabled', true);
        config()->set('security.anti_abuse.queue_guard.enabled', false);
        config()->set('security.anti_abuse.scoring.block_threshold', 30);
        config()->set('security.anti_abuse.scoring.repeated_action_threshold', 1);
        config()->set('security.anti_abuse.scoring.repeated_action_penalty', 30);
        config()->set('security.anti_abuse.scoring.request_rate_threshold', 9999);
        config()->set('security.anti_abuse.scoring.suspicious_user_agents', []);

        $upload = Upload::query()->create([
            'uuid' => (string) Str::uuid(),
            'original_name' => 'contract.pdf',
            'mime' => 'application/pdf',
            'size' => 1024,
            'path' => 'uploads/guest/testing/contract.pdf',
            'disk' => PrivateStorageService::UPLOADS_DISK,
            'status' => Upload::STATUS_PROCESSING,
            'extracted_text' => null,
            'reason' => null,
            'analysis_payload' => null,
            'analysis_version' => null,
            'analysis_confidence' => null,
        ]);

        $token = app(UploadAccessService::class)->issueToken($upload);

        for ($i = 0; $i < 6; $i++) {
            $response = $this->get(route('upload.show', [
                'uuid' => $upload->uuid,
                'access' => $token,
            ]));

            $response->assertOk();
        }
    }
}
