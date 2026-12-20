import test from 'node:test';
import assert from 'node:assert/strict';
import { counterSelection, initCounterServices, initCustomerLookup, normalizeCustomerPhone } from '../../resources/js/counter-services.js';

const input = (duration, price = 200000) => ({ dataset: { duration, price } });

test('counter selection sums exact duration without buffer', () => {
    const group = { querySelectorAll: () => [input(45), input(60, 300000)] };
    assert.deepEqual(counterSelection(group), { count: 2, price: 500000, treatment: 105, reserved: 105, valid: true });
    assert.equal(counterSelection({ querySelectorAll: () => [] }).valid, false);
    assert.equal(counterSelection({ querySelectorAll: () => Array.from({ length: 11 }, () => input(45)) }).valid, false);
});

test('counter picker updates validation and totals as services change', () => {
    const first = { ...input(45), setCustomValidity(value) { this.error = value; } };
    const second = input(60, 300000);
    let selected = [];
    let change;
    const summary = {};
    const group = {
        querySelectorAll(selector) { return selector.endsWith(':checked') ? selected : [first, second]; },
        querySelector() { return summary; },
        addEventListener(type, fn) { change = fn; },
    };
    initCounterServices({ querySelectorAll: () => [group] });
    assert.match(first.error, /1 đến 10/);
    selected = [first, second]; change();
    assert.equal(first.error, '');
    assert.match(summary.textContent, /2 dịch vụ/);
    assert.match(summary.textContent, /500.000/);
    assert.match(summary.textContent, /105 phút/);
    selected = []; change();
    assert.notEqual(first.error, '');
});

test('customer phone lookup filters live, auto-fills on click or exact match, and allows new customers', () => {
    assert.equal(normalizeCustomerPhone('+84 901-234.567'), '0901234567');

    const makeControl = (value = '') => {
        const listeners = {};
        const attrs = {};
        return {
            value,
            dataset: {},
            hidden: false,
            setAttribute(k, v) { attrs[k] = v; },
            getAttribute(k) { return attrs[k]; },
            addEventListener(type, fn) { listeners[type] = fn; },
            trigger(type, event = {}) { listeners[type]?.(event); },
            focus() { this.focused = true; },
        };
    };

    const phoneInput = makeControl('');
    const nameInput = makeControl('');
    const emailInput = makeControl('');
    const suggestions = { hidden: true };

    const makeOption = (phone, name, email = '') => {
        const opt = makeControl('');
        opt.dataset = { phone, name, email };
        opt.hidden = true;
        return opt;
    };

    const optA = makeOption('0901234567', 'Nguyễn Văn A', 'vana@example.com');
    const optB = makeOption('0901456789', 'Nguyễn Văn B', '');
    const optC = makeOption('0988777666', 'Trần Văn C', 'vanc@example.com');
    const options = [optA, optB, optC];

    const lookupListeners = {};
    const lookup = {
        querySelector(sel) {
            if (sel === '[data-customer-phone]') return phoneInput;
            if (sel === '[data-customer-name]') return nameInput;
            if (sel === '[data-customer-email]') return emailInput;
            if (sel === '[data-customer-suggestions]') return suggestions;
            return null;
        },
        querySelectorAll(sel) {
            return sel === '[data-customer-option]' ? options : [];
        },
        addEventListener(type, fn) { lookupListeners[type] = fn; },
    };

    initCustomerLookup({ querySelectorAll: (sel) => (sel === '[data-customer-lookup]' ? [lookup] : []) });

    // 1. Typing partial prefix filters existing customers live
    phoneInput.value = '0901';
    phoneInput.trigger('input');
    assert.equal(suggestions.hidden, false);
    assert.equal(phoneInput.getAttribute('aria-expanded'), 'true');
    assert.equal(optA.hidden, false);
    assert.equal(optB.hidden, false);
    assert.equal(optC.hidden, true);

    // 2. Clicking a customer option fills phone, name, and email, then closes suggestions
    optA.trigger('click');
    assert.equal(phoneInput.value, '0901234567');
    assert.equal(nameInput.value, 'Nguyễn Văn A');
    assert.equal(emailInput.value, 'vana@example.com');
    assert.equal(suggestions.hidden, true);
    assert.equal(phoneInput.getAttribute('aria-expanded'), 'false');

    // 3. Changing phone to an unknown number clears auto-filled name/email and hides suggestions
    phoneInput.value = '0911222333';
    phoneInput.trigger('input');
    assert.equal(suggestions.hidden, true);
    assert.equal(nameInput.value, '');
    assert.equal(emailInput.value, '');

    // 4. Typing a new customer name manually is preserved when typing a new phone number
    nameInput.value = 'Khách Mới Tinh';
    nameInput.trigger('input');
    phoneInput.value = '0911222444';
    phoneInput.trigger('input');
    assert.equal(nameInput.value, 'Khách Mới Tinh');

    // 5. Typing an exact existing phone number auto-fills when name is empty
    nameInput.value = '';
    phoneInput.value = '+84 988 777 666';
    phoneInput.trigger('input');
    assert.equal(nameInput.value, 'Trần Văn C');
    assert.equal(emailInput.value, 'vanc@example.com');
});
