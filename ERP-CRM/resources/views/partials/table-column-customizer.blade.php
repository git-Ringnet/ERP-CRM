<!-- Global Table Column Customizer (BS 02: Ẩn/hiện, kéo đổi vị trí, thay đổi độ rộng cột) -->
<style>
    th.col-customizable {
        position: relative;
    }
    .col-resize-handle {
        position: absolute;
        top: 0;
        right: 0;
        width: 6px;
        height: 100%;
        cursor: col-resize;
        user-select: none;
        z-index: 15;
    }
    .col-resize-handle:hover,
    .col-resize-handle.active {
        background-color: rgba(59, 130, 246, 0.45);
    }
    .col-customizer-item.dragging {
        opacity: 0.45;
        background-color: #eff6ff;
    }
</style>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const STORAGE_PREFIX = 'erp_table_cols_v1:';

    document.querySelectorAll('table[data-module]').forEach((table) => {
        if (table.dataset.colCustomizerInit) return;
        table.dataset.colCustomizerInit = '1';

        const moduleName = table.getAttribute('data-module');
        if (!moduleName) return;

        const theadRow = table.querySelector('thead tr');
        if (!theadRow) return;

        const headerCells = Array.from(theadRow.children);
        if (headerCells.length < 3) return;

        // Assign stable column keys to every th
        const cols = headerCells.map((th, idx) => {
            const key = th.getAttribute('data-col') || `idx_${idx}`;
            th.setAttribute('data-col-key', key);
            th.classList.add('col-customizable');
            const title = th.getAttribute('data-col-title')
                || th.textContent.replace(/\s+/g, ' ').trim()
                || `Cột ${idx + 1}`;
            return { key, title, idx };
        });

        const storageKey = STORAGE_PREFIX + moduleName;

        const loadState = () => {
            try {
                const raw = localStorage.getItem(storageKey);
                return raw ? JSON.parse(raw) : { order: [], hidden: [], widths: {} };
            } catch {
                return { order: [], hidden: [], widths: {} };
            }
        };

        const saveState = (state) => {
            try {
                localStorage.setItem(storageKey, JSON.stringify(state));
            } catch {}
        };

        const getRowCellsByKey = (row) => {
            const map = new Map();
            const cells = Array.from(row.children);
            // Skip empty-state colspan rows
            if (cells.length === 1 && cells[0].hasAttribute('colspan')) return null;
            const currentHeaders = Array.from(theadRow.children);
            currentHeaders.forEach((th, i) => {
                if (cells[i]) map.set(th.getAttribute('data-col-key'), cells[i]);
            });
            return map;
        };

        const applyState = () => {
            const state = loadState();
            const currentHeaders = Array.from(theadRow.children);
            const headerByKey = new Map(currentHeaders.map(th => [th.getAttribute('data-col-key'), th]));

            // 1. Reorder columns if saved order matches valid keys
            const desiredOrder = [
                ...(state.order || []).filter(k => headerByKey.has(k)),
                ...currentHeaders.map(th => th.getAttribute('data-col-key')).filter(k => !(state.order || []).includes(k))
            ];

            const tbodyRows = Array.from(table.querySelectorAll('tbody tr'));
            const rowMaps = tbodyRows.map(tr => ({ tr, map: getRowCellsByKey(tr) }));

            desiredOrder.forEach((key) => {
                const th = headerByKey.get(key);
                if (th) theadRow.appendChild(th);
            });

            rowMaps.forEach(({ tr, map }) => {
                if (!map) return;
                desiredOrder.forEach((key) => {
                    const td = map.get(key);
                    if (td) tr.appendChild(td);
                });
            });

            // 2. Apply visibility & widths
            const hiddenSet = new Set(state.hidden || []);
            const widths = state.widths || {};
            const orderedHeaders = Array.from(theadRow.children);

            orderedHeaders.forEach((th, colIndex) => {
                const key = th.getAttribute('data-col-key');
                const isHidden = hiddenSet.has(key);
                th.style.display = isHidden ? 'none' : '';
                if (widths[key]) {
                    th.style.width = widths[key] + 'px';
                    th.style.minWidth = widths[key] + 'px';
                } else {
                    th.style.width = '';
                    th.style.minWidth = '';
                }

                tbodyRows.forEach((tr) => {
                    const cells = tr.children;
                    if (cells.length === 1 && cells[0].hasAttribute('colspan')) {
                        if (colIndex === 0) {
                            const visibleCount = orderedHeaders.filter(h => !hiddenSet.has(h.getAttribute('data-col-key'))).length;
                            cells[0].setAttribute('colspan', Math.max(1, visibleCount));
                        }
                        return;
                    }
                    if (cells[colIndex]) {
                        cells[colIndex].style.display = isHidden ? 'none' : '';
                    }
                });
            });
        };

        // Add resize handles to each th
        Array.from(theadRow.children).forEach((th) => {
            const handle = document.createElement('span');
            handle.className = 'col-resize-handle';
            handle.title = 'Kéo để thay đổi độ rộng cột';
            handle.addEventListener('click', (e) => e.stopPropagation());
            handle.addEventListener('mousedown', (e) => {
                e.preventDefault();
                e.stopPropagation();
                handle.classList.add('active');
                const startX = e.pageX;
                const startWidth = th.getBoundingClientRect().width;
                const key = th.getAttribute('data-col-key');

                const onMouseMove = (moveEvent) => {
                    const newWidth = Math.max(50, Math.round(startWidth + (moveEvent.pageX - startX)));
                    th.style.width = newWidth + 'px';
                    th.style.minWidth = newWidth + 'px';
                };

                const onMouseUp = () => {
                    handle.classList.remove('active');
                    document.removeEventListener('mousemove', onMouseMove);
                    document.removeEventListener('mouseup', onMouseUp);
                    const state = loadState();
                    state.widths = state.widths || {};
                    state.widths[key] = Math.round(th.getBoundingClientRect().width);
                    saveState(state);
                };

                document.addEventListener('mousemove', onMouseMove);
                document.addEventListener('mouseup', onMouseUp);
            });
            th.appendChild(handle);
        });

        // Build toolbar button + popover right above table container
        const tableWrapper = table.closest('.overflow-x-auto') || table.parentElement;
        if (tableWrapper && tableWrapper.parentElement) {
            const bar = document.createElement('div');
            bar.className = 'flex justify-end items-center px-4 py-2 bg-gray-50/70 border-b border-gray-200 relative';

            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-100 shadow-2xs transition-colors';
            btn.innerHTML = '<i class="fas fa-columns text-primary"></i><span>Tùy chỉnh cột</span>';

            const panel = document.createElement('div');
            panel.className = 'hidden absolute right-4 top-10 z-50 w-72 bg-white border border-gray-300 rounded-xl shadow-xl p-3 text-xs';

            const renderPanel = () => {
                const state = loadState();
                const hiddenSet = new Set(state.hidden || []);
                const currentHeaders = Array.from(theadRow.children);

                panel.innerHTML = `
                    <div class="flex items-center justify-between pb-2 mb-2 border-b border-gray-200">
                        <span class="font-bold text-gray-800"><i class="fas fa-sliders-h mr-1 text-primary"></i>Cột hiển thị (kéo để đổi vị trí)</span>
                        <button type="button" class="col-reset-btn text-[11px] text-blue-600 hover:underline font-semibold">Mặc định</button>
                    </div>
                    <div class="col-list space-y-1 max-h-64 overflow-y-auto pr-1"></div>
                `;

                const listEl = panel.querySelector('.col-list');
                let draggedKey = null;

                currentHeaders.forEach((th) => {
                    const key = th.getAttribute('data-col-key');
                    const title = th.getAttribute('data-col-title')
                        || th.textContent.replace(/\s+/g, ' ').trim()
                        || key;

                    const item = document.createElement('div');
                    item.className = 'col-customizer-item flex items-center justify-between gap-2 px-2 py-1.5 rounded border border-gray-100 hover:bg-gray-50 cursor-grab';
                    item.draggable = true;
                    item.dataset.colKey = key;

                    item.innerHTML = `
                        <label class="flex items-center gap-2 flex-1 cursor-pointer select-none truncate">
                            <input type="checkbox" class="rounded border-gray-300 text-primary focus:ring-primary" ${!hiddenSet.has(key) ? 'checked' : ''}>
                            <span class="truncate text-gray-700 font-medium">${title.replace(/</g, '&lt;')}</span>
                        </label>
                        <i class="fas fa-grip-vertical text-gray-400"></i>
                    `;

                    item.querySelector('input[type="checkbox"]').addEventListener('change', (e) => {
                        const st = loadState();
                        const set = new Set(st.hidden || []);
                        if (e.target.checked) {
                            set.delete(key);
                        } else {
                            // Keep at least 1 visible column
                            if (set.size + 1 >= currentHeaders.length) {
                                e.target.checked = true;
                                return;
                            }
                            set.add(key);
                        }
                        st.hidden = Array.from(set);
                        saveState(st);
                        applyState();
                    });

                    item.addEventListener('dragstart', () => {
                        draggedKey = key;
                        item.classList.add('dragging');
                    });
                    item.addEventListener('dragend', () => {
                        item.classList.remove('dragging');
                        draggedKey = null;
                    });
                    item.addEventListener('dragover', (e) => e.preventDefault());
                    item.addEventListener('drop', (e) => {
                        e.preventDefault();
                        if (!draggedKey || draggedKey === key) return;
                        const st = loadState();
                        const order = Array.from(theadRow.children).map(h => h.getAttribute('data-col-key'));
                        const fromIdx = order.indexOf(draggedKey);
                        const toIdx = order.indexOf(key);
                        if (fromIdx === -1 || toIdx === -1) return;
                        order.splice(fromIdx, 1);
                        order.splice(toIdx, 0, draggedKey);
                        st.order = order;
                        saveState(st);
                        applyState();
                        renderPanel();
                    });

                    listEl.appendChild(item);
                });

                panel.querySelector('.col-reset-btn').addEventListener('click', () => {
                    localStorage.removeItem(storageKey);
                    window.location.reload();
                });
            };

            btn.addEventListener('click', (e) => {
                e.stopPropagation();
                renderPanel();
                panel.classList.toggle('hidden');
            });

            document.addEventListener('click', (e) => {
                if (!panel.contains(e.target) && !btn.contains(e.target)) {
                    panel.classList.add('hidden');
                }
            });

            bar.appendChild(btn);
            bar.appendChild(panel);
            tableWrapper.parentElement.insertBefore(bar, tableWrapper);
        }

        // Apply saved state on initial load
        applyState();
    });
});
</script>
