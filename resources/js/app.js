import './bootstrap';

const toggleUploadState = (root, state) => {
    root.querySelectorAll('[data-upload-state]').forEach((node) => {
        const active = node.dataset.uploadState === state;
        node.classList.toggle('hidden', !active);
    });
};

const appendHtml = (target, html) => {
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    target.append(template.content);
};

document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('[data-upload-intake-form]').forEach((uploadForm) => {
        const fileInput = uploadForm.querySelector('[data-upload-input]');

        if (!(fileInput instanceof HTMLInputElement)) {
            return;
        }

        const startedAtInput = uploadForm.querySelector('input[data-form-started-at]');
        if (startedAtInput instanceof HTMLInputElement) {
            startedAtInput.value = Math.floor(Date.now() / 1000).toString();
        }

        fileInput.addEventListener('change', () => {
            if (fileInput.files?.length) {
                toggleUploadState(uploadForm, 'idle');
            }
        });

        uploadForm.addEventListener('submit', () => {
            if (!fileInput.files?.length) {
                toggleUploadState(uploadForm, 'error');
                return;
            }

            toggleUploadState(uploadForm, 'uploading');
        });
    });

    document.querySelectorAll('[data-home-load-more]').forEach((button) => {
        if (!(button instanceof HTMLButtonElement)) {
            return;
        }

        button.addEventListener('click', async () => {
            const targetId = button.dataset.target;
            const url = button.dataset.url;
            const offset = Number(button.dataset.offset ?? '0');
            const limit = Number(button.dataset.limit ?? '3');
            const defaultLabel = button.dataset.defaultLabel ?? button.textContent?.trim() ?? 'Показать ещё';

            if (!targetId || !url || !Number.isFinite(offset) || !Number.isFinite(limit)) {
                return;
            }

            const target = document.getElementById(targetId);
            if (!(target instanceof HTMLElement)) {
                return;
            }

            button.disabled = true;
            button.classList.add('is-loading');
            button.textContent = 'Загружаем...';

            try {
                const response = await fetch(`${url}?offset=${offset}&limit=${limit}`, {
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'application/json',
                    },
                    credentials: 'same-origin',
                });

                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}`);
                }

                const payload = await response.json();
                const html = typeof payload.html === 'string' ? payload.html : '';

                if (html !== '') {
                    appendHtml(target, html);
                }

                const nextOffset = Number(payload.next_offset ?? offset);
                const hasMore = Boolean(payload.has_more);

                button.dataset.offset = String(nextOffset);

                if (!hasMore) {
                    const shell = button.closest('.simple-load-more');
                    if (shell instanceof HTMLElement) {
                        shell.remove();
                    } else {
                        button.remove();
                    }
                    return;
                }

                button.disabled = false;
                button.classList.remove('is-loading');
                button.textContent = defaultLabel;
            } catch (error) {
                button.disabled = false;
                button.classList.remove('is-loading');
                button.textContent = 'Попробовать ещё раз';
                console.error(error);
            }
        });
    });

    document.querySelectorAll('[data-case-gallery]').forEach((gallery) => {
        const slides = Array.from(gallery.querySelectorAll('[data-case-gallery-slide]'));
        const thumbs = Array.from(gallery.querySelectorAll('[data-case-gallery-thumb]'));
        const prevButton = gallery.querySelector('[data-case-gallery-prev]');
        const nextButton = gallery.querySelector('[data-case-gallery-next]');

        if (slides.length <= 1) {
            return;
        }

        let currentIndex = slides.findIndex((slide) => slide.classList.contains('is-active'));
        if (currentIndex < 0) {
            currentIndex = 0;
        }

        const syncState = (index) => {
            slides.forEach((slide, slideIndex) => {
                const active = slideIndex === index;
                slide.classList.toggle('is-active', active);
                slide.setAttribute('aria-hidden', active ? 'false' : 'true');
            });

            thumbs.forEach((thumb, thumbIndex) => {
                const active = thumbIndex === index;
                thumb.classList.toggle('is-active', active);
                thumb.setAttribute('aria-selected', active ? 'true' : 'false');
            });

            currentIndex = index;
        };

        prevButton?.addEventListener('click', () => {
            const nextIndex = currentIndex === 0 ? slides.length - 1 : currentIndex - 1;
            syncState(nextIndex);
        });

        nextButton?.addEventListener('click', () => {
            const nextIndex = currentIndex === slides.length - 1 ? 0 : currentIndex + 1;
            syncState(nextIndex);
        });

        thumbs.forEach((thumb) => {
            thumb.addEventListener('click', () => {
                const index = Number(thumb.dataset.caseGalleryIndex ?? '0');
                if (!Number.isFinite(index) || index < 0 || index >= slides.length) {
                    return;
                }

                syncState(index);
            });
        });
    });
});
