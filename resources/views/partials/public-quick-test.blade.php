@php
    $title = trim((string) ($title ?? 'Если договора нет под рукой'));
    $text = trim((string) ($text ?? 'Ответьте на 4 вопроса, и быстрый тест сравнит ваш долг с нормальным диапазоном по ставке. Так можно понять, есть ли явное расхождение и смысл идти дальше.'));
    $startLabel = trim((string) ($startLabel ?? 'Пройти тест'));
    $submitLabel = trim((string) ($submitLabel ?? 'Проверить по сумме'));
    $contactBaseUrl = trim((string) ($contactBaseUrl ?? ''));
    $defaultProduct = trim((string) ($defaultProduct ?? 'mfo'));
    $anchorId = trim((string) ($anchorId ?? ''));
    $compact = (bool) ($compact ?? false);
    $shellClass = trim((string) ($shellClass ?? ''));
    $introLabel = trim((string) ($introLabel ?? 'Быстрый тест'));
@endphp

<div
    @if ($anchorId !== '')
        id="{{ $anchorId }}"
    @endif
    class="result-fallback-card {{ $compact ? 'result-fallback-card--compact' : '' }} {{ $shellClass }}"
    data-quick-test
    data-contact-base="{{ $contactBaseUrl }}"
    data-default-product="{{ $defaultProduct }}"
