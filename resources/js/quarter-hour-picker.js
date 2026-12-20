export const QUARTER_MINUTES = ['00', '15', '30', '45'];

export const HOUR_OPTIONS = Array.from({ length: 24 }, (_, index) => String(index).padStart(2, '0'));

export const WEEKDAY_HEADERS = ['T2', 'T3', 'T4', 'T5', 'T6', 'T7', 'CN'];

const DEFAULT_HOUR = '08';
const DEFAULT_MINUTE = '00';

export function todayIsoDate(now = new Date()) {
    const year = now.getFullYear();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

export function isValidIsoDate(date) {
    const match = String(date || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (!match) return false;
    const year = Number(match[1]);
    const month = Number(match[2]);
    const day = Number(match[3]);
    if (month < 1 || month > 12 || day < 1 || day > 31) return false;
    const parsed = new Date(year, month - 1, day);
    return parsed.getFullYear() === year && parsed.getMonth() === month - 1 && parsed.getDate() === day;
}

export function parseDateTimeValue(value) {
    const match = String(value || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})(?::\d{2})?$/);
    if (!match) return null;
    const date = `${match[1]}-${match[2]}-${match[3]}`;
    const hourNum = Number(match[4]);
    const minuteNum = Number(match[5]);
    if (!isValidIsoDate(date) || hourNum > 23 || minuteNum > 59) return null;
    const hour = match[4];
    const minute = match[5];
    return {
        date,
        hour,
        minute,
        isQuarterMinute: QUARTER_MINUTES.includes(minute),
    };
}

export function parseTimeValue(value) {
    const match = String(value || '').trim().match(/^(\d{2}):(\d{2})(?::\d{2})?$/);
    if (!match) return null;
    const hourNum = Number(match[1]);
    const minuteNum = Number(match[2]);
    if (hourNum > 23 || minuteNum > 59) return null;
    const hour = match[1];
    const minute = match[2];
    return {
        hour,
        minute,
        isQuarterMinute: QUARTER_MINUTES.includes(minute),
    };
}

export function formatDateTimeDisplay(value) {
    const parsed = parseDateTimeValue(value);
    if (!parsed) return '';
    const [year, month, day] = parsed.date.split('-');
    return `${day}/${month}/${year} · ${parsed.hour}:${parsed.minute}`;
}

export function formatTimeDisplay(value) {
    const parsed = parseTimeValue(value);
    if (!parsed) return '';
    return `${parsed.hour}:${parsed.minute}`;
}

export function normalizeMinuteForQuarter(minute) {
    return QUARTER_MINUTES.includes(minute) ? minute : DEFAULT_MINUTE;
}

/**
 * Computes the next normalized input value while never seeding the current clock minute.
 * Minutes always stay anchored to '00', '15', '30', or '45'.
 */
export function applyQuarterSelection(kind, currentValue, patch = {}, fallbackDate = todayIsoDate()) {
    if (kind === 'time') {
        const current = parseTimeValue(currentValue);
        const hour = patch.hour !== undefined
            ? String(patch.hour).padStart(2, '0')
            : (current?.hour ?? DEFAULT_HOUR);
        const minute = patch.minute !== undefined
            ? normalizeMinuteForQuarter(String(patch.minute).padStart(2, '0'))
            : normalizeMinuteForQuarter(current?.minute ?? DEFAULT_MINUTE);

        return `${hour}:${minute}`;
    }

    const current = parseDateTimeValue(currentValue);
    const safeFallbackDate = isValidIsoDate(fallbackDate) ? fallbackDate : todayIsoDate();
    const date = patch.date !== undefined && isValidIsoDate(patch.date)
        ? patch.date
        : (current?.date ?? safeFallbackDate);
    const hour = patch.hour !== undefined
        ? String(patch.hour).padStart(2, '0')
        : (current?.hour ?? DEFAULT_HOUR);
    const minute = patch.minute !== undefined
        ? normalizeMinuteForQuarter(String(patch.minute).padStart(2, '0'))
        : normalizeMinuteForQuarter(current?.minute ?? DEFAULT_MINUTE);

    return `${date}T${hour}:${minute}`;
}

