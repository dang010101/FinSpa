import test from 'node:test';
import assert from 'node:assert/strict';

import {
    buildPreviewQrUrl,
    generateRandomApiKey,
    initSepaySettings,
    normalizePreviewPrefix,
} from '../../resources/js/sepay-settings.js';

function makeStub(overrides = {}) {
    return {
        value: '',
        textContent: '',
        src: '',
        hidden: false,
        disabled: false,
        checked: false,
        focused: false,
        options: [],
        dataset: {},
        listeners: {},
        attributes: {},
        addEventListener(type, listener) {
            this.listeners[type] = listener;
        },
        removeAttribute(name) {
            delete this.attributes[name];
            if (name === 'src') {
                delete this.src;
            }
        },
        focus() {
            this.focused = true;
        },
        ...overrides,
    };
}

function createHarness(initial = {}) {
    let copiedText = '';
    const scheduledTimeouts = [];

    const nodes = {
        bankSelect: makeStub({
            value: initial.bankSelect ?? '',
            options: [{ value: '' }, { value: 'MBBank' }, { value: 'VCB' }, { value: '__other__' }],
        }),
        bankCustomWrap: makeStub({ hidden: true }),
        bankCodeInput: makeStub({ value: initial.bankCode ?? '' }),
        accountInput: makeStub({ value: initial.accountNumber ?? '' }),
        accountNameInput: makeStub({ value: initial.accountName ?? '' }),
        prefixInput: makeStub({ value: initial.codePrefix ?? 'FINSPA' }),
        apiKeyInput: makeStub({ value: '' }),
        generateKeyBtn: makeStub({ textContent: 'Tạo API Key ngẫu nhiên' }),
        copyKeyBtn: makeStub({ textContent: 'Sao chép API Key', disabled: true }),
        clearKeyCheckbox: makeStub({ checked: false }),
        previewImg: makeStub({ hidden: true }),
        previewEmpty: makeStub({ hidden: false }),
        previewBank: makeStub({ textContent: '—' }),
        previewAccount: makeStub({ textContent: '—' }),
        previewAccountName: makeStub({ textContent: '—' }),
        previewDes: makeStub({ textContent: 'FINSPATEST' }),
        copyWebhookBtn: makeStub({
            textContent: 'Sao chép',
            dataset: { copyValue: 'https://spa.example.com/webhook/sepay' },
        }),
        webhookUrlInput: makeStub({ value: 'https://spa.example.com/webhook/sepay' }),
    };

    const rowContainer = {
        querySelector(selector) {
            return {
                '[data-sepay-preview-img]': nodes.previewImg,
                '[data-sepay-preview-empty]': nodes.previewEmpty,
                '[data-sepay-preview-bank]': nodes.previewBank,
                '[data-sepay-preview-account]': nodes.previewAccount,
                '[data-sepay-preview-account-name]': nodes.previewAccountName,
                '[data-sepay-preview-des]': nodes.previewDes,
                '[data-sepay-copy-webhook]': nodes.copyWebhookBtn,
                '[data-sepay-webhook-url]': nodes.webhookUrlInput,
            }[selector] || null;
        },
    };

    const form = makeStub({
        closest(selector) {
            return selector === '.row' ? rowContainer : null;
        },
        querySelector(selector) {
            return {
                '[data-sepay-bank-select]': nodes.bankSelect,
                '[data-sepay-bank-custom-wrap]': nodes.bankCustomWrap,
                '[data-sepay-bank-code]': nodes.bankCodeInput,
                '[data-sepay-account-number]': nodes.accountInput,
                '[data-sepay-account-name]': nodes.accountNameInput,
                '[data-sepay-code-prefix]': nodes.prefixInput,
                '[data-sepay-api-key-input]': nodes.apiKeyInput,
                '[data-sepay-generate-key]': nodes.generateKeyBtn,
                '[data-sepay-copy-key]': nodes.copyKeyBtn,
                '[data-sepay-clear-key]': nodes.clearKeyCheckbox,
            }[selector] || null;
        },
    });

    const root = {
        querySelectorAll(selector) {
            return selector === '[data-sepay-settings-form]' ? [form] : [];
        },
    };

    initSepaySettings(root, {
        crypto: {
            getRandomValues(arr) {
                for (let i = 0; i < arr.length; i += 1) {
                    arr[i] = (i * 17 + 9) & 0xff;
                }
                return arr;
            },
        },
        clipboard: {
            async writeText(text) {
                copiedText = text;
            },
        },
        setTimeout(fn) {
            scheduledTimeouts.push(fn);
        },
    });

    return {
        nodes,
        getCopied: () => copiedText,
        runTimeouts() {
            while (scheduledTimeouts.length > 0) {
                const fn = scheduledTimeouts.shift();
                fn();
            }
        },
    };
}

test('generateRandomApiKey builds a 32-40 char hex secret using crypto.getRandomValues', () => {
    const fakeCrypto = {
        getRandomValues(arr) {
            for (let i = 0; i < arr.length; i += 1) {
                arr[i] = i + 1;
            }
            return arr;
        },
    };

    const key = generateRandomApiKey(40, fakeCrypto);
    assert.equal(key.length, 40);
    assert.match(key, /^[0-9a-f]{40}$/);
    assert.equal(generateRandomApiKey(32, fakeCrypto).length, 32);
});

