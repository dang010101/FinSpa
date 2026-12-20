const MONEY_FORMAT = new Intl.NumberFormat('vi-VN');
const DEFAULT_DRAFT_URL_TEMPLATE = '/admin/hoa-don/__ID__';
const STATUS_LABELS = {
    completed: 'Hoàn thành',
    cancelled: 'Đã hủy · có phí',
};

export function formatMoney(value) {
    const raw = String(value ?? '').trim();

    if (raw === '') {
        return '0 ₫';
    }

    if (! /^-?\d+(?:\.\d+)?$/.test(raw)) {
        return raw;
    }

    return `${MONEY_FORMAT.format(Number(raw))} ₫`;
}

export function formatDateTime(value) {
    const raw = String(value ?? '').trim();

    if (raw === '') {
        return '—';
    }

    const match = raw.match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?(?:\.\d+)?$/);

    if (! match) {
        return raw;
    }

    const timestamp = Date.UTC(
        Number(match[1]),
        Number(match[2]) - 1,
        Number(match[3]),
        Number(match[4]),
        Number(match[5]),
        Number(match[6] || 0),
    );
    const spaTime = new Date(timestamp + (7 * 60 * 60 * 1000));
    const pad = (part) => String(part).padStart(2, '0');

    return `${pad(spaTime.getUTCDate())}/${pad(spaTime.getUTCMonth() + 1)}/${spaTime.getUTCFullYear()} ${pad(spaTime.getUTCHours())}:${pad(spaTime.getUTCMinutes())}`;
}

export function serviceStatusLabel(status) {
    return STATUS_LABELS[status] || String(status ?? '');
}

