@props([
    'name',
    'label' => null,
    'type' => 'text',
    'value' => null,
    'placeholder' => null,
    'hint' => null,
    'required' => false,
    'id' => null,
    'autocomplete' => null,
    'inputmode' => null,
    'as' => 'input',
    'rows' => 4,
])

@php
    $viewErrors = $errors ?? new \Illuminate\Support\ViewErrorBag();
    $fieldId = $id ?: $name;
    $error = $viewErrors->first($name);
    $baseClass = 'ring-focus w-full rounded-[1rem] border bg-white/82 px-4 text-[16px] text-ink placeholder:text-slate-400 shadow-[0_10px_30px_rgba(16,24,40,0.04)]';
    $stateClass = $error ? 'border-rose-300 bg-rose-50/70' : 'border-[rgba(17,24,39,0.08)]';
    $containerAttributes = $attributes->only('class');
    $fieldAttributes = $attributes->except('class');
    $textareaAttributes = $fieldAttributes->except(['id', 'name', 'placeholder', 'required', 'autocomplete', 'rows', 'type', 'value', 'inputmode']);
    $inputAttributes = $fieldAttributes->except(['id', 'name', 'type', 'value', 'placeholder', 'required', 'autocomplete', 'inputmode', 'rows']);
@endphp

<div {{ $containerAttributes->merge(['class' => 'space-y-2']) }}>
    @if($label)
        <label for="{{ $fieldId }}" class="text-sm font-semibold text-ink">{{ $label }}</label>
    @endif

    @if($as === 'textarea')
        <textarea
            id="{{ $fieldId }}"
            name="{{ $name }}"
            rows="{{ $rows }}"
            @if($placeholder) placeholder="{{ $placeholder }}" @endif
            @if($required) required @endif
            @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
            class="{{ $baseClass }} {{ $stateClass }} py-3 leading-7"
            {{ $textareaAttributes }}
        >{{ old($name, $value) }}</textarea>
    @else
        <input
            id="{{ $fieldId }}"
            name="{{ $name }}"
            type="{{ $type }}"
            value="{{ old($name, $value) }}"
            @if($placeholder) placeholder="{{ $placeholder }}" @endif
            @if($required) required @endif
            @if($autocomplete) autocomplete="{{ $autocomplete }}" @endif
            @if($inputmode) inputmode="{{ $inputmode }}" @endif
            class="{{ $baseClass }} {{ $stateClass }} h-12"
            {{ $inputAttributes }}
        >
    @endif

    @if($hint)
        <p class="text-sm leading-7 text-slate-500">{{ $hint }}</p>
    @endif

    @if($error)
        <p class="text-sm leading-6 text-rose-700">{{ $error }}</p>
    @endif
</div>
