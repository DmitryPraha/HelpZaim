<?php

namespace App\Http\Controllers;

use App\Services\BankCatalogService;
use App\Services\CaseCatalogService;
use Illuminate\Contracts\View\View;

class BankController extends Controller
{
    public function index(BankCatalogService $banks, CaseCatalogService $cases): View
    {
        return view('pages.banks-index', [
            'banks' => $banks->all(),
            'featuredCases' => $cases->featured(3),
        ]);
    }

    public function show(string $slug, BankCatalogService $banks, CaseCatalogService $cases): View
    {
        $bank = $banks->findBySlug($slug);

        abort_if(! is_array($bank), 404);

        return view('pages.banks-show', [
            'bank' => $bank,
            'relatedCases' => $cases->forCompanyBrand((string) ($bank['brand_name'] ?? ''), null, 3),
            'featuredCases' => $cases->featured(2),
        ]);
    }
}
