import { BUFFER_MINUTES } from './booking-time.js';
import { counterSelection } from './counter-services.js';
export { BUFFER_MINUTES } from './booking-time.js';

export function parseDateTimeLocal(value) {
    const match = String(value || '').trim().match(/^(\d{4})-(\d{2})-(\d{2})[T ](\d{2}):(\d{2})/);

    if (!match) {
        return null;
    }

    const hours = Number(match[4]);
    const minutes = Number(match[5]);

    if (hours > 23 || minutes > 59) {
        return null;
    }

    return { date: `${match[1]}-${match[2]}-${match[3]}`, minutes: hours * 60 + minutes };
}

export function parseClock(value) {
    const match = String(value || '').trim().match(/^(\d{1,2}):(\d{2})/);

    if (!match) {
        return null;
    }

    const hours = Number(match[1]);
    const minutes = Number(match[2]);

    if (minutes > 59 || hours > 24 || (hours === 24 && minutes !== 0)) {
        return null;
    }

    return hours * 60 + minutes;
}

export function isShiftCompatible(shift, appointment, bufferMinutes = BUFFER_MINUTES) {
    if (!shift || !appointment || shift.date !== appointment.date) {
        return false;
    }

    const shiftStart = shift.startMinutes;
    const appointmentStart = appointment.startMinutes;

    if (!Number.isFinite(shiftStart) || !Number.isFinite(appointmentStart)) {
        return false;
    }

    // Historical fallback options keep their original slot; they never claim a new one.
    if (shift.historical) {
        return shiftStart === appointmentStart;
    }

    const shiftEnd = shift.endMinutes;
    const duration = appointment.durationMinutes;

    if (!Number.isFinite(shiftEnd) || !Number.isFinite(duration) || appointmentStart < shiftStart) {
        return false;
    }

    if (shiftEnd <= shiftStart || duration <= 0) return false;

    return appointmentStart + duration + bufferMinutes <= shiftEnd;
}

export function initShiftFilter(root = document) {
    root.querySelectorAll('[data-shift-filter]').forEach(setupShiftFilter);
}

function setupShiftFilter(form) {
    const select = form.querySelector('[data-shift-select]');
    const dateInput = form.querySelector('input[data-shift-date]');
    const serviceSelect = form.querySelector('[data-shift-service]');
    const hint = form.querySelector('[data-shift-hint]');

    if (!select || !dateInput) {
        return;
    }

    const options = Array.from(select.options).map((option) => ({
        value: option.value,
        placeholder: option.value === '',
        node: option.cloneNode(true),
        date: (option.dataset.shiftDate || '').slice(0, 10),
        startMinutes: parseClock(option.dataset.shiftStart),
        endMinutes: parseClock(option.dataset.shiftEnd),
        historical: option.hasAttribute('data-shift-historical'),
    }));
    const placeholders = options.filter((option) => option.placeholder);
    const shifts = options.filter((option) => !option.placeholder);
    const fixedDuration = Number(form.dataset.shiftDuration);

    const serviceTiming = () => {
        if (Number.isFinite(fixedDuration) && fixedDuration > 0) {
            return { treatment: fixedDuration, buffer: BUFFER_MINUTES };
        }

        if (serviceSelect?.hasAttribute?.('data-counter-services')) {
            const selection = counterSelection(serviceSelect);
            return selection.valid ? { treatment: selection.treatment, buffer: selection.reserved - selection.treatment } : null;
        }

        const service = serviceSelect?.selectedOptions?.[0];
        const value = Number(service?.dataset.duration);

        return Number.isFinite(value) && value > 0 ? { treatment: value, buffer: BUFFER_MINUTES } : null;
    };

    const rebuild = (compatible) => {
        const selected = select.value;

        select.replaceChildren(
            ...placeholders.map((option) => option.node.cloneNode(true)),
            ...compatible.map((option) => option.node.cloneNode(true)),
        );

        select.value = compatible.some((option) => option.value === selected) ? selected : '';

        return select.value === selected;
    };

    const notifyUpdated = () => {
        if (typeof form.dispatchEvent === 'function' && typeof CustomEvent === 'function') {
            form.dispatchEvent(new CustomEvent('shift-filter:updated'));
        }
    };

    const sync = () => {
        const appointment = parseDateTimeLocal(dateInput.value);
        const timing = serviceTiming();

        if (!appointment || timing === null) {
            rebuild([]);
            notifyUpdated();

            if (hint) {
                hint.textContent = timing === null
                    ? 'Chọn dịch vụ để lọc phân ca theo giờ hẹn.'
                    : 'Chọn ngày và giờ hẹn để lọc phân ca phù hợp.';
            }

            return;
        }

        const compatible = shifts.filter((shift) => isShiftCompatible(shift, {
            date: appointment.date,
            startMinutes: appointment.minutes,
            durationMinutes: timing.treatment,
        }, timing.buffer));
        const previous = select.value;
        const kept = rebuild(compatible);
        notifyUpdated();

        if (!hint) {
            return;
        }

        const [year, month, day] = appointment.date.split('-');

        if (compatible.length === 0) {
            hint.textContent = `Không có phân ca phù hợp với ngày, dịch vụ và thời lượng (${timing.treatment} phút). Vui lòng chọn giờ hoặc dịch vụ khác.`;
        } else if (previous && !kept) {
            hint.textContent = 'Phân ca đã chọn không còn phù hợp với giờ hẹn hoặc dịch vụ; vui lòng chọn phân ca khác.';
        } else {
            hint.textContent = `Có ${compatible.length} phân ca phù hợp ngày ${day}/${month}/${year} với thời lượng ${timing.treatment} phút.`;
        }
    };

    dateInput.addEventListener('input', sync);
    dateInput.addEventListener('change', sync);
    serviceSelect?.addEventListener('change', sync);

    sync();
}