export function initInvoiceServicePreview(root = document, options = {}) {
    const fetchImpl = options.fetch || ((...args) => globalThis.fetch(...args));
    const documentRef = root.ownerDocument || root;

    root.querySelectorAll('[data-invoice-services-form]').forEach((form) => {
        const customer = form.querySelector('[data-invoice-customer]');
        const preview = form.querySelector('[data-invoice-services-preview]');
        const url = form.dataset.invoiceServicesUrl;

        if (! customer || ! preview || ! url) {
            return;
        }

        const body = preview.querySelector('[data-invoice-services-body]');
        const summary = preview.querySelector('[data-invoice-services-summary]');
        const idle = preview.querySelector('[data-invoice-services-idle]');
        const loading = preview.querySelector('[data-invoice-services-loading]');
        const empty = preview.querySelector('[data-invoice-services-empty]');
        const error = preview.querySelector('[data-invoice-services-error]');
        const errorMessage = preview.querySelector('[data-invoice-services-error-message]');
        const retry = preview.querySelector('[data-invoice-services-retry]');
        const table = preview.querySelector('[data-invoice-services-table]');
        const draftUrlTemplate = form.dataset.invoiceDraftUrlTemplate || DEFAULT_DRAFT_URL_TEMPLATE;

        let controller = null;
        let requestId = 0;

        const show = (element, visible) => {
            if (element) {
                element.hidden = ! visible;
            }
        };

        const setState = (state) => {
            show(idle, state === 'idle');
            show(loading, state === 'loading');
            show(empty, state === 'empty');
            show(error, state === 'error');
            show(table, state === 'table');
        };

        const setSummary = (message) => {
            if (summary) {
                summary.textContent = message;
            }
        };

        const setIdle = () => {
            controller?.abort();
            controller = null;
            requestId += 1;
            body?.replaceChildren();
            setState('idle');
            setSummary('Chọn khách hàng để xem dịch vụ sẽ được tự nhập.');
            preview.removeAttribute('aria-busy');
        };

        const setLoading = () => {
            body?.replaceChildren();
            setState('loading');
            setSummary('Đang tải dịch vụ đã dùng...');
            preview.setAttribute('aria-busy', 'true');
        };

        const setEmpty = (data) => {
            const total = data?.tong_tien_dich_vu ?? '0';
            setState('empty');
            setSummary(`0 dịch vụ sẽ được tự nhập · Tạm tính ${formatMoney(total)} trước khuyến mãi`);
        };

        const setError = (message) => {
            setState('error');
            setSummary('Không tải được dịch vụ đã dùng.');

            if (errorMessage) {
                errorMessage.textContent = message || 'Không tải được dịch vụ đã dùng. Vui lòng thử lại.';
            }
        };

        const renderSummary = (data, services) => {
            const reserved = services.filter((service) => service.ma_hoa_don_nhap !== null && service.ma_hoa_don_nhap !== undefined && service.ma_hoa_don_nhap !== '');
            const availableRows = services.length - reserved.length;
            const rawCount = data?.so_dich_vu;
            const availableCount = rawCount === null || rawCount === undefined || rawCount === '' || ! Number.isFinite(Number(rawCount))
                ? availableRows
                : Number(rawCount);
            let message = `${availableCount} dịch vụ sẽ được tự nhập · Tạm tính ${formatMoney(data?.tong_tien_dich_vu ?? '0')} trước khuyến mãi`;

            if (reserved.length) {
                message += ` · ${reserved.length} dịch vụ đã nằm trong hóa đơn đang lập, không cộng lại`;
            }

            setSummary(message);
        };

        const cell = (value, className = '') => {
            const element = documentRef.createElement('td');

            if (className) {
                element.className = className;
            }

            element.textContent = value;

            return element;
        };

        const serviceRow = (service) => {
            const row = documentRef.createElement('tr');
            const nameCell = documentRef.createElement('td');
            const name = documentRef.createElement('div');
            name.className = 'fw-semibold';
            name.textContent = String(service.ten_dich_vu ?? '');
            nameCell.append(name);

            if (service.ma_lich_hen !== null && service.ma_lich_hen !== undefined && service.ma_lich_hen !== '') {
                const reference = documentRef.createElement('div');
                reference.className = 'small text-secondary';
                reference.textContent = `Lịch #${service.ma_lich_hen}`;
                nameCell.append(reference);
            }

            const statusCell = documentRef.createElement('td');
            const reservedId = service.ma_hoa_don_nhap;
            const isReserved = reservedId !== null && reservedId !== undefined && reservedId !== '';

            if (isReserved) {
                const badge = documentRef.createElement('span');
                badge.className = 'badge text-bg-warning';
                badge.textContent = 'Đã nằm trong hóa đơn đang lập';

                const link = documentRef.createElement('a');
                link.className = 'd-block small';
                link.href = draftUrlTemplate.replace('__ID__', encodeURIComponent(String(reservedId)));
                link.textContent = `Mở hóa đơn #${reservedId}`;

                const note = documentRef.createElement('span');
                note.className = 'd-block small text-secondary';
                note.textContent = `${serviceStatusLabel(service.trang_thai)} · không cộng lại`;

                statusCell.append(badge, link, note);
            } else {
                const badge = documentRef.createElement('span');
                badge.className = 'badge text-bg-success';
                badge.textContent = 'Sẽ tự nhập';

                const note = documentRef.createElement('span');
                note.className = 'd-block small text-secondary';
                note.textContent = serviceStatusLabel(service.trang_thai);

                statusCell.append(badge, note);
            }

            row.append(
                nameCell,
                cell(formatDateTime(service.bat_dau_at), 'nowrap'),
                cell(formatDateTime(service.hoan_thanh_at), 'nowrap'),
                cell(formatMoney(service.don_gia), 'num'),
                statusCell,
            );

            return row;
        };

        const load = async (customerId) => {
            controller?.abort();

            if (! customerId) {
                setIdle();

                return;
            }

            controller = new AbortController();
            const currentRequest = ++requestId;
            setLoading();

            try {
                const separator = url.includes('?') ? '&' : '?';
                const response = await fetchImpl(`${url}${separator}ma_khach_hang=${encodeURIComponent(customerId)}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                const payload = await response.json().catch(() => null);

                if (currentRequest !== requestId) {
                    return;
                }

                if (! response.ok) {
                    throw new Error(payload?.message || 'Không tải được dịch vụ đã dùng.');
                }

                if (! payload?.data || ! Array.isArray(payload.data.dich_vu)) {
                    throw new Error('Dữ liệu dịch vụ đã dùng không hợp lệ.');
                }

                const services = payload.data.dich_vu;

                if (! services.length) {
                    setEmpty(payload.data);

                    return;
                }

                renderSummary(payload.data, services);
                body?.replaceChildren();
                services.forEach((service) => body?.append(serviceRow(service)));
                setState('table');
            } catch (exception) {
                if (exception?.name === 'AbortError' || currentRequest !== requestId) {
                    return;
                }

                setError(exception?.message);
            } finally {
                if (currentRequest === requestId) {
                    preview.removeAttribute('aria-busy');
                }
            }
        };

        customer.addEventListener('change', () => load(customer.value));
        retry?.addEventListener('click', (event) => {
            event.preventDefault();
            load(customer.value);
        });

        if (customer.value) {
            load(customer.value);
        } else {
            setIdle();
        }
    });
}


// GET renders the invoice; only this CSRF-protected POST may import service lines.
export function initInvoiceAutoSync(root = document, options = {}) {
    const fetchImpl = options.fetch || ((...args) => globalThis.fetch(...args));
    const reload = options.reload || (() => globalThis.location.reload());
    root.querySelectorAll('[data-invoice-auto-sync]').forEach((form) => {
        const status = form.querySelector('[data-sync-status]');
        const retry = form.querySelector('[data-sync-retry]');
        let running = false;
        const sync = async () => {
            if (running) return;
            running = true;
            form.setAttribute('aria-busy', 'true');
            if (retry) retry.hidden = true;
            if (status) status.textContent = 'Đang kiểm tra dịch vụ vừa hoàn thành…';
            try {
                const response = await fetchImpl(form.action, {
                    method: 'POST', credentials: 'same-origin',
                    headers: { Accept: 'application/json' }, body: new FormData(form),
                });
                const payload = await response.json();
                if (!response.ok || !Number.isInteger(payload?.data?.so_dich_vu_da_them)) {
                    throw new Error(payload?.message || 'Không đồng bộ được dịch vụ.');
                }
                if (payload.data.so_dich_vu_da_them > 0) {
                    if (status) status.textContent = 'Đã bổ sung dịch vụ. Đang tải các dòng và tổng tiền mới để bạn kiểm tra…';
                    reload();
                } else if (status) {
                    status.textContent = 'Đã kiểm tra dịch vụ. Hệ thống sẽ kiểm tra lại trước thanh toán.';
                }
            } catch (error) {
                if (status) status.textContent = 'Chưa đồng bộ được dịch vụ. Thử lại; hệ thống vẫn kiểm tra trước khi thu tiền.';
                if (retry) retry.hidden = false;
            } finally {
                running = false;
                form.removeAttribute('aria-busy');
            }
        };
        form.addEventListener('submit', (event) => { event.preventDefault(); sync(); });
        const windowRef = root.defaultView || root.ownerDocument?.defaultView;
        windowRef?.addEventListener('pageshow', (event) => { if (event.persisted) sync(); });
        sync();
    });
}

export function normalizeSearchText(value) {
    return String(value ?? '')
        .normalize('NFD')
        .replace(/[\u0300-\u036f]/g, '')
        .replace(/[đĐ]/g, 'd')
        .trim()
        .toLowerCase();
}

function normalizePhoneQuery(value) {
    let clean = String(value ?? '').trim().replace(/[\s().-]+/g, '');
    if (clean.startsWith('+84')) {
        clean = `0${clean.slice(3)}`;
    }
    return clean;
}

export function initInvoiceCustomerPicker(root = document) {
    const documentRef = root.ownerDocument || root;

    root.querySelectorAll('[data-invoice-customer-picker]').forEach((picker) => {
        const searchInput = picker.querySelector('[data-invoice-customer-search]');
        const hiddenInput = picker.querySelector('[data-invoice-customer]');
        const dropdown = picker.querySelector('[data-invoice-customer-options]');
        const emptyState = picker.querySelector('[data-invoice-customer-empty]');
        const options = Array.from(picker.querySelectorAll('[data-invoice-customer-option]'));

        if (!searchInput || !hiddenInput || !dropdown) {
            return;
        }

        let selectedLabel = String(hiddenInput.value || '') !== '' ? String(searchInput.value || '') : '';

        const syncValidity = () => {
            searchInput.setCustomValidity?.(
                String(hiddenInput.value || '').trim() === ''
                    ? 'Vui lòng chọn một khách hàng trong danh sách.'
                    : ''
            );
        };

        const setExpanded = (expanded) => {
            dropdown.hidden = !expanded;
            searchInput.setAttribute?.('aria-expanded', expanded ? 'true' : 'false');
        };

        const close = () => setExpanded(false);

        const filterOptions = (showAllWhenSelected = false) => {
            const raw = String(searchInput.value || '');
            const useAll = (showAllWhenSelected && raw === selectedLabel) || raw.trim() === '';
            const textQuery = normalizeSearchText(raw);
            const phoneQuery = normalizePhoneQuery(raw);

            let visibleCount = 0;
            options.forEach((option) => {
                if (useAll) {
                    option.hidden = false;
                    visibleCount += 1;
                    return;
                }

                const name = normalizeSearchText(option.dataset?.name);
                const phone = normalizePhoneQuery(option.dataset?.phone);
                const label = normalizeSearchText(option.dataset?.label);
                const matches = (textQuery !== '' && (name.includes(textQuery) || label.includes(textQuery)))
                    || (phoneQuery !== '' && phone.includes(phoneQuery));
                option.hidden = !matches;
                if (matches) {
                    visibleCount += 1;
                }
            });

            if (emptyState) {
                emptyState.hidden = visibleCount > 0 || options.length === 0;
            }
            setExpanded(options.length > 0);
            return visibleCount;
        };

        const dispatchCustomerChange = () => {
            if (typeof Event === 'function' && hiddenInput.dispatchEvent) {
                hiddenInput.dispatchEvent(new Event('change', { bubbles: true }));
            }
        };

        const selectOption = (option) => {
            const id = String(option.dataset?.id ?? '');
            const label = String(option.dataset?.label ?? '');
            hiddenInput.value = id;
            searchInput.value = label;
            selectedLabel = label;
            syncValidity();
            close();
            dispatchCustomerChange();
        };

        searchInput.addEventListener?.('focus', () => {
            if (!searchInput.disabled) {
                filterOptions(true);
            }
        });

        searchInput.addEventListener?.('click', () => {
            if (!searchInput.disabled && dropdown.hidden) {
                filterOptions(true);
            }
        });

        searchInput.addEventListener?.('input', () => {
            if (String(hiddenInput.value || '') !== '' && String(searchInput.value || '') !== selectedLabel) {
                hiddenInput.value = '';
                selectedLabel = '';
                syncValidity();
                dispatchCustomerChange();
            }
            filterOptions(false);
        });

        options.forEach((option) => {
            option.addEventListener?.('mousedown', (event) => {
                event?.preventDefault?.();
            });
            option.addEventListener?.('click', () => {
                selectOption(option);
            });
        });

        picker.addEventListener?.('keydown', (event) => {
            if (event.key === 'Escape' && !dropdown.hidden) {
                event.preventDefault?.();
                close();
                searchInput.focus?.();
                return;
            }

            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') {
                return;
            }

            if (dropdown.hidden) {
                filterOptions(true);
            }

            const visible = options.filter((option) => !option.hidden);
            if (!visible.length) {
                return;
            }

            event.preventDefault?.();
            const currentIndex = visible.indexOf(event.target);
            const nextIndex = event.key === 'ArrowDown'
                ? (currentIndex + 1) % visible.length
                : (currentIndex <= 0 ? visible.length - 1 : currentIndex - 1);
            visible[nextIndex]?.focus?.();
        });

        if (documentRef && documentRef.addEventListener) {
            documentRef.addEventListener('click', (event) => {
                if (picker.contains && !picker.contains(event.target)) {
                    close();
                }
            });
        }

        syncValidity();
    });
}
