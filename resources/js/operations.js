import { Modal } from 'bootstrap';

import { bookingMinutes } from './booking-time.js';
import { initInvoiceLineForm } from './invoice-products.js';
import { initInvoiceCustomerPicker, initInvoiceServicePreview, initInvoiceAutoSync } from './invoice-services.js';
import { initInlineCheckIn } from './inline-checkin.js';

let confirmationOpen = false;

export function confirmAction(message, accepted, options = {}) {
    if (confirmationOpen) return;
    confirmationOpen = true;
    const previouslyFocused = document.activeElement;
    const element = document.createElement('div');
    element.className = 'modal fade';
    element.tabIndex = -1;
    element.setAttribute('aria-labelledby', 'spa-confirm-title');
    element.setAttribute('aria-describedby', 'spa-confirm-message');
    element.innerHTML = `<div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="spa-confirm-title">Xác nhận thao tác</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Đóng"></button></div><div class="modal-body"><p class="small text-secondary" data-confirm-context></p><p id="spa-confirm-message" class="mb-0"></p></div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Quay lại</button><button type="button" class="btn btn-primary" data-confirm-accept>Đồng ý thực hiện</button></div></div></div>`;
    element.querySelector('#spa-confirm-title').textContent = options.title || 'Xác nhận thao tác';
    element.querySelector('[data-confirm-context]').textContent = options.context || '';
    element.querySelector('#spa-confirm-message').textContent = message;
    document.body.append(element);
    const modal = new Modal(element);
    let proceed = false;
    element.querySelector('[data-confirm-accept]').addEventListener('click', () => {
        if (proceed) return;
        proceed = true;
        element.querySelector('[data-confirm-accept]').disabled = true;
        modal.hide();
    });
    element.addEventListener('hidden.bs.modal', () => {
        modal.dispose();
        element.remove();
        confirmationOpen = false;
        previouslyFocused?.focus();
        if (proceed) accepted();
    }, { once: true });
    modal.show();
}

const onReady = (callback) => {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', callback);
    } else {
        callback();
    }
};

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (! (form instanceof HTMLFormElement)) {
        return;
    }

    if (event.defaultPrevented) return;

    if (form.dataset.confirm && form.dataset.confirmationAccepted !== 'true') {
        event.preventDefault();
        const submitter = event.submitter;
        confirmAction(form.dataset.confirm, () => {
            form.dataset.confirmationAccepted = 'true';
            form.requestSubmit(submitter);
        }, {
            title: form.dataset.confirmTitle,
            context: form.dataset.confirmContext || form.closest('tr')?.querySelector('td')?.textContent.trim() || document.querySelector('.ops-page-header h2')?.textContent.trim(),
        });
        return;
    }
    delete form.dataset.confirmationAccepted;

    if (form.method.toLowerCase() === 'get' || form.dataset.submitOnce === 'false') {
        return;
    }

    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    if (! form.checkValidity()) {
        return;
    }

    form.dataset.submitting = 'true';
    form.setAttribute('aria-busy', 'true');

    const submitter = event.submitter;
    const buttons = submitter
        ? [submitter]
        : Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));

    buttons.forEach((button) => {
        if (button.dataset.loadingText) {
            if (button.tagName === 'BUTTON') {
                button.textContent = button.dataset.loadingText;
            } else {
                button.value = button.dataset.loadingText;
            }
        }

        button.disabled = true;
        button.classList.add('disabled');
    });
});

onReady(() => {
    initRepeaters();
    initOpeningHours();
    initHolidayForm();
    initInvoiceLineForm();
    initInvoiceCustomerPicker();
    initInvoiceServicePreview();
    initInvoiceAutoSync();
    initCardRequestForm();
    initInventoryForm();
    initReceiptLinePicker();
    initSupplierPreview();
    initPublicBooking();
    initReportChart();
    initServiceSummary();
    initInlineCheckIn();
});

