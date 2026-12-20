import test from 'node:test';
import assert from 'node:assert/strict';
import { bookingMinutes } from '../../resources/js/booking-time.js';

test('customer two-service timetable reserves 08:00 to 09:45 without buffer', () => {
    assert.deepEqual(bookingMinutes([60, 45]), { treatment: 105, reserved: 105 });
});
test('customer three-service evening timetable reserves 17:00 to 19:15 without buffer', () => {
    assert.deepEqual(bookingMinutes([60, 45, 30]), { treatment: 135, reserved: 135 });
});
test('odd service durations have no extra rounding or buffer between services', () => {
    assert.deepEqual(bookingMinutes([40, 40]), { treatment: 80, reserved: 80 });
    assert.deepEqual(bookingMinutes([1, 16, 31]), { treatment: 48, reserved: 48 });
});
test('single and empty selections have the correct reservation length', () => {
    assert.deepEqual(bookingMinutes([45]), { treatment: 45, reserved: 45 });
    assert.deepEqual(bookingMinutes([]), { treatment: 0, reserved: 0 });
});
