import test from 'node:test';
import assert from 'node:assert/strict';

import {
    formatDateTime,
    formatMoney,
    initInvoiceCustomerPicker,
    initInvoiceServicePreview,
    initInvoiceAutoSync,
    normalizeSearchText,
} from '../../resources/js/invoice-services.js';

const flush = () => new Promise((resolve) => setImmediate(resolve));

const ok = (payload) => ({
    ok: true,
    json: async () => payload,
});

function stub(overrides = {}) {
    return {
        textContent: '',
        className: '',
        hidden: false,
        children: [],
        attributes: {},
        listeners: {},
        append(...children) {
            this.children.push(...children);
        },
        replaceChildren(...children) {
            this.children = children;
        },
        setAttribute(name, value) {
            this.attributes[name] = value;
        },
        removeAttribute(name) {
            delete this.attributes[name];
        },
        addEventListener(type, listener) {
            this.listeners[type] = listener;
        },
        ...overrides,
    };
}

function text(node) {
    if (! node) {
        return '';
    }

    return [node.textContent || '', ...(node.children || []).map(text)].join(' ');
}

function findNode(node, predicate) {
    if (! node) {
        return null;
    }

    if (predicate(node)) {
        return node;
    }

    for (const child of node.children || []) {
        const found = findNode(child, predicate);

        if (found) {
            return found;
        }
    }

    return null;
}

function harness(fetchImpl, initialCustomer = '') {
    const body = stub();
    const states = {
        summary: stub(),
        idle: stub({ hidden: true }),
        loading: stub({ hidden: true }),
        empty: stub({ hidden: true }),
        error: stub({ hidden: true }),
        errorMessage: stub(),
        retry: stub(),
        table: stub({ hidden: true }),
        body,
    };
    const preview = stub({
        querySelector(selector) {
            return {
                '[data-invoice-services-summary]': states.summary,
                '[data-invoice-services-idle]': states.idle,
                '[data-invoice-services-loading]': states.loading,
                '[data-invoice-services-empty]': states.empty,
                '[data-invoice-services-error]': states.error,
                '[data-invoice-services-error-message]': states.errorMessage,
                '[data-invoice-services-retry]': states.retry,
                '[data-invoice-services-table]': states.table,
                '[data-invoice-services-body]': states.body,
            }[selector] || null;
        },
    });
    const customer = stub({ value: initialCustomer });
    const form = {
        dataset: {
            invoiceServicesUrl: '/admin/hoa-don/dich-vu-da-dung',
            invoiceDraftUrlTemplate: '/admin/hoa-don/__ID__',
        },
        querySelector(selector) {
            return {
                '[data-invoice-customer]': customer,
                '[data-invoice-services-preview]': preview,
            }[selector] || null;
        },
    };
    const root = {
        querySelectorAll(selector) {
            return selector === '[data-invoice-services-form]' ? [form] : [];
        },
        createElement(tag) {
            return stub({ tag });
        },
    };

    initInvoiceServicePreview(root, { fetch: fetchImpl });

    return { body, states, customer, preview };
}

test('formats money and converts stored UTC timestamps to spa time', () => {
    assert.equal(formatMoney('250000.00'), '250.000 ₫');
    assert.equal(formatMoney('0'), '0 ₫');
    assert.equal(formatMoney('không xác định'), 'không xác định');
    assert.equal(formatDateTime('2026-11-15 02:05:00'), '15/11/2026 09:05');
    assert.equal(formatDateTime('2026-12-31 20:00:00.000000'), '01/01/2027 03:00');
    assert.equal(formatDateTime(null), '—');
});