function initRepeaters() {
    document.querySelectorAll('[data-repeater]').forEach((root) => {
        const items = root.querySelector('[data-repeater-items]');
        const template = root.querySelector('template[data-repeater-template]');
        const add = root.querySelector('[data-repeater-add]');

        if (! items || ! template || ! add) {
            return;
        }

        let counter = Number(root.dataset.repeaterCounter || 1000);

        add.addEventListener('click', () => {
            counter += 1;
            const wrapper = document.createElement('div');
            wrapper.innerHTML = template.innerHTML.replaceAll('__INDEX__', `n${counter}`).trim();
            const row = wrapper.firstElementChild;

            if (! row) {
                return;
            }

            items.appendChild(row);
            items.dispatchEvent(new CustomEvent('repeater:row-added', { bubbles: true }));
        });

        root.addEventListener('click', (event) => {
            const remove = event.target.closest('[data-repeater-remove]');

            if (! remove) {
                return;
            }

            const row = remove.closest('[data-repeater-row]');

            if (! row) {
                return;
            }

            const rows = items.querySelectorAll('[data-repeater-row]');

            if (rows.length <= 1) {
                row.querySelectorAll('input, select').forEach((field) => {
                    if (field.type === 'number') {
                        field.value = field.min || '1';
                    } else {
                        field.value = '';
                    }
                    field.dispatchEvent(new Event('change', { bubbles: true }));
                });

                return;
            }

            row.remove();
        });
    });
}

function initOpeningHours() {
    document.querySelectorAll('[data-opening-form]').forEach((form) => {
        const modes = form.querySelectorAll('[data-opening-mode]');
        const day = form.querySelector('[data-opening-day]');
        const date = form.querySelector('[data-opening-date]');
        const closed = form.querySelector('[data-opening-closed]');
        const add = form.querySelector('[data-repeater-add]');

        const syncMode = () => {
            const mode = form.querySelector('[data-opening-mode]:checked')?.value || 'day';

            if (day) {
                day.disabled = mode !== 'day';
                day.required = mode === 'day';
            }

            if (date) {
                date.disabled = mode !== 'date';
                date.required = mode === 'date';
            }
        };

        const syncClosed = () => {
            const isClosed = Boolean(closed?.checked);

            form.querySelectorAll('[data-opening-window], [data-repeater-remove]').forEach((field) => {
                field.disabled = isClosed;
            });

            if (add) {
                add.disabled = isClosed;
            }
        };

        modes.forEach((mode) => mode.addEventListener('change', syncMode));
        closed?.addEventListener('change', syncClosed);
        form.addEventListener('repeater:row-added', syncClosed);

        syncMode();
        syncClosed();
    });
}

function initHolidayForm() {
    document.querySelectorAll('[data-holiday-form]').forEach((form) => {
        const modes = form.querySelectorAll('[data-holiday-mode]');
        const startLabel = form.querySelector('[data-holiday-start-label]');
        const startInput = form.querySelector('[data-holiday-start]');
        const endWrap = form.querySelector('[data-holiday-end-wrap]');
        const endInput = form.querySelector('[data-holiday-end]');

        const syncRangeMin = () => {
            if (!startInput || !endInput) return;
            if (startInput.value) {
                endInput.min = startInput.value;
                if (endInput.value && endInput.value < startInput.value) {
                    endInput.value = startInput.value;
                }
            } else {
                endInput.removeAttribute('min');
            }
        };

        const syncMode = () => {
            const mode = form.querySelector('[data-holiday-mode]:checked')?.value || 'range';
            const isSingle = mode === 'single';

            if (startLabel) {
                startLabel.innerHTML = `${isSingle ? 'Ngày nghỉ' : 'Ngày bắt đầu'} <span class="text-danger">*</span>`;
            }

            if (endWrap) {
                endWrap.hidden = isSingle;
            }

            if (endInput) {
                endInput.disabled = isSingle;
                endInput.required = !isSingle;
                if (isSingle) {
                    endInput.value = '';
                }
            }

            syncRangeMin();
        };

        modes.forEach((mode) => mode.addEventListener('change', syncMode));
        startInput?.addEventListener('change', syncRangeMin);
        startInput?.addEventListener('input', syncRangeMin);

        syncMode();
    });
}

