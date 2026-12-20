import test from 'node:test';
import assert from 'node:assert/strict';

import {
    QUARTER_MINUTES,
    HOUR_OPTIONS,
    applyQuarterSelection,
    buildCalendarMonth,
    formatDateTimeDisplay,
    formatTimeDisplay,
    parseDateTimeValue,
    parseTimeValue,
} from '../../resources/js/quarter-hour-picker.js';

test('minute options are strictly locked to 00, 15, 30, 45', () => {
    assert.deepEqual(QUARTER_MINUTES, ['00', '15', '30', '45']);
    assert.equal(HOUR_OPTIONS.length, 24);
    assert.equal(HOUR_OPTIONS[0], '00');
    assert.equal(HOUR_OPTIONS[23], '23');
});

test('parseDateTimeValue and parseTimeValue handle empty, T/space, and legacy values', () => {
    assert.deepEqual(parseDateTimeValue('2026-12-20T22:15'), {
        date: '2026-12-20',
        hour: '22',
        minute: '15',
        isQuarterMinute: true,
    });
    assert.deepEqual(parseDateTimeValue('2026-12-20 09:04:00'), {
        date: '2026-12-20',
        hour: '09',
        minute: '04',
        isQuarterMinute: false,
    });
    assert.equal(parseDateTimeValue('2026-02-30T10:00'), null);
    assert.equal(parseDateTimeValue(''), null);

    assert.deepEqual(parseTimeValue('08:30'), { hour: '08', minute: '30', isQuarterMinute: true });
    assert.deepEqual(parseTimeValue('15:04'), { hour: '15', minute: '04', isQuarterMinute: false });
    assert.equal(parseTimeValue('25:00'), null);
});

test('applyQuarterSelection never seeds current clock minutes and defaults to 00', () => {
    assert.equal(
        applyQuarterSelection('datetime-local', '', { date: '2026-12-20' }, '2026-12-04'),
        '2026-12-20T08:00',
    );
    assert.equal(
        applyQuarterSelection('datetime-local', '', { hour: '22' }, '2026-12-04'),
        '2026-12-04T22:00',
    );
    assert.equal(
        applyQuarterSelection('datetime-local', '', { minute: '45' }, '2026-12-04'),
        '2026-12-04T08:45',
    );
    assert.equal(
        applyQuarterSelection('datetime-local', '2026-12-20T22:15', { date: '2026-12-25' }, '2026-12-04'),
        '2026-12-25T22:15',
    );
    assert.equal(
        applyQuarterSelection('datetime-local', '2026-12-20T10:37', { hour: '14' }, '2026-12-04'),
        '2026-12-20T14:00',
    );
    assert.equal(
        applyQuarterSelection('datetime-local', '2026-12-20T10:37', { minute: '30' }, '2026-12-04'),
        '2026-12-20T10:30',
    );

    assert.equal(applyQuarterSelection('time', '', { hour: '09' }), '09:00');
    assert.equal(applyQuarterSelection('time', '', { minute: '15' }), '08:15');
    assert.equal(applyQuarterSelection('time', '08:45', { hour: '13' }), '13:45');
    assert.equal(applyQuarterSelection('time', '08:04', { hour: '13' }), '13:00');
});

test('format helpers render Vietnamese 24-hour display strings', () => {
    assert.equal(formatDateTimeDisplay('2026-12-20T22:15'), '20/12/2026 · 22:15');
    assert.equal(formatDateTimeDisplay(''), '');
    assert.equal(formatTimeDisplay('08:00'), '08:00');
    assert.equal(formatTimeDisplay(''), '');
});

test('buildCalendarMonth creates a Monday-first 42-day grid', () => {
    // December 2026 starts on Tuesday Dec 1 -> Monday Nov 30 should be cell[0]
    const cells = buildCalendarMonth(2026, 11);
    assert.equal(cells.length, 42);
    assert.deepEqual(cells[0], { date: '2026-11-30', day: 30, inMonth: false });
    assert.deepEqual(cells[1], { date: '2026-12-01', day: 1, inMonth: true });
    assert.deepEqual(cells[31], { date: '2026-12-31', day: 31, inMonth: true });
    assert.equal(cells[32].inMonth, false);
});
