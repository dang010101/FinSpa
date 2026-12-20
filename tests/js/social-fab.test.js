import test from 'node:test';
import assert from 'node:assert/strict';

import { initSocialFab } from '../../resources/js/social-fab.js';

function createClassList(initial = []) {
    const classes = new Set(initial);
    return {
        toggle(name, force) {
            if (force === undefined) {
                if (classes.has(name)) {
                    classes.delete(name);
                    return false;
                }
                classes.add(name);
                return true;
            }
            if (force) {
                classes.add(name);
                return true;
            }
            classes.delete(name);
            return false;
        },
        contains(name) {
            return classes.has(name);
        },
    };
}

function createEmitter() {
    const listeners = new Map();
    return {
        addEventListener(type, handler) {
            if (! listeners.has(type)) {
                listeners.set(type, []);
            }
            listeners.get(type).push(handler);
        },
        dispatch(type, event = {}) {
            for (const handler of listeners.get(type) || []) {
                handler(event);
            }
        },
    };
}

function createSocialFabFixture() {
    const rootEmitter = createEmitter();
    const toggleEmitter = createEmitter();
    const menuEmitter = createEmitter();

    const attributes = {
        'aria-expanded': 'false',
        'aria-label': 'Mở kênh liên hệ Zalo và Facebook',
    };

    let focusCount = 0;

    const menuLink = {
        closest(selector) {
            return selector.includes('a') || selector.includes('.social-fab-item') ? menuLink : null;
        },
    };

    const toggle = {
        addEventListener: toggleEmitter.addEventListener,
        dispatch: toggleEmitter.dispatch,
        setAttribute(name, value) {
            attributes[name] = String(value);
        },
        getAttribute(name) {
            return attributes[name];
        },
        focus() {
            focusCount += 1;
        },
    };

    const menu = {
        hidden: true,
        addEventListener: menuEmitter.addEventListener,
        dispatch: menuEmitter.dispatch,
    };

    const outsideElement = {};

    const widget = {
        dataset: {},
        classList: createClassList(),
        querySelector(selector) {
            if (selector === '[data-social-fab-toggle]') return toggle;
            if (selector === '[data-social-fab-menu]') return menu;
            return null;
        },
        contains(target) {
            return target === widget || target === toggle || target === menu || target === menuLink;
        },
    };

    const root = {
        addEventListener: rootEmitter.addEventListener,
        dispatch: rootEmitter.dispatch,
        querySelectorAll(selector) {
            return selector === '[data-social-fab]' ? [widget] : [];
        },
    };

    initSocialFab(root);

    return {
        root,
        widget,
        toggle,
        menu,
        menuLink,
        outsideElement,
        getFocusCount: () => focusCount,
    };
}

test('toggle opens and closes social fab menu cleanly', () => {
    const { widget, toggle, menu } = createSocialFabFixture();

    assert.equal(menu.hidden, true);
    assert.equal(widget.classList.contains('is-open'), false);
    assert.equal(toggle.getAttribute('aria-expanded'), 'false');

    toggle.dispatch('click');
    assert.equal(menu.hidden, false);
    assert.equal(widget.classList.contains('is-open'), true);
    assert.equal(toggle.getAttribute('aria-expanded'), 'true');
    assert.equal(toggle.getAttribute('aria-label'), 'Đóng kênh liên hệ');

    toggle.dispatch('click');
    assert.equal(menu.hidden, true);
    assert.equal(widget.classList.contains('is-open'), false);
    assert.equal(toggle.getAttribute('aria-expanded'), 'false');
    assert.equal(toggle.getAttribute('aria-label'), 'Mở kênh liên hệ Zalo và Facebook');
});

test('outside click, Escape key, and item click close an open menu', () => {
    const { root, widget, toggle, menu, menuLink, outsideElement, getFocusCount } = createSocialFabFixture();

    toggle.dispatch('click');
    assert.equal(menu.hidden, false);

    root.dispatch('click', { target: outsideElement });
    assert.equal(menu.hidden, true);
    assert.equal(widget.classList.contains('is-open'), false);

    toggle.dispatch('click');
    assert.equal(menu.hidden, false);

    root.dispatch('keydown', { key: 'Escape' });
    assert.equal(menu.hidden, true);
    assert.equal(toggle.getAttribute('aria-expanded'), 'false');
    assert.equal(getFocusCount(), 1);

    toggle.dispatch('click');
    assert.equal(menu.hidden, false);

    menu.dispatch('click', { target: menuLink });
    assert.equal(menu.hidden, true);
    assert.equal(widget.classList.contains('is-open'), false);
});