/**
 * Builds a Monday-first 6-week calendar matrix (42 cells) for the given year & 0-indexed month.
 */
export function buildCalendarMonth(year, monthIndex) {
    const firstDay = new Date(year, monthIndex, 1);
    const offset = (firstDay.getDay() + 6) % 7;
    const gridStart = new Date(year, monthIndex, 1 - offset);
    const cells = [];

    for (let i = 0; i < 42; i += 1) {
        const cellDate = new Date(gridStart.getFullYear(), gridStart.getMonth(), gridStart.getDate() + i);
        const cellYear = cellDate.getFullYear();
        const cellMonth = String(cellDate.getMonth() + 1).padStart(2, '0');
        const cellDay = String(cellDate.getDate()).padStart(2, '0');
        cells.push({
            date: `${cellYear}-${cellMonth}-${cellDay}`,
            day: cellDate.getDate(),
            inMonth: cellDate.getFullYear() === year && cellDate.getMonth() === monthIndex,
        });
    }

    return cells;
}

function monthTitle(year, monthIndex) {
    return `Tháng ${monthIndex + 1}, ${year}`;
}

function iconMarkup(kind) {
    if (kind === 'time') {
        return `<svg class="qh-trigger-icon" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
            <circle cx="8" cy="8" r="6.25" stroke="currentColor" stroke-width="1.4"/>
            <path d="M8 4.5V8.2L10.5 9.8" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round"/>
        </svg>`;
    }

    return `<svg class="qh-trigger-icon" width="16" height="16" viewBox="0 0 16 16" fill="none" aria-hidden="true">
        <rect x="1.75" y="2.75" width="12.5" height="11.5" rx="2" stroke="currentColor" stroke-width="1.35"/>
        <path d="M1.75 6.25H14.25" stroke="currentColor" stroke-width="1.35"/>
        <path d="M5 1.5V3.75M11 1.5V3.75" stroke="currentColor" stroke-width="1.35" stroke-linecap="round"/>
    </svg>`;
}

let activeController = null;
let repeaterListenerBound = false;

export function initQuarterHourPickers(root = document) {
    if (!root || typeof root.querySelectorAll !== 'function') {
        return;
    }

    root.querySelectorAll('input[type="datetime-local"][step="900"], input[type="time"][step="900"]').forEach((input) => {
        if (input.closest('template') || input.dataset.qhEnhanced === 'true') {
            return;
        }
        setupQuarterHourPicker(input);
    });

    if (!repeaterListenerBound && typeof document !== 'undefined') {
        repeaterListenerBound = true;
        document.addEventListener('repeater:row-added', (event) => {
            const target = event.target instanceof Element ? event.target : document;
            initQuarterHourPickers(target);
        });
    }
}

function resolveLabelText(input) {
    if (!input.id) return '';
    const escapedId = typeof CSS !== 'undefined' && typeof CSS.escape === 'function'
        ? CSS.escape(input.id)
        : input.id.replace(/([^\w-])/g, '\\$1');
    const label = document.querySelector(`label[for="${escapedId}"]`);
    return label ? label.textContent.replace(/\*/g, '').trim() : '';
}