test('customer switch ignores a stale preview response and links reserved drafts', async () => {
    const pending = new Map();
    const harnessed = harness((url) => new Promise((resolve) => pending.set(url, resolve)));

    harnessed.customer.value = '1';
    harnessed.customer.listeners.change();
    harnessed.customer.value = '2';
    harnessed.customer.listeners.change();

    assert.equal(pending.size, 2);

    const firstUrl = [...pending.keys()].find((url) => url.includes('ma_khach_hang=1'));
    const secondUrl = [...pending.keys()].find((url) => url.includes('ma_khach_hang=2'));

    pending.get(secondUrl)(ok({
        data: {
            dich_vu: [
                {
                    ma_lich_hen: 20,
                    ten_dich_vu: 'Dịch vụ B',
                    bat_dau_at: '2026-11-15 01:00:00',
                    hoan_thanh_at: '2026-11-15 02:00:00',
                    don_gia: '300000.00',
                    trang_thai: 'completed',
                    ma_hoa_don_nhap: null,
                },
                {
                    ma_lich_hen: 21,
                    ten_dich_vu: 'Dịch vụ C',
                    bat_dau_at: '2026-11-15 02:00:00',
                    hoan_thanh_at: '2026-11-15 02:30:00',
                    don_gia: '150000.00',
                    trang_thai: 'cancelled',
                    ma_hoa_don_nhap: 77,
                },
            ],
            tong_tien_dich_vu: '300000.00',
            so_dich_vu: 1,
        },
    }));
    await flush();

    assert.equal(harnessed.states.loading.hidden, true);
    assert.equal(harnessed.states.table.hidden, false);
    assert.match(harnessed.states.summary.textContent, /1 dịch vụ sẽ được tự nhập/);
    assert.match(harnessed.states.summary.textContent, /300\.000 ₫/);
    assert.match(harnessed.states.summary.textContent, /đã nằm trong hóa đơn đang lập/);
    assert.match(text(harnessed.body), /Dịch vụ B/);
    assert.match(text(harnessed.body), /15\/11\/2026 08:00/);
    assert.equal(findNode(harnessed.body, (node) => node.tag === 'a')?.href, '/admin/hoa-don/77');

    pending.get(firstUrl)(ok({
        data: {
            dich_vu: [{
                ma_lich_hen: 10,
                ten_dich_vu: 'Dịch vụ A',
                bat_dau_at: '2026-11-14 01:00:00',
                hoan_thanh_at: '2026-11-14 02:00:00',
                don_gia: '200000.00',
                trang_thai: 'completed',
                ma_hoa_don_nhap: null,
            }],
            tong_tien_dich_vu: '200000.00',
            so_dich_vu: 1,
        },
    }));
    await flush();

    assert.match(harnessed.states.summary.textContent, /300\.000 ₫/);
    assert.doesNotMatch(harnessed.states.summary.textContent, /200\.000 ₫/);
    assert.match(text(harnessed.body), /Dịch vụ B/);
    assert.doesNotMatch(text(harnessed.body), /Dịch vụ A/);
});

test('preview exposes an error state and retry issues a fresh request', async () => {
    let calls = 0;
    const harnessed = harness(async () => {
        calls += 1;

        if (calls === 1) {
            return {
                ok: false,
                json: async () => ({ message: 'Không có quyền xem dịch vụ.' }),
            };
        }

        return ok({
            data: {
                dich_vu: [{
                    ma_lich_hen: 30,
                    ten_dich_vu: 'Dịch vụ D',
                    bat_dau_at: '2026-11-15 03:00:00',
                    hoan_thanh_at: '2026-11-15 04:00:00',
                    don_gia: '120000.00',
                    trang_thai: 'completed',
                    ma_hoa_don_nhap: null,
                }],
                tong_tien_dich_vu: '120000.00',
                so_dich_vu: 1,
            },
        });
    }, '9');

    await flush();

    assert.equal(calls, 1);
    assert.equal(harnessed.states.error.hidden, false);
    assert.match(harnessed.states.errorMessage.textContent, /Không có quyền xem dịch vụ/);
    assert.equal(harnessed.states.table.hidden, true);

    harnessed.states.retry.listeners.click({ preventDefault() {} });
    await flush();

    assert.equal(calls, 2);
    assert.equal(harnessed.states.error.hidden, true);
    assert.equal(harnessed.states.table.hidden, false);
    assert.match(harnessed.states.summary.textContent, /120\.000 ₫/);
});

test('clearing the customer returns to the idle hint without another request', async () => {
    const urls = [];
    const harnessed = harness(async (url) => {
        urls.push(url);

        return ok({ data: { dich_vu: [], tong_tien_dich_vu: '0', so_dich_vu: 0 } });
    });

    harnessed.customer.value = '5';
    harnessed.customer.listeners.change();
    await flush();

    assert.equal(harnessed.states.empty.hidden, false);
    assert.equal(urls.length, 1);

    harnessed.customer.value = '';
    harnessed.customer.listeners.change();

    assert.equal(harnessed.states.idle.hidden, false);
    assert.equal(harnessed.states.empty.hidden, true);
    assert.match(harnessed.states.summary.textContent, /Chọn khách hàng/);
    assert.equal(urls.length, 1);
});


function autoSyncHarness(fetchImpl) {
    const status = stub();
    const retry = stub();
    const form = stub({ action: '/admin/hoa-don/9/dich-vu-da-dung',
        querySelector: (selector) => selector === '[data-sync-status]' ? status : retry });
    const root = { querySelectorAll: () => [form] };
    let reloads = 0;
    const original = globalThis.FormData;
    globalThis.FormData = class { constructor(value) { this.form = value; } };
    try { initInvoiceAutoSync(root, { fetch: fetchImpl, reload: () => reloads++ }); }
    finally { globalThis.FormData = original; }
    return { form, status, retry, reloads: () => reloads };
}