function initCardRequestForm() {
    document.querySelectorAll('[data-card-request-form]').forEach((form) => {
        const type = form.querySelector('[data-card-request-type]');
        const usage = form.querySelector('[data-card-request-usage]');
        const hint = form.querySelector('[data-card-request-hint]');

        if (! type || ! usage) {
            return;
        }

        const sync = () => {
            const needsUsage = type.value === 'hoan_luot';
            usage.disabled = ! needsUsage;
            usage.required = needsUsage;

            if (hint) {
                hint.textContent = needsUsage
                    ? 'Chọn đúng lần sử dụng đã trừ lượt cần hoàn.'
                    : 'Chỉ yêu cầu hoàn lượt mới cần chọn lần sử dụng.';
            }
        };

        type.addEventListener('change', sync);
        document.querySelectorAll('[data-card-pick-refund]').forEach((button) => {
            button.addEventListener('click', (event) => {
                const usageId = button.dataset.cardPickRefund || '';
                if (! usageId) {
                    return;
                }
                event.preventDefault();
                type.value = 'hoan_luot';
                sync();
                usage.value = usageId;
                form.scrollIntoView({ behavior: 'smooth', block: 'center' });
                form.querySelector('#request-reason')?.focus();
            });
        });
        sync();
    });
}

function initInventoryForm() {
    document.querySelectorAll('[data-inventory-form]').forEach((form) => {
        const type = form.querySelector('[data-inventory-type]');
        const quantity = form.querySelector('[data-inventory-quantity]');
        const label = form.querySelector('[data-inventory-quantity-label]');
        const hint = form.querySelector('[data-inventory-hint]');

        if (! type || ! quantity) {
            return;
        }

        const sync = () => {
            const isStocktake = type.value === 'dieu_chinh';
            quantity.min = isStocktake ? '0' : '1';

            if (label) {
                label.textContent = isStocktake ? 'Số lượng kiểm kê thực tế' : 'Số lượng xuất giảm';
            }

            if (hint) {
                hint.textContent = isStocktake
                    ? 'Nhập tồn kho đếm được. Hệ thống tự tính chênh lệch và ghi sổ kho.'
                    : 'Số lượng xuất giảm vì hư hỏng hoặc hết hạn.';
            }

            if (quantity.value !== '' && Number(quantity.value) < Number(quantity.min)) {
                quantity.value = quantity.min;
            }
        };

        type.addEventListener('change', sync);
        sync();
    });
}

