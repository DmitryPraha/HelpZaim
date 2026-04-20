@php
    $form = trans('upload.form', [], 'ru');
    $captchaRequired = (bool) config('security.anti_abuse.progressive_trust.apply_to_guests', false)
        && (bool) config(
            'security.anti_abuse.progressive_trust.captcha_required_for_new_visitors',
            config('security.anti_abuse.progressive_trust.captcha_required_for_new_users', false)
        );
    $turnstileSiteKey = trim((string) config('security.anti_abuse.captcha.turnstile.site_key', ''));
    $compact = (bool) ($compact ?? false);
    $hero = (bool) ($hero ?? false);
    $headerTitle = trim((string) ($headerTitle ?? ''));
    $headerDescription = trim((string) ($headerDescription ?? ''));
    $dropzoneTitle = trim((string) ($dropzoneTitle ?? ''));
    $dropzoneSelectedTitle = trim((string) ($dropzoneSelectedTitle ?? ''));
    $dropzoneDescription = trim((string) ($dropzoneDescription ?? ''));
    $chooseFileLabel = trim((string) ($chooseFileLabel ?? ''));
    $footerText = trim((string) ($footerText ?? ''));
    $submitLabel = trim((string) ($submitLabel ?? ''));
    $documentHint = trim((string) ($documentHint ?? ''));
    $shellClass = trim((string) ($shellClass ?? ''));
    $loadingLabel = trim((string) ($loadingLabel ?? ''));
    $helperIdleText = trim((string) ($helperIdleText ?? ''));
    $helperReadyText = trim((string) ($helperReadyText ?? ''));
    $helperConsentText = trim((string) ($helperConsentText ?? ''));
    $helperFileText = trim((string) ($helperFileText ?? ''));
    $helperUploadingText = trim((string) ($helperUploadingText ?? ''));
    $maxDocumentsPerRequest = max(1, (int) config('security.upload_intake.max_documents_per_request', 20));
    $formUid = str_replace('.', '', uniqid('upload-intake-', true));
    $documentInputId = $formUid.'-document';
    $consentInputId = $formUid.'-consent';
    $fileValidationMessage = trim((string) (
        $errors->first('document')
        ?: $errors->first('documents')
        ?: $errors->first('documents.*')
    ));
    $hasFileValidationError = $fileValidationMessage !== '';
    $hasConsentValidationError = $errors->has('consent_personal_data');
    $initialClientError = $hasFileValidationError
        ? $fileValidationMessage
        : ($hasConsentValidationError ? 'Нужно отметить согласие на обработку данных.' : '');

    if ($headerTitle === '') {
        $headerTitle = 'Договор кредита или займа';
    }

    if ($headerDescription === '') {
        $headerDescription = "PDF, JPG, PNG, DOC, DOCX или ZIP с документами. До 20 файлов по 20 МБ.";
    }

    if ($dropzoneTitle === '') {
        $dropzoneTitle = 'Перетащите файлы сюда';
    }

    if ($dropzoneSelectedTitle === '') {
        $dropzoneSelectedTitle = 'Файлы выбраны';
    }

    if ($dropzoneDescription === '') {
        $dropzoneDescription = "Перетащите один или несколько файлов сюда или выберите их вручную. Можно загрузить до {$maxDocumentsPerRequest} документов или ZIP-архив из почты.";
    }

    if ($chooseFileLabel === '') {
        $chooseFileLabel = $form['choose_file'];
    }

    if ($footerText === '') {
        $footerText = $hero
            ? 'После загрузки сразу откроется результат проверки.'
            : 'После загрузки сразу откроется экран с результатом проверки.';
    }

    if ($submitLabel === '') {
        $submitLabel = 'Следующий шаг';
    }

    if ($loadingLabel === '') {
        $loadingLabel = 'Считаем сумму...';
    }

    if ($documentHint === '') {
        $documentHint = 'Файл хранится приватно и используется только для подготовки документов.';
    }

    if ($helperIdleText === '') {
        $helperIdleText = 'Выберите документ и отметьте согласие, чтобы перейти к расчёту.';
    }

    if ($helperReadyText === '') {
        $helperReadyText = 'Можно переходить к расчёту. После отправки откроется экран с результатом.';
    }

    if ($helperConsentText === '') {
        $helperConsentText = 'Отметьте согласие на обработку данных, чтобы продолжить.';
    }

    if ($helperFileText === '') {
        $helperFileText = 'Добавьте хотя бы один документ или ZIP-архив с файлами.';
    }

    if ($helperUploadingText === '') {
        $helperUploadingText = 'Документы загружаются и отправляются в анализ. Это может занять до 30 секунд.';
    }
