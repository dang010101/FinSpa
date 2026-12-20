import test from 'node:test';
import assert from 'node:assert/strict';

import { formatCountdown, initInvoiceVietQr } from '../../resources/js/invoice-vietqr.js';

const flush = () => new Promise((resolve) => setImmediate(resolve));

function makeStub(overrides = {}) {
    return {
        textContent: '',
        src: '',
        hidden: false,
        disabled: false,
        value: '',
        dataset: {},
        listeners: {},
        addEventListener(type, listener) {
            this.listeners[type] = listener;
        },
        ...overrides,
    };
}

function createHarness(options = {}) {
    const timers = new Map();
    let nextTimerId = 1;
    let reloads = 0;
    let copied = '';

    const nodes = {
        methodSelect: makeStub({ value: options.initialMethod ?? 'tien_mat' }),
        paySubmit: makeStub(),
        payConfirm: makeStub(),
        generateBtn: makeStub(),
        regenerateBtn: makeStub({ hidden: true }),
        errorBox: makeStub({ hidden: true }),
        warningBox: makeStub({ hidden: true }),
        warningTitle: makeStub(),
        warningMessage: makeStub(),
        warningReloadBtn: makeStub({ hidden: true }),
        stage: makeStub({ hidden: true }),
        img: makeStub({ hidden: true }),
        imgLoading: makeStub({ hidden: true }),
        imgError: makeStub({ hidden: true }),
        bankEl: makeStub(),
        accountEl: makeStub({ textContent: '0123456789' }),
        accountNameEl: makeStub(),
        amountEl: makeStub(),
        referenceEl: makeStub(),
        expiresEl: makeStub(),
        countdownEl: makeStub(),
        pollStatusEl: makeStub(),
        successBanner: makeStub({ hidden: true }),
        successModal: makeStub({ hidden: true }),
        modalCloseBtn: makeStub(),
        successKicker: makeStub(),
        successInvoice: makeStub(),
        successAmount: makeStub(),
        successMethod: makeStub(),
        successTime: makeStub(),
        modalDescription: makeStub(),
        modalInvoice: makeStub(),
        modalAmount: makeStub(),
        modalMethod: makeStub(),
        modalTime: makeStub(),
        copyAccountBtn: makeStub({ dataset: { copyTarget: 'account' }, textContent: 'Sao chép' }),
        copyRefBtn: makeStub({ dataset: { copyTarget: 'reference' }, textContent: 'Sao chép' }),
        successReloadBtn: makeStub(),
    };

    nodes.warningBox.querySelector = (selector) => {
        if (selector === '[data-vietqr-reload]') return nodes.warningReloadBtn;
        return null;
    };

    const payForm = makeStub({
        querySelector(selector) {
            return {
                '[data-pay-submit]': nodes.paySubmit,
                '#pay-confirm': nodes.payConfirm,
            }[selector] || null;
        },
    });

    const section = makeStub({
        querySelector(selector) {
            return {
                '[data-pay-method]': nodes.methodSelect,
                '#pay-method': nodes.methodSelect,
                '[data-invoice-pay-form]': payForm,
            }[selector] || null;
        },
    });

    const panel = makeStub({
        hidden: true,
        dataset: {
            vietqrCreateUrl: '/admin/hoa-don/12/vietqr',
            vietqrStatusUrl: '/admin/hoa-don/12/vietqr-status',
            vietqrRevision: 'rev-123',
            vietqrInvoiceCode: 'HD-20260831-ABC',
            vietqrConfigured: 'true',
            csrfToken: 'csrf-token-123',
        },
        closest(selector) {
            return selector === 'section' ? section : null;
        },
        querySelector(selector) {
            return {
                '[data-vietqr-generate]': nodes.generateBtn,
                '[data-vietqr-regenerate]': nodes.regenerateBtn,
                '[data-vietqr-error]': nodes.errorBox,
                '[data-vietqr-warning]': nodes.warningBox,
                '[data-vietqr-warning-title]': nodes.warningTitle,
                '[data-vietqr-warning-message]': nodes.warningMessage,
                '[data-vietqr-stage]': nodes.stage,
                '[data-vietqr-img]': nodes.img,
                '[data-vietqr-img-loading]': nodes.imgLoading,
                '[data-vietqr-img-error]': nodes.imgError,
                '[data-vietqr-bank]': nodes.bankEl,
                '[data-vietqr-account]': nodes.accountEl,
                '[data-vietqr-account-name]': nodes.accountNameEl,
                '[data-vietqr-amount]': nodes.amountEl,
                '[data-vietqr-reference]': nodes.referenceEl,
                '[data-vietqr-expires]': nodes.expiresEl,
                '[data-vietqr-countdown]': nodes.countdownEl,
                '[data-vietqr-poll-status]': nodes.pollStatusEl,
                '[data-vietqr-success]': nodes.successBanner,
                '[data-vietqr-success-modal]': nodes.successModal,
                '[data-vietqr-modal-close]': nodes.modalCloseBtn,
                '[data-vietqr-success-kicker]': nodes.successKicker,
                '[data-vietqr-success-invoice]': nodes.successInvoice,
                '[data-vietqr-success-amount]': nodes.successAmount,
                '[data-vietqr-success-method]': nodes.successMethod,
                '[data-vietqr-success-time]': nodes.successTime,
                '[data-vietqr-modal-description]': nodes.modalDescription,
                '[data-vietqr-modal-invoice]': nodes.modalInvoice,
                '[data-vietqr-modal-amount]': nodes.modalAmount,
                '[data-vietqr-modal-method]': nodes.modalMethod,
                '[data-vietqr-modal-time]': nodes.modalTime,
            }[selector] || null;
        },
        querySelectorAll(selector) {
            if (selector === '[data-vietqr-reload]') return [nodes.warningReloadBtn, nodes.successReloadBtn];
            if (selector === '[data-vietqr-copy]') return [nodes.copyAccountBtn, nodes.copyRefBtn];
            return [];
        },
    });

    const windowStub = makeStub();
    const root = {
        defaultView: windowStub,
        querySelectorAll(selector) {
            return selector === '[data-invoice-vietqr]' ? [panel] : [];
        },
    };

    initInvoiceVietQr(root, {
        fetch: options.fetch,
        setInterval(fn, ms) {
            const id = nextTimerId++;
            timers.set(id, { fn, ms });
            return id;
        },
        clearInterval(id) {
            timers.delete(id);
        },
        now: options.now || (() => 1_700_000_000_000),
        reload() {
            reloads += 1;
        },
        clipboard: {
            async writeText(text) {
                copied = text;
            },
        },
        pollIntervalMs: 2500,
    });

    return {
        panel,
        nodes,
        timers,
        windowStub,
        getReloads: () => reloads,
        getCopied: () => copied,
        async tickPoll() {
            const pollEntry = [...timers.values()].find((entry) => entry.ms === 2500);
            if (pollEntry) {
                await pollEntry.fn();
                await flush();
            }
        },
    };
}

