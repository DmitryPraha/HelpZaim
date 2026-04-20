<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentCase;
use App\Services\AdminContentMediaService;
use App\Services\CaseCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CaseController extends Controller
{
    public function __construct(
        private readonly AdminContentMediaService $mediaService,
    ) {}

    public function index(CaseCatalogService $cases): View
    {
        $managed = ContentCase::query()->withCount('images')->orderByDesc('updated_at')->get()->keyBy('slug');
        $rows = [];
        $seen = [];

        foreach ($cases->all() as $case) {
            $slug = (string) ($case['slug'] ?? '');
            $managedCase = $managed->get($slug);
            $rows[] = [
                'title' => (string) ($case['title'] ?? ''),
                'slug' => $slug,
                'brand' => (string) ($case['company_brand'] ?? ''),
                'amount' => (string) ($case['amount_refunded_label'] ?? $case['amount_disputed_label'] ?? ''),
                'status' => 'published',
                'source' => $managedCase ? 'admin' : 'catalog',
                'images_count' => $managedCase?->images_count ?? count($case['gallery'] ?? []),
            ];
            $seen[$slug] = true;
        }

        foreach ($managed as $slug => $case) {
            if (isset($seen[$slug])) {
                continue;
            }

            $rows[] = [
                'title' => $case->title,
                'slug' => $case->slug,
                'brand' => $case->company_brand,
                'amount' => $case->amount_refunded !== null ? number_format((float) $case->amount_refunded, 0, ',', ' ').' ₽' : '',
                'status' => $case->is_published ? 'published' : 'hidden',
                'source' => 'admin',
                'images_count' => $case->images_count,
            ];
        }

        return view('admin.cases.index', [
            'cases' => $rows,
        ]);
    }

    public function create(): View
    {
        return view('admin.cases.form', [
            'mode' => 'create',
            'item' => $this->emptyCase(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $payload = $this->validateCase($request, null, false);
        $case = new ContentCase();
        $this->persistCase($case, $payload, $request, $payload['slug']);

        return redirect()
            ->route('admin.cases.edit', ['slug' => $case->slug])
            ->with('status', 'Кейс сохранён.');
    }

    public function edit(string $slug, CaseCatalogService $cases): View
    {
        $managed = ContentCase::query()->with('images')->where('slug', $slug)->first();
        $catalogCase = $managed ? null : $cases->findBySlug($slug);

        abort_if($managed === null && ! is_array($catalogCase), 404);

        return view('admin.cases.form', [
            'mode' => 'edit',
            'item' => $managed ? $this->caseFormFromModel($managed) : $this->caseFormFromCatalog($catalogCase),
        ]);
    }

    public function preview(string $slug, CaseCatalogService $cases): View
    {
        $case = $cases->previewBySlug($slug);

        abort_if(! is_array($case), 404);

        return view('pages.cases-show', [
            'case' => $case,
            'relatedCases' => $cases->forCompanyBrand((string) ($case['company_brand'] ?? ''), (string) ($case['slug'] ?? ''), 3),
            'previewMode' => true,
            'previewEditUrl' => route('admin.cases.edit', ['slug' => $slug]),
            'previewPublicUrl' => is_array($cases->findBySlug($slug)) ? route('cases.show', ['slug' => $slug]) : null,
        ]);
    }

    public function update(string $slug, Request $request): RedirectResponse
    {
        $case = ContentCase::query()->with('images')->where('slug', $slug)->first() ?? new ContentCase(['slug' => $slug]);
        $payload = $this->validateCase($request, $case->exists ? $case : null, true);
        $this->persistCase($case, $payload, $request, $slug);

        return redirect()
            ->route('admin.cases.edit', ['slug' => $slug])
            ->with('status', 'Кейс обновлён.');
    }

    public function destroy(string $slug, CaseCatalogService $cases): RedirectResponse
    {
        $case = ContentCase::query()->where('slug', $slug)->first();
        $catalogCase = $cases->findBySlug($slug);

        if ($case === null) {
            abort_if(! is_array($catalogCase), 404);
            $case = new ContentCase([
                'slug' => $slug,
                'title' => (string) ($catalogCase['title'] ?? $slug),
                'company_brand' => (string) ($catalogCase['company_brand'] ?? ''),
                'product_type' => (string) ($catalogCase['product_type'] ?? 'mfo'),
                'company_type' => (string) ($catalogCase['company_type'] ?? 'mfo'),
            ]);
        }

        $case->is_published = false;
        $case->save();

        return redirect()
            ->route('admin.cases.index')
            ->with('status', 'Кейс скрыт с сайта. Его можно вернуть через редактирование.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateCase(Request $request, ?ContentCase $case, bool $lockSlug): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => $lockSlug
                ? ['nullable', 'string']
                : ['required', 'string', 'max:255', 'regex:/^[a-z0-9-]+$/', Rule::unique('content_cases', 'slug')->ignore($case?->id)],
            'company_brand' => ['nullable', 'string', 'max:255'],
            'company_type' => ['nullable', 'string', 'max:50'],
            'product_type' => ['nullable', 'string', 'max:50'],
            'marker' => ['nullable', 'string', 'max:255'],
            'situation' => ['nullable', 'string'],
            'result' => ['nullable', 'string'],
            'cta' => ['nullable', 'string', 'max:255'],
            'amount_disputed' => ['nullable', 'numeric'],
            'amount_refunded' => ['nullable', 'numeric'],
            'extra_fee' => ['nullable', 'numeric'],
            'net_result' => ['nullable', 'numeric'],
            'timeline_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'is_published' => ['nullable', 'boolean'],
            'what_we_did' => ['nullable', 'array'],
            'what_we_did.*' => ['nullable', 'string', 'max:500'],
            'proof_dates' => ['nullable', 'array'],
            'proof_dates.*' => ['nullable', 'string', 'max:255'],
            'breakdown' => ['nullable', 'array'],
            'breakdown.*.label' => ['nullable', 'string', 'max:255'],
            'breakdown.*.amount' => ['nullable', 'numeric'],
            'gallery_existing' => ['nullable', 'array'],
            'gallery_existing.*.image_path' => ['nullable', 'string', 'max:2048'],
            'gallery_existing.*.alt' => ['nullable', 'string', 'max:255'],
            'gallery_existing.*.eyebrow' => ['nullable', 'string', 'max:255'],
            'gallery_existing.*.company_name' => ['nullable', 'string', 'max:255'],
            'gallery_existing.*.refund_date' => ['nullable', 'string', 'max:255'],
            'gallery_existing.*.caption' => ['nullable', 'string'],
            'gallery_existing.*.sort_order' => ['nullable', 'integer', 'min:0'],
            'gallery_new' => ['nullable', 'array'],
            'gallery_new.*.file' => ['nullable', 'image', 'max:8192'],
            'gallery_new.*.alt' => ['nullable', 'string', 'max:255'],
            'gallery_new.*.eyebrow' => ['nullable', 'string', 'max:255'],
            'gallery_new.*.company_name' => ['nullable', 'string', 'max:255'],
            'gallery_new.*.refund_date' => ['nullable', 'string', 'max:255'],
            'gallery_new.*.caption' => ['nullable', 'string'],
            'gallery_new.*.sort_order' => ['nullable', 'integer', 'min:0'],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function persistCase(ContentCase $case, array $payload, Request $request, string $slug): void
    {
        DB::transaction(function () use ($case, $payload, $request, $slug): void {
            $case->fill([
                'title' => $payload['title'],
                'slug' => $slug,
                'company_brand' => $this->nullableString($payload['company_brand'] ?? null),
                'company_type' => $this->nullableString($payload['company_type'] ?? null),
                'product_type' => $this->nullableString($payload['product_type'] ?? null),
                'marker' => $this->nullableString($payload['marker'] ?? null),
                'situation' => $this->nullableString($payload['situation'] ?? null),
                'result' => $this->nullableString($payload['result'] ?? null),
                'cta' => $this->nullableString($payload['cta'] ?? null),
                'amount_disputed' => $payload['amount_disputed'] ?? null,
                'amount_refunded' => $payload['amount_refunded'] ?? null,
                'extra_fee' => $payload['extra_fee'] ?? null,
                'net_result' => $payload['net_result'] ?? null,
                'timeline_days' => $payload['timeline_days'] ?? null,
                'is_published' => (bool) ($payload['is_published'] ?? false),
                'what_we_did' => $this->normalizeStringRows($payload['what_we_did'] ?? []),
                'proof_dates' => $this->normalizeStringRows($payload['proof_dates'] ?? []),
                'breakdown' => $this->normalizeBreakdown($payload['breakdown'] ?? []),
            ]);
            $case->save();

            $this->syncCaseImages($case, $request, $payload);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncCaseImages(ContentCase $case, Request $request, array $payload): void
    {
        $existingRows = is_array($payload['gallery_existing'] ?? null) ? $payload['gallery_existing'] : [];
        $newRows = is_array($payload['gallery_new'] ?? null) ? $payload['gallery_new'] : [];
        $newFiles = $request->file('gallery_new', []);
        $oldPaths = $case->images()->pluck('image_path')->all();
        $keptPaths = [];
        $stagedRows = [];
        $position = 0;

        foreach ($existingRows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $path = trim((string) ($row['image_path'] ?? ''));

            if ($path === '') {
                continue;
            }

            $stagedRows[] = [
                'image_path' => $path,
                'alt' => $this->nullableString($row['alt'] ?? null),
                'eyebrow' => $this->nullableString($row['eyebrow'] ?? null),
                'company_name' => $this->nullableString($row['company_name'] ?? null),
                'refund_date' => $this->nullableString($row['refund_date'] ?? null),
                'caption' => $this->nullableString($row['caption'] ?? null),
                'requested_sort_order' => $this->normalizeSortOrder($row['sort_order'] ?? null, $position),
                'fallback_position' => $position,
            ];
            $keptPaths[] = $path;
            $position++;
        }

        foreach ($newRows as $index => $row) {
            if (! is_array($row)) {
                continue;
            }

            $file = $newFiles[$index]['file'] ?? null;

            if (! $file instanceof UploadedFile) {
                continue;
            }

            $path = $this->mediaService->storeCaseImage($file);
            $stagedRows[] = [
                'image_path' => $path,
                'alt' => $this->nullableString($row['alt'] ?? null),
                'eyebrow' => $this->nullableString($row['eyebrow'] ?? null),
                'company_name' => $this->nullableString($row['company_name'] ?? null),
                'refund_date' => $this->nullableString($row['refund_date'] ?? null),
                'caption' => $this->nullableString($row['caption'] ?? null),
                'requested_sort_order' => $this->normalizeSortOrder($row['sort_order'] ?? null, $position),
                'fallback_position' => $position,
            ];
            $keptPaths[] = $path;
            $position++;
        }

        usort($stagedRows, static function (array $left, array $right): int {
            $bySort = ($left['requested_sort_order'] ?? 0) <=> ($right['requested_sort_order'] ?? 0);

            if ($bySort !== 0) {
                return $bySort;
            }

            return ($left['fallback_position'] ?? 0) <=> ($right['fallback_position'] ?? 0);
        });

        $rows = array_map(static function (array $row, int $sortOrder): array {
            unset($row['requested_sort_order'], $row['fallback_position']);
            $row['sort_order'] = $sortOrder;

            return $row;
        }, $stagedRows, array_keys($stagedRows));

        $case->images()->delete();

        if ($rows !== []) {
            $case->images()->createMany($rows);
        }

        foreach ($oldPaths as $oldPath) {
            if (! in_array($oldPath, $keptPaths, true)) {
                $this->mediaService->delete($oldPath);
            }
        }
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<string>
     */
    private function normalizeStringRows(array $rows): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $row): ?string => is_scalar($row) ? trim((string) $row) : null,
            $rows
        ), static fn (?string $row): bool => $row !== null && $row !== ''));
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array<string, mixed>>
     */
    private function normalizeBreakdown(array $rows): array
    {
        $breakdown = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $label = trim((string) ($row['label'] ?? ''));
            $amount = $row['amount'] ?? null;

            if ($label === '' || ! is_numeric($amount)) {
                continue;
            }

            $breakdown[] = [
                'label' => $label,
                'amount' => (float) $amount,
            ];
        }

        return $breakdown;
    }

    /**
     * @param  array<string, mixed>  $case
     * @return array<string, mixed>
     */
    private function caseFormFromCatalog(array $case): array
    {
        return [
            'title' => (string) ($case['title'] ?? ''),
            'slug' => (string) ($case['slug'] ?? ''),
            'company_brand' => (string) ($case['company_brand'] ?? ''),
            'company_type' => (string) ($case['company_type'] ?? 'mfo'),
            'product_type' => (string) ($case['product_type'] ?? 'mfo'),
            'marker' => (string) ($case['marker'] ?? ''),
            'situation' => (string) ($case['situation'] ?? ''),
            'result' => (string) ($case['result'] ?? ''),
            'cta' => (string) ($case['cta'] ?? ''),
            'amount_disputed' => (string) ($case['amount_disputed'] ?? ''),
            'amount_refunded' => (string) ($case['amount_refunded'] ?? ''),
            'extra_fee' => (string) ($case['extra_fee'] ?? ''),
            'net_result' => (string) ($case['net_result'] ?? ''),
            'timeline_days' => (string) ($case['timeline_days'] ?? ''),
            'is_published' => true,
            'what_we_did' => array_values($case['what_we_did'] ?? []),
            'proof_dates' => array_values($case['proof_dates'] ?? []),
            'breakdown' => array_map(fn (array $row): array => [
                'label' => (string) ($row['label'] ?? ''),
                'amount' => (string) ($row['amount'] ?? ''),
            ], array_values($case['breakdown'] ?? [])),
            'gallery_existing' => array_map(fn (array $image): array => [
                'image_path' => (string) ($image['image'] ?? ''),
                'alt' => (string) ($image['alt'] ?? ''),
                'eyebrow' => (string) ($image['eyebrow'] ?? ''),
                'company_name' => (string) ($image['company_name'] ?? ''),
                'refund_date' => (string) ($image['refund_date'] ?? ''),
                'caption' => (string) ($image['caption'] ?? ''),
            ], array_values($case['gallery'] ?? [])),
            'gallery_new' => [],
            'source' => 'catalog',
        ];
    }

    private function caseFormFromModel(ContentCase $case): array
    {
        return [
            'title' => $case->title,
            'slug' => $case->slug,
            'company_brand' => (string) ($case->company_brand ?? ''),
            'company_type' => (string) ($case->company_type ?? 'mfo'),
            'product_type' => (string) ($case->product_type ?? 'mfo'),
            'marker' => (string) ($case->marker ?? ''),
            'situation' => (string) ($case->situation ?? ''),
            'result' => (string) ($case->result ?? ''),
            'cta' => (string) ($case->cta ?? ''),
            'amount_disputed' => (string) ($case->amount_disputed ?? ''),
            'amount_refunded' => (string) ($case->amount_refunded ?? ''),
            'extra_fee' => (string) ($case->extra_fee ?? ''),
            'net_result' => (string) ($case->net_result ?? ''),
            'timeline_days' => (string) ($case->timeline_days ?? ''),
            'is_published' => (bool) $case->is_published,
            'what_we_did' => array_values(is_array($case->what_we_did) ? $case->what_we_did : []),
            'proof_dates' => array_values(is_array($case->proof_dates) ? $case->proof_dates : []),
            'breakdown' => array_map(fn (array $row): array => [
                'label' => (string) ($row['label'] ?? ''),
                'amount' => (string) ($row['amount'] ?? ''),
            ], array_values(is_array($case->breakdown) ? $case->breakdown : [])),
            'gallery_existing' => $case->images->map(fn ($image): array => [
                'image_path' => (string) $image->image_path,
                'alt' => (string) ($image->alt ?? ''),
                'eyebrow' => (string) ($image->eyebrow ?? ''),
                'company_name' => (string) ($image->company_name ?? ''),
                'refund_date' => (string) ($image->refund_date ?? ''),
                'caption' => (string) ($image->caption ?? ''),
            ])->all(),
            'gallery_new' => [],
            'source' => 'admin',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyCase(): array
    {
        return [
            'title' => '',
            'slug' => '',
            'company_brand' => '',
            'company_type' => 'mfo',
            'product_type' => 'mfo',
            'marker' => '',
            'situation' => '',
            'result' => '',
            'cta' => 'Проверить похожий договор',
            'amount_disputed' => '',
            'amount_refunded' => '',
            'extra_fee' => '',
            'net_result' => '',
            'timeline_days' => '',
            'is_published' => true,
            'what_we_did' => [''],
            'proof_dates' => [''],
            'breakdown' => [['label' => '', 'amount' => '']],
            'gallery_existing' => [],
            'gallery_new' => [],
            'source' => 'new',
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }

    private function normalizeSortOrder(mixed $value, int $fallback): int
    {
        if (is_numeric($value)) {
            return max(0, (int) $value);
        }

        return $fallback;
    }
}