function initReceiptLinePicker() {
    const form = document.querySelector('[data-receipt-line-form]');
    if (! form) {
        return;
    }

    const product = form.querySelector('select[name="ma_san_pham"]');
    const quantity = form.querySelector('input[name="so_luong"]');
    const cost = form.querySelector('input[name="gia_nhap"]');
    if (! product || ! quantity || ! cost) {
        return;
    }

    document.querySelectorAll('[data-receipt-pick-line]').forEach((button) => {
        button.addEventListener('click', () => {
            product.value = button.dataset.productId || '';
            quantity.value = button.dataset.quantity || '';
            cost.value = button.dataset.cost || '';
            quantity.focus();
            form.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    });
}

function initSupplierPreview() {
    document.querySelectorAll('select[data-supplier-select]').forEach((select) => {
        const scope = select.closest('.field-group') || select.parentElement;
        const preview = scope?.querySelector('[data-supplier-preview]');
        if (! preview) {
            return;
        }

        const phoneEl = preview.querySelector('[data-supplier-phone]');
        const addressEl = preview.querySelector('[data-supplier-address]');
        const linkEl = preview.querySelector('[data-supplier-link]');

        const sync = () => {
            const option = select.selectedOptions[0];
            if (! option || ! option.value) {
                preview.hidden = true;
                return;
            }
            preview.hidden = false;
            if (phoneEl) {
                phoneEl.textContent = option.dataset.phone || 'Chưa cập nhật';
            }
            if (addressEl) {
                addressEl.textContent = option.dataset.address || 'Chưa cập nhật';
            }
            if (linkEl) {
                if (option.dataset.detailUrl) {
                    linkEl.href = option.dataset.detailUrl;
                    linkEl.hidden = false;
                } else {
                    linkEl.hidden = true;
                }
            }
        };

        select.addEventListener('change', sync);
        sync();
    });
}

function initPublicBooking() {
    document.querySelectorAll('[data-public-booking-form]').forEach((form) => {
        const service = form.querySelector('[data-public-service]');
        const selectedServices = () => Array.from(service?.querySelectorAll('input[type="checkbox"]:checked') || []);
        const serviceSummary = form.querySelector('[data-public-services-summary]');
        const picker = form.querySelector('[data-service-picker]');
        const pickerLabel = picker?.querySelector('[data-service-picker-label]');
        const closePicker = () => { if (picker) picker.open = false; };
        document.addEventListener('click', (event) => {
            if (picker && !picker.contains(event.target)) closePicker();
        });
        picker?.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                closePicker();
                picker.querySelector('summary').focus();
            }
        });
        service?.addEventListener('invalid', () => { if (picker) picker.open = true; }, true);
        const totals = () => {
            const selected = selectedServices();
            let price = 0n;
            selected.forEach((item) => {
                price += BigInt(item.dataset.price || '0');
            });
            const { treatment, reserved } = bookingMinutes(selected.map((item) => Number(item.dataset.duration || 0)));
            return { selected, price, treatment, reserved };
        };
        const date = form.querySelector('[data-public-date]');
        const slotList = form.querySelector('[data-public-slots]');
        const closedAlert = form.querySelector('[data-public-slots-closed]');
        const loading = form.querySelector('[data-public-slots-loading]');
        const empty = form.querySelector('[data-public-slots-empty]');
        const defaultEmptyMessage = empty?.textContent?.trim() || '';
        const error = form.querySelector('[data-public-slots-error]');
        const retry = form.querySelector('[data-public-slots-retry]');
        const summary = form.querySelector('[data-public-slot-summary]');
        const submit = form.querySelector('[data-public-submit]');
        const availabilityUrl = form.dataset.availabilityUrl;
        const review = form.querySelector('[data-booking-review]');
        let closedSchedule = { closed_weekdays: [], holidays: [], open_overrides: [] };
        try {
            if (form.dataset.closedSchedule) {
                closedSchedule = JSON.parse(form.dataset.closedSchedule);
            }
        } catch (exception) {
            closedSchedule = { closed_weekdays: [], holidays: [], open_overrides: [] };
        }
        const weekdayKeys = ['SUN', 'MON', 'TUE', 'WED', 'THU', 'FRI', 'SAT'];
        const isClosedDate = (dateValue) => {
            if (!dateValue || !/^\d{4}-\d{2}-\d{2}$/.test(dateValue)) return false;
            const holidays = Array.isArray(closedSchedule.holidays) ? closedSchedule.holidays : [];
            if (holidays.some((h) => dateValue >= h.from && dateValue <= h.to)) {
                return true;
            }
            const openOverrides = Array.isArray(closedSchedule.open_overrides) ? closedSchedule.open_overrides : [];
            if (openOverrides.includes(dateValue)) {
                return false;
            }
            const closedWeekdays = Array.isArray(closedSchedule.closed_weekdays) ? closedSchedule.closed_weekdays : [];
            const [y, m, d] = dateValue.split('-').map(Number);
            const dayKey = weekdayKeys[new Date(y, m - 1, d).getDay()];
            return closedWeekdays.includes(dayKey);
        };
        const showClosedState = () => {
            slotList.innerHTML = '';
            syncReview();
            hide(loading);
            hide(empty);
            hide(error);
            hide(retry);
            show(closedAlert);
            hide(summary);
            date.setCustomValidity('Spa không hoạt động vào ngày này. Vui lòng chọn ngày khác.');
            if (submit) {
                submit.disabled = true;
            }
        };
        const syncReview = () => {
            if (!review) return;
            const slot = form.querySelector('input[name="bat_dau_at"]:checked');
            const match = slot?.value.match(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2})$/);
            const total = totals();
            review.textContent = match && total.selected.length
                ? `${total.selected.map((item) => item.dataset.title).join(' + ')} · ${match[4]} ngày ${match[3]}/${match[2]}/${match[1]} · Tổng ${total.treatment} phút · ${total.price.toLocaleString('vi-VN')} ₫. Thanh toán tại spa.`
                : 'Chọn dịch vụ và khung giờ để xem lại trước khi gửi.';
        };
        form.addEventListener('change', syncReview);

        if (! service || ! date || ! slotList || ! availabilityUrl) {
            return;
        }

        let controller = null;
        let requestId = 0;
        let initialOldSlot = form.dataset.oldSlot || '';

        const hide = (element) => {
            if (element) {
                element.hidden = true;
            }
        };

        const show = (element) => {
            if (element) {
                element.hidden = false;
            }
        };

        const setSummary = (message) => {
            if (summary) {
                summary.textContent = message;
            }
        };

        const renderSlots = (slots, emptyMessage = '') => {
            slotList.innerHTML = '';
            syncReview();
            hide(empty);
            hide(error);

            if (! slots.length) {
                if (empty) {
                    empty.textContent = (typeof emptyMessage === 'string' && emptyMessage.trim())
                        ? emptyMessage.trim()
                        : defaultEmptyMessage;
                }
                show(empty);
                setSummary('Chưa có khung giờ phù hợp.');
                if (submit) {
                    submit.disabled = true;
                }

                return;
            }

            slots.forEach((slot) => {
                const label = document.createElement('label');
                label.className = 'slot-option';

                const input = document.createElement('input');
                input.type = 'radio';
                input.name = 'bat_dau_at';
                input.value = slot.bat_dau;
                input.required = true;
                input.dataset.end = slot.ket_thuc || '';

                const text = document.createElement('span');
                text.textContent = slot.gio;

                label.append(input, text);
                slotList.append(label);

                input.addEventListener('change', () => {
                    setSummary(`Giờ đã chọn: ${slot.bat_dau.replace(' ', ' lúc ')}`);
                    syncReview();
                    if (submit) {
                        submit.disabled = false;
                    }
                });
            });

            const oldInput = initialOldSlot
                ? Array.from(slotList.querySelectorAll('input')).find((input) => input.value === initialOldSlot)
                : null;

            initialOldSlot = '';

            if (oldInput) {
                oldInput.checked = true;
                oldInput.dispatchEvent(new Event('change', { bubbles: true }));
            } else {
                setSummary('Vui lòng chọn một khung giờ bên trên.');
                if (submit) {
                    submit.disabled = true;
                }
            }
        };

        const loadSlots = async () => {
            controller?.abort();
            hide(retry);
            slotList.removeAttribute('aria-busy');
            const currentRequest = ++requestId;

            const total = totals();
            if (pickerLabel) pickerLabel.textContent = total.selected.length
                ? total.selected.slice(0, 2).map((item) => item.dataset.title).join(', ')
                    + (total.selected.length > 2 ? ` (+${total.selected.length - 2} dịch vụ)` : '')
                : 'Chọn dịch vụ';
            if (serviceSummary) serviceSummary.textContent = total.selected.length ? `${total.selected.length} dịch vụ · Tổng giá niêm yết ${total.price.toLocaleString('vi-VN')} ₫ · Tổng thời lượng ${total.treatment} phút.` : 'Chọn dịch vụ để xem tổng giá và thời gian.';
            service.querySelector('input')?.setCustomValidity(total.selected.length < 1 ? 'Vui lòng chọn ít nhất một dịch vụ.' : total.selected.length > 10 ? 'Chọn tối đa 10 dịch vụ.' : '');
            if (date.value && isClosedDate(date.value)) {
                showClosedState();
                return;
            }
            date.setCustomValidity('');
            hide(closedAlert);
            show(summary);
            if (! total.selected.length || total.selected.length > 10 || ! date.value) {
                slotList.innerHTML = '';
                syncReview();
                hide(loading);
                hide(empty);
                hide(error);
                setSummary('Chọn dịch vụ và ngày để xem khung giờ.');
                if (submit) {
                    submit.disabled = true;
                }

                return;
            }

            controller = new AbortController();

            slotList.innerHTML = '';
            syncReview();
            hide(closedAlert);
            hide(empty);
            hide(error);
            show(loading);
            slotList.setAttribute('aria-busy', 'true');
            setSummary('Đang tải khung giờ...');

            if (submit) {
                submit.disabled = true;
            }

            try {
                const url = new URL(availabilityUrl, window.location.origin);
                total.selected.forEach((item) => url.searchParams.append('dich_vu_ids[]', item.value));
                url.searchParams.set('ngay', date.value);

                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                const payload = await response.json().catch(() => ({}));

                if (currentRequest !== requestId) {
                    return;
                }

                if (! response.ok) {
                    throw new Error(payload.message || 'Không tải được khung giờ.');
                }

                const slots = Array.isArray(payload.data) ? payload.data : [];
                if (! slots.length && typeof payload.message === 'string' && payload.message.includes('Spa không hoạt động')) {
                    showClosedState();
                    return;
                }

                renderSlots(slots, payload.message);
            } catch (exception) {
                if (exception.name === 'AbortError' || currentRequest !== requestId) {
                    return;
                }

                hide(empty);
                show(error);
                show(retry);
                setSummary('Không tải được khung giờ.');

                if (error) {
                    error.textContent = exception.message || 'Không tải được khung giờ. Vui lòng thử lại.';
                }

                if (submit) {
                    submit.disabled = true;
                }
            } finally {
                if (currentRequest === requestId) {
                    hide(loading);
                    slotList.removeAttribute('aria-busy');
                }
            }
        };

        retry?.addEventListener('click', loadSlots);
        service.addEventListener('change', () => {
            initialOldSlot = '';
            loadSlots();
        });
        date.addEventListener('change', () => {
            initialOldSlot = '';
            loadSlots();
        });

        loadSlots();
    });
}

