import test from 'node:test';
import assert from 'node:assert/strict';

import {
    BUFFER_MINUTES,
    isShiftCompatible,
    parseClock,
    parseDateTimeLocal,
} from '../../resources/js/shift-filter.js';

const shift = (date, start, end, extra = {}) => ({
    date,
    startMinutes: parseClock(start),
    endMinutes: parseClock(end),
    ...extra,
});

const appointment = (date, start, durationMinutes) => ({
    date,
    startMinutes: parseClock(start),
    durationMinutes,
});

test('parseDateTimeLocal reads the local wall clock without timezone conversion', () => {
    assert.deepEqual(parseDateTimeLocal('2026-11-01T09:30'), { date: '2026-11-01', minutes: 570 });
    assert.deepEqual(parseDateTimeLocal('2026-11-01 09:30'), { date: '2026-11-01', minutes: 570 });
    assert.deepEqual(parseDateTimeLocal('2026-11-01T09:30:00'), { date: '2026-11-01', minutes: 570 });
    assert.equal(parseDateTimeLocal(''), null);
    assert.equal(parseDateTimeLocal('2026-11-01T25:00'), null);
});

test('parseClock handles times and end-of-day', () => {
    assert.equal(parseClock('08:00'), 480);
    assert.equal(parseClock('08:00:00'), 480);
    assert.equal(parseClock('24:00'), 1440);
    assert.equal(parseClock('24:15'), null);
    assert.equal(parseClock(''), null);
});

test('keeps shifts on the selected local date that contain the appointment duration', () => {
    assert.equal(BUFFER_MINUTES, 0);
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', '12:00'), appointment('2026-11-01', '09:00', 60)), true);
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', '12:00'), appointment('2026-11-01', '10:45', 60)), true);
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', '12:00'), appointment('2026-11-01', '11:00', 60)), true);
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', '12:00'), appointment('2026-11-01', '11:01', 60)), false);
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', '12:00'), appointment('2026-11-01', '07:45', 60)), false);
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', '12:00'), appointment('2026-11-02', '09:00', 60)), false);
});

test('rejects shifts shorter than the service duration', () => {
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', '08:59'), appointment('2026-11-01', '08:00', 60)), false);
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', '09:00'), appointment('2026-11-01', '08:00', 60)), true);
});

test('rejects overnight shifts as the backend requires same-day shifts', () => {
    assert.equal(isShiftCompatible(shift('2026-11-01', '22:00', '02:00'), appointment('2026-11-01', '23:00', 60)), false);
    assert.equal(isShiftCompatible(shift('2026-11-01', '22:00', '02:00'), appointment('2026-11-01', '00:45', 60)), false);
});

test('historical fallback options only keep their original slot', () => {
    const historical = shift('2026-11-01', '09:00', null, { historical: true });

    assert.equal(isShiftCompatible(historical, appointment('2026-11-01', '09:00', 60)), true);
    assert.equal(isShiftCompatible(historical, appointment('2026-11-01', '09:30', 60)), false);
    assert.equal(isShiftCompatible(historical, appointment('2026-11-02', '09:00', 60)), false);
});

test('ignores malformed shift bounds', () => {
    assert.equal(isShiftCompatible(shift('2026-11-01', '', '12:00'), appointment('2026-11-01', '09:00', 60)), false);
    assert.equal(isShiftCompatible(shift('2026-11-01', '08:00', ''), appointment('2026-11-01', '09:00', 60)), false);
    assert.equal(isShiftCompatible(null, appointment('2026-11-01', '09:00', 60)), false);
});

