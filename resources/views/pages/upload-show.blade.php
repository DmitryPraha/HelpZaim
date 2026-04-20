@extends('layouts.app')

@section('title', trans('upload.status_page.meta.title', [], 'ru'))
@section('description', trans('upload.status_page.meta.description', [], 'ru'))

@push('head')
    <meta name="robots" content="noindex, nofollow, noarchive, noimageindex, nosnippet">
@endpush

@if ($resultView->state === 'processing')
    @push('head')
        <meta http-equiv="refresh" content="4">
    @endpush
@endif

@section('content')
    <section class="section-shell pb-14 pt-6 sm:pb-20 sm:pt-10 lg:pb-24">
        <div class="mx-auto max-w-3xl space-y-6">
            @include(match ($resultView->state) {
                'processing' => 'pages.upload.states.processing',
                'analysis_failed' => 'pages.upload.states.analysis-failed',
                'nothing_found' => 'pages.upload.states.nothing-found',
                'expired' => 'pages.upload.states.expired',
                'result_found' => 'pages.upload.states.result-found',
                default => 'pages.upload.states.processing',
            })
        </div>
    </section>
@endsection
