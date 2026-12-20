import * as bootstrap from 'bootstrap';
import Chart from 'chart.js/auto';
import { confirmAction } from './operations.js';
import { initShiftFilter, initBookingEditForm } from './shift-filter.js';
import { initCounterServices, initCustomerLookup } from './counter-services.js';
import { initQuarterHourPickers } from './quarter-hour-picker.js';
import { initMultiDatePickers } from './multi-date-picker.js';
import { initSocialFab } from './social-fab.js';
import { initInvoiceVietQr } from './invoice-vietqr.js';
import { initSepaySettings } from './sepay-settings.js';

window.bootstrap = bootstrap;
window.Chart = Chart;

document.addEventListener('DOMContentLoaded', () => {
    initDashboardChart();
    initCashChart();
    initShiftFilter();
    initBookingEditForm();
    initCounterServices();
    initCustomerLookup();
    initPromoPopup();
    initSocialFab();
    initInvoiceVietQr();
    initSepaySettings();
});

window.addEventListener('pageshow', () => {
    document.querySelectorAll('form[data-submitting="true"]').forEach((form) => {
        delete form.dataset.submitting;
        form.removeAttribute('aria-busy');

        form.querySelectorAll('button[type="submit"], input[type="submit"]').forEach((button) => {
            button.disabled = false;
            button.classList.remove('disabled', 'is-loading');

            if (button.dataset.originalLabel) {
                if (button.tagName === 'INPUT') {
                    button.value = button.dataset.originalLabel;
                } else {
                    button.textContent = button.dataset.originalLabel;
                }
            }
        });
    });
});

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (! (form instanceof HTMLFormElement)) {
        return;
    }

    const buttons = event.submitter
        ? [event.submitter]
        : Array.from(form.querySelectorAll('button[type="submit"], input[type="submit"]'));

    buttons.forEach((button) => {
        if (! button.dataset.originalLabel) {
            button.dataset.originalLabel = button.tagName === 'INPUT' ? button.value : button.textContent;
        }
    });
}, true);

document.addEventListener('submit', (event) => {
    const form = event.target;

    if (! (form instanceof HTMLFormElement) || form.dataset.submitting !== 'true') {
        return;
    }

    const button = event.submitter || form.querySelector('button[type="submit"]');

    if (button instanceof HTMLButtonElement) {
        button.classList.add('is-loading');
    }
});

document.addEventListener('click', (event) => {
    const control = event.target instanceof Element
        ? event.target.closest('a[data-confirm], button[data-confirm]')
        : null;

    if (! control) {
        return;
    }

    if (control.dataset.confirmationAccepted === 'true') {
        delete control.dataset.confirmationAccepted;
        return;
    }
    event.preventDefault();
    confirmAction(control.dataset.confirm, () => {
        control.dataset.confirmationAccepted = 'true';
        control.click();
    }, { title: control.dataset.confirmTitle, context: control.dataset.confirmContext });
});

document.addEventListener('change', (event) => {
    const input = event.target;

    if (! (input instanceof HTMLInputElement) || input.type !== 'radio' || input.name !== 'bat_dau_at') {
        return;
    }

    const summary = input.closest('form')?.querySelector('[data-public-slot-summary]');
    const match = input.value.match(/^(\d{4})-(\d{2})-(\d{2}) (\d{2}:\d{2})$/);

    if (! summary || ! match) {
        return;
    }

    summary.textContent = `Giờ đã chọn: ${match[4]} ngày ${match[3]}/${match[2]}/${match[1]}`;
});

