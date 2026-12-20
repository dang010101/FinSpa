import test from 'node:test';
import assert from 'node:assert/strict';

import { initInlineCheckIn } from '../../resources/js/inline-checkin.js';

function makeClassList(initial = []) {
    const set = new Set(initial);
    return {
        add(...classes) { classes.forEach((c) => set.add(c)); },
        remove(...classes) { classes.forEach((c) => set.delete(c)); },
        contains(c) { return set.has(c); },
        toArray() { return Array.from(set); },
    };
}

function createHarness(options = {}) {
    let editRemoved = false;
    const editLink = { remove() { editRemoved = true; } };

    const buttonAttrs = new Map([['title', 'Bấm để check-in khách đến']]);
    const button = {
        type: 'submit',
        disabled: false,
        textContent: 'Chưa check-in',
        dataset: { loadingText: 'Đang check-in...' },
        classList: makeClassList(['badge', 'text-bg-warning', 'checkin-btn', 'is-actionable']),
        setAttribute(k, v) { buttonAttrs.set(k, String(v)); },
        getAttribute(k) { return buttonAttrs.get(k) ?? null; },
        removeAttribute(k) { buttonAttrs.delete(k); },
    };

    const formAttrs = new Map();
    const listeners = {};
    const tokenInput = { value: options.token ?? 'csrf-123' };
    const returnInput = { value: options.returnTo ?? '/admin/lich-hen?q=0910927498&ngay=2026-12-20' };

    const row = {
        querySelector(sel) {
            return sel === '[data-booking-edit-link]' ? editLink : null;
        },
    };

    const form = {
        action: options.action ?? '/admin/lich-hen/42/check-in',
        dataset: {},
        addEventListener(type, fn) { listeners[type] = fn; },
        setAttribute(k, v) { formAttrs.set(k, String(v)); },
        removeAttribute(k) { formAttrs.delete(k); },
        closest(sel) { return sel === 'tr' ? row : null; },
        querySelector(sel) {
            if (sel === '[data-checkin-button]' || sel === 'button[type="submit"]') return button;
            if (sel === 'input[name="_token"]') return tokenInput;
            if (sel === 'input[name="return_to"]') return returnInput;
            return null;
        },
    };

    const feedbackAttrs = new Map();
    const feedback = {
        textContent: '',
        classList: makeClassList(['alert', 'd-none', 'mb-3']),
        setAttribute(k, v) { feedbackAttrs.set(k, String(v)); },
        getAttribute(k) { return feedbackAttrs.get(k) ?? null; },
    };

    const root = {
        querySelector(sel) {
            if (sel === '[data-inline-checkin-feedback]') return feedback;
            return null;
        },
        querySelectorAll(sel) {
            return sel === 'form[data-inline-checkin]' ? [form] : [];
        },
    };

    return {
        root,
        form,
        button,
        feedback,
        get editRemoved() { return editRemoved; },
        async submit() {
            let prevented = false;
            await listeners.submit({ preventDefault() { prevented = true; } });
            return prevented;
        },
    };
}

test('inline check-in transitions button to Đã check-in without leaving page', async () => {
    const h = createHarness();
    const calls = [];
    initInlineCheckIn(h.root, {
        fetch: async (url, opts) => {
            calls.push({ url, opts });
            return {
                ok: true,
                status: 200,
                json: async () => ({
                    message: 'Đã check-in khách đến.',
                    data: { ma_lich_hen: 42, check_in: { label: 'Đã check-in', badge: 'text-bg-success' } },
                }),
            };
        },
    });

    const prevented = await h.submit();
    assert.equal(prevented, true);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].url, '/admin/lich-hen/42/check-in');
    assert.equal(calls[0].opts.method, 'POST');
    assert.equal(calls[0].opts.headers['X-CSRF-TOKEN'], 'csrf-123');
    assert.equal(calls[0].opts.headers.Accept, 'application/json');

    assert.equal(h.button.textContent, 'Đã check-in');
    assert.equal(h.button.disabled, true);
    assert.equal(h.button.type, 'button');
    assert.equal(h.button.classList.contains('text-bg-success'), true);
    assert.equal(h.button.classList.contains('is-checked'), true);
    assert.equal(h.button.classList.contains('text-bg-warning'), false);
    assert.equal(h.button.classList.contains('is-actionable'), false);
    assert.equal(h.button.getAttribute('aria-pressed'), 'true');
    assert.equal(h.button.getAttribute('title'), null);
    assert.equal(h.editRemoved, true);
    assert.equal(h.feedback.classList.contains('alert-success'), true);
    assert.equal(h.feedback.classList.contains('d-none'), false);
    assert.equal(h.feedback.textContent, 'Đã check-in khách đến.');

    // Second submit is ignored once checked in.
    await h.submit();
    assert.equal(calls.length, 1);
});

test('inline check-in handles overdue 409 by switching badge to Quá giờ check-in', async () => {
    const h = createHarness();
    initInlineCheckIn(h.root, {
        fetch: async () => ({
            ok: false,
            status: 409,
            json: async () => ({ message: 'Khách đến quá 15 phút; cần tiếp nhận lịch mới.' }),
        }),
    });

    await h.submit();
    assert.equal(h.button.textContent, 'Quá giờ check-in');
    assert.equal(h.button.disabled, true);
    assert.equal(h.button.classList.contains('text-bg-danger'), true);
    assert.equal(h.button.classList.contains('is-actionable'), false);
    assert.equal(h.editRemoved, false);
    assert.equal(h.feedback.classList.contains('alert-danger'), true);
    assert.match(h.feedback.textContent, /quá 15 phút/);
});

test('inline check-in restores button on network error', async () => {
    const h = createHarness();
    initInlineCheckIn(h.root, {
        fetch: async () => { throw new Error('Network down'); },
    });

    await h.submit();
    assert.equal(h.button.textContent, 'Chưa check-in');
    assert.equal(h.button.disabled, false);
    assert.equal(h.button.classList.contains('is-loading'), false);
    assert.equal(h.editRemoved, false);
    assert.equal(h.feedback.classList.contains('alert-danger'), true);
    assert.equal(h.feedback.getAttribute('role'), 'alert');
});
