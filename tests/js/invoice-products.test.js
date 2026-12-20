import test from 'node:test';
import assert from 'node:assert/strict';

import {
    EMPTY_SELECTION,
    NO_PRODUCTS,
    PRODUCTS_INELIGIBLE,
    NO_SERVICES,
    NO_PACKAGES,
    initInvoiceLineForm,
    productSelectionLabel,
} from '../../resources/js/invoice-products.js';

const LINE_URL = '/admin/hoa-don/7/dong';
const PRODUCTS_URL = '/admin/hoa-don/7/my-pham';

function control(overrides = {}) {
    return {
        value: '',
        checked: false,
        disabled: false,
        required: false,
        readOnly: false,
        hidden: false,
        min: '',
        max: '',
        dataset: {},
        listeners: {},
        validationMessage: '',
        addEventListener(type, listener) {
            this.listeners[type] = listener;
        },
        setCustomValidity(message) {
            this.validationMessage = message;
        },
        reportValidity() {
            this.reported = true;
        },
        focus() {
            this.focused = true;
        },
        querySelectorAll() {
            return [];
        },
        querySelector() { return null; },
        ...overrides,
    };
}

function harness(options = {}) {
    const type = control({ value: options.type || 'dich_vu' });
    const reference = control();
    const allOptions = [];
    const makeOption = (item) => {
        const option = control(typeof item === 'string' ? { value: item } : item);
        let selected = false;
        Object.defineProperty(option, 'selected', {
            get: () => selected,
            set(value) {
                if (value) allOptions.forEach((other) => { other.selected = false; });
                selected = !! value;
            },
        });
        allOptions.push(option);
        return option;
    };
    const placeholder = makeOption({ value: '', disabled: true, hidden: true });
    const groups = (options.groupTypes || ['dich_vu', 'mua_the']).map((kind) => {
        const items = (kind === 'dich_vu' ? options.services : options.packages) ?? ['1', '2'];
        const groupOptions = items.length ? items.map(makeOption) : [makeOption({ value: '', disabled: true })];
        return control({ dataset: { referenceType: kind }, querySelectorAll: () => groupOptions });
    });
    Object.defineProperties(reference, {
        options: { get: () => allOptions },
        selectedOptions: { get: () => allOptions.filter((option) => option.selected) },
        selectedIndex: {
            get: () => allOptions.findIndex((option) => option.selected),
            set(index) { allOptions.forEach((option, i) => { option.selected = i === index; }); },
        },
        value: { get: () => reference.selectedOptions[0]?.value ?? '', configurable: true },
    });
    reference.querySelectorAll = () => groups;
    const initialGroup = groups.find((group) => group.dataset.referenceType === (options.referenceType || type.value));
    const initialOptions = initialGroup?.querySelectorAll('option') || [];
    (initialOptions.find((option) => option.value === String(options.reference ?? '1')) || allOptions.find((option) => option.value && ! option.disabled) || placeholder).selected = true;
    const quantity = control({ value: '1' });
    const single = control();
    const hint = control();
    const count = control();
    const validation = control();
    const singleSubmit = control();
    const productsSubmit = control({ hidden: true });
    const checkboxes = [];
    const quantityInputs = [];
    const productIds = options.products || ['1', '2'];
    const selectedIds = new Set((options.selected || []).map(String));
    const quantityValues = options.quantities || {};

    productIds.forEach((id) => {
        checkboxes.push(control({
            value: String(id),
            checked: selectedIds.has(String(id)),
            dataset: { productId: String(id) },
        }));

        if ((options.missingQuantity || []).includes(String(id))) {
            return;
        }

        quantityInputs.push(control({
            value: String(quantityValues[id] ?? 1),
            dataset: { productId: String(id) },
            disabled: true,
        }));
    });

    quantityInputs.forEach((input) => Object.defineProperty(input, 'validity', {
        get: () => ({ valid: /^\d+$/.test(input.value) && Number(input.value) >= 1 && Number(input.value) <= 99 }),
    }));
    const rows = checkboxes.map((checkbox) => control({ querySelector: () => checkbox }));
    const pagination = control({ hidden: true });
    const pageSelect = control({ value: '1' });
    const previousPage = control();
    const nextPage = control();
    const pageSummary = control();
    const products = control({
        hidden: true,
        querySelector(selector) {
            return {
                '[data-products-pagination]': pagination,
                '[data-products-page]': pageSelect,
                '[data-products-prev]': previousPage,
                '[data-products-next]': nextPage,
                '[data-products-page-summary]': pageSummary,
            }[selector] || null;
        },
        querySelectorAll(selector) {
            return {
                '[data-product-checkbox]': checkboxes,
                '[data-product-quantity]': quantityInputs,
                '[data-product-row]': rows,
            }[selector] || [];
        },
    });

    const fields = {
        '[data-line-type]': type,
        '[data-line-reference]': reference,
        '[data-line-placeholder]': placeholder,
        '[data-line-quantity]': quantity,
        '[data-line-single]': single,
        '[data-line-products]': products,
        '[data-line-hint]': hint,
        '[data-products-count]': count,
        '[data-products-validation]': validation,
        '[data-line-submit]': singleSubmit,
        '[data-products-submit]': productsSubmit,
    };

    const form = control({
        dataset: {
            invoiceLineUrl: LINE_URL,
            invoiceProductsUrl: PRODUCTS_URL,
            ...(options.eligible === undefined ? {} : { productsEligible: String(options.eligible) }),
        },
        action: LINE_URL,
        querySelector(selector) {
            return fields[selector] || null;
        },
        getAttribute(name) {
            return name === 'action' ? this.action : null;
        },
    });

    initInvoiceLineForm({
        querySelectorAll(selector) {
            return selector === '[data-invoice-line-form]' ? [form] : [];
        },
    });

    return {
        type,
        reference,
        groups,
        quantity,
        single,
        hint,
        count,
        validation,
        singleSubmit,
        productsSubmit,
        products,
        checkboxes,
        quantities: quantityInputs,
        form,
        rows, pagination, pageSelect, previousPage, nextPage, pageSummary,
    };
}