function setupQuarterHourPicker(input) {
    const kind = input.type === 'time' ? 'time' : 'datetime-local';
    input.dataset.qhEnhanced = 'true';

    const anchor = document.createElement('div');
    anchor.className = 'qh-picker-anchor';

    input.parentNode.insertBefore(anchor, input);
    anchor.appendChild(input);

    input.classList.add('qh-native-input');
    input.tabIndex = -1;

    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'form-control qh-trigger';
    trigger.setAttribute('aria-haspopup', 'dialog');
    trigger.setAttribute('aria-expanded', 'false');

    const labelText = resolveLabelText(input);
    if (labelText) {
        trigger.setAttribute('aria-label', `${labelText} (chọn mốc 00, 15, 30, 45 phút)`);
    }

    const valueSpan = document.createElement('span');
    valueSpan.className = 'qh-trigger-text';

    const iconHolder = document.createElement('span');
    iconHolder.className = 'qh-trigger-icon-wrap';
    iconHolder.innerHTML = iconMarkup(kind);

    trigger.append(valueSpan, iconHolder);
    anchor.appendChild(trigger);

    let popover = null;
    let viewYear = new Date().getFullYear();
    let viewMonth = new Date().getMonth();
    let cleanupOutside = null;

    const placeholder = kind === 'time' ? '--:--' : 'dd/mm/yyyy · --:--';

    const syncDisplay = () => {
        const display = kind === 'time' ? formatTimeDisplay(input.value) : formatDateTimeDisplay(input.value);
        if (display) {
            valueSpan.textContent = display;
            trigger.classList.remove('is-placeholder');
        } else {
            valueSpan.textContent = placeholder;
            trigger.classList.add('is-placeholder');
        }
        trigger.disabled = input.disabled;
        trigger.classList.toggle('is-invalid', input.classList.contains('is-invalid'));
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

    const renderPopoverContents = (preserveScroll = false) => {
        if (!popover) return;
        const previousHourList = preserveScroll ? popover.querySelector('[data-qh-hour-list]') : null;
        const previousScrollTop = previousHourList ? previousHourList.scrollTop : null;
        const parsed = kind === 'time' ? parseTimeValue(input.value) : parseDateTimeValue(input.value);
        const selectedDate = parsed?.date || '';
        const selectedHour = parsed?.hour || '';
        const selectedMinute = parsed?.minute || '';
        const today = todayIsoDate();

        const previewText = kind === 'time'
            ? (parsed ? `${parsed.hour}:${parsed.minute}` : 'Chưa chọn giờ')
            : (parsed ? formatDateTimeDisplay(input.value) : 'Chưa chọn ngày & giờ');

        let calendarHtml = '';
        if (kind === 'datetime-local') {
            const cells = buildCalendarMonth(viewYear, viewMonth);
            const weekdayHtml = WEEKDAY_HEADERS.map((label) => `<span class="qh-cal-weekday">${label}</span>`).join('');
            const daysHtml = cells.map((cell) => {
                const classes = ['qh-cal-day'];
                if (!cell.inMonth) classes.push('is-outside');
                if (cell.date === today) classes.push('is-today');
                if (cell.date === selectedDate) classes.push('is-selected');
                return `<button type="button" class="${classes.join(' ')}" data-qh-date="${cell.date}" aria-label="${cell.date}">${cell.day}</button>`;
            }).join('');

            calendarHtml = `
                <div class="qh-cal-pane">
                    <div class="qh-cal-head">
                        <button type="button" class="qh-nav-btn" data-qh-prev-month aria-label="Tháng trước">&#8249;</button>
                        <div class="qh-cal-title">${monthTitle(viewYear, viewMonth)}</div>
                        <button type="button" class="qh-nav-btn" data-qh-next-month aria-label="Tháng sau">&#8250;</button>
                    </div>
                    <div class="qh-cal-weekdays">${weekdayHtml}</div>
                    <div class="qh-cal-grid">${daysHtml}</div>
                    <div class="qh-cal-quick">
                        <button type="button" class="qh-link-btn" data-qh-today>Hôm nay</button>
                    </div>
                </div>
            `;
        }

        const hoursHtml = HOUR_OPTIONS.map((hour) => {
            const active = hour === selectedHour ? ' is-selected' : '';
            return `<button type="button" class="qh-time-opt${active}" data-qh-hour="${hour}">${hour}</button>`;
        }).join('');

        const minutesHtml = QUARTER_MINUTES.map((minute) => {
            const active = minute === selectedMinute ? ' is-selected' : '';
            return `<button type="button" class="qh-time-opt qh-minute-opt${active}" data-qh-minute="${minute}">${minute}</button>`;
        }).join('');

        const clearDisabled = input.required ? '' : '';
        popover.innerHTML = `
            <div class="qh-body">
                ${calendarHtml}
                <div class="qh-time-pane">
                    <div class="qh-time-cols">
                        <div class="qh-time-col">
                            <div class="qh-time-col-head">Giờ</div>
                            <div class="qh-hour-list" data-qh-hour-list>${hoursHtml}</div>
                        </div>
                        <div class="qh-time-col">
                            <div class="qh-time-col-head">Phút</div>
                            <div class="qh-minute-list">${minutesHtml}</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="qh-footer">
                <span class="qh-preview">${previewText}</span>
                <div class="qh-footer-actions">
                    <button type="button" class="btn btn-sm btn-link text-danger text-decoration-none px-2" data-qh-clear ${clearDisabled}>Xóa</button>
                    <button type="button" class="btn btn-sm btn-primary" data-qh-done>Xong</button>
                </div>
            </div>
        `;

        const hourList = popover.querySelector('[data-qh-hour-list]');
        if (hourList) {
            if (previousScrollTop !== null) {
                hourList.scrollTop = previousScrollTop;
            } else {
                const activeHourBtn = popover.querySelector('.qh-hour-list .is-selected')
                    || popover.querySelector(`[data-qh-hour="${DEFAULT_HOUR}"]`);
                if (activeHourBtn) {
                    const targetScroll = activeHourBtn.offsetTop - (hourList.clientHeight / 2) + (activeHourBtn.clientHeight / 2);
                    hourList.scrollTop = Math.max(0, targetScroll);
                }
            }
        }
    };

    const close = ({ restoreFocus = false } = {}) => {
        if (!popover) return;
        popover.remove();
        popover = null;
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

        const parsed = kind === 'time' ? parseTimeValue(input.value) : parseDateTimeValue(input.value);
        if (kind === 'datetime-local' && parsed?.date) {
            const [y, m] = parsed.date.split('-').map(Number);
            viewYear = y;
            viewMonth = m - 1;
        } else {
            const now = new Date();
            viewYear = now.getFullYear();
            viewMonth = now.getMonth();
        }

        popover = document.createElement('div');
        popover.className = `qh-popover ${kind === 'time' ? 'qh-popover-time' : 'qh-popover-datetime'}`;
        popover.setAttribute('role', 'dialog');
        popover.setAttribute('aria-label', labelText || (kind === 'time' ? 'Chọn giờ và phút' : 'Chọn ngày và giờ'));

        renderPopoverContents();
        document.body.appendChild(popover);
        setBounds();
        trigger.setAttribute('aria-expanded', 'true');
        activeController = controller;

        popover.addEventListener('click', (event) => {
            const target = event.target instanceof Element ? event.target.closest('button') : null;
            if (!target) return;

            if (target.hasAttribute('data-qh-prev-month')) {
                viewMonth -= 1;
                if (viewMonth < 0) {
                    viewMonth = 11;
                    viewYear -= 1;
                }
                renderPopoverContents();
                setBounds();
                return;
            }

            if (target.hasAttribute('data-qh-next-month')) {
                viewMonth += 1;
                if (viewMonth > 11) {
                    viewMonth = 0;
                    viewYear += 1;
                }
                renderPopoverContents();
                setBounds();
                return;
            }

            if (target.hasAttribute('data-qh-today')) {
                const today = todayIsoDate();
                const [y, m] = today.split('-').map(Number);
                viewYear = y;
                viewMonth = m - 1;
                input.value = applyQuarterSelection(kind, input.value, { date: today }, today);
                emitValueChange();
                renderPopoverContents();
                setBounds();
                return;
            }

            if (target.dataset.qhDate) {
                input.value = applyQuarterSelection(kind, input.value, { date: target.dataset.qhDate }, target.dataset.qhDate);
                emitValueChange();
                renderPopoverContents(true);
                return;
            }

            if (target.dataset.qhHour) {
                input.value = applyQuarterSelection(kind, input.value, { hour: target.dataset.qhHour });
                emitValueChange();
                renderPopoverContents(true);
                return;
            }

            if (target.dataset.qhMinute) {
                input.value = applyQuarterSelection(kind, input.value, { minute: target.dataset.qhMinute });
                emitValueChange();
                renderPopoverContents(true);
                return;
            }

            if (target.hasAttribute('data-qh-clear')) {
                input.value = '';
                emitValueChange();
                close({ restoreFocus: true });
                return;
            }

            if (target.hasAttribute('data-qh-done')) {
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

    trigger.addEventListener('click', (event) => {
        event.preventDefault();
        open();
    });

    // Clicking <label for="..."> activates the native input via click event.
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
