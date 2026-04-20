<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentArticle;
use App\Models\ContentCase;
use App\Services\ArticleCatalogService;
use App\Services\CaseCatalogService;
use Illuminate\Contracts\View\View;

class DashboardController extends Controller
{
    public function __invoke(ArticleCatalogService $articles, CaseCatalogService $cases): View
    {
        return view('admin.dashboard', [
            'articleCount' => count($articles->all()),
            'caseCount' => count($cases->all()),
            'managedArticleCount' => ContentArticle::query()->count(),
            'managedCaseCount' => ContentCase::query()->count(),
        ]);
    }
}