function submitEvent() {
    return {
        prevented: false,
        preventDefault() {
            this.prevented = true;
        },
    };
}

function switchType(view, type) {
    view.type.value = type;
    view.type.listeners.change();
}

test('purchase-only form switches between cosmetics and cards without a service group', () => {
    for (const packages of [['1', '2'], []]) {
        const view = harness({ type: 'san_pham', groupTypes: ['mua_the'], packages, selected: ['2'], quantities: { 2: '4' } });
        assert.equal(view.form.action, PRODUCTS_URL);
        assert.equal(view.reference.disabled, true);
        assert.equal(view.reference.value, '');
        switchType(view, 'mua_the');
        assert.equal(view.form.action, LINE_URL);
        assert.equal(view.singleSubmit.disabled, packages.length === 0);
        assert.equal(view.reference.required, packages.length > 0);
        assert.equal(view.reference.value, packages[0] || '');
        assert.equal(view.quantity.value, '1');
        if (!packages.length) assert.equal(view.hint.textContent, NO_PACKAGES);
        switchType(view, 'san_pham');
        assert.equal(view.reference.value, '');
        assert.equal(view.reference.disabled, true);
        assert.equal(view.quantities[1].value, '4');
        assert.equal(view.quantities[1].disabled, false);
        assert.equal(view.checkboxes[1].checked, true);
    }
});

