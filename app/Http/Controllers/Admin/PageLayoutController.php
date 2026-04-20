<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ArticleCatalogService;
use App\Services\CaseCatalogService;
use App\Services\PageLayoutService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PageLayoutController extends Controller
{
    public function index(PageLayoutService $layouts): View
    {
        return view('admin.pages.index', [
            'pages' => $layouts->pages(),
        ]);
    }

    public function edit(
        string $page,
        PageLayoutService $layouts,
        ArticleCatalogService $articles,
        CaseCatalogService $cases
    ): View
    {
        $layout = $layouts->page($page);

        abort_if(! is_array($layout), 404);

        return view('admin.pages.form', [
            'layout' => $layout,
            'blockTypes' => $layouts->pageBlockTypes($page),
            'visualOptions' => $layouts->visualOptions(),
            'articleSelectionTypes' => $layouts->articleSelectionBlockTypes(),
            'caseSelectionTypes' => $layouts->caseSelectionBlockTypes(),
            'articleOptions' => array_map(
                static fn (array $article): array => [
                    'slug' => (string) ($article['slug'] ?? ''),
                    'title' => (string) ($article['title'] ?? ''),
                    'meta' => trim(implode(' · ', array_filter([
                        (string) ($article['cluster_label'] ?? ''),
                        (string) ($article['updated_at'] ?? ''),
                    ]))),
                ],
                $articles->all()
            ),
            'caseOptions' => array_map(
                static fn (array $case): array => [
                    'slug' => (string) ($case['slug'] ?? ''),
                    'title' => (string) ($case['title'] ?? ''),
                    'meta' => trim(implode(' · ', array_filter([
                        (string) ($case['company_brand'] ?? ''),
                        (string) ($case['amount_refunded_label'] ?? $case['amount_disputed_label'] ?? ''),
                    ]))),
                ],
                $cases->all()
            ),
        ]);
    }

    public function update(string $page, Request $request, PageLayoutService $layouts): RedirectResponse
    {
        $layout = $layouts->page($page);

        abort_if(! is_array($layout), 404);

        $allowedTypes = array_keys($layouts->pageBlockTypes($page));
        $visualOptions = $layouts->visualOptions();

        $payload = $request->validate([
            'page_title' => ['required', 'string', 'max:255'],
            'meta_title' => ['required', 'string', 'max:255'],
            'meta_description' => ['required', 'string'],
            'blocks' => ['required', 'array', 'min:1'],
            'blocks.*.type' => ['required', Rule::in($allowedTypes)],
            'blocks.*.is_enabled' => ['nullable', 'boolean'],
            'blocks.*.title' => ['nullable', 'string', 'max:255'],
            'blocks.*.description' => ['nullable', 'string'],
            'blocks.*.title_cluster' => ['nullable', 'string', 'max:255'],
            'blocks.*.description_cluster' => ['nullable', 'string'],
            'blocks.*.primary_label' => ['nullable', 'string', 'max:255'],
            'blocks.*.primary_url' => ['nullable', 'string', 'max:2048'],
            'blocks.*.secondary_label' => ['nullable', 'string', 'max:255'],
            'blocks.*.secondary_url' => ['nullable', 'string', 'max:2048'],
            'blocks.*.limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'blocks.*.selected_article_slugs' => ['nullable', 'array'],
            'blocks.*.selected_article_slugs.*' => ['nullable', 'string', 'max:255'],
            'blocks.*.selected_case_slugs' => ['nullable', 'array'],
            'blocks.*.selected_case_slugs.*' => ['nullable', 'string', 'max:255'],
            'blocks.*.width' => ['nullable', Rule::in(array_keys($visualOptions['width']))],
            'blocks.*.spacing' => ['nullable', Rule::in(array_keys($visualOptions['spacing']))],
            'blocks.*.title_size' => ['nullable', Rule::in(array_keys($visualOptions['title_size']))],
            'blocks.*.surface' => ['nullable', Rule::in(array_keys($visualOptions['surface']))],
            'blocks.*.align' => ['nullable', Rule::in(array_keys($visualOptions['align']))],
            'blocks.*.button_variant' => ['nullable', Rule::in(array_keys($visualOptions['button_variant']))],
        ]);

        $payload['blocks'] = array_map(static function (array $block): array {
            $block['is_enabled'] = (bool) ($block['is_enabled'] ?? false);

            return $block;
        }, $payload['blocks']);

        $layouts->save($page, $payload);

        return redirect()
            ->route('admin.pages.edit', ['page' => $page])
            ->with('status', 'Страница обновлена. Новый порядок блоков уже используется на сайте.');
    }
}
