const VIETNAMESE_ACCENTS = {
    à: 'a', á: 'a', ả: 'a', ã: 'a', ạ: 'a',
    ă: 'a', ằ: 'a', ắ: 'a', ẳ: 'a', ẵ: 'a', ặ: 'a',
    â: 'a', ầ: 'a', ấ: 'a', ẩ: 'a', ẫ: 'a', ậ: 'a',
    đ: 'd',
    è: 'e', é: 'e', ẻ: 'e', ẽ: 'e', ẹ: 'e',
    ê: 'e', ề: 'e', ế: 'e', ể: 'e', ễ: 'e', ệ: 'e',
    ì: 'i', í: 'i', ỉ: 'i', ĩ: 'i', ị: 'i',
    ò: 'o', ó: 'o', ỏ: 'o', õ: 'o', ọ: 'o',
    ô: 'o', ồ: 'o', ố: 'o', ổ: 'o', ỗ: 'o', ộ: 'o',
    ơ: 'o', ờ: 'o', ớ: 'o', ở: 'o', ỡ: 'o', ợ: 'o',
    ù: 'u', ú: 'u', ủ: 'u', ũ: 'u', ụ: 'u',
    ư: 'u', ừ: 'u', ứ: 'u', ử: 'u', ữ: 'u', ự: 'u',
    ỳ: 'y', ý: 'y', ỷ: 'y', ỹ: 'y', ỵ: 'y',
    À: 'A', Á: 'A', Ả: 'A', Ã: 'A', Ạ: 'A',
    Ă: 'A', Ằ: 'A', Ắ: 'A', Ẳ: 'A', Ẵ: 'A', Ặ: 'A',
    Â: 'A', Ầ: 'A', Ấ: 'A', Ẩ: 'A', Ẫ: 'A', Ậ: 'A',
    Đ: 'D',
    È: 'E', É: 'E', Ẻ: 'E', Ẽ: 'E', Ẹ: 'E',
    Ê: 'E', Ề: 'E', Ế: 'E', Ể: 'E', Ễ: 'E', Ệ: 'E',
    Ì: 'I', Í: 'I', Ỉ: 'I', Ĩ: 'I', Ị: 'I',
    Ò: 'O', Ó: 'O', Ỏ: 'O', Õ: 'O', Ọ: 'O',
    Ô: 'O', Ồ: 'O', Ố: 'O', Ổ: 'O', Ỗ: 'O', Ộ: 'O',
    Ơ: 'O', Ờ: 'O', Ớ: 'O', Ở: 'O', Ỡ: 'O', Ợ: 'O',
    Ù: 'U', Ú: 'U', Ủ: 'U', Ũ: 'U', Ụ: 'U',
    Ư: 'U', Ừ: 'U', Ứ: 'U', Ử: 'U', Ữ: 'U', Ự: 'U',
    Ỳ: 'Y', Ý: 'Y', Ỷ: 'Y', Ỹ: 'Y', Ỵ: 'Y',
};

export function stripVietnameseAccents(value) {
    return String(value ?? '').replace(/[^\u0000-\u007f]/g, (char) => VIETNAMESE_ACCENTS[char] ?? char);
}

export function normalizePreviewPrefix(raw) {
    const cleaned = stripVietnameseAccents(raw)
        .toUpperCase()
        .replace(/[^A-Z0-9]/g, '')
        .slice(0, 12);

    return cleaned || 'FINSPA';
}

export function buildPreviewQrUrl({ bankCode = '', accountNumber = '', codePrefix = 'FINSPA', amount = 10000 } = {}) {
    const bank = String(bankCode ?? '').trim();
    const account = String(accountNumber ?? '').trim().replace(/[\s-]+/g, '');

    if (!bank || !account) {
        return '';
    }

    const prefix = normalizePreviewPrefix(codePrefix);
    const params = new URLSearchParams({
        acc: account,
        bank,
        amount: String(amount),
        des: `${prefix}TEST`,
        template: 'compact',
    });

    return `https://qr.sepay.vn/img?${params.toString()}`;
}

export function generateRandomApiKey(length = 40, cryptoObj = globalThis.crypto) {
    const safeLength = Math.max(32, Math.min(64, Number(length) || 40));
    if (!cryptoObj || typeof cryptoObj.getRandomValues !== 'function') {
        throw new Error('Trình duyệt không hỗ trợ tạo khóa ngẫu nhiên an toàn.');
    }

    const bytes = new Uint8Array(Math.ceil(safeLength / 2));
    cryptoObj.getRandomValues(bytes);

    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0'))
        .join('')
        .slice(0, safeLength);
}

