<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessUpload;
use App\Models\Upload;
use App\Services\DocumentAnalysisService;
use App\Services\PrivateStorageService;
use App\Services\SecurityAuditService;
use App\Services\UploadAccessService;
use App\Services\UploadCustomerEstimateService;
use App\Services\UploadDocumentPackageIntakeService;
use App\Services\UploadIntakeSecurityService;
use App\Services\UploadLifecycleService;
use App\Services\UploadPipeline\UploadIntakeStageService;
use App\Services\UploadPipeline\UploadPresentationStageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Process;
use Throwable;

class PublicUploadController extends Controller
{
    public function __construct(
        private readonly UploadAccessService $uploadAccess,
        private readonly SecurityAuditService $audit,
        private readonly PrivateStorageService $storage,
        private readonly UploadIntakeSecurityService $uploadIntakeSecurity,
        private readonly UploadDocumentPackageIntakeService $uploadDocumentPackageIntake,
        private readonly UploadLifecycleService $uploadLifecycle,
    ) {
    }

    public function store(Request $request, UploadIntakeStageService $uploadIntakeStage): RedirectResponse
    {
        $maxDocumentsPerRequest = max(1, (int) config('security.upload_intake.max_documents_per_request', 20));
        $honeypotField = (string) config('security.anti_abuse.honeypot_field', 'website');
        $honeypotValue = $request->input($honeypotField);
        $rawUploadErrors = $this->collectRawUploadErrors();

        if (is_string($honeypotValue) && trim($honeypotValue) !== '') {
            $this->audit->record('upload_abuse_blocked', 'blocked', $request, null, [
                'reason' => 'honeypot_filled',
                'field' => $honeypotField,
            ]);

            throw ValidationException::withMessages([
                'document' => [trans('upload.form.errors.suspicious_request', [], 'ru')],
            ]);
        }

        if ($rawUploadErrors !== []) {
            throw ValidationException::withMessages([
                'document' => [$rawUploadErrors[0]],
            ]);
        }

        $validated = Validator::make(
            $request->all(),
            [
                'document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx,zip', 'max:20480'],
                'documents' => ['nullable', 'array', 'max:'.$maxDocumentsPerRequest],
                'documents.*' => ['file', 'mimes:pdf,jpg,jpeg,png,doc,docx,zip', 'max:20480'],
                'email' => ['nullable', 'email'],
                'contract_number' => ['nullable', 'string', 'max:255'],
                'consent_personal_data' => ['accepted'],
                'form_started_at' => ['required', 'integer', 'min:1'],
            ],
            [
                'documents.max' => 'Можно загрузить не больше :max файлов за один раз.',
                'documents.*.uploaded' => 'Не удалось загрузить один из документов. Проверьте размер файла и попробуйте снова.',
                'documents.*.max' => 'Один файл не должен быть больше 20 МБ.',
                'documents.*.mimes' => 'Поддерживаются только PDF, JPG, PNG, DOC, DOCX и ZIP.',
                'document.uploaded' => 'Не удалось загрузить документ. Проверьте размер файла и попробуйте снова.',
                'document.max' => 'Один файл не должен быть больше 20 МБ.',
                'document.mimes' => 'Поддерживаются только PDF, JPG, PNG, DOC, DOCX и ZIP.',
            ]
        )->after(function ($validator) use ($request): void {
            if (! $request->hasFile('document') && ! $request->hasFile('documents')) {
                $validator->errors()->add('document', 'Нужно загрузить хотя бы один файл или ZIP-архив с документами.');
            }
        })->validate();

        $files = [];
        foreach ((array) $request->file('documents', []) as $uploadedFile) {
            if ($uploadedFile !== null) {
                $files[] = $uploadedFile;
            }
        }

        if ($files === [] && $request->hasFile('document')) {
            $singleFile = $request->file('document');
            if ($singleFile !== null) {
                $files[] = $singleFile;
            }
        }

        if ($files === []) {
            throw ValidationException::withMessages([
                'document' => ['Нужно загрузить хотя бы один файл или ZIP-архив с документами.'],
            ]);
        }