test('paginates thirty products in five-row lists while keeping selections and quantities across pages', () => {
    const view = harness({ type: 'san_pham', products: Array.from({ length: 30 }, (_, i) => String(i + 1)) });
    assert.equal(view.pagination.hidden, false);
    assert.equal(view.rows.filter((row) => !row.hidden).length, 5);
    assert.equal(view.pageSummary.textContent, '1–5 / 30 mỹ phẩm');
    assert.equal(view.previousPage.disabled, true);
    view.checkboxes[0].checked = true;
    view.checkboxes[0].listeners.change();
    view.quantities[0].value = '3';
    view.nextPage.listeners.click();
    assert.equal(view.pageSelect.value, '2');
    assert.equal(view.rows[0].hidden, true);
    assert.equal(view.quantities[0].disabled, false);
    view.checkboxes[5].checked = true;
    view.checkboxes[5].listeners.change();
    view.quantities[5].value = '4';
    view.pageSelect.value = '6';
    view.pageSelect.listeners.change();
    assert.equal(view.pageSummary.textContent, '26–30 / 30 mỹ phẩm');
    assert.equal(view.nextPage.disabled, true);
    assert.equal(view.rows[29].hidden, false);
    assert.equal(view.count.textContent, 'Đã chọn 2 loại mỹ phẩm.');
    const event = submitEvent();
    view.form.listeners.submit(event);
    assert.equal(event.prevented, false);
    assert.equal(view.quantities[0].value, '3');
    assert.equal(view.quantities[5].value, '4');
    switchType(view, 'dich_vu');
    assert.ok(view.quantities.every((input) => input.disabled));
    switchType(view, 'san_pham');
    assert.equal(view.pageSelect.value, '6');
    assert.equal(view.quantities[0].disabled, false);
    assert.equal(view.quantities[5].disabled, false);
});

test('reveals restored selections and the first invalid quantity even when hidden on another page', () => {
    const view = harness({ type: 'san_pham', products: Array.from({ length: 12 }, (_, i) => String(i + 1)), selected: ['7','12'], quantities: {7:'0',12:'100'} });
    assert.equal(view.pageSelect.value, '2');
    assert.equal(view.quantities[6].value, '0');
    view.pageSelect.value = '3';
    view.pageSelect.listeners.change();
    view.quantities[11].listeners.invalid();
    assert.equal(view.pageSelect.value, '2');
    assert.equal(view.rows[6].hidden, false);
    view.quantities[6].value = '2';
    view.quantities[11].listeners.invalid();
    assert.equal(view.pageSelect.value, '3');
    view.checkboxes[0].listeners.invalid();
    assert.equal(view.pageSelect.value, '1');
});

test('hides pagination for five or fewer products and handles a partial last page without bypassing eligibility', () => {
    for (const size of [0,1,5]) {
        const view = harness({ type: 'san_pham', products: Array.from({length:size}, (_,i)=>String(i+1)) });
        assert.equal(view.pagination.hidden, true);
        assert.equal(view.rows.filter((row) => !row.hidden).length, size);
    }
    const view = harness({ type: 'san_pham', eligible:false, products:Array.from({length:6},(_,i)=>String(i+1)), selected:['6'] });
    assert.equal(view.pageSelect.value, '2');
    assert.equal(view.rows.filter((row)=>!row.hidden).length,1);
    assert.equal(view.pageSummary.textContent, '6–6 / 6 mỹ phẩm');
    assert.equal(view.productsSubmit.disabled,true);
    assert.ok(view.checkboxes.every((checkbox)=>checkbox.disabled));
    assert.ok(view.quantities.every((input)=>input.disabled));
});

function assertSingleState(view, { type, value, enabled }) {
    assert.equal(view.type.value, type);
    assert.equal(view.reference.value, value);
    assert.equal(view.reference.required, enabled);
    assert.equal(view.reference.disabled, ! enabled);
    assert.equal(view.quantity.required, enabled);
    assert.equal(view.quantity.disabled, ! enabled);
    assert.equal(view.singleSubmit.disabled, ! enabled);
    const selected = view.reference.selectedOptions[0];
    assert.equal(view.reference.selectedOptions.length, 1);
    if (enabled) {
        assert.ok(view.groups.find((group) => group.dataset.referenceType === type).querySelectorAll('option').includes(selected));
        assert.equal(selected.disabled, false);
        assert.equal(view.quantity.value, '1');
    }
    view.groups.forEach((group) => {
        const matches = group.dataset.referenceType === type;
        assert.equal(group.hidden, ! matches);
        assert.equal(group.disabled, ! matches);
        if (! matches) {
            assert.ok(group.querySelectorAll('option').every((option) => option.disabled && option.hidden && ! option.selected));
        }
    });
}

