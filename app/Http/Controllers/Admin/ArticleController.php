<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentArticle;
use App\Services\AdminContentMediaService;
use App\Services\ArticleCatalogService;
use App\Services\CaseCatalogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ArticleController extends Controller
{
    public function __construct(
        private readonly AdminContentMediaService $mediaService,
    ) {}

    public function index(ArticleCatalogService $articles): View
    {
        $managed = ContentArticle::query()->withCount('images')->orderByDesc('updated_at')->get()->keyBy('slug');
        $rows = [];
        $seen = [];

        foreach ($articles->all() as $article) {
            $slug = (string) ($article['slug'] ?? '');
            $managedArticle = $managed->get($slug);
            $rows[] = [
                'title' => (string) ($article['title'] ?? ''),
                'slug' => $slug,
                'category' => (string) ($article['category'] ?? ''),
                'cluster' => (string) ($article['cluster_label'] ?? ''),
                'updated_at' => (string) ($article['updated_at'] ?? ''),
                'status' => 'published',
                'source' => $managedArticle ? 'admin' : 'catalog',
                'images_count' => $managedArticle?->images_count ?? count($article['proof_gallery'] ?? []),
            ];
            $seen[$slug] = true;
        }

        foreach ($managed as $slug => $article) {
            if (isset($seen[$slug])) {
                continue;
            }

            $rows[] = [
                'title' => $article->title,
                'slug' => $article->slug,
                'category' => $article->category,
                'cluster' => $article->cluster_slug,
                'updated_at' => optional($article->updated_at)->format('d.m.Y H:i'),
                'status' => $article->is_published ? 'published' : 'hidden',
                'source' => 'admin',
                'images_count' => $article->images_count,
            ];
        }

        return view('admin.articles.index', [
            'articles' => $rows,
        ]);
    }

    public function create(ArticleCatalogService $articles): View
    {
        return view('admin.articles.form', [
            'mode' => 'create',
            'item' => $this->emptyArticle(),
            'clusters' => $articles->clusters(),
        ]);
    }

    public function store(Request $request, ArticleCatalogService $articles): RedirectResponse
    {
        $payload = $this->validateArticle($request, null, false, $articles);
        $article = new ContentArticle();
        $this->persistArticle($article, $payload, $request, $payload['slug']);

        return redirect()
            ->route('admin.articles.edit', ['slug' => $article->slug])
            ->with('status', 'Статья сохранена.');
    }

    public function edit(string $slug, ArticleCatalogService $articles): View
    {
        $managed = ContentArticle::query()->with('images')->where('slug', $slug)->first();
        $catalogArticle = $managed ? null : $articles->findBySlug($slug);

        abort_if($managed === null && ! is_array($catalogArticle), 404);

        return view('admin.articles.form', [
            'mode' => 'edit',
            'item' => $managed ? $this->articleFormFromModel($managed) : $this->articleFormFromCatalog($catalogArticle),
            'clusters' => $articles->clusters(),
        ]);
    }

    public function preview(string $slug, ArticleCatalogService $articles, CaseCatalogService $cases): View
    {
        $article = $articles->previewBySlug($slug);

        abort_if(! is_array($article), 404);

        return view('pages.knowledge-show', [
            'article' => $article,
            'articles' => $articles->all(),
            'relatedArticles' => $articles->relatedArticlesForArticle($article, 3),
            'topicHubs' => $articles->topicHubsForArticle($article, 2),
            'relatedCases' => $cases->pickBySlugs($articles->relatedCaseSlugsForArticle($article, 3)),
            'previewMode' => true,
            'previewEditUrl' => route('admin.articles.edit', ['slug' => $slug]),
            'previewPublicUrl' => is_array($articles->findBySlug($slug)) ? route('blog.show', ['slug' => $slug]) : null,
        ]);
    }

    public function update(string $slug, Request $request, ArticleCatalogService $articles): RedirectResponse
    {
        $article = ContentArticle::query()->with('images')->where('slug', $slug)->first() ?? new ContentArticle(['slug' => $slug]);
        $payload = $this->validateArticle($request, $article->exists ? $article : null, true, $articles);
        $this->persistArticle($article, $payload, $request, $slug);

        return redirect()
            ->route('admin.articles.edit', ['slug' => $slug])
            ->with('status', 'Статья обновлена.');
    }

    public function destroy(string $slug, ArticleCatalogService $articles): RedirectResponse
    {
        $article = ContentArticle::query()->where('slug', $slug)->first();
        $catalogArticle = $articles->findBySlug($slug);

        if ($article === null) {
            abort_if(! is_array($catalogArticle), 404);

            $article = new ContentArticle([
                'slug' => $slug,
                'title' => (string) ($catalogArticle['title'] ?? $slug),
                'category' => (string) ($catalogArticle['category'] ?? 'Разбор'),
                'cluster_slug' => (string) ($catalogArticle['cluster_slug'] ?? 'guides'),
            ]);
        }

        $article->is_published = false;
        $article->save();

        return redirect()
            ->route('admin.articles.index')
            ->with('status', 'Статья скрыта с сайта. Её можно вернуть через редактирование.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateArticle(Request $request, ?ContentArticle $article, bool $lockSlug, ArticleCatalogService $articles): array
    {
        $allowedClusters = array_map(static fn (array $cluster): string => (string) $cluster['slug'], $articles->clusters());

        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => $lockSlug
                ? ['nullable', 'string']
                : ['required', 'string', 'max:255', 'regex:/^[a-z0-9-]+$/', Rule::unique('content_articles', 'slug')->ignore($article?->id)],
            'category' => ['required', 'string', 'max:255'],
            'format' => ['nullable', 'string', 'max:255'],
            'cluster_slug' => ['required', Rule::in($allowedClusters)],
            'excerpt' => ['nullable', 'string'],
            'intro' => ['nullable', 'string'],
            'machine_date' => ['nullable', 'date'],
            'read_time' => ['nullable', 'string', 'max:50'],
            'proof_gallery_heading' => ['nullable', 'string', 'max:255'],
            'is_published' => ['nullable', 'boolean'],
            'highlights' => ['nullable', 'array'],
            'highlights.*' => ['nullable', 'string', 'max:500'],
            'case_snapshot_title' => ['nullable', 'string', 'max:255'],
            'case_snapshot_eyebrow' => ['nullable', 'string', 'max:255'],
            'case_snapshot_items' => ['nullable', 'array'],
            'case_snapshot_items.*' => ['nullable', 'string', 'max:500'],
            'sections' => ['nullable', 'array'],
            'sections.*.title' => ['nullable', 'string', 'max:255'],
            'sections.*.paragraphs' => ['nullable', 'string'],
            'sections.*.list' => ['nullable', 'string'],
            'faq' => ['nullable', 'array'],
            'faq.*.question' => ['nullable', 'string', 'max:500'],
            'faq.*.answer' => ['nullable', 'string'],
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
    private function persistArticle(ContentArticle $article, array $payload, Request $request, string $slug): void
    {
        DB::transaction(function () use ($article, $payload, $request, $slug): void {
            $article->fill([
                'title' => $payload['title'],
                'slug' => $slug,
                'category' => $payload['category'],
                'format' => $this->nullableString($payload['format'] ?? null),
                'cluster_slug' => $payload['cluster_slug'],
                'excerpt' => $this->nullableString($payload['excerpt'] ?? null),
                'intro' => $this->nullableString($payload['intro'] ?? null),
                'machine_date' => $payload['machine_date'] ?? null,
                'read_time' => $this->nullableString($payload['read_time'] ?? null),
                'proof_gallery_heading' => $this->nullableString($payload['proof_gallery_heading'] ?? null),
                'is_published' => (bool) ($payload['is_published'] ?? false),
                'highlights' => $this->normalizeStringRows($payload['highlights'] ?? []),
                'sections' => $this->normalizeArticleSections($payload['sections'] ?? []),
                'faq' => $this->normalizeFaq($payload['faq'] ?? []),
                'case_snapshot' => $this->normalizeArticleCaseSnapshot($payload),
            ]);
            $article->save();

            $this->syncArticleImages($article, $request, $payload);
        });
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function syncArticleImages(ContentArticle $article, Request $request, array $payload): void
    {
        $existingRows = is_array($payload['gallery_existing'] ?? null) ? $payload['gallery_existing'] : [];
        $newRows = is_array($payload['gallery_new'] ?? null) ? $payload['gallery_new'] : [];
        $newFiles = $request->file('gallery_new', []);
        $oldPaths = $article->images()->pluck('image_path')->all();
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

            $path = $this->mediaService->storeArticleImage($file);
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

        $article->images()->delete();

        if ($rows !== []) {
            $article->images()->createMany($rows);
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
    private function normalizeArticleSections(array $rows): array
    {
        $sections = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $title = trim((string) ($row['title'] ?? ''));
            $paragraphs = $this->splitParagraphs((string) ($row['paragraphs'] ?? ''));
            $list = $this->splitLines((string) ($row['list'] ?? ''));

            if ($title === '' && $paragraphs === [] && $list === []) {
                continue;
            }

            $sections[] = [
                'title' => $title,
                'paragraphs' => $paragraphs,
                'list' => $list,
            ];
        }

        return $sections;
    }

    /**
     * @param  array<int, mixed>  $rows
     * @return list<array<string, string>>
     */
    private function normalizeFaq(array $rows): array
    {
        $faq = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $question = trim((string) ($row['question'] ?? ''));
            $answer = trim((string) ($row['answer'] ?? ''));

            if ($question === '' || $answer === '') {
                continue;
            }

            $faq[] = [
                'question' => $question,
                'answer' => $answer,
            ];
        }

        return $faq;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function normalizeArticleCaseSnapshot(array $payload): ?array
    {
        $title = trim((string) ($payload['case_snapshot_title'] ?? ''));
        $eyebrow = trim((string) ($payload['case_snapshot_eyebrow'] ?? ''));
        $items = $this->normalizeStringRows(is_array($payload['case_snapshot_items'] ?? null) ? $payload['case_snapshot_items'] : []);

        if ($title === '' && $eyebrow === '' && $items === []) {
            return null;
        }

        return [
            'title' => $title,
            'eyebrow' => $eyebrow,
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $article
     * @return array<string, mixed>
     */
    private function articleFormFromCatalog(array $article): array
    {
        return [
            'title' => (string) ($article['title'] ?? ''),
            'slug' => (string) ($article['slug'] ?? ''),
            'category' => (string) ($article['category'] ?? 'Разбор'),
            'format' => (string) ($article['format'] ?? ''),
            'cluster_slug' => (string) ($article['cluster_slug'] ?? 'guides'),
            'excerpt' => (string) ($article['excerpt'] ?? ''),
            'intro' => (string) ($article['intro'] ?? ''),
            'machine_date' => (string) ($article['machine_date'] ?? ''),
            'read_time' => (string) ($article['read_time'] ?? ''),
            'proof_gallery_heading' => (string) ($article['proof_gallery_heading'] ?? ''),
            'is_published' => true,
            'highlights' => array_values($article['highlights'] ?? []),
            'case_snapshot_title' => (string) (($article['case_snapshot']['title'] ?? '')),
            'case_snapshot_eyebrow' => (string) (($article['case_snapshot']['eyebrow'] ?? '')),
            'case_snapshot_items' => array_values($article['case_snapshot']['items'] ?? []),
            'sections' => array_map(fn (array $section): array => [
                'title' => (string) ($section['title'] ?? ''),
                'paragraphs' => implode("\n\n", array_values($section['paragraphs'] ?? [])),
                'list' => implode("\n", array_values($section['list'] ?? [])),
            ], array_values($article['sections'] ?? [])),
            'faq' => array_map(fn (array $item): array => [
                'question' => (string) ($item['question'] ?? ''),
                'answer' => (string) ($item['answer'] ?? ''),
            ], array_values($article['faq'] ?? [])),
            'gallery_existing' => array_map(fn (array $image): array => [
                'image_path' => (string) ($image['image'] ?? ''),
                'alt' => (string) ($image['alt'] ?? ''),
                'eyebrow' => (string) ($image['eyebrow'] ?? ''),
                'company_name' => (string) ($image['company_name'] ?? ''),
                'refund_date' => (string) ($image['refund_date'] ?? ''),
                'caption' => (string) ($image['caption'] ?? ''),
            ], array_values($article['proof_gallery'] ?? [])),
            'gallery_new' => [],
            'source' => 'catalog',
        ];
    }

    private function articleFormFromModel(ContentArticle $article): array
    {
        return [
            'title' => $article->title,
            'slug' => $article->slug,
            'category' => $article->category,
            'format' => (string) ($article->format ?? ''),
            'cluster_slug' => $article->cluster_slug,
            'excerpt' => (string) ($article->excerpt ?? ''),
            'intro' => (string) ($article->intro ?? ''),
            'machine_date' => optional($article->machine_date)->format('Y-m-d') ?? '',
            'read_time' => (string) ($article->read_time ?? ''),
            'proof_gallery_heading' => (string) ($article->proof_gallery_heading ?? ''),
            'is_published' => (bool) $article->is_published,
            'highlights' => array_values(is_array($article->highlights) ? $article->highlights : []),
            'case_snapshot_title' => (string) (($article->case_snapshot['title'] ?? '')),
            'case_snapshot_eyebrow' => (string) (($article->case_snapshot['eyebrow'] ?? '')),
            'case_snapshot_items' => array_values($article->case_snapshot['items'] ?? []),
            'sections' => array_map(fn (array $section): array => [
                'title' => (string) ($section['title'] ?? ''),
                'paragraphs' => implode("\n\n", array_values($section['paragraphs'] ?? [])),
                'list' => implode("\n", array_values($section['list'] ?? [])),
            ], array_values(is_array($article->sections) ? $article->sections : [])),
            'faq' => array_map(fn (array $item): array => [
                'question' => (string) ($item['question'] ?? ''),
                'answer' => (string) ($item['answer'] ?? ''),
            ], array_values(is_array($article->faq) ? $article->faq : [])),
            'gallery_existing' => $article->images->map(fn ($image): array => [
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
    private function emptyArticle(): array
    {
        return [
            'title' => '',
            'slug' => '',
            'category' => 'Разбор',
            'format' => '',
            'cluster_slug' => 'guides',
            'excerpt' => '',
            'intro' => '',
            'machine_date' => now()->format('Y-m-d'),
            'read_time' => '',
            'proof_gallery_heading' => '',
            'is_published' => true,
            'highlights' => [''],
            'case_snapshot_title' => '',
            'case_snapshot_eyebrow' => '',
            'case_snapshot_items' => [''],
            'sections' => [['title' => '', 'paragraphs' => '', 'list' => '']],
            'faq' => [['question' => '', 'answer' => '']],
            'gallery_existing' => [],
            'gallery_new' => [],
            'source' => 'new',
        ];
    }

    /**
     * @return list<string>
     */
    private function splitParagraphs(string $value): array
    {
        return array_values(array_filter(array_map(
            static fn (string $item): string => trim($item),
            preg_split('/\R{2,}/u', trim($value)) ?: []
        ), static fn (string $item): bool => $item !== ''));
    }

    /**
     * @return list<string>
     */
    private function splitLines(string $value): array
    {
        return array_values(array_filter(array_map(
            static fn (string $item): string => trim($item),
            preg_split('/\R/u', trim($value)) ?: []
        ), static fn (string $item): bool => $item !== ''));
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
