@props([
    'resultView',
])

<section class="result-next-step-card">
    @if ($resultView->writeToMeUrl)
        <x-button href="{{ $resultView->writeToMeUrl }}" size="lg" class="w-full">
            Написать мне
        </x-button>
    @endif
</section>