test('empty services clear an automatically selected package and block submit without changing intent', () => {
    const view = harness({ services: [], referenceType: 'mua_the', reference: '2' });
    assertSingleState(view, { type: 'dich_vu', value: '', enabled: false });
    assert.equal(view.hint.textContent, NO_SERVICES);
    const event = submitEvent();
    view.form.listeners.submit(event);
    assert.equal(event.prevented, true);
    switchType(view, 'mua_the');
    assertSingleState(view, { type: 'mua_the', value: '1', enabled: true });
    switchType(view, 'dich_vu');
    assertSingleState(view, { type: 'dich_vu', value: '', enabled: false });
});

test('missing packages disable card entry even with eligible services and after switching back', () => {
    const view = harness({ type: 'mua_the', packages: [], referenceType: 'dich_vu' });
    assertSingleState(view, { type: 'mua_the', value: '', enabled: false });
    assert.equal(view.hint.textContent, NO_PACKAGES);
    switchType(view, 'dich_vu');
    assertSingleState(view, { type: 'dich_vu', value: '1', enabled: true });
    switchType(view, 'mua_the');
    assertSingleState(view, { type: 'mua_the', value: '', enabled: false });
    const event = submitEvent();
    view.form.listeners.submit(event);
    assert.equal(event.prevented, true);
});

test('all empty single groups remain blocked across product mode and preserve product quantities', () => {
    const view = harness({ services: [], packages: [], selected: ['1'], quantities: { 1: '3' } });
    assertSingleState(view, { type: 'dich_vu', value: '', enabled: false });
    switchType(view, 'san_pham');
    assert.equal(view.reference.value, '');
    assert.equal(view.reference.required, false);
    assert.equal(view.quantity.required, false);
    assert.equal(view.quantities[0].required, true);
    assert.equal(view.quantities[0].disabled, false);
    assert.equal(view.quantities[0].value, '3');
    switchType(view, 'mua_the');
    assertSingleState(view, { type: 'mua_the', value: '', enabled: false });
    assert.equal(view.quantities[0].disabled, true);
    switchType(view, 'san_pham');
    assert.equal(view.quantities[0].value, '3');
    assert.equal(view.quantities[0].disabled, false);
});

test('valid old input is retained only in its group despite overlapping service and card IDs', () => {
    for (const type of ['dich_vu', 'mua_the']) {
        const view = harness({ type, reference: '2' });
        assertSingleState(view, { type, value: '2', enabled: true });
        const event = submitEvent();
        view.form.listeners.submit(event);
        assert.equal(event.prevented, false);
    }
    const mismatched = harness({ referenceType: 'mua_the', reference: '2' });
    assertSingleState(mismatched, { type: 'dich_vu', value: '1', enabled: true });
    mismatched.groups[1].querySelectorAll('option')[1].selected = true;
    mismatched.reference.listeners.change();
    assertSingleState(mismatched, { type: 'dich_vu', value: '1', enabled: true });
});

test('unavailable references stay disabled and invalid direct submissions cannot add a different type', () => {
    const view = harness({ services: [{ value: '1', disabled: true }, '3'], reference: '1' });
    assertSingleState(view, { type: 'dich_vu', value: '3', enabled: true });
    switchType(view, 'mua_the');
    switchType(view, 'dich_vu');
    assert.equal(view.groups[0].querySelectorAll('option')[0].disabled, true);
    view.groups[1].querySelectorAll('option')[0].selected = true;
    const event = submitEvent();
    view.form.listeners.submit(event);
    assert.equal(event.prevented, true);
    assert.equal(view.type.value, 'dich_vu');
    view.quantity.value = '0';
    switchType(view, 'mua_the');
    assertSingleState(view, { type: 'mua_the', value: '1', enabled: true });
});

