<?php

namespace App\Http\Controllers;

use App\Models\LeadRequest;
use App\Services\PageLayoutService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class CheckController extends Controller
{
    public function index(Request $request, PageLayoutService $pageLayouts): View
    {
        $serviceKey = trim((string) $request->query('service', ''));
        $pageLayout = $pageLayouts->defaultPage('check');
        $heroBlock = collect($pageLayout['blocks'] ?? [])
            ->first(static fn (array $block): bool => ($block['type'] ?? null) === 'check_hero');
        $serviceTitle = is_array($heroBlock) ? (string) ($heroBlock['title'] ?? '') : 'Загрузите документы и нажмите проверить';
        $serviceLead = is_array($heroBlock) ? (string) ($heroBlock['description'] ?? '') : 'Подойдут ипотека, кредит и займ. Можно загрузить договор, полис, приложение, выписку, чек или скрин списания. Система сама соберёт всё в одну историю и покажет предварительную сумму к возврату.';

        return view('pages.check-index', [
            'serviceOptions' => LeadRequest::serviceOptions(),
            'serviceKey' => $serviceKey,
            'serviceTitle' => $serviceTitle !== '' ? $serviceTitle : 'Загрузите документы и нажмите проверить',
            'serviceLead' => $serviceLead !== '' ? $serviceLead : 'Подойдут ипотека, кредит и займ. Можно загрузить договор, полис, приложение, выписку, чек или скрин списания. Система сама соберёт всё в одну историю и покажет предварительную сумму к возврату.',
            'pageLayout' => $pageLayout,
        ]);
    }
}