function initReportChart() {
    const canvas = document.getElementById('report-revenue-chart');

    if (! canvas || ! window.Chart) {
        return;
    }

    let daily = [];

    try {
        daily = JSON.parse(canvas.dataset.daily || '[]');
    } catch (exception) {
        daily = [];
    }

    const values = daily.map((entry) => Number(entry.thuc_thu || 0));

    new window.Chart(canvas, {
        type: 'bar',
        data: {
            labels: daily.map((entry) => entry.ngay),
            datasets: [{
                label: 'Thực thu',
                data: values,
                backgroundColor: values.map((value) => value < 0 ? '#b06a5f' : '#6f8f7c'),
                borderRadius: 6,
                maxBarThickness: 38,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : undefined,
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (context) => `${Number(context.raw).toLocaleString('vi-VN')} ₫`,
                    },
                },
            },
            scales: {
                x: { grid: { display: false } },
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: (value) => Number(value).toLocaleString('vi-VN'),
                    },
                },
            },
        },
    });
}

function initServiceSummary() {
    document.querySelectorAll('[data-service-select]').forEach((select) => {
        const selector = select.dataset.serviceSummary;

        if (! selector) {
            return;
        }

        const summary = document.querySelector(selector);

        if (! summary) {
            return;
        }

        const sync = () => {
            const option = select.selectedOptions[0];

            if (! option || ! option.value) {
                summary.textContent = 'Chọn dịch vụ để xem giá và thời lượng.';

                return;
            }

            const price = Number(option.dataset.price || 0);
            const duration = Number(option.dataset.duration || 0);
            summary.textContent = `Giá niêm yết: ${price.toLocaleString('vi-VN')} ₫ · Thời lượng: ${duration} phút`;
        };

        select.addEventListener('change', sync);
        sync();
    });
}
