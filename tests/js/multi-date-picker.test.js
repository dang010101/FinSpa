import test from 'node:test';
import assert from 'node:assert/strict';

import {
    formatIsoDateVi,
    formatMultiDateTrigger,
    initMultiDatePickers,
    parseMultiDates,
    serializeMultiDates,
    toggleMultiDate,
} from '../../resources/js/multi-date-picker.js';

test('parseMultiDates and serializeMultiDates deduplicate, validate, and sort ascending', () => {
    assert.deepEqual(
        parseMultiDates('2026-12-10, 2026-12-08 ,2026-12-10, invalid, 2026-02-30'),
        ['2026-12-08', '2026-12-10'],
    );
    assert.deepEqual(
        parseMultiDates(['2026-12-15', '2026-12-08', '2026-12-15']),
        ['2026-12-08', '2026-12-15'],
    );
    assert.deepEqual(parseMultiDates(''), []);
    assert.equal(serializeMultiDates(['2026-12-12', '2026-12-08', '2026-12-12']), '2026-12-08,2026-12-12');
});

test('toggleMultiDate adds unselected dates, removes already-selected dates, and ignores invalid dates', () => {
    let selected = [];
    selected = toggleMultiDate(selected, '2026-12-10');
    assert.deepEqual(selected, ['2026-12-10']);

    selected = toggleMultiDate(selected, '2026-12-08');
    assert.deepEqual(selected, ['2026-12-08', '2026-12-10']);

    // Clicking an already-selected date removes it.
    selected = toggleMultiDate(selected, '2026-12-10');
    assert.deepEqual(selected, ['2026-12-08']);

    // Invalid dates leave the array unchanged.
    selected = toggleMultiDate(selected, '2026-02-30');
    assert.deepEqual(selected, ['2026-12-08']);
});

test('formatIsoDateVi and formatMultiDateTrigger format empty, single, pair, and multi-date ranges', () => {
    assert.equal(formatIsoDateVi('2026-12-08'), '08/12/2026');
    assert.equal(formatIsoDateVi('bad'), '');

    assert.equal(formatMultiDateTrigger([]), '');
    assert.equal(formatMultiDateTrigger(['2026-12-08']), '08/12/2026');
    assert.equal(formatMultiDateTrigger(['2026-12-10', '2026-12-08']), '08/12/2026, 10/12/2026');
    assert.equal(
        formatMultiDateTrigger(['2026-12-15', '2026-12-08', '2026-12-10']),
        'Đã chọn 3 ngày (08/12 – 15/12/2026)',
    );
    assert.equal(
        formatMultiDateTrigger(['2026-12-30', '2027-01-02', '2027-01-05']),
        'Đã chọn 3 ngày (30/12/2026 – 05/01/2027)',
    );
});

