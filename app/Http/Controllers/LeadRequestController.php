<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreLeadRequest;
use App\Models\LeadRequest;
use App\Services\PrivateStorageService;
use App\Services\UploadIntakeSecurityService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LeadRequestController extends Controller
{
    public function __construct(
        private readonly PrivateStorageService $storage,
        private readonly UploadIntakeSecurityService $uploadIntakeSecurity,
    ) {
    }

    public function store(StoreLeadRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $leadRequest = LeadRequest::query()->create([
            'uuid' => (string) Str::uuid(),
            'service_type' => (string) $validated['service'],
            'estimated_amount' => $this->cleanString($validated['amount'] ?? null, 120),
            'contact_value' => (string) $this->cleanString($validated['contact'] ?? null, 255),
            'comment' => $this->cleanString($validated['comment'] ?? null, 2000),
            'source_page' => $this->cleanString($validated['source_page'] ?? null, 255),
            'status' => LeadRequest::STATUS_NEW,
            'meta' => [
                'service_label' => LeadRequest::serviceOptions()[(string) $validated['service']] ?? (string) $validated['service'],
                'user_agent' => $this->cleanString($request->userAgent(), 500),
                'referer' => $this->cleanString($request->headers->get('referer'), 500),
            ],
        ]);

        if ($request->hasFile('attachment')) {
            $attachment = $request->file('attachment');

            if ($attachment !== null) {
                $this->uploadIntakeSecurity->assertSafeUpload($attachment, 'attachment');
                $stored = $this->storage->storeLeadRequestAttachment($attachment, $leadRequest->uuid);

                $leadRequest->forceFill([
                    'attachment_disk' => $stored['disk'],
                    'attachment_path' => $stored['path'],
                    'attachment_original_name' => $stored['original_name'],
                    'attachment_mime' => $stored['mime'],
                    'attachment_size' => $stored['size'],
                ])->save();
            }
        }

        return redirect()
            ->to($this->safeReturnTo($request->input('return_to'), $request) ?? route('contact').'#lead-start')
            ->with('lead_request_submitted', true)
            ->with('lead_request_reference', $leadRequest->uuid);
    }

    public function index(Request $request): View
    {
        $serviceFilter = trim((string) $request->query('service', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $leadRequests = LeadRequest::query()
            ->when($serviceFilter !== '', fn ($query) => $query->where('service_type', $serviceFilter))
            ->when($statusFilter !== '', fn ($query) => $query->where('status', $statusFilter))
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('pages.account-leads', [
            'leadRequests' => $leadRequests,
            'serviceOptions' => LeadRequest::serviceOptions(),
            'statusOptions' => [
                LeadRequest::STATUS_NEW => 'Новые',
                LeadRequest::STATUS_REVIEWED => 'В работе',
                LeadRequest::STATUS_CLOSED => 'Закрытые',
            ],
            'activeService' => $serviceFilter,
            'activeStatus' => $statusFilter,
        ]);
    }

    public function downloadAttachment(LeadRequest $leadRequest): StreamedResponse
    {
        abort_unless($leadRequest->hasAttachment(), 404);

        $disk = is_string($leadRequest->attachment_disk) && $leadRequest->attachment_disk !== ''
            ? $leadRequest->attachment_disk
            : PrivateStorageService::UPLOADS_DISK;

        abort_unless(Storage::disk($disk)->exists((string) $leadRequest->attachment_path), 404);

        return Storage::disk($disk)->download(
            (string) $leadRequest->attachment_path,
            $leadRequest->attachment_original_name ?: basename((string) $leadRequest->attachment_path),
            [
                'Cache-Control' => 'private, no-store, max-age=0',
                'X-Content-Type-Options' => 'nosniff',
                'Referrer-Policy' => 'no-referrer',
            ]
        );
    }

    private function cleanString(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $cleaned = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        return $cleaned === '' ? null : mb_substr($cleaned, 0, $maxLength);
    }

    private function safeReturnTo(mixed $target, Request $request): ?string
    {
        if (! is_string($target) || trim($target) === '') {
            return null;
        }

        $target = trim($target);
        if (str_starts_with($target, '/')) {
            return $target;
        }

        $parts = parse_url($target);
        if (! is_array($parts)) {
            return null;
        }

        $host = (string) ($parts['host'] ?? '');
        if ($host === '' || strcasecmp($host, $request->getHost()) !== 0) {
            return null;
        }

        $path = (string) ($parts['path'] ?? '/');
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';
        $fragment = isset($parts['fragment']) ? '#'.$parts['fragment'] : '';

        return $path.$query.$fragment;
    }
}
