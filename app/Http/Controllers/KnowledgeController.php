<?php

namespace App\Http\Controllers;

use App\Services\ArticleCatalogService;
use App\Services\BankCatalogService;
use App\Services\CaseCatalogService;
use App\Services\MfoKnowledgeCatalogService;
use App\Services\PageLayoutService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class KnowledgeController extends Controller
{
    public function index(Request $request, ArticleCatalogService $articles, PageLayoutService $pageLayouts): View
    {
        $activeCluster = $articles->sanitizeCluster($request->query('cluster'));
        $catalog = $articles->filter($activeCluster);
        $pageLayout = $pageLayouts->defaultPage('blog');
        $curatedArticleBlocks = [];

        if ($activeCluster === 'all') {
            foreach (($pageLayout['blocks'] ?? []) as $index => $block) {
                if (! is_array($block)) {
                    continue;
                }

                $articleSlugs = is_array($block['selected_article_slugs'] ?? null) ? $block['selected_article_slugs'] : [];

                if ($articleSlugs !== []) {
                    $curatedArticleBlocks[$index] = $articles->pickBySlugs($articleSlugs);
                }
            }
        }

        return view('pages.knowledge-index', [
            'pageLayout' => $pageLayout,
            'articles' => $catalog,
            'clusters' => $articles->clusters(),
            'clusterHubs' => $articles->hubPages(),
            'topicHubs' => $articles->topicHubs(),
            'activeCluster' => $activeCluster,
            'featuredArticles' => $articles->featuredForCluster($activeCluster, 3),
            'curatedArticleBlocks' => $curatedArticleBlocks,
        ]);
    }

    public function show(string $slug, ArticleCatalogService $articles, CaseCatalogService $cases): View
    {
        $catalog = $articles->all();
        $article = $articles->findBySlug($slug);

        abort_if(! is_array($article), 404);

        return view('pages.knowledge-show', [
            'article' => $article,
            'articles' => $catalog,
            'relatedArticles' => $articles->relatedArticlesForArticle($article, 3),
            'topicHubs' => $articles->topicHubsForArticle($article, 2),
            'relatedCases' => $cases->pickBySlugs($articles->relatedCaseSlugsForArticle($article, 3)),
        ]);
    }

    public function clusterShow(string $cluster, ArticleCatalogService $articles): View
    {
        $hub = $articles->hubPage($cluster);

        abort_if(! is_array($hub), 404);

        return view('pages.knowledge-cluster-show', [
            'hub' => $hub,
            'clusters' => $articles->clusters(),
        ]);
    }

    public function topicHubShow(string $slug, ArticleCatalogService $articles, CaseCatalogService $cases): View
    {
        $hub = $articles->topicHub($slug);

        abort_if(! is_array($hub), 404);

        return view('pages.knowledge-topic-hub-show', [
            'hub' => $hub,
            'topicHubs' => array_values(array_filter(
                $articles->topicHubs(),
                static fn (array $item): bool => (string) ($item['slug'] ?? '') !== $slug
            )),
            'relatedCases' => $cases->pickBySlugs($hub['case_slugs'] ?? [], 4),
        ]);
    }

    public function mfoIndex(MfoKnowledgeCatalogService $catalog): View
    {
        return view('pages.knowledge-mfo-index', [
            'companies' => $catalog->all(),
        ]);
    }

    public function mfoShow(string $slug, MfoKnowledgeCatalogService $catalog): View
    {
        $company = $catalog->findBySlug($slug);

        abort_if(! is_array($company), 404);

        return view('pages.knowledge-mfo-show', [
            'company' => $company,
            'companies' => $catalog->all(),
        ]);
    }

    public function mfoClusterShow(string $slug, string $cluster, MfoKnowledgeCatalogService $catalog): View
    {
        $payload = $catalog->findCluster($slug, $cluster);

        abort_if(! is_array($payload), 404);

        return view('pages.knowledge-mfo-cluster-show', [
            'company' => $payload['company'],
            'cluster' => $payload['cluster'],
        ]);
    }

    public function sitemap(
        ArticleCatalogService $articles,
        MfoKnowledgeCatalogService $catalog,
        CaseCatalogService $cases,
        BankCatalogService $banks
    ): Response
    {
        $catalogArticles = $articles->all();
        $companies = $catalog->all();
        $extraSeoAliasPages = $catalog->extraSeoAliasPages();
        $casePages = $cases->all();
        $bankPages = $banks->all();
        $companyUrls = [];

        foreach ($companies as $company) {
            $companyUrls[] = ['loc' => route('mfo.show', ['slug' => $company['slug']])];

            foreach (($company['clusters'] ?? []) as $cluster) {
                $companyUrls[] = [
                    'loc' => route('mfo.cluster.show', [
                        'slug' => $company['slug'],
                        'cluster' => $cluster['slug'],
                    ]),
                ];
            }
        }

        foreach ($extraSeoAliasPages as $company) {
            $companyUrls[] = ['loc' => route('mfo.show', ['slug' => $company['slug']])];
        }

        return response()
            ->view('sitemap', [
                'urls' => [
                    ['loc' => route('home')],
                    ['loc' => route('check.index')],
                    ['loc' => route('blog.index')],
                    ['loc' => route('cases.index')],
                    ['loc' => route('banks.index')],
                    ['loc' => route('mfo.index')],
                    ...array_map(
                        static fn (array $hub): array => ['loc' => route('blog.hub.show', ['slug' => $hub['slug']])],
                        $articles->topicHubs()
                    ),
                    ...array_map(
                        static fn (array $hub): array => ['loc' => route('blog.cluster.show', ['cluster' => $hub['slug']])],
                        $articles->hubPages()
                    ),
                    ...array_map(
                        static fn (array $article): array => ['loc' => route('blog.show', ['slug' => $article['slug']])],
                        $catalogArticles
                    ),
                    ...array_map(
                        static fn (array $case): array => ['loc' => route('cases.show', ['slug' => $case['slug']])],
                        $casePages
                    ),
                    ...array_map(
                        static fn (array $bank): array => ['loc' => route('banks.show', ['slug' => $bank['slug']])],
                        $bankPages
                    ),
                    ...$companyUrls,
                ],
            ])
            ->header('Content-Type', 'application/xml; charset=UTF-8');
    }
}