test('normalizePreviewPrefix and buildPreviewQrUrl sanitize bank, account, and Vietnamese prefix', () => {
    assert.equal(normalizePreviewPrefix('đẹp spa 01'), 'DEPSPA01');
    assert.equal(normalizePreviewPrefix(''), 'FINSPA');
    assert.equal(buildPreviewQrUrl({ bankCode: '', accountNumber: '0123456789' }), '');
    assert.equal(buildPreviewQrUrl({ bankCode: 'MBBank', accountNumber: '' }), '');

    const url = buildPreviewQrUrl({
        bankCode: 'MBBank',
        accountNumber: '0123 456-789',
        codePrefix: 'spa sen',
        amount: 10000,
    });
    assert.equal(
        url,
        'https://qr.sepay.vn/img?acc=0123456789&bank=MBBank&amount=10000&des=SPASENTEST&template=compact'
    );
});

test('initSepaySettings updates QR preview live, switches custom bank, generates and copies keys', async () => {
    const h = createHarness();

    assert.equal(h.nodes.previewImg.hidden, true);
    assert.equal(h.nodes.previewEmpty.hidden, false);
    assert.equal(h.nodes.copyKeyBtn.disabled, true);

    // Select preset bank and type account details
    h.nodes.bankSelect.value = 'MBBank';
    h.nodes.bankSelect.listeners.change();
    assert.equal(h.nodes.bankCodeInput.value, 'MBBank');
    assert.equal(h.nodes.bankCustomWrap.hidden, true);

    h.nodes.accountInput.value = '0987 654-321';
    h.nodes.accountInput.listeners.input();
    h.nodes.accountNameInput.value = 'SPA SEN';
    h.nodes.accountNameInput.listeners.input();
    h.nodes.prefixInput.value = 'đẹp26';
    h.nodes.prefixInput.listeners.input();

    assert.equal(h.nodes.previewImg.hidden, false);
    assert.equal(h.nodes.previewEmpty.hidden, true);
    assert.equal(h.nodes.previewBank.textContent, 'MBBank');
    assert.equal(h.nodes.previewAccount.textContent, '0987654321');
    assert.equal(h.nodes.previewAccountName.textContent, 'SPA SEN');
    assert.equal(h.nodes.previewDes.textContent, 'DEP26TEST');
    assert.match(h.nodes.previewImg.src, /bank=MBBank/);
    assert.match(h.nodes.previewImg.src, /acc=0987654321/);
    assert.match(h.nodes.previewImg.src, /des=DEP26TEST/);

    // Switch to custom bank
    h.nodes.bankSelect.value = '__other__';
    h.nodes.bankSelect.listeners.change();
    assert.equal(h.nodes.bankCustomWrap.hidden, false);
    assert.equal(h.nodes.bankCodeInput.value, '');
    assert.equal(h.nodes.bankCodeInput.focused, true);

    h.nodes.bankCodeInput.value = 'TPBank';
    h.nodes.bankCodeInput.listeners.input();
    assert.equal(h.nodes.previewBank.textContent, 'TPBank');

    // Generate API Key and copy it
    h.nodes.clearKeyCheckbox.checked = true;
    h.nodes.generateKeyBtn.listeners.click();
    assert.equal(h.nodes.apiKeyInput.value.length, 40);
    assert.equal(h.nodes.clearKeyCheckbox.checked, false);
    assert.equal(h.nodes.copyKeyBtn.disabled, false);

    await h.nodes.copyKeyBtn.listeners.click();
    assert.equal(h.getCopied(), h.nodes.apiKeyInput.value);
    assert.equal(h.nodes.copyKeyBtn.textContent, 'Đã sao chép');
    h.runTimeouts();
    assert.equal(h.nodes.copyKeyBtn.textContent, 'Sao chép API Key');

    // Copy webhook URL
    await h.nodes.copyWebhookBtn.listeners.click();
    assert.equal(h.getCopied(), 'https://spa.example.com/webhook/sepay');
    assert.equal(h.nodes.copyWebhookBtn.textContent, 'Đã sao chép');
    h.runTimeouts();
    assert.equal(h.nodes.copyWebhookBtn.textContent, 'Sao chép');

    // Ticking clear key clears pending input and disables copy button
    h.nodes.clearKeyCheckbox.checked = true;
    h.nodes.clearKeyCheckbox.listeners.change();
    assert.equal(h.nodes.apiKeyInput.value, '');
    assert.equal(h.nodes.copyKeyBtn.disabled, true);

    // Clearing account number hides preview image and removes src attribute instead of setting empty src
    h.nodes.accountInput.value = '';
    h.nodes.accountInput.listeners.input();
    assert.equal(h.nodes.previewImg.hidden, true);
    assert.equal(h.nodes.previewEmpty.hidden, false);
    assert.equal(Object.hasOwn(h.nodes.previewImg, 'src'), false);
});