test('formatCountdown renders mm:ss safely', () => {
    assert.equal(formatCountdown(900), '15:00');
    assert.equal(formatCountdown(65), '01:05');
    assert.equal(formatCountdown(-5), '00:00');
});

test('generating VietQR shows QR, polls until paid, and displays success notification', async () => {
    let pollCalls = 0;
    const requests = [];
    const h = createHarness({
        fetch: async (url, init) => {
            requests.push({ url, init });
            if (url.endsWith('/vietqr')) {
                return {
                    ok: true,
                    status: 200,
                    json: async () => ({
                        data: {
                            qr_url: 'https://qr.sepay.vn/img?acc=0123456789&bank=MBBank&amount=200000&des=FINSPAHD12ABC234&template=compact',
                            bank_code: 'MBBank',
                            account_number: '0123456789',
                            account_name: 'SPA FINSPA',
                            so_tien_hien_thi: '200.000 ₫',
                            ma_tham_chieu: 'FINSPAHD12ABC234',
                            het_han_hien_thi: '31/08/2026 08:15',
                            remaining_seconds: 900,
                        },
                    }),
                };
            }

            pollCalls += 1;
            if (pollCalls === 1) {
                return {
                    ok: true,
                    status: 200,
                    json: async () => ({ data: { status: 'pending', remaining_seconds: 895 } }),
                };
            }
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    data: {
                        status: 'paid',
                        so_hoa_don: 'HD-20260831-ABC',
                        so_tien_hien_thi: '200.000 ₫',
                        phuong_thuc: 'chuyen_khoan',
                        phuong_thuc_label: 'Chuyển khoản',
                        via_vietqr: true,
                        thanh_toan_hien_thi: '31/08/2026 08:02',
                    },
                }),
            };
        },
    });

    assert.equal(h.panel.hidden, true);
    h.nodes.methodSelect.value = 'chuyen_khoan';
    h.nodes.methodSelect.listeners.change();
    assert.equal(h.panel.hidden, false);

    await h.nodes.generateBtn.listeners.click();
    await flush();

    assert.equal(requests[0].init.method, 'POST');
    assert.equal(requests[0].init.headers['X-CSRF-TOKEN'], 'csrf-token-123');
    assert.equal(h.nodes.stage.hidden, false);
    assert.equal(h.nodes.referenceEl.textContent, 'FINSPAHD12ABC234');
    assert.equal(h.nodes.countdownEl.textContent, '15:00');
    assert.match(h.nodes.pollStatusEl.textContent, /Đang chờ khách quét mã/);

    await h.nodes.copyRefBtn.listeners.click();
    assert.equal(h.getCopied(), 'FINSPAHD12ABC234');

    // First poll: pending
    await h.tickPoll();
    assert.equal(h.nodes.successBanner.hidden, true);
    assert.equal(h.timers.size, 2);

    // Second poll: paid -> stops timers, hides QR stage, reveals prominent success banner + modal
    await h.tickPoll();
    assert.equal(h.timers.size, 0);
    assert.equal(h.nodes.stage.hidden, true);
    assert.equal(h.nodes.successBanner.hidden, false);
    assert.equal(h.nodes.successModal.hidden, false);
    assert.equal(h.nodes.modalAmount.textContent, '200.000 ₫');
    assert.equal(h.nodes.modalInvoice.textContent, 'HD-20260831-ABC');
    assert.equal(h.nodes.modalMethod.textContent, 'Chuyển khoản VietQR');
    assert.equal(h.nodes.successKicker.textContent, 'SePay đã xác nhận');
    assert.equal(h.nodes.paySubmit.disabled, true);

    h.nodes.successReloadBtn.listeners.click();
    assert.equal(h.getReloads(), 1);
});