test('keeps the service line form and disables the batch product controls', () => {
    const view = harness();

    assert.equal(view.form.action, LINE_URL);
    assert.equal(view.reference.disabled, false);
    assert.equal(view.reference.required, true);
    assert.equal(view.quantity.disabled, false);
    assert.equal(view.quantity.required, true);
    assert.equal(view.quantity.max, '1');
    assert.equal(view.quantity.readOnly, true);
    assert.equal(view.single.hidden, false);
    assert.equal(view.products.hidden, true);
    assert.equal(view.singleSubmit.hidden, false);
    assert.equal(view.singleSubmit.disabled, false);
    assert.equal(view.productsSubmit.hidden, true);
    assert.equal(view.productsSubmit.disabled, true);
    assert.equal(view.checkboxes.every((checkbox) => checkbox.disabled), true);
    assert.equal(view.quantities.every((input) => input.disabled), true);
    assert.equal(view.count.textContent, 'Chưa chọn mỹ phẩm nào.');
    assert.equal(view.validation.textContent, '');
});

test('switching to san_pham swaps the action and required controls', () => {
    const view = harness();

    view.type.value = 'san_pham';
    view.type.listeners.change();

    assert.equal(view.form.action, PRODUCTS_URL);
    assert.equal(view.reference.disabled, true);
    assert.equal(view.reference.required, false);
    assert.equal(view.quantity.disabled, true);
    assert.equal(view.quantity.required, false);
    assert.equal(view.single.hidden, true);
    assert.equal(view.products.hidden, false);
    assert.equal(view.singleSubmit.hidden, true);
    assert.equal(view.singleSubmit.disabled, true);
    assert.equal(view.productsSubmit.hidden, false);
    assert.equal(view.productsSubmit.disabled, false);
    assert.equal(view.checkboxes.every((checkbox) => checkbox.disabled === false), true);
    assert.equal(view.quantities.every((input) => input.disabled), true);
    assert.equal(view.validation.textContent, EMPTY_SELECTION);
    assert.equal(view.checkboxes[0].validationMessage, EMPTY_SELECTION);

    view.type.value = 'dich_vu';
    view.type.listeners.change();

    assert.equal(view.form.action, LINE_URL);
    assert.equal(view.reference.disabled, false);
    assert.equal(view.reference.required, true);
    assert.equal(view.products.hidden, true);
    assert.equal(view.singleSubmit.hidden, false);
    assert.equal(view.singleSubmit.disabled, false);
    assert.equal(view.checkboxes.every((checkbox) => checkbox.disabled), true);
    assert.equal(view.checkboxes[0].validationMessage, '');
});

test('enables an independent quantity for each selected product', () => {
    const view = harness({ type: 'san_pham' });

    view.checkboxes[0].checked = true;
    view.checkboxes[0].listeners.change();

    assert.equal(view.quantities[0].disabled, false);
    assert.equal(view.quantities[0].required, true);
    assert.equal(view.quantities[1].disabled, true);
    assert.equal(view.count.textContent, 'Đã chọn 1 loại mỹ phẩm.');
    assert.equal(view.validation.textContent, '');

    view.quantities[0].value = '3';
    view.checkboxes[1].checked = true;
    view.checkboxes[1].listeners.change();

    assert.equal(view.quantities[1].disabled, false);
    assert.equal(view.quantities[1].required, true);
    assert.equal(view.quantities[0].value, '3');
    assert.equal(view.quantities[1].value, '1');
    assert.equal(view.count.textContent, 'Đã chọn 2 loại mỹ phẩm.');

    view.checkboxes[0].checked = false;
    view.checkboxes[0].listeners.change();

    assert.equal(view.quantities[0].disabled, true);
    assert.equal(view.quantities[0].value, '3');
    assert.equal(view.quantities[1].disabled, false);
    assert.equal(view.count.textContent, 'Đã chọn 1 loại mỹ phẩm.');
});

test('rejects an empty product selection with accessible validation feedback', () => {
    const view = harness({ type: 'san_pham' });
    const emptySubmit = submitEvent();

    view.form.listeners.submit(emptySubmit);

    assert.equal(emptySubmit.prevented, true);
    assert.equal(view.validation.textContent, EMPTY_SELECTION);
    assert.equal(view.checkboxes[0].reported, true);
    assert.equal(view.checkboxes[0].focused, true);

    view.checkboxes[0].checked = true;
    view.checkboxes[0].listeners.change();

    const acceptedSubmit = submitEvent();
    view.form.listeners.submit(acceptedSubmit);

    assert.equal(acceptedSubmit.prevented, false);
    assert.equal(view.validation.textContent, '');
});