test('draft opening automatically posts with credentials and form CSRF, reloads only after additions', async () => {
    let request;
    const h = autoSyncHarness(async (url, options) => {
        request = { url, options };
        return ok({ data: { so_dich_vu_da_them: 2 } });
    });
    await flush();
    assert.equal(request.url, h.form.action);
    assert.equal(request.options.method, 'POST');
    assert.equal(request.options.credentials, 'same-origin');
    assert.equal(request.options.body.form, h.form);
    assert.equal(h.reloads(), 1);
    assert.match(h.status.textContent, /tổng tiền mới/);
    const unchanged = autoSyncHarness(async () => ok({ data: { so_dich_vu_da_them: 0 } }));
    await flush();
    assert.equal(unchanged.reloads(), 0);
    assert.match(unchanged.status.textContent, /kiểm tra lại trước thanh toán/);
});

test('failed sync allows retry and overlapping submissions cannot import twice', async () => {
    let complete;
    let calls = 0;
    const h = autoSyncHarness(() => {
        calls++;
        return new Promise((resolve) => { complete = resolve; });
    });
    h.form.listeners.submit({ preventDefault() {} });
    assert.equal(calls, 1);
    complete({ ok: false, json: async () => ({ message: 'CSRF expired' }) });
    await flush();
    assert.equal(h.retry.hidden, false);
    assert.match(h.status.textContent, /Chưa đồng bộ/);
    const original = globalThis.FormData;
    globalThis.FormData = class {};
    try { h.form.listeners.submit({ preventDefault() {} }); }
    finally { globalThis.FormData = original; }
    complete(ok({ data: { so_dich_vu_da_them: 0 } }));
    await flush();
    assert.equal(calls, 2);
    assert.equal(h.reloads(), 0);
    assert.equal(h.retry.hidden, true);
    assert.equal(h.form.attributes['aria-busy'], undefined);
});

test('invoice customer picker filters by Vietnamese name or phone, selects customer, and emits change', () => {
    assert.equal(normalizeSearchText('Nguyễn Văn Đạt'), 'nguyen van dat');

    const makeNode = (overrides = {}) => ({
        ...stub(),
        value: '',
        disabled: false,
        dataset: {},
        customValidity: '',
        setCustomValidity(message) { this.customValidity = message; },
        dispatchEvent(event) { this.listeners[event.type]?.(event); },
        focus() { this.focused = true; },
        ...overrides,
    });

    const searchInput = makeNode();
    const hiddenInput = makeNode();
    const dropdown = makeNode({ hidden: true });
    const emptyState = makeNode({ hidden: true });
    const opt1 = makeNode({ dataset: { id: '1', name: 'Nguyễn Văn Đạt', phone: '0901234567', label: 'Nguyễn Văn Đạt · 0901234567' } });
    const opt2 = makeNode({ dataset: { id: '2', name: 'Trần Thị Bình', phone: '0987654321', label: 'Trần Thị Bình · 0987654321' } });
    const options = [opt1, opt2];

    let changeEvents = 0;
    hiddenInput.addEventListener('change', () => { changeEvents += 1; });

    const picker = makeNode({
        querySelector(sel) {
            return {
                '[data-invoice-customer-search]': searchInput,
                '[data-invoice-customer]': hiddenInput,
                '[data-invoice-customer-options]': dropdown,
                '[data-invoice-customer-empty]': emptyState,
            }[sel] || null;
        },
        querySelectorAll(sel) {
            return sel === '[data-invoice-customer-option]' ? options : [];
        },
    });

    initInvoiceCustomerPicker({ querySelectorAll: (sel) => (sel === '[data-invoice-customer-picker]' ? [picker] : []) });

    assert.notEqual(searchInput.customValidity, '');

    // 1. Focus opens list with all options
    searchInput.listeners.focus();
    assert.equal(dropdown.hidden, false);
    assert.equal(opt1.hidden, false);
    assert.equal(opt2.hidden, false);

    // 2. Typing accent-free Vietnamese filters list
    searchInput.value = 'dat';
    searchInput.listeners.input();
    assert.equal(opt1.hidden, false);
    assert.equal(opt2.hidden, true);
    assert.equal(emptyState.hidden, true);

    // 3. Typing normalized phone matches option 2
    searchInput.value = '+84 987 654';
    searchInput.listeners.input();
    assert.equal(opt1.hidden, true);
    assert.equal(opt2.hidden, false);

    // 4. Selecting option 2 fills hidden ID + visible label, clears validity, closes dropdown, emits change
    const origEvent = globalThis.Event;
    globalThis.Event = class { constructor(type) { this.type = type; } };
    try {
        opt2.listeners.click();
        assert.equal(hiddenInput.value, '2');
        assert.equal(searchInput.value, 'Trần Thị Bình · 0987654321');
        assert.equal(searchInput.customValidity, '');
        assert.equal(dropdown.hidden, true);
        assert.equal(changeEvents, 1);

        // 5. Editing search text away from selected customer clears hidden ID and resets preview
        searchInput.value = 'khong ton tai';
        searchInput.listeners.input();
        assert.equal(hiddenInput.value, '');
        assert.notEqual(searchInput.customValidity, '');
        assert.equal(emptyState.hidden, false);
        assert.equal(changeEvents, 2);
    } finally {
        globalThis.Event = origEvent;
    }
});