        if (count($files) > $maxDocumentsPerRequest) {
            throw ValidationException::withMessages([
                'documents' => ["Можно загрузить не больше {$maxDocumentsPerRequest} файлов за один раз."],
            ]);
        }

        $submittedAt = (int) $validated['form_started_at'];
        $elapsedSeconds = now()->timestamp - $submittedAt;
        $minSeconds = max(0, (int) config('security.anti_abuse.minimum_form_fill_seconds', 2));
        $maxSeconds = max($minSeconds + 1, (int) config('security.anti_abuse.maximum_form_age_seconds', 86400));

        if ($elapsedSeconds < $minSeconds || $elapsedSeconds > $maxSeconds) {
            $this->audit->record('upload_abuse_blocked', 'blocked', $request, null, [
                'reason' => 'abnormal_form_timing',
                'elapsed_seconds' => $elapsedSeconds,
                'minimum_required' => $minSeconds,
                'maximum_allowed' => $maxSeconds,
            ]);

            throw ValidationException::withMessages([
                'document' => [trans('upload.form.errors.suspicious_timing', [], 'ru')],
            ]);
        }

        try {
            foreach ($files as $file) {
                $this->uploadIntakeSecurity->assertSafeUpload($file);
            }
        } catch (ValidationException $exception) {
            $this->audit->record('upload_security_validation_failed', 'blocked', $request, null, [
                'reason' => 'file_intake_security',
            ]);

            throw $exception;
        }

        $uuid = (string) Str::uuid();
        $scope = 'guest';
        $storedDocuments = $this->uploadDocumentPackageIntake->storeUploadedFiles($files, $scope, $uuid);
        $primaryStoredDocument = $storedDocuments[0];
        $aggregateSize = array_sum(array_map(
            static fn (array $document): int => (int) ($document['size'] ?? 0),
            $storedDocuments
        ));
        $upload = $uploadIntakeStage->createUpload($uuid, $storedDocuments);

        $this->uploadLifecycle->markUploaded($upload);

        $processInline = app()->environment(['local', 'testing'])
            && (bool) config('security.queue.inline_processing_for_local', true);

        if ($processInline) {
            ProcessUpload::dispatchSync($upload->id);
            $upload->refresh();
        } else {
            ProcessUpload::dispatch($upload->id);
            $this->kickLocalQueueWorker();
        }

        $accessToken = $this->uploadAccess->issueToken($upload);
        $this->uploadAccess->remember($request, $upload->uuid, $accessToken);
        $this->audit->record('upload_created', 'success', $request, $upload, [
            'mime' => (string) $primaryStoredDocument['mime'],
            'size' => $aggregateSize,
            'document_count' => count($storedDocuments),
            'scope' => $scope,
            'disk' => (string) $primaryStoredDocument['disk'],
        ]);