test('reports an empty selling list and keeps the batch submit disabled', () => {
    const view = harness({ type: 'san_pham', products: [] });
    const event = submitEvent();

    view.form.listeners.submit(event);

    assert.equal(event.prevented, true);
    assert.equal(view.validation.textContent, NO_PRODUCTS);
    assert.equal(view.productsSubmit.disabled, true);
    assert.equal(view.count.textContent, 'Chưa chọn mỹ phẩm nào.');
});

test('keeps invalid quantities visible for correction instead of silently changing an order', () => {
    const view = harness({ type: 'san_pham', selected: ['1'], quantities: { 1: '100' } });
    assert.equal(view.quantities[0].value, '100');
    view.type.value = 'mua_the';
    view.type.listeners.change();
    assert.equal(view.quantities[0].disabled, true);
    assert.equal(view.form.action, LINE_URL);
    view.type.value = 'san_pham';
    view.type.listeners.change();
    assert.equal(view.quantities[0].disabled, false);
    assert.equal(view.quantities[0].value, '100');
    view.form.listeners.submit(submitEvent());
    assert.equal(view.quantities[0].value, '100');
});

test('restores old selections and quantities and tolerates an incomplete row', () => {
    const view = harness({
        type: 'san_pham',
        products: ['1', '2', '3'],
        selected: ['1', '3', '999'],
        quantities: { 1: '4', 3: '2' },
        missingQuantity: ['3'],
    });

    assert.equal(view.form.action, PRODUCTS_URL);
    assert.equal(view.products.hidden, false);
    assert.equal(view.checkboxes[0].checked, true);
    assert.equal(view.checkboxes[1].checked, false);
    assert.equal(view.checkboxes[2].checked, true);
    assert.equal(view.quantities[0].value, '4');
    assert.equal(view.quantities[0].disabled, false);
    assert.equal(view.quantities[0].required, true);
    assert.equal(view.quantities[1].disabled, true);
    assert.equal(view.count.textContent, 'Đã chọn 2 loại mỹ phẩm.');
    assert.equal(view.validation.textContent, '');
    assert.equal(productSelectionLabel(2), 'Đã chọn 2 loại mỹ phẩm.');

    const event = submitEvent();
    view.form.listeners.submit(event);
    assert.equal(event.prevented, false);
});

test('ineligible cosmetics stay disabled across switches and cannot block service or card purchases', () => {
    const view = harness({ type: 'san_pham', eligible: false, selected: ['1'], quantities: { 1: '3' } });
    assert.equal(view.products.hidden, false);
    assert.equal(view.productsSubmit.disabled, true);
    assert.equal(view.checkboxes.every((checkbox) => checkbox.disabled), true);
    assert.equal(view.quantities.every((input) => input.disabled && !input.required), true);
    const rejected = submitEvent();
    view.form.listeners.submit(rejected);
    assert.equal(rejected.prevented, true);
    assert.equal(view.validation.textContent, PRODUCTS_INELIGIBLE);
    for (const type of ['dich_vu', 'mua_the']) {
        view.type.value = type;
        view.type.listeners.change();
        assert.equal(view.form.action, LINE_URL);
        assert.equal(view.reference.disabled, false);
        assert.equal(view.singleSubmit.disabled, false);
        const accepted = submitEvent();
        view.form.listeners.submit(accepted);
        assert.equal(accepted.prevented, false);
    }
    view.type.value = 'san_pham';
    view.type.listeners.change();
    assert.equal(view.productsSubmit.disabled, true);
    assert.equal(view.checkboxes.every((checkbox) => checkbox.disabled), true);
    assert.equal(view.quantities[0].value, '3');
    assert.equal(view.quantities[0].disabled, true);
});