>
    <div class="alt-stack">
        <div class="alt-stack__text result-fallback-copy">
            <p class="result-fallback-eyebrow">{{ $introLabel }}</p>
            <p class="result-fallback-title">{{ $title }}</p>
            <p class="result-fallback-text">{{ $text }}</p>
        </div>

        <div class="alt-stack__launch result-fallback-launch" data-quick-test-launch>
            <button type="button" class="result-fallback-button alt-stack__button" data-quick-test-open>{{ $startLabel }}</button>
            <p class="result-fallback-launch-note alt-stack__note">4 коротких вопроса, без загрузки документов</p>
        </div>
    </div>

    <div class="result-fallback-wizard hidden" data-quick-test-wizard>
        <div class="result-fallback-progress">
            <div class="result-fallback-progress-copy">
                <span class="result-fallback-progress-label">Быстрый тест</span>
                <strong data-quick-test-progress-text>Вопрос 1 из 4</strong>
            </div>

            <div class="result-fallback-progress-dots" aria-hidden="true">
                <span class="result-fallback-progress-dot" data-quick-test-progress-dot></span>
                <span class="result-fallback-progress-dot" data-quick-test-progress-dot></span>
                <span class="result-fallback-progress-dot" data-quick-test-progress-dot></span>
                <span class="result-fallback-progress-dot" data-quick-test-progress-dot></span>
            </div>
        </div>

        <div class="result-fallback-step" data-quick-test-step="0">
            <p class="result-fallback-step-title">Что у вас?</p>
            <p class="result-fallback-step-copy">Выберите тип договора, чтобы сравнивать долг с правильным диапазоном.</p>
            <label class="result-fallback-field">
                <span>Тип договора</span>
                <select data-quick-test-field="product">
                    <option value="mfo">Займ / МФО</option>
                    <option value="credit">Кредит</option>
                    <option value="mortgage">Ипотека</option>
                </select>
            </label>
        </div>

        <div class="result-fallback-step hidden" data-quick-test-step="1">
            <p class="result-fallback-step-title">Сколько дней прошло?</p>
            <p class="result-fallback-step-copy">Нужен примерный срок с момента, когда вам выдали деньги.</p>
            <label class="result-fallback-field">
                <span>Прошло дней</span>
                <input type="number" min="0" step="1" placeholder="Например, 2" data-quick-test-field="days">
            </label>
        </div>

        <div class="result-fallback-step hidden" data-quick-test-step="2">
            <p class="result-fallback-step-title">Сколько вам перевели?</p>
            <p class="result-fallback-step-copy">Укажите сумму, которую реально получили на карту или счёт.</p>
            <label class="result-fallback-field">
                <span>Сумма перевода</span>
                <input type="number" min="0" step="1" placeholder="10000" data-quick-test-field="received">
            </label>
        </div>

        <div class="result-fallback-step hidden" data-quick-test-step="3">
            <p class="result-fallback-step-title">Сколько сейчас должны?</p>
            <p class="result-fallback-step-copy">Сравним текущий долг с обычным диапазоном по ставке.</p>
            <label class="result-fallback-field">
                <span>Текущий долг</span>
                <input type="number" min="0" step="1" placeholder="15000" data-quick-test-field="owed">
            </label>
        </div>

        <p class="result-fallback-inline-error hidden" data-quick-test-error></p>

        <div class="result-fallback-actions">
            <button type="button" class="result-fallback-secondary-button" data-quick-test-back>Скрыть</button>
            <button type="button" class="result-fallback-button" data-quick-test-next>Дальше</button>
            <button type="button" class="result-fallback-button hidden" data-quick-test-submit>{{ $submitLabel }}</button>
        </div>
    </div>

    <div class="result-fallback-result hidden" data-quick-test-result>
        <p class="result-fallback-result-title" data-quick-test-result-title></p>
        <p class="result-fallback-result-copy" data-quick-test-result-copy></p>
        <a href="#" class="result-fallback-result-link hidden" data-quick-test-result-link>Написать мне</a>
        <div class="result-fallback-result-actions">
            <button type="button" class="result-fallback-secondary-button" data-quick-test-restart>Пройти заново</button>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            (function () {
                const roots = document.querySelectorAll('[data-quick-test]');
                if (!roots.length) {
                    return;
                }

                const formatMoney = function (value) {
                    return new Intl.NumberFormat('ru-RU', { maximumFractionDigits: 0 }).format(Math.max(0, Math.round(value))) + ' ₽';
                };

                roots.forEach(function (root) {
                    if (!(root instanceof HTMLElement) || root.dataset.quickTestBound === '1') {
                        return;
                    }

                    root.dataset.quickTestBound = '1';

                    const productField = root.querySelector('[data-quick-test-field="product"]');
                    const daysField = root.querySelector('[data-quick-test-field="days"]');
                    const receivedField = root.querySelector('[data-quick-test-field="received"]');
                    const owedField = root.querySelector('[data-quick-test-field="owed"]');
                    const submitButton = root.querySelector('[data-quick-test-submit]');
                    const openButton = root.querySelector('[data-quick-test-open]');
                    const nextButton = root.querySelector('[data-quick-test-next]');
                    const backButton = root.querySelector('[data-quick-test-back]');
                    const restartButton = root.querySelector('[data-quick-test-restart]');
                    const launchBox = root.querySelector('[data-quick-test-launch]');
                    const wizard = root.querySelector('[data-quick-test-wizard]');
                    const stepNodes = Array.from(root.querySelectorAll('[data-quick-test-step]'));
                    const errorBox = root.querySelector('[data-quick-test-error]');
                    const progressText = root.querySelector('[data-quick-test-progress-text]');
                    const progressDots = Array.from(root.querySelectorAll('[data-quick-test-progress-dot]'));
                    const resultBox = root.querySelector('[data-quick-test-result]');
                    const resultTitle = root.querySelector('[data-quick-test-result-title]');
                    const resultCopy = root.querySelector('[data-quick-test-result-copy]');
                    const resultLink = root.querySelector('[data-quick-test-result-link]');
                    const contactBase = root.dataset.contactBase || '';
                    const defaultProduct = root.dataset.defaultProduct || 'mfo';
                    let currentStep = 0;

                    if (productField instanceof HTMLSelectElement && defaultProduct !== '') {
                        const hasOption = Array.from(productField.options).some(function (option) {
                            return option.value === defaultProduct;
                        });

                        if (hasOption) {
                            productField.value = defaultProduct;
                        }
                    }

                    const clearError = function () {
                        if (!(errorBox instanceof HTMLElement)) {
                            return;
                        }

                        errorBox.textContent = '';
                        errorBox.classList.add('hidden');
                    };

                    const showError = function (message) {
                        if (!(errorBox instanceof HTMLElement)) {
                            return;
                        }

                        errorBox.textContent = message;
                        errorBox.classList.remove('hidden');
                    };

                    const focusCurrentStep = function () {
                        const currentNode = stepNodes[currentStep];
                        if (!(currentNode instanceof HTMLElement)) {
                            return;
                        }

                        const control = currentNode.querySelector('select, input');
                        if (control instanceof HTMLElement) {
                            window.requestAnimationFrame(function () {
                                control.focus();
                            });
                        }
                    };

                    const updateStepUi = function () {
                        stepNodes.forEach(function (stepNode, index) {
                            stepNode.classList.toggle('hidden', index !== currentStep);
                        });

                        if (progressText instanceof HTMLElement) {
                            progressText.textContent = 'Вопрос ' + String(currentStep + 1) + ' из ' + String(stepNodes.length);
                        }

                        progressDots.forEach(function (dot, index) {
                            dot.classList.toggle('is-active', index === currentStep);
                            dot.classList.toggle('is-complete', index < currentStep);
                        });

                        if (backButton instanceof HTMLButtonElement) {
                            backButton.textContent = currentStep === 0 ? 'Скрыть' : 'Назад';
                        }

                        if (nextButton instanceof HTMLButtonElement) {
                            nextButton.classList.toggle('hidden', currentStep === stepNodes.length - 1);
                        }

                        if (submitButton instanceof HTMLButtonElement) {
                            submitButton.classList.toggle('hidden', currentStep !== stepNodes.length - 1);
                        }

                        clearError();
                        focusCurrentStep();
                    };

                    const openWizard = function () {
                        launchBox?.classList.add('hidden');
                        resultBox?.classList.add('hidden');
                        wizard?.classList.remove('hidden');
                        currentStep = 0;
                        updateStepUi();
                    };

                    const closeWizard = function () {
                        wizard?.classList.add('hidden');
                        launchBox?.classList.remove('hidden');
                        clearError();
                    };

                    const resetFields = function () {
                        if (productField instanceof HTMLSelectElement) {
                            productField.value = defaultProduct;
                        }

                        [daysField, receivedField, owedField].forEach(function (field) {
                            if (field instanceof HTMLInputElement) {
                                field.value = '';
                            }
                        });
                    };

                    const validateCurrentStep = function () {
                        if (currentStep === 0) {
                            return true;
                        }

                        if (currentStep === 1) {
                            const days = Number(daysField instanceof HTMLInputElement ? daysField.value : '');
                            if (!Number.isFinite(days) || days < 0 || (daysField instanceof HTMLInputElement && daysField.value === '')) {
                                showError('Введите, пожалуйста, сколько дней прошло.');
                                return false;
                            }

                            return true;
                        }

                        if (currentStep === 2) {
                            const received = Number(receivedField instanceof HTMLInputElement ? receivedField.value : '');
                            if (!Number.isFinite(received) || received <= 0 || (receivedField instanceof HTMLInputElement && receivedField.value === '')) {
                                showError('Введите, пожалуйста, сколько вам перевели.');
                                return false;
                            }

                            return true;
                        }

                        if (currentStep === 3) {
                            const owed = Number(owedField instanceof HTMLInputElement ? owedField.value : '');
                            if (!Number.isFinite(owed) || owed <= 0 || (owedField instanceof HTMLInputElement && owedField.value === '')) {
                                showError('Введите, пожалуйста, сколько сейчас должны.');
                                return false;
                            }

                            return true;
                        }

                        return true;
                    };

                    const buildContactLink = function (message, linkText) {
                        if (!contactBase || !(resultLink instanceof HTMLAnchorElement)) {
                            return;
                        }

                        const isTelegramProfile = contactBase.includes('t.me/');
                        const divider = contactBase.includes('?') ? '&' : '?';

                        resultLink.href = isTelegramProfile
                            ? contactBase
                            : contactBase + divider + 'text=' + encodeURIComponent(message);
                        resultLink.textContent = linkText;
                        resultLink.classList.remove('hidden');
                    };

                    openButton?.addEventListener('click', function () {
                        openWizard();
                    });

                    nextButton?.addEventListener('click', function () {
                        if (!validateCurrentStep()) {
                            return;
                        }

                        currentStep = Math.min(currentStep + 1, stepNodes.length - 1);
                        updateStepUi();
                    });

                    backButton?.addEventListener('click', function () {
                        if (currentStep === 0) {
                            closeWizard();
                            return;
                        }

                        currentStep = Math.max(currentStep - 1, 0);
                        updateStepUi();
                    });

                    restartButton?.addEventListener('click', function () {
                        resetFields();
                        openWizard();
                    });

                    submitButton?.addEventListener('click', function () {
                        if (!validateCurrentStep()) {
                            return;
                        }

                        const product = productField instanceof HTMLSelectElement ? productField.value : 'mfo';
                        const days = Number(daysField instanceof HTMLInputElement ? daysField.value : 0);
                        const received = Number(receivedField instanceof HTMLInputElement ? receivedField.value : 0);
                        const owed = Number(owedField instanceof HTMLInputElement ? owedField.value : 0);

                        resultBox?.classList.remove('hidden');
                        wizard?.classList.add('hidden');
                        resultLink?.classList.add('hidden');

                        if (!resultTitle || !resultCopy) {
                            return;
                        }

                        let expectedMax = received;
                        let rateDescription = '';

                        if (product === 'mfo') {
                            expectedMax = received * (1 + 0.008 * days);
                            rateDescription = 'Для займа беру ориентир до 0,8% в день.';
                        } else if (product === 'mortgage') {
                            expectedMax = received * (1 + 0.30 * (days / 365));
                            rateDescription = 'Для ипотеки беру верхний ориентир 30% годовых.';
                        } else {
                            expectedMax = received * (1 + 0.65 * (days / 365));
                            rateDescription = 'Для кредита беру верхний ориентир 65% годовых.';
                        }

                        const difference = owed - expectedMax;
                        const threshold = product === 'mfo'
                            ? Math.max(300, received * 0.03)
                            : Math.max(1000, received * 0.02);
                        const productLabel = product === 'mfo'
                            ? 'займ / МФО'
                            : (product === 'mortgage' ? 'ипотека' : 'кредит');

                        if (difference > threshold) {
                            const roundedDifference = Math.round(difference / 100) * 100;

                            resultTitle.textContent = 'Да, похоже, сверху есть лишние начисления';
                            resultCopy.textContent = 'Быстрый тест показывает расхождение примерно на ' + formatMoney(roundedDifference) + '. ' + rateDescription;

                            buildContactLink([
                                'Здравствуйте. Быстрый тест показал вероятные допуслуги/страховки.',
                                'Тип: ' + productLabel,
                                'Получил(а): ' + formatMoney(received),
                                'Сейчас должен(на): ' + formatMoney(owed),
                                'Прошло дней: ' + String(days),
                                'Предполагаемое расхождение: ' + formatMoney(roundedDifference),
                                'Ссылка на страницу: ' + window.location.href,
                            ].join('\n'), 'Да, похоже есть допуслуги — написать мне');

                            return;
                        }

                        resultTitle.textContent = 'Явного расхождения не видно';
                        resultCopy.textContent = 'По цифрам всё выглядит близко к обычному диапазону. Но если вам перевели меньше, чем должно было прийти, всё равно лучше показать документы вручную.';

                        buildContactLink([
                            'Здравствуйте. По быстрому тесту явного расхождения не видно, но прошу проверить ситуацию вручную.',
                            'Тип: ' + productLabel,
                            'Получил(а): ' + formatMoney(received),
                            'Сейчас должен(на): ' + formatMoney(owed),
                            'Прошло дней: ' + String(days),
                            'Ссылка на страницу: ' + window.location.href,
                        ].join('\n'), 'Хочу, чтобы вы всё равно посмотрели');
                    });
                });
            })();
        </script>
    @endpush
@endonce