@endphp

@if($captchaRequired && $turnstileSiteKey !== '')
    @push('head')
        <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endpush
@endif

<div class="upload-intake-form-shell {{ $shellClass }}">
<form
    action="{{ route('upload.store') }}"
    method="POST"
    enctype="multipart/form-data"
    class="upload-intake-form min-w-0 grid {{ $hero ? 'gap-5' : 'gap-6' }}"
    novalidate
    data-upload-intake-form
>
    @csrf
    <input
        type="hidden"
        name="form_started_at"
        value="{{ old('form_started_at', now()->timestamp) }}"
        data-form-started-at
    >

    @unless($compact)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="space-y-1">
                <p class="text-xl font-semibold text-ink">{{ $headerTitle }}</p>
                <p class="text-sm leading-6 text-slate-500">{{ $headerDescription }}</p>
            </div>
        </div>
    @endunless

    <label
        for="{{ $documentInputId }}"
        class="upload-dropzone ring-focus group flex w-full min-w-0 {{ $hero ? 'min-h-[12.5rem] sm:min-h-[13.5rem]' : ($compact ? 'min-h-[14rem] sm:min-h-[15rem]' : 'min-h-[18rem]') }} cursor-pointer flex-col items-center justify-center gap-5 overflow-hidden rounded-[1.75rem] border border-dashed border-slate-300 bg-slate-50/70 px-6 py-10 text-center transition hover:border-slate-400 hover:bg-white"
        aria-describedby="{{ $documentInputId }}-hint"
        data-upload-dropzone
    >
        <span class="inline-flex h-14 w-14 items-center justify-center rounded-[1.25rem] border border-slate-200 bg-white text-ink shadow-card-sm">
            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M8 11L12 7L16 11" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" />
                <path d="M12 7V17" stroke="currentColor" stroke-linecap="round" stroke-width="1.8" />
                <path d="M6.5 17.5H17.5" stroke="currentColor" stroke-linecap="round" stroke-width="1.8" />
            </svg>
        </span>

        <div class="min-w-0 space-y-2" data-upload-copy>
            <p
                class="{{ $hero ? 'text-xl sm:text-[1.7rem]' : 'text-2xl' }} font-semibold text-ink"
                data-upload-title
                data-default-title="{{ $dropzoneTitle }}"
                data-selected-title="{{ $dropzoneSelectedTitle }}"
            >
                {{ $dropzoneTitle }}
            </p>
            <p class="max-w-xl text-sm leading-7 text-slate-500" data-upload-description>
                {{ $dropzoneDescription }}
            </p>
            <p class="hidden max-w-full break-all text-sm font-medium leading-6 text-slate-700 sm:text-base" data-upload-file-name></p>
        </div>

        <span class="inline-flex items-center justify-center rounded-full border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-card-sm">
            {{ $chooseFileLabel }}
        </span>
    </label>

    <input
        id="{{ $documentInputId }}"
        name="documents[]"
        type="file"
        accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.zip"
        multiple
        data-max-files="{{ $maxDocumentsPerRequest }}"
        class="sr-only"
        aria-describedby="{{ $documentInputId }}-hint"
        required
        data-upload-input
    >

    <div class="upload-selected-files hidden" data-upload-file-summary>
        <div class="upload-selected-files-head">
            <p class="upload-selected-files-title">Файлы добавлены</p>
            <p class="upload-selected-files-meta" data-upload-file-summary-text></p>
        </div>
        <ul class="upload-selected-files-list" data-upload-file-list></ul>
    </div>

    @unless($hero)
        <p id="{{ $documentInputId }}-hint" class="text-sm leading-6 text-slate-500">
            {{ $documentHint }}
        </p>
    @else
        <span id="{{ $documentInputId }}-hint" class="sr-only">{{ $documentHint }}</span>
    @endunless

    @if($hasFileValidationError)
        <x-alert tone="danger" title="Файл не загрузился">
            {{ $fileValidationMessage }}
        </x-alert>
    @endif

    @if($captchaRequired)
        <div class="rounded-3xl border border-slate-200 bg-white px-4 py-4">
            <div class="space-y-3">
                <p class="text-sm font-semibold text-ink">{{ $form['captcha_label'] ?? 'Проверка безопасности' }}</p>
                @if($turnstileSiteKey !== '')
                    <div
                        class="cf-turnstile"
                        data-sitekey="{{ $turnstileSiteKey }}"
                        data-callback="helpzaimTurnstileCallback"
                        data-expired-callback="helpzaimTurnstileExpired"
                        data-error-callback="helpzaimTurnstileError"
                    ></div>
                    <input
                        type="hidden"
                        name="captcha_token"
                        value="{{ old('captcha_token') }}"
                        data-captcha-token
                    >
                @else
                    <input
                        type="text"
                        name="captcha_token"
                        class="ring-focus h-12 w-full rounded-2xl border border-slate-200 bg-white px-4 text-sm text-ink placeholder:text-slate-400"
                        placeholder="{{ $form['captcha_placeholder'] ?? '' }}"
                        value="{{ old('captcha_token') }}"
                        data-captcha-token
                    >
                @endif
                <p class="text-sm leading-6 text-slate-500">{{ $form['captcha_hint'] ?? '' }}</p>
            </div>
        </div>
    @endif

    <div class="grid gap-3" aria-live="polite">
        <div data-upload-state="uploading" class="hidden break-words rounded-3xl border border-sky-100 bg-sky-50 px-4 py-4 text-sm leading-6 text-sky-800">
            <span class="font-semibold">{{ $form['states']['uploading_title'] }}</span>
            {{ ' '.$form['states']['uploading_text'] }}
        </div>

        <div data-upload-state="success" class="hidden break-words rounded-3xl border border-emerald-100 bg-emerald-50 px-4 py-4 text-sm leading-6 text-emerald-800">
            <span class="font-semibold">{{ $form['states']['success_title'] }}</span>
            {{ ' '.$form['states']['success_text'] }}
        </div>

        <div data-upload-state="error" class="{{ $initialClientError !== '' ? '' : 'hidden' }} break-words rounded-3xl border border-rose-100 bg-rose-50 px-4 py-4 text-sm leading-6 text-rose-800">
            <span class="font-semibold">{{ $form['states']['error_title'] }}</span>
            <span data-upload-error-text>{{ $initialClientError !== '' ? ' '.$initialClientError : ' '.$form['states']['error_text'] }}</span>
        </div>
    </div>

    <label class="ring-focus inline-flex min-w-0 items-start gap-3 rounded-[1.25rem] border border-slate-200 bg-white px-4 py-4 text-sm leading-6 text-slate-600" data-upload-consent-wrap>
        <input
            id="{{ $consentInputId }}"
            type="checkbox"
            name="consent_personal_data"
            value="1"
            class="mt-1 h-4 w-4 rounded border-slate-300 text-accent focus:ring-accent"
            @checked(old('consent_personal_data'))
            required
            data-upload-consent
        >
        <span class="min-w-0 break-words">{{ $form['consent_label'] }}</span>
    </label>

    @error('consent_personal_data')
        <p class="text-sm leading-6 text-rose-700">{{ $message }}</p>
    @enderror

    <p class="hidden text-sm leading-6 text-rose-700" data-upload-consent-error>
        Нужно отметить согласие на обработку данных, чтобы перейти к расчёту.
    </p>

    <div class="absolute -left-[9999px] top-auto h-px w-px overflow-hidden" aria-hidden="true">
        <label for="website">Website</label>
        <input
            id="website"
            type="text"
            name="website"
            value="{{ old('website') }}"
            autocomplete="off"
            tabindex="-1"
        >
    </div>

        <div class="quiet-divider">
            <div class="cta-stack cta-stack--upload">
                <div class="cta-stack__text upload-submit-meta">
                    <p class="legal-copy cta-stack__lead">
                        {{ $footerText }}
                    </p>
                    <p class="upload-submit-hint" data-upload-submit-hint>{{ $helperIdleText }}</p>
                </div>

            <x-button
                type="submit"
                size="lg"
                class="cta-stack__button"
                aria-label="{{ $submitLabel }}"
                disabled
                data-upload-submit
                data-default-label="{{ $submitLabel }}"
                data-loading-label="{{ $loadingLabel }}"
                data-helper-idle="{{ $helperIdleText }}"
                data-helper-ready="{{ $helperReadyText }}"
                data-helper-consent="{{ $helperConsentText }}"
                data-helper-file="{{ $helperFileText }}"
                data-helper-uploading="{{ $helperUploadingText }}"
            >
                {{ $submitLabel }}
            </x-button>
        </div>
    </div>
