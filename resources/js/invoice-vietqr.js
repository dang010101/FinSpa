export function formatCountdown(totalSeconds) {
    const safe = Math.max(0, Math.floor(Number(totalSeconds) || 0));
    const minutes = Math.floor(safe / 60);
    const seconds = safe % 60;
    return `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
}

export function initInvoiceVietQr(root = document, options = {}) {
    const fetchImpl = options.fetch || ((...args) => globalThis.fetch(...args));
    const setIntervalImpl = options.setInterval || ((fn, ms) => globalThis.setInterval(fn, ms));
    const clearIntervalImpl = options.clearInterval || ((id) => globalThis.clearInterval(id));
    const nowImpl = options.now || (() => Date.now());
    const reloadImpl = options.reload || (() => globalThis.location.reload());
    const clipboardImpl = options.clipboard || globalThis.navigator?.clipboard || null;
    const pollIntervalMs = Number(options.pollIntervalMs ?? 2500);
    const windowRef = options.window || root.defaultView || root.ownerDocument?.defaultView || null;

    root.querySelectorAll('[data-invoice-vietqr]').forEach((panel) => {
        const createUrl = panel.dataset.vietqrCreateUrl || '';
        const statusUrl = panel.dataset.vietqrStatusUrl || '';
        const revision = panel.dataset.vietqrRevision || '';
        const invoiceCode = panel.dataset.vietqrInvoiceCode || '';
        const csrfToken = panel.dataset.csrfToken || '';
        const configured = panel.dataset.vietqrConfigured === 'true';

        const scope = panel.closest('section') || root;
        const methodSelect = scope.querySelector('[data-pay-method]') || root.querySelector('#pay-method');
        const payForm = scope.querySelector('[data-invoice-pay-form]');
        const paySubmit = payForm?.querySelector('[data-pay-submit]');
        const payConfirm = payForm?.querySelector('#pay-confirm');

        const generateBtn = panel.querySelector('[data-vietqr-generate]');
        const regenerateBtn = panel.querySelector('[data-vietqr-regenerate]');
        const errorBox = panel.querySelector('[data-vietqr-error]');
        const warningBox = panel.querySelector('[data-vietqr-warning]');
        const warningTitle = panel.querySelector('[data-vietqr-warning-title]');
        const warningMessage = panel.querySelector('[data-vietqr-warning-message]');
        const warningReloadBtn = warningBox?.querySelector('[data-vietqr-reload]');
        const stage = panel.querySelector('[data-vietqr-stage]');
        const img = panel.querySelector('[data-vietqr-img]');
        const imgLoading = panel.querySelector('[data-vietqr-img-loading]');
        const imgError = panel.querySelector('[data-vietqr-img-error]');
        const bankEl = panel.querySelector('[data-vietqr-bank]');
        const accountEl = panel.querySelector('[data-vietqr-account]');
        const accountNameEl = panel.querySelector('[data-vietqr-account-name]');
        const amountEl = panel.querySelector('[data-vietqr-amount]');
        const referenceEl = panel.querySelector('[data-vietqr-reference]');
        const expiresEl = panel.querySelector('[data-vietqr-expires]');
        const countdownEl = panel.querySelector('[data-vietqr-countdown]');
        const pollStatusEl = panel.querySelector('[data-vietqr-poll-status]');
        const successBanner = panel.querySelector('[data-vietqr-success]');
        const successModal = panel.querySelector('[data-vietqr-success-modal]');
        const modalCloseBtn = panel.querySelector('[data-vietqr-modal-close]');

        let pollTimer = null;
        let countdownTimer = null;
        let pollInFlight = false;
        let generating = false;
        let settled = false;
        let expiresAtMs = null;

        const stopTimers = () => {
            if (pollTimer !== null) {
                clearIntervalImpl(pollTimer);
                pollTimer = null;
            }
            if (countdownTimer !== null) {
                clearIntervalImpl(countdownTimer);
                countdownTimer = null;
            }
        };

        const setError = (message) => {
            if (!errorBox) return;
            if (!message) {
                errorBox.hidden = true;
                errorBox.textContent = '';
                return;
            }
            errorBox.textContent = message;
            errorBox.hidden = false;
        };

        const setWarning = (title, message, { showReload = false, showRegenerate = false } = {}) => {
            if (!warningBox) return;
            if (!title && !message) {
                warningBox.hidden = true;
                return;
            }
            if (warningTitle) warningTitle.textContent = title;
            if (warningMessage) warningMessage.textContent = message;
            if (warningReloadBtn) warningReloadBtn.hidden = !showReload;
            if (regenerateBtn) regenerateBtn.hidden = !showRegenerate;
            warningBox.hidden = false;
        };

        const clearMessages = () => {
            setError('');
            setWarning('', '');
        };

        const updateCountdown = () => {
            if (!countdownEl || expiresAtMs === null) return;
            const remaining = Math.max(0, Math.ceil((expiresAtMs - nowImpl()) / 1000));
            countdownEl.textContent = formatCountdown(remaining);
            if (remaining <= 0 && countdownTimer !== null) {
                clearIntervalImpl(countdownTimer);
                countdownTimer = null;
            }
        };

        const showSuccess = (data) => {
            settled = true;
            stopTimers();
            clearMessages();
            if (stage) stage.hidden = true;
            if (generateBtn) generateBtn.disabled = true;
            if (paySubmit) paySubmit.disabled = true;
            if (payConfirm) payConfirm.disabled = true;

            const code = data?.so_hoa_don || invoiceCode;
            const amount = data?.so_tien_hien_thi || amountEl?.textContent || '';
            const viaVietQr = data?.via_vietqr === true || (data?.via_vietqr === undefined && data?.phuong_thuc !== 'tien_mat' && data?.phuong_thuc !== 'khong_thu');
            const method = viaVietQr ? 'Chuyển khoản VietQR' : (data?.phuong_thuc_label || 'Đã thu tiền');
            const paidAt = data?.thanh_toan_hien_thi || 'Vừa xong';
            const kickerText = viaVietQr ? 'SePay đã xác nhận' : 'Hóa đơn đã thanh toán';
            const modalDescription = viaVietQr
                ? 'Hệ thống đã tự động đối khớp giao dịch chuyển khoản VietQR và hoàn tất hóa đơn.'
                : 'Hóa đơn đã được xác nhận thanh toán thành công.';

            const assignText = (selector, value) => {
                const el = panel.querySelector(selector);
                if (el) el.textContent = value;
            };

            assignText('[data-vietqr-success-kicker]', kickerText);
            assignText('[data-vietqr-success-invoice]', code);
            assignText('[data-vietqr-success-amount]', amount);
            assignText('[data-vietqr-success-method]', method);
            assignText('[data-vietqr-success-time]', paidAt);
            assignText('[data-vietqr-modal-description]', modalDescription);
            assignText('[data-vietqr-modal-invoice]', code);
            assignText('[data-vietqr-modal-amount]', amount);
            assignText('[data-vietqr-modal-method]', method);
            assignText('[data-vietqr-modal-time]', paidAt);

            panel.hidden = false;
            if (successBanner) successBanner.hidden = false;
            if (successModal) successModal.hidden = false;
        };

        const startPolling = () => {
            if (pollTimer !== null || settled || !statusUrl) return;
            pollTimer = setIntervalImpl(() => pollStatus(), pollIntervalMs);
        };

        const startCountdown = (remainingSeconds) => {
            if (countdownTimer !== null) {
                clearIntervalImpl(countdownTimer);
                countdownTimer = null;
            }
            expiresAtMs = nowImpl() + (Math.max(0, Number(remainingSeconds) || 0) * 1000);
            updateCountdown();
            countdownTimer = setIntervalImpl(() => {
                updateCountdown();
            }, 1000);
        };

        const renderSession = (data) => {
            if (bankEl) bankEl.textContent = data.bank_code || '';
            if (accountEl) accountEl.textContent = data.account_number || '';
            if (accountNameEl) accountNameEl.textContent = data.account_name || '—';
            if (amountEl) amountEl.textContent = data.so_tien_hien_thi || '';
            if (referenceEl) referenceEl.textContent = data.ma_tham_chieu || '';
            if (expiresEl) expiresEl.textContent = data.het_han_hien_thi || '';
            if (pollStatusEl) pollStatusEl.textContent = 'Đang chờ khách quét mã thanh toán...';

            if (img) {
                if (imgLoading) imgLoading.hidden = false;
                if (imgError) imgError.hidden = true;
                img.hidden = true;
                img.src = data.qr_url || '';
            }

            if (stage) stage.hidden = false;
            startCountdown(data.remaining_seconds);
            startPolling();
        };

        const pollStatus = async () => {
            if (pollInFlight || settled || !statusUrl) return;
            if (methodSelect && methodSelect.value !== 'chuyen_khoan') return;

            pollInFlight = true;
            try {
                const response = await fetchImpl(statusUrl, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                const payload = await response.json().catch(() => null);
                if (!response.ok || !payload?.data) {
                    if (pollStatusEl) {
                        pollStatusEl.textContent = 'Đang kiểm tra lại trạng thái thanh toán...';
                    }
                    return;
                }

                const data = payload.data;
                if (data.status === 'paid') {
                    showSuccess(data);
                    return;
                }
                if (data.status === 'expired') {
                    stopTimers();
                    if (stage) stage.hidden = true;
                    setWarning('Mã VietQR đã hết hạn', data.message || 'Mã QR đã hết hiệu lực. Vui lòng tạo mã mới.', { showRegenerate: true });
                    return;
                }
                if (data.status === 'mismatch') {
                    stopTimers();
                    const detail = data.so_tien_thuc_nhan_hien_thi
                        ? ` Đã nhận ${data.so_tien_thuc_nhan_hien_thi} (yêu cầu ${data.so_tien_yeu_cau_hien_thi || ''}).`
                        : '';
                    setWarning('Giao dịch không khớp hóa đơn', `${data.message || 'Vui lòng kiểm tra lại.'}${detail}`, { showRegenerate: true });
                    return;
                }
                if (data.status === 'stale') {
                    stopTimers();
                    if (stage) stage.hidden = true;
                    setWarning('Hóa đơn vừa thay đổi', data.message || 'Vui lòng tải lại trang để cập nhật tổng tiền.', { showReload: true });
                    return;
                }
                if (data.status === 'cancelled') {
                    stopTimers();
                    if (stage) stage.hidden = true;
                    setWarning('Phiên VietQR trước đã hủy', 'Hóa đơn vừa được cập nhật hoặc phiên QR trước đã bị hủy. Vui lòng tạo mã mới.', { showRegenerate: true });
                    return;
                }
                if (data.status === 'pending') {
                    if (typeof data.remaining_seconds === 'number') {
                        expiresAtMs = nowImpl() + (Math.max(0, data.remaining_seconds) * 1000);
                        updateCountdown();
                    }
                    if (pollStatusEl) {
                        pollStatusEl.textContent = 'Đang chờ khách quét mã thanh toán...';
                    }
                }
            } catch {
                if (pollStatusEl && !settled) {
                    pollStatusEl.textContent = 'Đang thử kết nối lại để kiểm tra thanh toán...';
                }
            } finally {
                pollInFlight = false;
            }
        };

        const generate = async () => {
            if (!configured || generating || settled || !createUrl) return;
            generating = true;
            clearMessages();
            if (generateBtn) generateBtn.disabled = true;
            if (regenerateBtn) regenerateBtn.disabled = true;

            try {
                const response = await fetchImpl(createUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                    body: JSON.stringify({ _token: csrfToken, revision }),
                });
                const payload = await response.json().catch(() => null);

                if (response.status === 409 && payload?.data?.stale) {
                    stopTimers();
                    if (stage) stage.hidden = true;
                    setWarning('Hóa đơn vừa thay đổi', payload.message || 'Vui lòng tải lại trang trước khi tạo mã VietQR.', { showReload: true });
                    return;
                }

                if (!response.ok || !payload?.data) {
                    throw new Error(payload?.message || 'Không tạo được mã VietQR lúc này.');
                }

                renderSession(payload.data);
            } catch (error) {
                setError(error?.message || 'Không tạo được mã VietQR lúc này.');
            } finally {
                generating = false;
                if (generateBtn && !settled) generateBtn.disabled = false;
                if (regenerateBtn && !settled) regenerateBtn.disabled = false;
            }
        };

        const syncVisibility = () => {
            if (settled) {
                panel.hidden = false;
                return;
            }
            const isTransfer = !methodSelect || methodSelect.value === 'chuyen_khoan';
            panel.hidden = !isTransfer;
            if (!isTransfer) {
                stopTimers();
            } else if (stage && !stage.hidden) {
                startPolling();
            }
        };

        img?.addEventListener?.('load', () => {
            if (imgLoading) imgLoading.hidden = true;
            if (imgError) imgError.hidden = true;
            img.hidden = false;
        });
        img?.addEventListener?.('error', () => {
            if (imgLoading) imgLoading.hidden = true;
            img.hidden = true;
            if (imgError) imgError.hidden = false;
        });

        methodSelect?.addEventListener?.('change', syncVisibility);
        generateBtn?.addEventListener?.('click', generate);
        regenerateBtn?.addEventListener?.('click', generate);

        panel.querySelectorAll('[data-vietqr-reload]').forEach((button) => {
            button.addEventListener?.('click', () => reloadImpl());
        });

        modalCloseBtn?.addEventListener?.('click', () => {
            if (successModal) successModal.hidden = true;
        });

        panel.querySelectorAll('[data-vietqr-copy]').forEach((button) => {
            button.addEventListener?.('click', async () => {
                const target = button.dataset?.copyTarget;
                const value = target === 'account' ? accountEl?.textContent : referenceEl?.textContent;
                if (!value || !clipboardImpl?.writeText) return;
                const original = button.textContent;
                try {
                    await clipboardImpl.writeText(value.trim());
                    button.textContent = 'Đã sao chép';
                    globalThis.setTimeout?.(() => {
                        button.textContent = original;
                    }, 1800);
                } catch {
                    // Ignore clipboard permission denials silently.
                }
            });
        });

        windowRef?.addEventListener?.('pagehide', stopTimers);
        windowRef?.addEventListener?.('beforeunload', stopTimers);

        syncVisibility();
    });
}