test('initMultiDatePickers keeps selection in draft until Xong, supports deselect, and cancels on Huy/Escape', () => {
    const createStubEnv = (initialValue = '') => {
        const docListeners = {};
        const winListeners = {};

        class StubElement {}
        const makeEl = (tagName = 'div') => {
            const listeners = {};
            const attrs = {};
            const classes = new Set();
            const el = new StubElement();
            Object.assign(el, {
                tagName: tagName.toUpperCase(),
                children: [],
                parentNode: null,
                dataset: {},
                style: {},
                hidden: false,
                disabled: false,
                tabIndex: 0,
                type: 'text',
                placeholder: 'Chọn một hoặc nhiều ngày',
                value: '',
                id: '',
                _html: '',
                textContent: '',
                classList: {
                    add: (...items) => items.forEach((c) => classes.add(c)),
                    remove: (...items) => items.forEach((c) => classes.delete(c)),
                    toggle: (c, force) => {
                        if (force === undefined) {
                            if (classes.has(c)) classes.delete(c);
                            else classes.add(c);
                        } else if (force) {
                            classes.add(c);
                        } else {
                            classes.delete(c);
                        }
                    },
                    contains: (c) => classes.has(c),
                },
                setAttribute(k, v) {
                    attrs[k] = String(v);
                    if (k.startsWith('data-')) {
                        const camel = k.slice(5).replace(/-([a-z])/g, (_, ch) => ch.toUpperCase());
                        el.dataset[camel] = String(v);
                    }
                },
                getAttribute(k) {
                    return Object.prototype.hasOwnProperty.call(attrs, k) ? attrs[k] : null;
                },
                hasAttribute(k) {
                    return Object.prototype.hasOwnProperty.call(attrs, k);
                },
                appendChild(child) {
                    child.parentNode = el;
                    el.children.push(child);
                    return child;
                },
                append(...nodes) {
                    nodes.forEach((n) => el.appendChild(n));
                },
                insertBefore(newNode, refNode) {
                    const idx = el.children.indexOf(refNode);
                    newNode.parentNode = el;
                    if (idx === -1) el.children.push(newNode);
                    else el.children.splice(idx, 0, newNode);
                    return newNode;
                },
                insertAdjacentElement(pos, newNode) {
                    if (pos === 'afterend' && el.parentNode) {
                        const idx = el.parentNode.children.indexOf(el);
                        newNode.parentNode = el.parentNode;
                        el.parentNode.children.splice(idx + 1, 0, newNode);
                    }
                },
                remove() {
                    if (!el.parentNode) return;
                    const idx = el.parentNode.children.indexOf(el);
                    if (idx !== -1) el.parentNode.children.splice(idx, 1);
                    el.parentNode = null;
                },
                contains(node) {
                    let cur = node;
                    while (cur) {
                        if (cur === el) return true;
                        cur = cur.parentNode;
                    }
                    return false;
                },
                closest(selector) {
                    if (selector === 'template') return null;
                    if (selector === 'button') return el.tagName === 'BUTTON' ? el : null;
                    if (selector === '[data-md-remove]') return el.hasAttribute('data-md-remove') ? el : null;
                    return null;
                },
                focus() { el.focused = true; },
                getBoundingClientRect() { return { top: 100, bottom: 138, left: 40, width: 280, height: 320 }; },
                addEventListener(type, fn) {
                    listeners[type] = listeners[type] || [];
                    listeners[type].push(fn);
                },
                dispatchEvent(evt) {
                    const ev = { target: el, preventDefault() {}, ...evt };
                    (listeners[evt.type] || []).forEach((fn) => fn(ev));
                    return true;
                },
                querySelector(sel) {
                    return el.querySelectorAll(sel)[0] || null;
                },
                querySelectorAll(sel) {
                    const out = [];
                    const walk = (node) => {
                        for (const child of node.children) {
                            if (
                                (sel === 'input[data-multi-date-picker]' && child.tagName === 'INPUT' && child.hasAttribute('data-multi-date-picker'))
                                || (sel === '.md-trigger' && child.classList.contains('md-trigger'))
                                || (sel === '.md-popover' && child.classList.contains('md-popover'))
                                || (sel === '[data-md-chips]' && child.hasAttribute('data-md-chips'))
                            ) {
                                out.push(child);
                            }
                            walk(child);
                        }
                    };
                    walk(el);
                    return out;
                },
            });
            Object.defineProperty(el, 'className', {
                set(val) {
                    classes.clear();
                    String(val || '').split(/\s+/).filter(Boolean).forEach((c) => classes.add(c));
                },
                get() {
                    return Array.from(classes).join(' ');
                },
            });
            Object.defineProperty(el, 'innerHTML', {
                set(html) {
                    el._html = String(html);
                    el.children = [];
                    const btnRe = /<button\b([^>]*)>([\s\S]*?)<\/button>/g;
                    let m;
                    while ((m = btnRe.exec(el._html)) !== null) {
                        const btn = makeEl('button');
                        const attrStr = m[1];
                        const attrRe = /([a-zA-Z0-9_-]+)(?:="([^"]*)")?/g;
                        let am;
                        while ((am = attrRe.exec(attrStr)) !== null) {
                            if (am[1] === 'class') btn.className = am[2] || '';
                            else if (am[1] === 'disabled') btn.disabled = true;
                            else btn.setAttribute(am[1], am[2] ?? '');
                        }
                        btn.textContent = m[2].replace(/<[^>]+>/g, '');
                        el.appendChild(btn);
                    }
                },
                get() { return el._html; },
            });
            return el;
        };

        const body = makeEl('body');
        const col = makeEl('div');
        const input = makeEl('input');
        input.id = 'ngay_lam_viec';
        input.value = initialValue;
        input.setAttribute('data-multi-date-picker', '');
        col.appendChild(input);
        body.appendChild(col);

        const findPopoverButtons = (popover, attr, val) => popover.children.filter((b) => (
            val !== undefined ? b.getAttribute(attr) === val : b.hasAttribute(attr)
        ));

        globalThis.Element = StubElement;
        globalThis.Event = class Event { constructor(type, opts = {}) { this.type = type; Object.assign(this, opts); } };
        globalThis.document = {
            body,
            createElement: (tag) => makeEl(tag),
            querySelector: (sel) => (sel.startsWith('label[for=') ? null : body.querySelector(sel)),
            querySelectorAll: (sel) => body.querySelectorAll(sel),
            addEventListener: (type, fn) => {
                docListeners[type] = docListeners[type] || [];
                docListeners[type].push(fn);
            },
            removeEventListener: (type, fn) => {
                docListeners[type] = (docListeners[type] || []).filter((f) => f !== fn);
            },
        };
        globalThis.window = {
            innerWidth: 1280,
            innerHeight: 800,
            addEventListener: (type, fn) => {
                winListeners[type] = winListeners[type] || [];
                winListeners[type].push(fn);
            },
            removeEventListener: (type, fn) => {
                winListeners[type] = (winListeners[type] || []).filter((f) => f !== fn);
            },
        };

        return { body, input, docListeners, findPopoverButtons };
    };

    const prevDocument = globalThis.document;
    const prevWindow = globalThis.window;
    const prevElement = globalThis.Element;
    const prevEvent = globalThis.Event;

    try {
        const env = createStubEnv('2026-12-08');
        initMultiDatePickers(env.body);

        const trigger = env.body.querySelector('.md-trigger');
        const chips = env.body.querySelector('[data-md-chips]');
        assert.ok(trigger);
        assert.equal(chips.hidden, false);
        assert.equal(chips.children.length, 1);

        // Open popover and select another date, then deselect 2026-12-08 without clicking Xong yet.
        trigger.dispatchEvent({ type: 'click' });
        let popover = env.body.querySelector('.md-popover');
        assert.ok(popover);

        const clickPopBtn = (attr, val) => {
            const btn = env.findPopoverButtons(popover, attr, val)[0];
            assert.ok(btn, `Expected button ${attr}=${val}`);
            popover.dispatchEvent({ type: 'click', target: btn });
        };

        clickPopBtn('data-md-date', '2026-12-10');
        clickPopBtn('data-md-date', '2026-12-12');
        // Input remains unchanged until Xong is clicked.
        assert.equal(env.input.value, '2026-12-08');

        // Deselect 2026-12-08 by clicking it again.
        clickPopBtn('data-md-date', '2026-12-08');
        assert.equal(env.input.value, '2026-12-08');

        // Click Xong to confirm.
        clickPopBtn('data-md-done');
        assert.equal(env.input.value, '2026-12-10,2026-12-12');
        assert.equal(env.body.querySelector('.md-popover'), null);
        assert.equal(chips.children.length, 2);

        // Open again, select another date, then cancel via Escape -> value stays unchanged.
        trigger.dispatchEvent({ type: 'click' });
        popover = env.body.querySelector('.md-popover');
        assert.ok(popover);
        clickPopBtn('data-md-date', '2026-12-15');
        (env.docListeners.keydown || []).forEach((fn) => fn({ key: 'Escape', preventDefault() {} }));
        assert.equal(env.input.value, '2026-12-10,2026-12-12');
        assert.equal(env.body.querySelector('.md-popover'), null);
    } finally {
        globalThis.document = prevDocument;
        globalThis.window = prevWindow;
        globalThis.Element = prevElement;
        globalThis.Event = prevEvent;
    }
});