function initDashboardChart() {
    const canvas = document.getElementById('dashboard-chart');

    if (! canvas || ! window.Chart) {
        return;
    }

    new window.Chart(canvas, {
        type: 'doughnut',
        data: {
            labels: ['Dịch vụ', 'Gói thẻ', 'Sản phẩm'],
            datasets: [{
                data: [
                    Number(canvas.dataset.services || 0),
                    Number(canvas.dataset.packages || 0),
                    Number(canvas.dataset.products || 0),
                ],
                backgroundColor: ['#466c56', '#667268', '#d7b26d'],
                borderWidth: 0,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : undefined,
            plugins: {
                legend: {
                    position: 'bottom',
                },
            },
        },
    });
}

function initCashChart() {
    const canvas = document.getElementById('cash-chart');
    const source = document.getElementById('cash-series');

    if (! canvas || ! source || ! window.Chart) {
        return;
    }

    let payload = [];

    try {
        payload = JSON.parse(source.textContent.trim() || '[]');
    } catch (exception) {
        payload = [];
    }

    const daily = Array.isArray(payload)
        ? payload
        : (Array.isArray(payload?.hang_ngay) ? payload.hang_ngay : []);
    const values = daily.map((entry) => Number(entry?.thuc_thu ?? 0));
    const labels = daily.map((entry) => {
        const match = String(entry?.ngay ?? '').match(/^(\d{4})-(\d{2})-(\d{2})/);

        return match ? `${match[3]}/${match[2]}` : String(entry?.ngay ?? '');
    });

    const currency = new Intl.NumberFormat('vi-VN', { maximumFractionDigits: 0 });

    new window.Chart(canvas, {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Thực thu',
                data: values,
                backgroundColor: values.map((value) => value < 0 ? '#b06a5f' : '#466c56'),
                borderRadius: 6,
                maxBarThickness: 42,
            }],
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            animation: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? false : undefined,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    callbacks: {
                        label: (context) => `${currency.format(Number(context.raw))} ₫`,
                    },
                },
            },
            scales: {
                x: { grid: { display: false } },
                y: {
                    beginAtZero: true,
                    ticks: {
                        callback: (value) => currency.format(Number(value)),
                    },
                },
            },
        },
    });
}

// Associate server validation messages with their fields without changing requests.
document.addEventListener('DOMContentLoaded', () => {
    const source = document.getElementById('spa-validation-errors');
    if (source) {
        let errors = null;
        try { errors = JSON.parse(source.textContent); } catch { errors = null; }
        if (errors && typeof errors === 'object') {
            Object.entries(errors).forEach(([key, messages]) => {
                const parts = key.split('.');
                const name = parts.shift() + parts.map(part => `[${part}]`).join('');
                document.querySelectorAll('input[name], select[name], textarea[name]').forEach(field => {
                    if (field.name !== name || field.type === 'hidden') return;
                    field.classList.add('is-invalid');
                    field.setAttribute('aria-invalid', 'true');
                    const container = field.parentElement;
                    let feedback = container.querySelector('.invalid-feedback');
                    if (!feedback) {
                        feedback = document.createElement('div');
                        feedback.className = 'invalid-feedback d-block';
                        feedback.textContent = messages.join(' ');
                        field.after(feedback);
                    }
                    if (!feedback.id) feedback.id = `field-error-${field.id || key.replaceAll('.', '-')}`;
                    field.setAttribute('aria-describedby', [field.getAttribute('aria-describedby'), feedback.id].filter(Boolean).join(' '));
                });
            });
        }
    }
    document.querySelectorAll('.table-responsive').forEach(region => {
        region.tabIndex = 0;
        region.setAttribute('role', 'region');
        region.setAttribute('aria-label', region.querySelector('caption')?.textContent.trim() || 'Bảng dữ liệu, cuộn ngang để xem thêm');
    });
    initQuarterHourPickers();
    initMultiDatePickers();
});

function initPromoPopup() {
    const popup = document.querySelector('[data-promo-popup]');
    if (! (popup instanceof HTMLElement)) {
        return;
    }

    const previousOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    const closePopup = () => {
        if (popup.hidden) {
            return;
        }
        popup.hidden = true;
        document.body.style.overflow = previousOverflow;
        document.removeEventListener('keydown', onKeyDown);
    };

    const onKeyDown = (event) => {
        if (event.key === 'Escape') {
            closePopup();
        }
    };

    popup.querySelectorAll('[data-promo-popup-close]').forEach((button) => {
        button.addEventListener('click', closePopup);
    });

    popup.addEventListener('click', (event) => {
        if (event.target === popup) {
            closePopup();
        }
    });

    document.addEventListener('keydown', onKeyDown);
}