export function initSepaySettings(root = document, options = {}) {
    const cryptoImpl = options.crypto || globalThis.crypto;
    const clipboardImpl = options.clipboard || globalThis.navigator?.clipboard || null;
    const setTimeoutImpl = options.setTimeout || ((fn, ms) => globalThis.setTimeout?.(fn, ms));

    root.querySelectorAll('[data-sepay-settings-form]').forEach((form) => {
        const container = form.closest('.row') || root;
        const bankSelect = form.querySelector('[data-sepay-bank-select]');
        const bankCustomWrap = form.querySelector('[data-sepay-bank-custom-wrap]');
        const bankCodeInput = form.querySelector('[data-sepay-bank-code]');
        const accountInput = form.querySelector('[data-sepay-account-number]');
        const accountNameInput = form.querySelector('[data-sepay-account-name]');
        const prefixInput = form.querySelector('[data-sepay-code-prefix]');

        const apiKeyInput = form.querySelector('[data-sepay-api-key-input]');
        const generateKeyBtn = form.querySelector('[data-sepay-generate-key]');
        const copyKeyBtn = form.querySelector('[data-sepay-copy-key]');
        const clearKeyCheckbox = form.querySelector('[data-sepay-clear-key]');

        const previewImg = container.querySelector('[data-sepay-preview-img]');
        const previewEmpty = container.querySelector('[data-sepay-preview-empty]');
        const previewBank = container.querySelector('[data-sepay-preview-bank]');
        const previewAccount = container.querySelector('[data-sepay-preview-account]');
        const previewAccountName = container.querySelector('[data-sepay-preview-account-name]');
        const previewDes = container.querySelector('[data-sepay-preview-des]');

        const copyWebhookBtn = container.querySelector('[data-sepay-copy-webhook]');
        const webhookUrlInput = container.querySelector('[data-sepay-webhook-url]');

        const syncCopyKeyState = () => {
            if (!copyKeyBtn || !apiKeyInput) return;
            copyKeyBtn.disabled = String(apiKeyInput.value ?? '').trim() === '';
        };

        const updatePreview = () => {
            const bank = String(bankCodeInput?.value ?? '').trim();
            const accountClean = String(accountInput?.value ?? '').trim().replace(/[\s-]+/g, '');
            const accountName = String(accountNameInput?.value ?? '').trim();
            const prefix = normalizePreviewPrefix(prefixInput?.value ?? 'FINSPA');
            const qrUrl = buildPreviewQrUrl({
                bankCode: bank,
                accountNumber: accountClean,
                codePrefix: prefix,
                amount: 10000,
            });

            if (previewBank) previewBank.textContent = bank || '—';
            if (previewAccount) previewAccount.textContent = accountClean || '—';
            if (previewAccountName) previewAccountName.textContent = accountName || '—';
            if (previewDes) previewDes.textContent = `${prefix}TEST`;

            if (previewImg && previewEmpty) {
                if (qrUrl) {
                    previewImg.src = qrUrl;
                    previewImg.hidden = false;
                    previewEmpty.hidden = true;
                } else {
                    if (typeof previewImg.removeAttribute === 'function') {
                        previewImg.removeAttribute('src');
                    } else {
                        previewImg.src = '';
                    }
                    previewImg.hidden = true;
                    previewEmpty.hidden = false;
                }
            }
        };

        const flashCopied = (button) => {
            if (!button) return;
            const original = button.dataset?.originalLabel || button.textContent;
            if (button.dataset) button.dataset.originalLabel = original;
            button.textContent = 'Đã sao chép';
            setTimeoutImpl(() => {
                button.textContent = original;
            }, 1800);
        };

        const copyValue = async (value, button) => {
            const text = String(value ?? '').trim();
            if (!text || !clipboardImpl?.writeText) return false;
            try {
                await clipboardImpl.writeText(text);
                flashCopied(button);
                return true;
            } catch {
                return false;
            }
        };

        bankSelect?.addEventListener?.('change', () => {
            const choice = String(bankSelect.value ?? '');
            if (choice === '__other__') {
                if (bankCustomWrap) bankCustomWrap.hidden = false;
                if (bankCodeInput && bankCodeInput.value) {
                    const knownOptions = Array.from(bankSelect.options || []).map((opt) => opt.value);
                    if (knownOptions.includes(bankCodeInput.value)) {
                        bankCodeInput.value = '';
                    }
                }
                bankCodeInput?.focus?.();
            } else {
                if (bankCodeInput) bankCodeInput.value = choice;
                if (bankCustomWrap) bankCustomWrap.hidden = true;
            }
            updatePreview();
        });

        [bankCodeInput, accountInput, accountNameInput, prefixInput].forEach((el) => {
            el?.addEventListener?.('input', updatePreview);
        });

        apiKeyInput?.addEventListener?.('input', () => {
            if (clearKeyCheckbox && String(apiKeyInput.value ?? '') !== '') {
                clearKeyCheckbox.checked = false;
            }
            syncCopyKeyState();
        });

        clearKeyCheckbox?.addEventListener?.('change', () => {
            if (clearKeyCheckbox.checked && apiKeyInput) {
                apiKeyInput.value = '';
                syncCopyKeyState();
            }
        });

        generateKeyBtn?.addEventListener?.('click', () => {
            if (!apiKeyInput) return;
            apiKeyInput.value = generateRandomApiKey(40, cryptoImpl);
            if (clearKeyCheckbox) clearKeyCheckbox.checked = false;
            syncCopyKeyState();
        });

        copyKeyBtn?.addEventListener?.('click', () => copyValue(apiKeyInput?.value, copyKeyBtn));

        copyWebhookBtn?.addEventListener?.('click', () => {
            const url = webhookUrlInput?.value || copyWebhookBtn.dataset?.copyValue || '';
            return copyValue(url, copyWebhookBtn);
        });

        syncCopyKeyState();
        updatePreview();
    });
}