        return redirect()->route('upload.show', [
            'uuid' => $upload->uuid,
            'access' => $accessToken,
        ]);
    }

    public function show(
        Request $request,
        string $uuid,
        UploadCustomerEstimateService $customerEstimateService,
        UploadPresentationStageService $presentationStage,
    ): Response
    {
        $upload = Upload::query()
            ->where('uuid', $uuid)
            ->firstOrFail();

        $this->healLocalPipelineState($upload);

        $accessToken = $this->resolvedAccessToken($request, $upload);
        $resultEstimate = $customerEstimateService->estimateWithRecovery($upload);
        $resultView = $presentationStage->build($upload, $accessToken, $resultEstimate);
        $this->audit->record('upload_status_viewed', 'success', $request, $upload, [
            'status' => $upload->status,
            'lifecycle_status' => $upload->lifecycle_status,
        ]);

        return $this->privateView('pages.upload-show', compact('upload', 'accessToken', 'resultView'));
    }

    private function healLocalPipelineState(Upload $upload): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        $analysisDriver = (string) config('security.document_analysis.driver', 'local');
        $legacyVersionRefreshEnabled = $analysisDriver !== 'java_api';
        $reason = is_string($upload->reason ?? null) ? trim((string) $upload->reason) : '';
        $javaUnavailableMessage = trim((string) config('security.document_analysis.java_api.unavailable_message', ''));
        $analysisInfrastructureFailure =
            $reason !== ''
            && (
                ($javaUnavailableMessage !== '' && str_contains(mb_strtolower($reason), mb_strtolower($javaUnavailableMessage)))
                || str_contains(mb_strtolower($reason), 'сервис анализа временно недоступен')
            );

        if (
            $upload->status === Upload::STATUS_FAILED
            && (
                (
                    $legacyVersionRefreshEnabled
                    && (is_string($upload->analysis_version ?? null) ? trim((string) $upload->analysis_version) : '') !== DocumentAnalysisService::VERSION
                )
                || $analysisInfrastructureFailure
            )
            && $this->storage->uploadExists($upload)
        ) {
            $retryLock = 'security:local_failed_retry:'.$upload->id;
            if (cache()->add($retryLock, 1, now()->addMinutes(30))) {
                $upload->forceFill([
                    'status' => Upload::STATUS_QUEUED,
                    'reason' => null,
                ])->save();

                if ((bool) config('security.queue.inline_processing_for_local', true)) {
                    ProcessUpload::dispatchSync($upload->id);
                } else {
                    ProcessUpload::dispatch($upload->id);
                    $this->kickLocalQueueWorker();
                }

                $upload->refresh();
            }
        }

        $staleAfterSeconds = max(60, (int) config('security.queue.local_processing_stale_after_seconds', 420));
        if (
            $upload->status === Upload::STATUS_PROCESSING
            && $upload->created_at !== null
            && $upload->created_at->lt(now()->subSeconds($staleAfterSeconds))
        ) {
            $upload->forceFill([
                'status' => Upload::STATUS_QUEUED,
                'reason' => null,
            ])->save();

            if ((bool) config('security.queue.inline_processing_for_local', true)) {
                ProcessUpload::dispatchSync($upload->id);
            } else {
                ProcessUpload::dispatch($upload->id);
                $this->kickLocalQueueWorker();
            }

            $upload->refresh();
        }

        if ((bool) config('security.queue.inline_processing_for_local', true)
            && in_array($upload->status, [Upload::STATUS_QUEUED, Upload::STATUS_PROCESSING], true)) {
            ProcessUpload::dispatchSync($upload->id);
            $upload->refresh();
        }

        if (in_array($upload->status, [Upload::STATUS_QUEUED, Upload::STATUS_PROCESSING], true)) {
            $this->kickLocalQueueWorker();
        }
    }

    /**
     * @return list<string>
     */
    private function collectRawUploadErrors(): array
    {
        $messages = [];

        foreach (['document', 'documents'] as $field) {
            $entry = $_FILES[$field] ?? null;
            if (! is_array($entry) || ! array_key_exists('error', $entry)) {
                continue;
            }

            foreach ($this->flattenUploadErrorCodes($entry['error']) as $code) {
                if (! is_int($code) || $code === UPLOAD_ERR_OK || $code === UPLOAD_ERR_NO_FILE) {
                    continue;
                }

                $message = $this->uploadErrorMessage($code);
                if ($message !== null && ! in_array($message, $messages, true)) {
                    $messages[] = $message;
                }
            }
        }

        return $messages;
    }

    /**
     * @param  mixed  $value
     * @return list<int>
     */
    private function flattenUploadErrorCodes(mixed $value): array
    {
        if (is_int($value)) {
            return [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $codes = [];
        foreach ($value as $item) {
            $codes = [...$codes, ...$this->flattenUploadErrorCodes($item)];
        }

        return $codes;
    }

    private function uploadErrorMessage(int $code): ?string
    {
        $effectiveLimitLabel = $this->effectiveUploadLimitLabel();

        return match ($code) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => $effectiveLimitLabel !== null
                ? 'Не удалось загрузить файл. Текущий лимит сервера — '.$effectiveLimitLabel.'.'
                : 'Не удалось загрузить файл. Проверьте размер файла и попробуйте снова.',
            UPLOAD_ERR_PARTIAL => 'Файл загрузился не полностью. Попробуйте отправить его ещё раз.',
            UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION => 'Не удалось сохранить файл на сервере. Попробуйте ещё раз чуть позже.',
            default => null,
        };
    }

    private function effectiveUploadLimitLabel(): ?string
    {
        $uploadBytes = $this->iniSizeToBytes(ini_get('upload_max_filesize'));
        $postBytes = $this->iniSizeToBytes(ini_get('post_max_size'));
        $effectiveBytes = match (true) {
            $uploadBytes !== null && $postBytes !== null => min($uploadBytes, $postBytes),
            $uploadBytes !== null => $uploadBytes,
            $postBytes !== null => $postBytes,
            default => null,
        };

        if ($effectiveBytes === null || $effectiveBytes <= 0) {
            return null;
        }

        $megabytes = $effectiveBytes / (1024 * 1024);
        if ($megabytes >= 1) {
            $rounded = $megabytes >= 10 ? (string) round($megabytes) : number_format($megabytes, 1, '.', '');
            $rounded = rtrim(rtrim($rounded, '0'), '.');

            return $rounded.' МБ';
        }

        $kilobytes = max(1, (int) round($effectiveBytes / 1024));

        return $kilobytes.' КБ';
    }

    private function iniSizeToBytes(string|false $value): ?int
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $normalized = trim($value);
        if (! preg_match('/^(\d+(?:\.\d+)?)\s*([KMG])?$/i', $normalized, $matches)) {
            return is_numeric($normalized) ? (int) round((float) $normalized) : null;
        }

        $number = (float) ($matches[1] ?? 0);
        $unit = strtoupper((string) ($matches[2] ?? ''));
        $multiplier = match ($unit) {
            'G' => 1024 ** 3,
            'M' => 1024 ** 2,
            'K' => 1024,
            default => 1,
        };

        return (int) round($number * $multiplier);
    }

    private function kickLocalQueueWorker(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            return;
        }

        if ((bool) config('security.queue.inline_processing_for_local', false)) {
            return;
        }

        if (! (bool) config('security.queue.auto_kick_worker_for_local', true)) {
            return;
        }

        $lockKey = 'security:local_queue_worker_kick';
        if (! cache()->add($lockKey, 1, now()->addSeconds(4))) {
            return;
        }

        $analysisQueue = (string) config('security.queue.analysis_queue', 'document-analysis');
        $queues = implode(',', array_values(array_unique(array_filter(['default', $analysisQueue], static fn (string $q): bool => $q !== ''))));

        if ($queues === '') {
            return;
        }

        $command = sprintf(
            '%s %s queue:work --once --queue=%s --tries=1 --timeout=180 >/dev/null 2>&1 &',
            escapeshellarg(PHP_BINARY),
            escapeshellarg(base_path('artisan')),
            escapeshellarg($queues)
        );

        try {
            Process::fromShellCommandline($command, base_path())->run();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function resolvedAccessToken(Request $request, Upload $upload): string
    {
        $token = $this->uploadAccess->currentToken($request, $upload->uuid);

        if (is_string($token) && $token !== '' && $this->uploadAccess->verify($upload, $token)) {
            if (! $this->uploadAccess->needsRotation($upload)) {
                $this->uploadAccess->remember($request, $upload->uuid, $token);

                return $token;
            }
        }

        $token = $this->uploadAccess->issueToken($upload);
        $this->uploadAccess->remember($request, $upload->uuid, $token);

        return $token;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function privateView(string $view, array $data): Response
    {
        return response()
            ->view($view, $data)
            ->withHeaders($this->privateHeaders());
    }

    /**
     * @return array<string, string>
     */
    private function privateHeaders(): array
    {
        return [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, private, max-age=0',
            'Pragma' => 'no-cache',
            'Expires' => 'Thu, 01 Jan 1970 00:00:00 GMT',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive, noimageindex, nosnippet',
            'Cross-Origin-Resource-Policy' => 'same-origin',
        ];
    }
}