</form>
</div>

@if($captchaRequired && $turnstileSiteKey !== '')
    @push('scripts')
        <script>
            (function () {
                const updateCaptchaToken = function (value) {
                    document.querySelectorAll('[data-captcha-token]').forEach(function (field) {
                        if (field instanceof HTMLInputElement) {
                            field.value = value || '';
                        }
                    });
                };

                window.helpzaimTurnstileCallback = function (token) {
                    updateCaptchaToken(token);
                };

                window.helpzaimTurnstileExpired = function () {
                    updateCaptchaToken('');
                };

                window.helpzaimTurnstileError = function () {
                    updateCaptchaToken('');
                };
            })();
        </script>
    @endpush
@endif

@push('scripts')
    <script>
        (function () {
            const forms = document.querySelectorAll('[data-upload-intake-form]');

            forms.forEach(function (form) {
                const input = form.querySelector('[data-upload-input]');
                const dropzone = form.querySelector('[data-upload-dropzone]');
                const title = form.querySelector('[data-upload-title]');
                const description = form.querySelector('[data-upload-description]');
                const fileName = form.querySelector('[data-upload-file-name]');
                const fileSummary = form.querySelector('[data-upload-file-summary]');
                const fileSummaryText = form.querySelector('[data-upload-file-summary-text]');
                const fileList = form.querySelector('[data-upload-file-list]');
                const submitButton = form.querySelector('[data-upload-submit]');
                const consent = form.querySelector('[data-upload-consent]');
                const consentError = form.querySelector('[data-upload-consent-error]');
                const submitHint = form.querySelector('[data-upload-submit-hint]');
                const uploadingState = form.querySelector('[data-upload-state="uploading"]');
                const successState = form.querySelector('[data-upload-state="success"]');
                const errorState = form.querySelector('[data-upload-state="error"]');
                const errorText = form.querySelector('[data-upload-error-text]');
                const formStates = [uploadingState, successState, errorState];
                const maxFiles = Number.parseInt(input.dataset.maxFiles || '', 10) || {{ $maxDocumentsPerRequest }};
                let submitting = false;

                if (!(input instanceof HTMLInputElement) || !(dropzone instanceof HTMLElement)) {
                    return;
                }

                const formatFileSize = function (size) {
                    if (!Number.isFinite(size) || size <= 0) {
                        return '';
                    }

                    if (size >= 1024 * 1024) {
                        return (size / 1024 / 1024).toFixed(1).replace('.', ',') + ' МБ';
                    }

                    return Math.max(1, Math.round(size / 1024)) + ' КБ';
                };

                const setVisibleState = function (stateName) {
                    formStates.forEach(function (stateNode) {
                        if (!(stateNode instanceof HTMLElement)) {
                            return;
                        }

                        const shouldShow = stateNode.dataset.uploadState === stateName;
                        stateNode.classList.toggle('hidden', !shouldShow);
                    });
                };

                const clearStateMessages = function () {
                    setVisibleState('');
                    if (errorText instanceof HTMLElement) {
                        errorText.textContent = ' ' + @json($form['states']['error_text']);
                    }
                };

                const showError = function (message) {
                    if (errorText instanceof HTMLElement) {
                        errorText.textContent = ' ' + message;
                    }

                    setVisibleState('error');
                };

                const updateSubmitState = function () {
                    const files = input.files instanceof FileList ? Array.from(input.files) : [];
                    const hasFiles = files.length > 0;
                    const hasConsent = consent instanceof HTMLInputElement ? consent.checked : true;
                    const isReady = hasFiles && hasConsent && !submitting;
                    const helperIdle = submitButton instanceof HTMLElement ? submitButton.dataset.helperIdle || '' : '';
                    const helperReady = submitButton instanceof HTMLElement ? submitButton.dataset.helperReady || '' : '';
                    const helperConsent = submitButton instanceof HTMLElement ? submitButton.dataset.helperConsent || '' : '';
                    const helperFile = submitButton instanceof HTMLElement ? submitButton.dataset.helperFile || '' : '';
                    const helperUploading = submitButton instanceof HTMLElement ? submitButton.dataset.helperUploading || '' : '';

                    if (submitButton instanceof HTMLButtonElement) {
                        submitButton.disabled = !isReady;
                    }

                    if (submitHint instanceof HTMLElement) {
                        if (submitting) {
                            submitHint.textContent = helperUploading;
                        } else if (!hasFiles) {
                            submitHint.textContent = helperFile || helperIdle;
                        } else if (!hasConsent) {
                            submitHint.textContent = helperConsent || helperIdle;
                        } else {
                            submitHint.textContent = helperReady || helperIdle;
                        }
                    }

                    if (consentError instanceof HTMLElement) {
                        consentError.classList.toggle('hidden', hasConsent || !hasFiles);
                    }
                };

                const renderSelectedFile = function (files) {
                    const selectedFiles = files instanceof FileList ? Array.from(files) : [];
                    const selectedFile = selectedFiles.length > 0 ? selectedFiles[0] : null;

                    if (!(title instanceof HTMLElement) || !(description instanceof HTMLElement) || !(fileName instanceof HTMLElement)) {
                        return;
                    }

                    if (selectedFile === null) {
                        title.textContent = title.dataset.defaultTitle || '';
                        fileName.textContent = '';
                        fileName.classList.add('hidden');
                        description.classList.remove('hidden');
                        dropzone.classList.remove('upload-dropzone-has-file');
                        if (fileSummary instanceof HTMLElement) {
                            fileSummary.classList.add('hidden');
                        }
                        if (fileList instanceof HTMLElement) {
                            fileList.innerHTML = '';
                        }
                        if (fileSummaryText instanceof HTMLElement) {
                            fileSummaryText.textContent = '';
                        }
                        updateSubmitState();

                        return;
                    }

                    title.textContent = title.dataset.selectedTitle || (title.dataset.defaultTitle || '');
                    if (selectedFiles.length === 1) {
                        fileName.textContent = selectedFile.name;
                    } else {
                        const firstName = selectedFiles[0].name;
                        fileName.textContent = `${selectedFiles.length} файлов: ${firstName}${selectedFiles.length > 1 ? ` и ещё ${selectedFiles.length - 1}` : ''}`;
                    }
                    fileName.classList.remove('hidden');
                    description.classList.add('hidden');
                    dropzone.classList.add('upload-dropzone-has-file');

                    if (fileSummary instanceof HTMLElement) {
                        fileSummary.classList.remove('hidden');
                    }

                    if (fileSummaryText instanceof HTMLElement) {
                        const totalSize = selectedFiles.reduce(function (sum, currentFile) {
                            return sum + (Number.isFinite(currentFile.size) ? currentFile.size : 0);
                        }, 0);
                        fileSummaryText.textContent = selectedFiles.length === 1
                            ? '1 файл · ' + formatFileSize(totalSize)
                            : String(selectedFiles.length) + ' файлов · ' + formatFileSize(totalSize);
                    }

                    if (fileList instanceof HTMLElement) {
                        fileList.innerHTML = selectedFiles.map(function (currentFile, index) {
                            const safeName = String(currentFile.name)
                                .replaceAll('&', '&amp;')
                                .replaceAll('<', '&lt;')
                                .replaceAll('>', '&gt;');
                            const sizeLabel = formatFileSize(currentFile.size);

                            return ''
                                + '<li class="upload-selected-files-item">'
                                + '<span class="upload-selected-files-name">' + safeName + '</span>'
                                + '<span class="upload-selected-files-size">' + sizeLabel + '</span>'
                                + '<button type="button" class="upload-selected-files-remove" data-upload-remove-index="' + index + '" aria-label="Удалить файл ' + safeName + '">Удалить</button>'
                                + '</li>';
                        }).join('');
                    }

                    clearStateMessages();
                    updateSubmitState();
                };

                const assignFiles = function (files) {
                    if (!(files instanceof FileList) || files.length === 0) {
                        return;
                    }

                    if (files.length > maxFiles) {
                        showError(`Можно загрузить не больше ${maxFiles} файлов за один раз.`);
                        updateSubmitState();
                        return;
                    }

                    try {
                        const transfer = new DataTransfer();
                        Array.from(files).forEach(function (file) {
                            transfer.items.add(file);
                        });
                        input.files = transfer.files;
                    } catch (error) {
                        try {
                            input.files = files;
                        } catch (secondaryError) {
                            return;
                        }
                    }

                    renderSelectedFile(input.files);
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                };

                const removeFileAtIndex = function (indexToRemove) {
                    const currentFiles = input.files instanceof FileList ? Array.from(input.files) : [];
                    if (!Number.isInteger(indexToRemove) || indexToRemove < 0 || indexToRemove >= currentFiles.length) {
                        return;
                    }

                    const nextFiles = currentFiles.filter(function (_, index) {
                        return index !== indexToRemove;
                    });

                    if (nextFiles.length === 0) {
                        try {
                            input.value = '';
                        } catch (error) {
                            // noop
                        }

                        renderSelectedFile(input.files);
                        clearStateMessages();
                        updateSubmitState();

                        return;
                    }

                    const transfer = new DataTransfer();
                    nextFiles.forEach(function (file) {
                        transfer.items.add(file);
                    });
                    input.files = transfer.files;

                    renderSelectedFile(input.files);
                    clearStateMessages();
                    updateSubmitState();
                };

                ['dragenter', 'dragover'].forEach(function (eventName) {
                    dropzone.addEventListener(eventName, function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        dropzone.classList.add('upload-dropzone-active');
                    });
                });

                ['dragleave', 'dragend'].forEach(function (eventName) {
                    dropzone.addEventListener(eventName, function (event) {
                        event.preventDefault();
                        event.stopPropagation();
                        dropzone.classList.remove('upload-dropzone-active');
                    });
                });

                dropzone.addEventListener('drop', function (event) {
                    event.preventDefault();
                    event.stopPropagation();
                    dropzone.classList.remove('upload-dropzone-active');

                    if (event.dataTransfer instanceof DataTransfer) {
                        assignFiles(event.dataTransfer.files);
                    }
                });

                input.addEventListener('change', function () {
                    if (input.files instanceof FileList && input.files.length > maxFiles) {
                        try {
                            input.value = '';
                        } catch (error) {
                            // noop
                        }
                        renderSelectedFile(input.files);
                        showError(`Можно загрузить не больше ${maxFiles} файлов за один раз.`);
                        updateSubmitState();
                        return;
                    }
                    renderSelectedFile(input.files);
                });

                if (fileList instanceof HTMLElement) {
                    fileList.addEventListener('click', function (event) {
                        const target = event.target;
                        if (!(target instanceof HTMLElement)) {
                            return;
                        }

                        const removeButton = target.closest('[data-upload-remove-index]');
                        if (!(removeButton instanceof HTMLButtonElement)) {
                            return;
                        }

                        const index = Number.parseInt(removeButton.dataset.uploadRemoveIndex || '', 10);
                        if (!Number.isInteger(index)) {
                            return;
                        }

                        removeFileAtIndex(index);
                    });
                }

                if (consent instanceof HTMLInputElement) {
                    consent.addEventListener('change', function () {
                        if (consent.checked) {
                            clearStateMessages();
                        }
                        updateSubmitState();
                    });
                }

                form.addEventListener('submit', function (event) {
                    const files = input.files instanceof FileList ? Array.from(input.files) : [];
                    const hasFiles = files.length > 0;
                    const hasConsent = consent instanceof HTMLInputElement ? consent.checked : true;

                    if (!hasFiles || !hasConsent) {
                        event.preventDefault();
                        submitting = false;
                        if (!hasFiles) {
                            showError(submitButton instanceof HTMLElement ? submitButton.dataset.helperFile || 'Добавьте хотя бы один документ или ZIP-архив с файлами.' : 'Добавьте хотя бы один документ.');
                        } else {
                            showError(submitButton instanceof HTMLElement ? submitButton.dataset.helperConsent || 'Нужно отметить согласие на обработку данных, чтобы продолжить.' : 'Нужно отметить согласие на обработку данных.');
                        }
                        updateSubmitState();
                        return;
                    }

                    if (submitting) {
                        event.preventDefault();
                        return;
                    }

                    submitting = true;
                    setVisibleState('uploading');

                    if (submitButton instanceof HTMLButtonElement) {
                        submitButton.disabled = true;
                        submitButton.textContent = submitButton.dataset.loadingLabel || submitButton.textContent || 'Считаем сумму...';
                    }

                    updateSubmitState();
                });

                renderSelectedFile(input.files);
                updateSubmitState();
            });
        })();
    </script>
@endpush