export function initBookingEditForm(root = document) {
    root.querySelectorAll('[data-booking-edit-form]').forEach(setupBookingEditForm);
}

function setupBookingEditForm(form) {
    const serviceSelect = form.querySelector('[data-shift-service]');
    const shiftSelect = form.querySelector('[data-shift-select]');
    const benefitSelect = form.querySelector('[data-booking-edit-benefit]');
    const benefitHint = form.querySelector('[data-booking-edit-benefit-hint]');

    if (!serviceSelect || !benefitSelect) {
        return;
    }

    const options = Array.from(benefitSelect.options).map((option) => ({
        value: option.value,
        placeholder: option.value === '',
        serviceId: String(option.dataset.serviceId || ''),
        node: option.cloneNode(true),
    }));
    const placeholders = options.filter((option) => option.placeholder);
    const benefits = options.filter((option) => !option.placeholder);
    const isPending = form.dataset.bookingStatus === 'pending';
    const heldBenefitId = String(form.dataset.heldBenefitId || '');
    const heldServiceId = String(form.dataset.heldServiceId || '');

    const sync = () => {
        const selectedServiceId = String(serviceSelect.value || '');
        const hasShift = Boolean(shiftSelect?.value);
        const matching = benefits.filter((item) => item.serviceId === selectedServiceId);
        const current = benefitSelect.value;

        benefitSelect.replaceChildren(
            ...placeholders.map((option) => option.node.cloneNode(true)),
            ...matching.map((option) => option.node.cloneNode(true)),
        );
        benefitSelect.value = matching.some((item) => item.value === current) ? current : '';

        if (isPending && !hasShift) {
            benefitSelect.value = '';
            benefitSelect.disabled = true;
        } else {
            benefitSelect.disabled = false;
        }

        if (!benefitHint) {
            return;
        }

        if (isPending && !hasShift) {
            benefitHint.textContent = 'Chọn phân ca để xác nhận và áp dụng lượt thẻ; nếu để trống phân ca, lịch sẽ giữ trạng thái chờ xác nhận.';
        } else if (heldBenefitId && heldServiceId && selectedServiceId && selectedServiceId !== heldServiceId) {
            benefitHint.textContent = matching.length > 0
                ? 'Đổi sang dịch vụ khác sẽ giải phóng lượt thẻ đang giữ của dịch vụ cũ. Bạn có thể chọn lượt thẻ phù hợp với dịch vụ mới hoặc để trống để trả tiền tại quầy.'
                : 'Đổi sang dịch vụ khác sẽ giải phóng lượt thẻ đang giữ của dịch vụ cũ; dịch vụ mới không có thẻ phù hợp nên sẽ chuyển sang trả tiền tại quầy.';
        } else if (matching.length === 0) {
            benefitHint.textContent = 'Khách không có lượt thẻ phù hợp cho dịch vụ này; lịch sẽ trả tiền tại quầy.';
        } else if (heldBenefitId && benefitSelect.value === heldBenefitId) {
            benefitHint.textContent = 'Lượt thẻ đang giữ cho lịch này được chọn sẵn. Nếu đổi sang dịch vụ khác, lượt thẻ cũ sẽ được giải phóng.';
        } else {
            benefitHint.textContent = 'Có thể chọn lượt thẻ phù hợp với dịch vụ đã chọn hoặc để trống để trả tiền tại quầy.';
        }
    };

    serviceSelect.addEventListener('change', sync);
    shiftSelect?.addEventListener('change', sync);
    form.addEventListener?.('shift-filter:updated', sync);
    sync();
}