test('polling handles expired, mismatch, and method switching cleanly', async () => {
    let statusPayload = { status: 'expired', message: 'Mã QR đã hết hạn.' };
    const h = createHarness({
        initialMethod: 'chuyen_khoan',
        fetch: async (url) => {
            if (url.endsWith('/vietqr')) {
                return {
                    ok: true,
                    status: 200,
                    json: async () => ({
                        data: {
                            qr_url: 'https://qr.sepay.vn/img?des=FINSPAHD12XYZ999',
                            bank_code: 'MBBank',
                            account_number: '0123456789',
                            account_name: 'SPA FINSPA',
                            so_tien_hien_thi: '300.000 ₫',
                            ma_tham_chieu: 'FINSPAHD12XYZ999',
                            het_han_hien_thi: '31/08/2026 08:15',
                            remaining_seconds: 900,
                        },
                    }),
                };
            }
            return { ok: true, status: 200, json: async () => ({ data: statusPayload }) };
        },
    });

    await h.nodes.generateBtn.listeners.click();
    await flush();
    assert.equal(h.timers.size, 2);

    // Switching back to cash stops polling timers
    h.nodes.methodSelect.value = 'tien_mat';
    h.nodes.methodSelect.listeners.change();
    assert.equal(h.panel.hidden, true);
    assert.equal(h.timers.size, 0);

    // Switching back to transfer resumes polling and handles expired
    h.nodes.methodSelect.value = 'chuyen_khoan';
    h.nodes.methodSelect.listeners.change();
    assert.equal(h.panel.hidden, false);
    await h.tickPoll();
    assert.equal(h.timers.size, 0);
    assert.equal(h.nodes.stage.hidden, true);
    assert.equal(h.nodes.warningBox.hidden, false);
    assert.match(h.nodes.warningTitle.textContent, /hết hạn/);
    assert.equal(h.nodes.regenerateBtn.hidden, false);

    // Regenerate then receive mismatch
    statusPayload = {
        status: 'mismatch',
        message: 'Số tiền không khớp.',
        so_tien_yeu_cau_hien_thi: '300.000 ₫',
        so_tien_thuc_nhan_hien_thi: '200.000 ₫',
    };
    await h.nodes.regenerateBtn.listeners.click();
    await flush();
    await h.tickPoll();
    assert.equal(h.timers.size, 0);
    assert.equal(h.nodes.warningBox.hidden, false);
    assert.match(h.nodes.warningTitle.textContent, /không khớp/);
    assert.match(h.nodes.warningMessage.textContent, /200\.000 ₫/);
});

test('polling shows actual method label when settled via cash instead of VietQR', async () => {
    const h = createHarness({
        initialMethod: 'chuyen_khoan',
        fetch: async (url) => {
            if (url.endsWith('/vietqr')) {
                return {
                    ok: true,
                    status: 200,
                    json: async () => ({
                        data: {
                            qr_url: 'https://qr.sepay.vn/img?des=FINSPAHD12CASH12',
                            bank_code: 'MBBank',
                            account_number: '0123456789',
                            account_name: 'SPA FINSPA',
                            so_tien_hien_thi: '200.000 ₫',
                            ma_tham_chieu: 'FINSPAHD12CASH12',
                            het_han_hien_thi: '31/08/2026 08:15',
                            remaining_seconds: 900,
                        },
                    }),
                };
            }
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    data: {
                        status: 'paid',
                        so_hoa_don: 'HD-20260831-CASH',
                        so_tien_hien_thi: '200.000 ₫',
                        phuong_thuc: 'tien_mat',
                        phuong_thuc_label: 'Tiền mặt',
                        via_vietqr: false,
                        thanh_toan_hien_thi: '31/08/2026 08:05',
                    },
                }),
            };
        },
    });

    await h.nodes.generateBtn.listeners.click();
    await flush();
    await h.tickPoll();

    assert.equal(h.timers.size, 0);
    assert.equal(h.nodes.successBanner.hidden, false);
    assert.equal(h.nodes.successModal.hidden, false);
    assert.equal(h.nodes.successMethod.textContent, 'Tiền mặt');
    assert.equal(h.nodes.modalMethod.textContent, 'Tiền mặt');
    assert.equal(h.nodes.successKicker.textContent, 'Hóa đơn đã thanh toán');
    assert.equal(h.nodes.modalDescription.textContent, 'Hóa đơn đã được xác nhận thanh toán thành công.');
});
