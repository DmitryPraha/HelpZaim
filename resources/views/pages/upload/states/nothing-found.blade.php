@include('pages.upload.states._result-template-card')

@if ($resultView->showQuickTestFallback())
    <x-upload-result.fallback-section :result-view="$resultView" />
@endif
