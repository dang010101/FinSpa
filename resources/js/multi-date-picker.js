import {
    WEEKDAY_HEADERS,
    buildCalendarMonth,
    isValidIsoDate,
    todayIsoDate,
} from './quarter-hour-picker.js';

export function parseMultiDates(value) {
    const rawItems = Array.isArray(value)
        ? value
        : String(value ?? '').split(',');

    const unique = new Set();
    for (const item of rawItems) {
        if (typeof item !== 'string' && typeof item !== 'number') {
            continue;
        }
        const token = String(item).trim();
        if (isValidIsoDate(token)) {
            unique.add(token);
        }
    }

    return Array.from(unique).sort((a, b) => a.localeCompare(b));
}

export function serializeMultiDates(dates) {
    return parseMultiDates(dates).join(',');
}

export function toggleMultiDate(dates, isoDate) {
    const current = parseMultiDates(dates);
    const token = String(isoDate ?? '').trim();
    if (!isValidIsoDate(token)) {
        return current;
    }

    if (current.includes(token)) {
        return current.filter((date) => date !== token);
    }

    return [...current, token].sort((a, b) => a.localeCompare(b));
}

export function formatIsoDateVi(isoDate) {
    const token = String(isoDate ?? '').trim();
    if (!isValidIsoDate(token)) {
        return '';
    }
    const [year, month, day] = token.split('-');
    return `${day}/${month}/${year}`;
}

export function formatMultiDateTrigger(dates) {
    const normalized = parseMultiDates(dates);
    const count = normalized.length;

    if (count === 0) {
        return '';
    }
    if (count === 1) {
        return formatIsoDateVi(normalized[0]);
    }
    if (count === 2) {
        return `${formatIsoDateVi(normalized[0])}, ${formatIsoDateVi(normalized[1])}`;
    }

    const first = normalized[0];
    const last = normalized[count - 1];
    const [y1, m1, d1] = first.split('-');
    const [y2, m2, d2] = last.split('-');

    if (y1 === y2) {
        return `Đã chọn ${count} ngày (${d1}/${m1} – ${d2}/${m2}/${y2})`;
    }

    return `Đã chọn ${count} ngày (${formatIsoDateVi(first)} – ${formatIsoDateVi(last)})`;
}

function monthTitle(year, monthIndex) {
    return `Tháng ${monthIndex + 1}, ${year}`;
}

function calendarIconMarkup() {
    return `<svg class="qh-trigger-icon" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
        <rect x="1.75" y="2.75" width="12.5" height="11.5" rx="2" stroke="currentColor" stroke-width="1.35"/>
        <path d="M1.75 6.25H14.25" stroke="currentColor" stroke-width="1.35"/>
        <path d="M5 1.5V3.75M11 1.5V3.75" stroke="currentColor" stroke-width="1.35" stroke-linecap="round"/>
    </svg>`;
}

function resolveLabelText(input) {
    if (!input.id) return '';
    const escapedId = typeof CSS !== 'undefined' && typeof CSS.escape === 'function'
        ? CSS.escape(input.id)
        : input.id.replace(/([^\w-])/g, '\\$1');
    const label = document.querySelector(`label[for="${escapedId}"]`);
    return label ? label.textContent.replace(/\*/g, '').trim() : '';
}

let activeController = null;

export function initMultiDatePickers(root = document) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return;
    }

    root.querySelectorAll('input[data-multi-date-picker]').forEach((input) => {
        if (input.closest('template') || input.dataset.mdEnhanced === 'true') {
            return;
        }
        setupMultiDatePicker(input);
    });
}

