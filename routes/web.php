<?php

use App\Http\Controllers\Admin\ArticleController as AdminArticleController;
use App\Http\Controllers\Admin\AuthController as AdminAuthController;
use App\Http\Controllers\Admin\CaseController as AdminCaseController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\PageLayoutController as AdminPageLayoutController;
use App\Http\Controllers\BankController;
use App\Http\Controllers\CaseController;
use App\Http\Controllers\CheckController;
use App\Http\Controllers\KnowledgeController;
use App\Http\Controllers\LeadRequestController;
use App\Http\Controllers\PublicPageController;
use App\Http\Controllers\PublicUploadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PublicPageController::class, 'home'])->name('home');
Route::get('/home/more/{section}', [PublicPageController::class, 'homeMore'])
    ->middleware('throttle:30,1')
    ->name('home.more');
Route::view('/privacy', 'pages.privacy')->name('privacy');
Route::view('/terms', 'pages.terms')->name('terms');
Route::get('/check', [CheckController::class, 'index'])->name('check.index');
Route::get('/faq', [PublicPageController::class, 'faq'])->name('faq');
Route::get('/contact', [PublicPageController::class, 'contact'])->name('contact');
Route::get('/vozvrat-pereplaty-mfo', [PublicPageController::class, 'mfoOverpayment'])->name('service.mfo-overpayment');
Route::get('/vozvrat-strahovki-po-kreditu', [PublicPageController::class, 'creditInsurance'])->name('service.credit-insurance');
Route::get('/vozvrat-strahovki-po-ipoteke', [PublicPageController::class, 'mortgageInsurance'])->name('service.mortgage-insurance');
Route::post('/check', [LeadRequestController::class, 'store'])
    ->middleware(['anti.abuse', 'throttle:10,1'])
    ->name('check.store');
Route::post('/request-help', [LeadRequestController::class, 'store'])
    ->middleware(['anti.abuse', 'throttle:10,1'])
    ->name('lead-request.store');

Route::get('/sitemap.xml', [KnowledgeController::class, 'sitemap'])->name('sitemap');
Route::get('/blog', [KnowledgeController::class, 'index'])->name('blog.index');
Route::get('/blog/hub/{slug}', [KnowledgeController::class, 'topicHubShow'])->name('blog.hub.show');
Route::get('/blog/topics/{cluster}', [KnowledgeController::class, 'clusterShow'])->name('blog.cluster.show');
Route::get('/cases', [CaseController::class, 'index'])->name('cases.index');
Route::get('/cases/{slug}', [CaseController::class, 'show'])->name('cases.show');
Route::get('/banks', [BankController::class, 'index'])->name('banks.index');
Route::get('/banks/{slug}', [BankController::class, 'show'])->name('banks.show');
Route::get('/mfo', [KnowledgeController::class, 'mfoIndex'])->name('mfo.index');
Route::get('/mfo/{slug}/{cluster}', [KnowledgeController::class, 'mfoClusterShow'])->name('mfo.cluster.show');
Route::get('/mfo/{slug}', [KnowledgeController::class, 'mfoShow'])->name('mfo.show');
Route::get('/blog/{slug}', [KnowledgeController::class, 'show'])->name('blog.show');

Route::redirect('/knowledge', '/blog', 301);
Route::redirect('/blog/mfo', '/mfo', 301)->name('blog.mfo.index');
Route::get('/blog/mfo/{slug}/{cluster}', function (string $slug, string $cluster) {
    return redirect()->route('mfo.cluster.show', ['slug' => $slug, 'cluster' => $cluster], 301);
})->name('blog.mfo.cluster.show');
Route::get('/blog/mfo/{slug}', function (string $slug) {
    return redirect()->route('mfo.show', ['slug' => $slug], 301);
})->name('blog.mfo.show');
Route::redirect('/knowledge/mfo/catalog', '/mfo', 301);
Route::get('/knowledge/mfo/catalog/{slug}/{cluster}', function (string $slug, string $cluster) {
    return redirect()->route('mfo.cluster.show', ['slug' => $slug, 'cluster' => $cluster], 301);
});
Route::get('/knowledge/mfo/catalog/{slug}', function (string $slug) {
    return redirect()->route('mfo.show', ['slug' => $slug], 301);
});
Route::get('/knowledge/{slug}', function (string $slug) {
    return redirect()->route('blog.show', ['slug' => $slug], 301);
});

Route::post('/upload', [PublicUploadController::class, 'store'])
    ->middleware(['anti.abuse', 'throttle:upload-form'])
    ->name('upload.store');
Route::get('/upload/{uuid}', [PublicUploadController::class, 'show'])
    ->middleware(['upload.access', 'anti.abuse', 'throttle:upload-flow'])
    ->whereUuid('uuid')
    ->name('upload.show');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/login', [AdminAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AdminAuthController::class, 'login'])->name('login.store');
    Route::get('/setup', [AdminAuthController::class, 'showSetup'])->name('setup');
    Route::post('/setup', [AdminAuthController::class, 'setup'])->name('setup.store');

    Route::middleware(['auth', 'admin'])->group(function (): void {
        Route::post('/logout', [AdminAuthController::class, 'logout'])->name('logout');
        Route::get('/', AdminDashboardController::class)->name('dashboard');
        Route::get('/pages', [AdminPageLayoutController::class, 'index'])->name('pages.index');
        Route::get('/pages/{page}/edit', [AdminPageLayoutController::class, 'edit'])->name('pages.edit');
        Route::match(['put', 'patch'], '/pages/{page}', [AdminPageLayoutController::class, 'update'])->name('pages.update');

        Route::get('/articles', [AdminArticleController::class, 'index'])->name('articles.index');
        Route::get('/articles/create', [AdminArticleController::class, 'create'])->name('articles.create');
        Route::post('/articles', [AdminArticleController::class, 'store'])->name('articles.store');
        Route::get('/articles/{slug}/preview', [AdminArticleController::class, 'preview'])->name('articles.preview');
        Route::get('/articles/{slug}/edit', [AdminArticleController::class, 'edit'])->name('articles.edit');
        Route::match(['put', 'patch'], '/articles/{slug}', [AdminArticleController::class, 'update'])->name('articles.update');
        Route::delete('/articles/{slug}', [AdminArticleController::class, 'destroy'])->name('articles.destroy');

        Route::get('/cases', [AdminCaseController::class, 'index'])->name('cases.index');
        Route::get('/cases/create', [AdminCaseController::class, 'create'])->name('cases.create');
        Route::post('/cases', [AdminCaseController::class, 'store'])->name('cases.store');
        Route::get('/cases/{slug}/preview', [AdminCaseController::class, 'preview'])->name('cases.preview');
        Route::get('/cases/{slug}/edit', [AdminCaseController::class, 'edit'])->name('cases.edit');
        Route::match(['put', 'patch'], '/cases/{slug}', [AdminCaseController::class, 'update'])->name('cases.update');
        Route::delete('/cases/{slug}', [AdminCaseController::class, 'destroy'])->name('cases.destroy');
    });
});