test('form integration filters before date input, clears stale selections and restores dates', async () => {
    const { initShiftFilter } = await import('../../resources/js/shift-filter.js');
    const option = (value, date, start, end, duration) => ({
        value, dataset: { shiftDate: date, shiftStart: start, shiftEnd: end, duration },
        cloneNode() { return option(value, date, start, end, duration); },
        hasAttribute() { return false; },
    });
    const listeners = {};
    const date = { value: '2026-11-02T10:00', addEventListener(type, fn) { listeners[type] = fn; } };
    const service = { selectedOptions: [option('s', null, null, null, '60')], addEventListener(type, fn) { listeners.service = fn; } };
    const select = {
        value: 'morning',
        options: [option(''), option('morning', '2026-11-02', '08:00', '12:00'), option('later', '2026-11-30', '18:00', '22:00')],
        replaceChildren(...options) { this.options = options; },
    };
    const hint = { textContent: '' };
    const form = {
        dataset: {},
        querySelector(selector) {
            return { '[data-shift-select]': select, 'input[data-shift-date]': date, '[data-shift-service]': service, '[data-shift-hint]': hint }[selector];
        },
    };
    initShiftFilter({ querySelectorAll() { return [form]; } });
    assert.deepEqual(select.options.map(o => o.value), ['', 'morning']);
    assert.equal(select.value, 'morning');
    assert.match(hint.textContent, /thời lượng 60 phút\./);
    date.value = '2026-11-30T18:00';
    listeners.input();
    assert.deepEqual(select.options.map(o => o.value), ['', 'later']);
    assert.equal(select.value, '');
    select.value = 'later';
    date.value = '2026-11-30T21:15';
    listeners.change();
    assert.deepEqual(select.options.map(o => o.value), ['']);
    assert.equal(select.value, '');
    date.value = '2026-11-02T10:00';
    listeners.input();
    assert.deepEqual(select.options.map(o => o.value), ['', 'morning']);
    select.value = 'morning';
    service.selectedOptions[0].dataset.duration = '121';
    listeners.service();
    assert.equal(select.value, '');
    assert.deepEqual(select.options.map(o => o.value), ['']);
    date.value = '';
    listeners.input();
    assert.deepEqual(select.options.map(o => o.value), ['']);
});

test('counter checkboxes filter shifts by the exact sequence duration without buffers', async () => {
    const { initShiftFilter } = await import('../../resources/js/shift-filter.js');
    const option = (value, end) => ({
        value, dataset: { shiftDate: '2026-11-17', shiftStart: '17:00', shiftEnd: end },
        cloneNode() { return option(value, end); }, hasAttribute() { return false; },
    });
    let selected = [{ dataset: { duration: '45' } }];
    let change;
    const services = { hasAttribute: () => true, querySelectorAll: () => selected, addEventListener(type, fn) { change = fn; } };
    const date = { value: '2026-11-17T17:00', addEventListener() {} };
    const select = { value: 'short', options: [option('', ''), option('short', '18:00'), option('long', '20:00')], replaceChildren(...options) { this.options = options; } };
    const hint = {};
    const form = { dataset: {}, querySelector(selector) { return { '[data-shift-select]': select, 'input[data-shift-date]': date, '[data-shift-service]': services, '[data-shift-hint]': hint }[selector]; } };
    initShiftFilter({ querySelectorAll: () => [form] });
    assert.deepEqual(select.options.map(o => o.value), ['', 'short', 'long']);
    selected.push({ dataset: { duration: '60' } }); change();
    assert.deepEqual(select.options.map(o => o.value), ['', 'long']);
    assert.equal(select.value, '');
    assert.match(hint.textContent, /không còn phù hợp/);
    select.value = 'long'; change();
    assert.match(hint.textContent, /105 phút\./);
    selected.push({ dataset: { duration: '80' } }); change();
    assert.deepEqual(select.options.map(o => o.value), ['']);
    selected = []; change();
    assert.deepEqual(select.options.map(o => o.value), ['']);
});

