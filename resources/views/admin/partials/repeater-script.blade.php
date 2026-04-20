@push('scripts')
    <script>
        (function () {
            let draggedRow = null;

            function escapeRegex(value) {
                return value.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            }

            function getListForButton(button) {
                const key = button.dataset.repeaterAdd;

                if (! key) {
                    return null;
                }

                const scope = button.closest('form') || document;

                return scope.querySelector('[data-repeater-list="' + key + '"]');
            }

            function getTemplateForButton(button) {
                const key = button.dataset.repeaterAdd;

                if (! key) {
                    return null;
                }

                return document.querySelector('[data-repeater-template="' + key + '"]');
            }

            function getRows(list) {
                return Array.from(list.children).filter(function (child) {
                    return child.hasAttribute('data-repeater-row');
                });
            }

            function updateFieldNames(row, prefix, index) {
                if (! prefix) {
                    return;
                }

                const pattern = new RegExp('^' + escapeRegex(prefix) + '\\[(?:__INDEX__|\\d+)\\]');

                row.querySelectorAll('[name]').forEach(function (field) {
                    const currentName = field.getAttribute('name');

                    if (! currentName) {
                        return;
                    }

                    const nextName = currentName
                        .replace(/__INDEX__/g, String(index))
                        .replace(pattern, prefix + '[' + index + ']');

                    field.setAttribute('name', nextName);
                });
            }

            function reindexList(list) {
                if (! list) {
                    return;
                }

                const rows = getRows(list);
                const mixedPrefixes = list.dataset.mixedPrefixes === 'true';
                const listPrefix = list.dataset.fieldPrefix || '';
                const counters = {};

                rows.forEach(function (row, position) {
                    const prefix = row.dataset.fieldPrefix || listPrefix;

                    if (prefix) {
                        const localIndex = mixedPrefixes ? (counters[prefix] || 0) : position;
                        counters[prefix] = localIndex + 1;
                        updateFieldNames(row, prefix, localIndex);
                    }

                    row.dataset.position = String(position);

                    row.querySelectorAll('[data-sort-order-input]').forEach(function (input) {
                        input.value = String(position);
                    });
                });

                if (mixedPrefixes) {
                    const addPrefix = list.dataset.addPrefix || '';

                    if (addPrefix) {
                        list.dataset.nextIndex = String(counters[addPrefix] || 0);
                    }

                    return;
                }

                list.dataset.nextIndex = String(rows.length);
            }

            function getDragAfterElement(list, clientY) {
                const rows = getRows(list).filter(function (row) {
                    return row !== draggedRow;
                });

                let closest = {
                    offset: Number.NEGATIVE_INFINITY,
                    element: null,
                };

                rows.forEach(function (row) {
                    const box = row.getBoundingClientRect();
                    const offset = clientY - box.top - box.height / 2;

                    if (offset < 0 && offset > closest.offset) {
                        closest = {
                            offset: offset,
                            element: row,
                        };
                    }
                });

                return closest.element;
            }

            function cleanupDragState() {
                document.querySelectorAll('.admin-sortable-row--dragging').forEach(function (row) {
                    row.classList.remove('admin-sortable-row--dragging');
                });

                document.querySelectorAll('.admin-sortable-list--active').forEach(function (list) {
                    list.classList.remove('admin-sortable-list--active');
                });

                draggedRow = null;
            }

            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('[data-repeater-list]').forEach(function (list) {
                    reindexList(list);
                });
            });

            document.addEventListener('click', function (event) {
                const addButton = event.target.closest('[data-repeater-add]');

                if (addButton) {
                    const list = getListForButton(addButton);
                    const template = getTemplateForButton(addButton);

                    if (! list || ! template) {
                        return;
                    }

                    const nextIndex = Number(list.dataset.nextIndex || 0);
                    const markup = template.innerHTML.replace(/__INDEX__/g, String(nextIndex)).trim();
                    const wrapper = document.createElement('div');
                    wrapper.innerHTML = markup;

                    const node = wrapper.firstElementChild;

                    if (node) {
                        list.appendChild(node);
                        list.dataset.nextIndex = String(nextIndex + 1);
                        reindexList(list);
                    }

                    return;
                }

                const removeButton = event.target.closest('[data-repeater-remove]');

                if (removeButton) {
                    const row = removeButton.closest('[data-repeater-row]');

                    if (row) {
                        const list = row.parentElement;
                        row.remove();

                        if (list instanceof HTMLElement && list.hasAttribute('data-repeater-list')) {
                            reindexList(list);
                        }
                    }
                }
            });

            document.addEventListener('dragstart', function (event) {
                const handle = event.target.closest('[data-drag-handle]');

                if (! handle) {
                    return;
                }

                const row = handle.closest('[data-repeater-row]');

                if (! row) {
                    return;
                }

                draggedRow = row;
                row.classList.add('admin-sortable-row--dragging');

                const list = row.parentElement;

                if (list instanceof HTMLElement && list.hasAttribute('data-repeater-list')) {
                    list.classList.add('admin-sortable-list--active');
                }

                if (event.dataTransfer) {
                    event.dataTransfer.effectAllowed = 'move';
                    event.dataTransfer.setData('text/plain', row.dataset.position || 'move');
                }
            });

            document.addEventListener('dragover', function (event) {
                if (! draggedRow) {
                    return;
                }

                const list = event.target.closest('[data-repeater-list]');

                if (! list || list !== draggedRow.parentElement) {
                    return;
                }

                event.preventDefault();

                const afterElement = getDragAfterElement(list, event.clientY);

                if (afterElement === null) {
                    list.appendChild(draggedRow);
                } else {
                    list.insertBefore(draggedRow, afterElement);
                }
            });

            document.addEventListener('drop', function (event) {
                if (! draggedRow) {
                    return;
                }

                const list = draggedRow.parentElement;

                if (list instanceof HTMLElement && list.hasAttribute('data-repeater-list')) {
                    event.preventDefault();
                    reindexList(list);
                }

                cleanupDragState();
            });

            document.addEventListener('dragend', function () {
                if (draggedRow && draggedRow.parentElement instanceof HTMLElement && draggedRow.parentElement.hasAttribute('data-repeater-list')) {
                    reindexList(draggedRow.parentElement);
                }

                cleanupDragState();
            });
        })();
    </script>
@endpush