function setupMultiDatePicker(input) {
    input.dataset.mdEnhanced = 'true';

    const anchor = document.createElement('div');
    anchor.className = 'qh-picker-anchor md-picker-anchor';

    input.parentNode.insertBefore(anchor, input);
    anchor.appendChild(input);

    input.classList.add('qh-native-input');
    input.tabIndex = -1;

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'form-control qh-trigger md-trigger';
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.setAttribute('aria-expanded', 'false');

    const labelText = resolveLabelText(input);
    if (labelText) {
        trigger.setAttribute('aria-label', `${labelText} (chọn một hoặc nhiều ngày)`);
    }

    const valueSpan = document.createElement('span');
    valueSpan.className = 'qh-trigger-text';

    const iconHolder = document.createElement('span');
    iconHolder.className = 'qh-trigger-icon-wrap';
    iconHolder.innerHTML = calendarIconMarkup();

    trigger.append(valueSpan, iconHolder);
    anchor.appendChild(trigger);

    const chipsContainer = document.createElement('div');
    chipsContainer.className = 'md-chips';
    chipsContainer.setAttribute('data-md-chips', '');
    chipsContainer.hidden = true;
    anchor.insertAdjacentElement('afterend', chipsContainer);

    const initialDates = parseMultiDates(input.value);
    if (initialDates.length > 0) {
        input.value = serializeMultiDates(initialDates);
    }

    let popover = null;
    let draftDates = [];
    let viewYear = new Date().getFullYear();
    let viewMonth = new Date().getMonth();
    let cleanupOutside = null;

    const placeholder = input.placeholder || 'Chọn một hoặc nhiều ngày';

    const renderChips = (dates) => {
        chipsContainer.innerHTML = '';
        if (dates.length === 0) {
            chipsContainer.hidden = true;
            return;
        }

        chipsContainer.hidden = false;
        dates.forEach((date) => {
            const label = formatIsoDateVi(date);
            const chip = document.createElement('span');
            chip.className = 'md-chip';

            const text = document.createElement('span');
            text.textContent = label;

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'md-chip-remove';
            removeBtn.setAttribute('data-md-remove', date);
            removeBtn.setAttribute('aria-label', `Bỏ chọn ngày ${label}`);
            removeBtn.innerHTML = '&times;';

            chip.append(text, removeBtn);
            chipsContainer.appendChild(chip);
        });
    };

    const syncDisplay = () => {
        const committedDates = parseMultiDates(input.value);
        const display = formatMultiDateTrigger(committedDates);
        if (display) {
            valueSpan.textContent = display;
            trigger.classList.remove('is-placeholder');
        } else {
            valueSpan.textContent = placeholder;
            trigger.classList.add('is-placeholder');
        }
        trigger.disabled = input.disabled;
        trigger.classList.toggle('is-invalid', input.classList.contains('is-invalid'));
        renderChips(committedDates);

        if (input.disabled && popover) {
            close();
        }
    };

    const emitValueChange = () => {
        trigger.classList.remove('is-invalid');
        input.classList.remove('is-invalid');
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        syncDisplay();
    };

    const setBounds = () => {
        if (!popover) return;
        const rect = trigger.getBoundingClientRect();
        const popRect = popover.getBoundingClientRect();
        const gap = 6;
        const margin = 12;

        let top = rect.bottom + gap;
        if (top + popRect.height > window.innerHeight - margin && rect.top - popRect.height - gap >= margin) {
            top = rect.top - popRect.height - gap;
        } else {
            top = Math.max(margin, Math.min(top, window.innerHeight - popRect.height - margin));
        }

        const left = Math.max(
            margin,
            Math.min(rect.left, window.innerWidth - popRect.width - margin),
        );

        popover.style.top = `${Math.round(top)}px`;
        popover.style.left = `${Math.round(left)}px`;
    };

    const renderPopoverContents = () => {
        if (!popover) return;
        const selectedSet = new Set(draftDates);
        const today = todayIsoDate();
        const cells = buildCalendarMonth(viewYear, viewMonth);
        const weekdayHtml = WEEKDAY_HEADERS.map((label) => `<span class="qh-cal-weekday">${label}</span>`).join('');
        const daysHtml = cells.map((cell) => {
            const isSelected = selectedSet.has(cell.date);
            const classes = ['qh-cal-day'];
            if (!cell.inMonth) classes.push('is-outside');
            if (cell.date === today) classes.push('is-today');
            if (isSelected) classes.push('is-selected');
            return `<button type="button" class="${classes.join(' ')}" data-md-date="${cell.date}" aria-pressed="${isSelected ? 'true' : 'false'}" aria-label="${formatIsoDateVi(cell.date)}">${cell.day}</button>`;
        }).join('');

        const previewText = draftDates.length > 0
            ? `Đã chọn ${draftDates.length} ngày`
            : 'Chưa chọn ngày';
        const clearDisabled = draftDates.length === 0 ? 'disabled' : '';

        popover.innerHTML = `
            <div class="qh-cal-pane">
                <div class="qh-cal-head">
                    <button type="button" class="qh-nav-btn" data-md-prev-month aria-label="Tháng trước">&#8249;</button>
                    <div class="qh-cal-title">${monthTitle(viewYear, viewMonth)}</div>
                    <button type="button" class="qh-nav-btn" data-md-next-month aria-label="Tháng sau">&#8250;</button>
                </div>
                <div class="qh-cal-weekdays">${weekdayHtml}</div>
                <div class="qh-cal-grid">${daysHtml}</div>
                <div class="qh-cal-quick md-cal-quick">
                    <button type="button" class="qh-link-btn" data-md-today>Hôm nay</button>
                    <button type="button" class="qh-link-btn text-danger" data-md-clear ${clearDisabled}>Xóa chọn</button>
                </div>
                <div class="md-cal-hint">Nhấn ngày để chọn, nhấn lại để bỏ chọn.</div>
            </div>
            <div class="qh-footer">
                <span class="qh-preview">${previewText}</span>
                <div class="qh-footer-actions">
                    <button type="button" class="btn btn-sm btn-link text-secondary text-decoration-none px-2" data-md-cancel>Hủy</button>
                    <button type="button" class="btn btn-sm btn-primary" data-md-done>Xong</button>
                </div>
            </div>
        `;
    };

    const close = ({ restoreFocus = false } = {}) => {
        if (!popover) return;
        popover.remove();
        popover = null;
        draftDates = [];
        trigger.setAttribute('aria-expanded', 'false');
        if (cleanupOutside) {
            cleanupOutside();
            cleanupOutside = null;
        }
        if (activeController === controller) {
            activeController = null;
        }
        if (restoreFocus) {
            trigger.focus();
        }
    };

    const open = () => {
        if (input.disabled) return;
        if (popover) {
            close();
            return;
        }

        if (activeController && activeController !== controller) {
            activeController.close();
        }

        draftDates = parseMultiDates(input.value);
        if (draftDates.length > 0) {
            const [y, m] = draftDates[0].split('-').map(Number);
            viewYear = y;
            viewMonth = m - 1;
        } else {
            const now = new Date();
            viewYear = now.getFullYear();
            viewMonth = now.getMonth();
        }

        popover = document.createElement('div');
        popover.className = 'qh-popover md-popover';
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-label', 'Chọn ngày làm việc');

        renderPopoverContents();
        document.body.appendChild(popover);
        setBounds();
        trigger.setAttribute('aria-expanded', 'true');
        activeController = controller;

        popover.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target.closest('button') : null;
            if (!target) return;

            if (target.hasAttribute('data-md-prev-month')) {
                viewMonth -= 1;
                if (viewMonth < 0) {
                    viewMonth = 11;
                    viewYear -= 1;
                }
                renderPopoverContents();
                setBounds();
                return;
            }

            if (target.hasAttribute('data-md-next-month')) {
                viewMonth += 1;
                if (viewMonth > 11) {
                    viewMonth = 0;
                    viewYear += 1;
                }
                renderPopoverContents();
                setBounds();
                return;
            }

            if (target.dataset.mdDate) {
                draftDates = toggleMultiDate(draftDates, target.dataset.mdDate);
                renderPopoverContents();
                setBounds();
                return;
            }

            if (target.hasAttribute('data-md-today')) {
                const today = todayIsoDate();
                const [y, m] = today.split('-').map(Number);
                viewYear = y;
                viewMonth = m - 1;
                if (!draftDates.includes(today)) {
                    draftDates = toggleMultiDate(draftDates, today);
                }
                renderPopoverContents();
                setBounds();
                return;
            }

            if (target.hasAttribute('data-md-clear')) {
                draftDates = [];
                renderPopoverContents();
                setBounds();
                return;
            }

            if (target.hasAttribute('data-md-cancel')) {
                close({ restoreFocus: true });
                return;
            }

            if (target.hasAttribute('data-md-done')) {
                input.value = serializeMultiDates(draftDates);
                emitValueChange();
                close({ restoreFocus: true });
            }
        });

        const handlePointerDown = (event) => {
            if (!popover) return;
            const node = event.target;
            if (popover.contains(node) || anchor.contains(node)) return;
            close();
        };

        const handleKeyDown = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                close({ restoreFocus: true });
            }
        };

        const handleViewportChange = () => {
            setBounds();
        };

        document.addEventListener('pointerdown', handlePointerDown);
        document.addEventListener('keydown', handleKeyDown);
        window.addEventListener('resize', handleViewportChange);
        window.addEventListener('scroll', handleViewportChange, { passive: true });

        cleanupOutside = () => {
            document.removeEventListener('pointerdown', handlePointerDown);
            document.removeEventListener('keydown', handleKeyDown);
            window.removeEventListener('resize', handleViewportChange);
            window.removeEventListener('scroll', handleViewportChange);
        };
    };

    const controller = { close };

    chipsContainer.addEventListener('click', (event) => {
        const removeBtn = event.target instanceof Element ? event.target.closest('[data-md-remove]') : null;
        if (!removeBtn || input.disabled) return;
        const dateToRemove = removeBtn.getAttribute('data-md-remove');
        const nextDates = parseMultiDates(input.value).filter((date) => date !== dateToRemove);
        input.value = serializeMultiDates(nextDates);
        if (popover) {
            draftDates = draftDates.filter((date) => date !== dateToRemove);
            renderPopoverContents();
            setBounds();
        }
        emitValueChange();
    });

    trigger.addEventListener('click', (event) => {
        event.preventDefault();
        open();
    });

    input.addEventListener('click', (event) => {
        event.preventDefault();
        trigger.focus();
        open();
    });

    input.addEventListener('invalid', () => {
        trigger.classList.add('is-invalid');
    });

    input.addEventListener('change', syncDisplay);

    if (typeof MutationObserver === 'function') {
        const observer = new MutationObserver(syncDisplay);
        observer.observe(input, { attributes: true, attributeFilter: ['disabled', 'class'] });
    }

    syncDisplay();
}