test('filters shifts solely by date, shift window, and service duration without service capability restriction', async () => {
    const { initShiftFilter } = await import('../../resources/js/shift-filter.js');
    const option = (value, date, start, end, duration) => ({
        value,
        dataset: {
            ...(date ? { shiftDate: date, shiftStart: start, shiftEnd: end } : {}),
            ...(duration ? { duration } : {}),
        },
        cloneNode() { return option(value, date, start, end, duration); },
        hasAttribute() { return false; },
    });
    const listeners = {};
    const date = { value: '2026-11-02T10:00', addEventListener(type, fn) { listeners[type] = fn; } };
    const serviceA = option('10', null, null, null, '45');
    const serviceB = option('20', null, null, null, '90');
    const service = { value: '10', selectedOptions: [serviceA], addEventListener(type, fn) { listeners.service = fn; } };
    const select = {
        value: 'shiftShort',
        options: [
            option(''),
            option('shiftShort', '2026-11-02', '08:00', '11:00'),
            option('shiftLong', '2026-11-02', '08:00', '12:00'),
        ],
        replaceChildren(...options) { this.options = options; },
    };
    const hint = { textContent: '' };
    const form = {
        dataset: {},
        querySelector(selector) {
            return { '[data-shift-select]': select, 'input[data-shift-date]': date, '[data-shift-service]': service, '[data-shift-hint]': hint }[selector];
        },
    };
    initShiftFilter({ querySelectorAll: () => [form] });
    assert.deepEqual(select.options.map(o => o.value), ['', 'shiftShort', 'shiftLong']);
    assert.equal(select.value, 'shiftShort');

    service.value = '20';
    service.selectedOptions = [serviceB];
    listeners.service();
    assert.deepEqual(select.options.map(o => o.value), ['', 'shiftLong']);
    assert.equal(select.value, '');
    assert.match(hint.textContent, /không còn phù hợp/);
});

test('booking edit form filters card benefits by service and disables benefit for pending without shift', async () => {
    const { initBookingEditForm } = await import('../../resources/js/shift-filter.js');
    const option = (value, serviceId = '') => ({
        value,
        dataset: serviceId ? { serviceId } : {},
        cloneNode() { return option(value, serviceId); },
    });
    const listeners = {};
    const service = { value: '10', addEventListener(type, fn) { listeners.service = fn; } };
    const shift = { value: '', addEventListener(type, fn) { listeners.shift = fn; } };
    const benefit = {
        value: '101',
        disabled: false,
        options: [option(''), option('101', '10'), option('202', '20')],
        replaceChildren(...options) { this.options = options; },
    };
    const hint = { textContent: '' };
    const form = {
        dataset: { bookingStatus: 'pending', heldBenefitId: '', heldServiceId: '' },
        addEventListener(type, fn) { listeners[type] = fn; },
        querySelector(selector) {
            return {
                '[data-shift-service]': service,
                '[data-shift-select]': shift,
                '[data-booking-edit-benefit]': benefit,
                '[data-booking-edit-benefit-hint]': hint,
            }[selector];
        },
    };

    initBookingEditForm({ querySelectorAll: () => [form] });
    assert.equal(benefit.disabled, true);
    assert.equal(benefit.value, '');
    assert.deepEqual(benefit.options.map(o => o.value), ['', '101']);

    shift.value = '5';
    listeners.shift();
    assert.equal(benefit.disabled, false);

    service.value = '20';
    listeners.service();
    assert.deepEqual(benefit.options.map(o => o.value), ['', '202']);

    // Confirmed booking with a held benefit warns when switching to another service.
    const confirmedBenefit = {
        value: '101',
        disabled: false,
        options: [option(''), option('101', '10'), option('202', '20')],
        replaceChildren(...options) { this.options = options; },
    };
    const confirmedHint = { textContent: '' };
    const confirmedListeners = {};
    const confirmedService = { value: '10', addEventListener(type, fn) { confirmedListeners.service = fn; } };
    const confirmedShift = { value: '5', addEventListener() {} };
    const confirmedForm = {
        dataset: { bookingStatus: 'confirmed', heldBenefitId: '101', heldServiceId: '10' },
        addEventListener() {},
        querySelector(selector) {
            return {
                '[data-shift-service]': confirmedService,
                '[data-shift-select]': confirmedShift,
                '[data-booking-edit-benefit]': confirmedBenefit,
                '[data-booking-edit-benefit-hint]': confirmedHint,
            }[selector];
        },
    };
    initBookingEditForm({ querySelectorAll: () => [confirmedForm] });
    assert.equal(confirmedBenefit.value, '101');
    confirmedService.value = '20';
    confirmedListeners.service();
    assert.equal(confirmedBenefit.value, '');
    assert.deepEqual(confirmedBenefit.options.map(o => o.value), ['', '202']);
    assert.match(confirmedHint.textContent, /giải phóng lượt thẻ đang giữ/);
});
