import { bookingMinutes } from './booking-time.js';

export function counterSelection(group) {
    const selected = Array.from(group.querySelectorAll('input[type="checkbox"]:checked'));
    const durations = selected.map(input => Number(input.dataset.duration));
    const valid = selected.length >= 1 && selected.length <= 10
        && durations.every(duration => Number.isFinite(duration) && duration > 0);
    return {
        count: selected.length,
        price: selected.reduce((total, input) => total + Number(input.dataset.price || 0), 0),
        ...bookingMinutes(durations), valid,
    };
}

export function initCounterServices(root = document) {
    root.querySelectorAll('[data-counter-services]').forEach(group => {
        const inputs = Array.from(group.querySelectorAll('input[type="checkbox"]'));
        const summary = group.querySelector('[data-counter-summary]');
        const sync = () => {
            const selection = counterSelection(group);
            if (inputs[0]) inputs[0].setCustomValidity(selection.valid ? '' : 'Vui lòng chọn từ 1 đến 10 dịch vụ.');
            if (summary) summary.textContent = selection.count
                ? `${selection.count} dịch vụ · Tổng giá niêm yết: ${selection.price.toLocaleString('vi-VN')} ₫ · Tổng thời lượng giữ chỗ: ${selection.reserved} phút.`
                : 'Chọn dịch vụ để xem tổng giá và thời lượng.';
        };
        group.addEventListener('change', sync);
        sync();
    });
}

export function normalizeCustomerPhone(value) {
    let clean = String(value ?? '').trim().replace(/[\s().-]+/g, '');
    if (clean.startsWith('+84')) {
        clean = `0${clean.slice(3)}`;
    }
    return clean;
}

export function initCustomerLookup(root = document) {
    root.querySelectorAll('[data-customer-lookup]').forEach((lookup) => {
        const phoneInput = lookup.querySelector('[data-customer-phone]');
        const nameInput = lookup.querySelector('[data-customer-name]');
        const emailInput = lookup.querySelector('[data-customer-email]');
        const suggestions = lookup.querySelector('[data-customer-suggestions]');
        const options = Array.from(lookup.querySelectorAll('[data-customer-option]'));

        if (!phoneInput || !suggestions) {
            return;
        }

        const setExpanded = (expanded) => {
            suggestions.hidden = !expanded;
            phoneInput.setAttribute?.('aria-expanded', expanded ? 'true' : 'false');
        };

        const close = () => {
            setExpanded(false);
        };

        const filterOptions = () => {
            const query = normalizeCustomerPhone(phoneInput.value);
            if (!query) {
                options.forEach((option) => { option.hidden = true; });
                close();
                return [];
            }

            const visible = [];
            options.forEach((option) => {
                const phone = normalizeCustomerPhone(option.dataset?.phone);
                const matches = phone !== '' && phone.includes(query);
                option.hidden = !matches;
                if (matches) {
                    visible.push(option);
                }
            });

            setExpanded(visible.length > 0);
            return visible;
        };

        const applyCustomer = (option) => {
            phoneInput.value = option.dataset?.phone || '';
            if (nameInput) {
                nameInput.value = option.dataset?.name || '';
                if (nameInput.dataset) nameInput.dataset.autoFilled = 'true';
            }
            if (emailInput) {
                emailInput.value = option.dataset?.email || '';
                if (emailInput.dataset) emailInput.dataset.autoFilled = 'true';
            }
            close();
        };

        const syncExactMatch = () => {
            const query = normalizeCustomerPhone(phoneInput.value);
            const exact = query ? options.find((option) => normalizeCustomerPhone(option.dataset?.phone) === query) : null;
            if (exact) {
                if (nameInput && (String(nameInput.value || '').trim() === '' || nameInput.dataset?.autoFilled === 'true')) {
                    nameInput.value = exact.dataset?.name || '';
                    if (nameInput.dataset) nameInput.dataset.autoFilled = 'true';
                }
                if (emailInput && (String(emailInput.value || '').trim() === '' || emailInput.dataset?.autoFilled === 'true')) {
                    emailInput.value = exact.dataset?.email || '';
                    if (emailInput.dataset) emailInput.dataset.autoFilled = 'true';
                }
                return;
            }

            if (nameInput?.dataset?.autoFilled === 'true') {
                nameInput.value = '';
                delete nameInput.dataset.autoFilled;
            }
            if (emailInput?.dataset?.autoFilled === 'true') {
                emailInput.value = '';
                delete emailInput.dataset.autoFilled;
            }
        };

        phoneInput.addEventListener?.('input', () => {
            filterOptions();
            syncExactMatch();
        });

        phoneInput.addEventListener?.('focus', () => {
            if (normalizeCustomerPhone(phoneInput.value)) {
                filterOptions();
            }
        });

        nameInput?.addEventListener?.('input', () => {
            if (nameInput.dataset) delete nameInput.dataset.autoFilled;
        });

        emailInput?.addEventListener?.('input', () => {
            if (emailInput.dataset) delete emailInput.dataset.autoFilled;
        });

        options.forEach((option) => {
            option.addEventListener?.('mousedown', (event) => {
                event?.preventDefault?.();
            });
            option.addEventListener?.('click', () => {
                applyCustomer(option);
            });
        });

        lookup.addEventListener?.('keydown', (event) => {
            if (event.key === 'Escape' && !suggestions.hidden) {
                event.preventDefault?.();
                close();
                phoneInput.focus?.();
                return;
            }

            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
                return;
            }

            const visible = options.filter((option) => !option.hidden);
            if (!visible.length || suggestions.hidden) {
                return;
            }

            event.preventDefault?.();
            const currentIndex = visible.indexOf(event.target);
            const nextIndex = event.key === 'ArrowDown'
                ? (currentIndex + 1) % visible.length
                : (currentIndex <= 0 ? visible.length - 1 : currentIndex - 1);
            visible[nextIndex]?.focus?.();
        });

        if (typeof document !== 'undefined' && document.addEventListener) {
            document.addEventListener('click', (event) => {
                if (lookup.contains && !lookup.contains(event.target)) {
                    close();
                }
            });
        }

        if (normalizeCustomerPhone(phoneInput.value)) {
            syncExactMatch();
        }
    });
}
