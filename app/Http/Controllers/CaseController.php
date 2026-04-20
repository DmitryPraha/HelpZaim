<?php

namespace App\Http\Controllers;

use App\Services\ArticleCatalogService;
use App\Services\CaseCatalogService;
use App\Services\PageLayoutService;
use Illuminate\Contracts\View\View;

class CaseController extends Controller
{
    public function index(CaseCatalogService $cases, ArticleCatalogService $articles, PageLayoutService $pageLayouts): View
    {
        $pageLayout = $pageLayouts->defaultPage('cases');
        $curatedCaseBlocks = [];
        $curatedArticleBlocks = [];

        foreach (($pageLayout['blocks'] ?? []) as $index => $block) {
            if (! is_array($block)) {
                continue;
            }

            $articleSlugs = is_array($block['selected_article_slugs'] ?? null) ? $block['selected_article_slugs'] : [];
            $caseSlugs = is_array($block['selected_case_slugs'] ?? null) ? $block['selected_case_slugs'] : [];

            if ($articleSlugs !== []) {
                $curatedArticleBlocks[$index] = $articles->pickBySlugs($articleSlugs);
            }

            if ($caseSlugs !== []) {
                $curatedCaseBlocks[$index] = $cases->pickBySlugs($caseSlugs);
            }
        }

        return view('pages.cases-index', [
            'cases' => $cases->all(),
            'featuredCases' => $cases->featured(6),
            'featuredArticles' => $articles->caseFeatured(),
            'pageLayout' => $pageLayout,
            'curatedArticleBlocks' => $curatedArticleBlocks,
            'curatedCaseBlocks' => $curatedCaseBlocks,
        ]);
    }

    public function show(string $slug, CaseCatalogService $cases): View
    {
        $case = $cases->findBySlug($slug);

        abort_if(! is_array($case), 404);

        return view('pages.cases-show', [
            'case' => $case,
            'relatedCases' => $cases->forCompanyBrand((string) ($case['company_brand'] ?? ''), (string) ($case['slug'] ?? ''), 3),
        ]);
    }
}
