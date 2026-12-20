export const EMPTY_SELECTION = 'Vui lòng chọn ít nhất một mỹ phẩm để thêm vào hóa đơn.';
export const NO_PRODUCTS = 'Chưa có mỹ phẩm đang bán để thêm vào hóa đơn.';
export const PRODUCTS_INELIGIBLE = 'Khách chưa hoàn thành dịch vụ nào nên chưa thể thêm mỹ phẩm. Hoàn tất một dịch vụ thực tế rồi tải lại hóa đơn.';
export const NO_SERVICES = 'Không có dịch vụ đủ điều kiện thu tiền';
export const NO_PACKAGES = 'Không có gói thẻ đang bán';

export function productSelectionLabel(count) {
    return count > 0 ? `Đã chọn ${count} loại mỹ phẩm.` : 'Chưa chọn mỹ phẩm nào.';
}

export function initInvoiceLineForm(root = document) {
    root.querySelectorAll('[data-invoice-line-form]').forEach((form) => {
        initialize(form);
    });
}

function initialize(form) {
    const type = form.querySelector('[data-line-type]');
    const reference = form.querySelector('[data-line-reference]');
    const quantity = form.querySelector('[data-line-quantity]');
    const single = form.querySelector('[data-line-single]');
    const products = form.querySelector('[data-line-products]');
    const hint = form.querySelector('[data-line-hint]');
    const count = form.querySelector('[data-products-count]');
    const validation = form.querySelector('[data-products-validation]');
    const singleSubmit = form.querySelector('[data-line-submit]');
    const productsSubmit = form.querySelector('[data-products-submit]');

    if (! type || ! reference || ! products) {
        return;
    }

    const lineUrl = form.dataset.invoiceLineUrl || form.getAttribute('action') || '';
    const productsUrl = form.dataset.invoiceProductsUrl || '';
    const eligible = form.dataset.productsEligible !== 'false';
    const groups = Array.from(reference.querySelectorAll('optgroup[data-reference-type]'));
    const unavailable = new Set(groups.flatMap((group) => Array.from(group.querySelectorAll('option'))).filter((option) => option.disabled && option.value));
    const checkboxes = Array.from(products.querySelectorAll('[data-product-checkbox]'));
    const quantityInputs = Array.from(products.querySelectorAll('[data-product-quantity]'));
    const quantities = new Map(quantityInputs.map((input) => [String(input.dataset.productId), input]));
    const rows = Array.from(products.querySelectorAll('[data-product-row]'));
    const pagination = products.querySelector('[data-products-pagination]');
    const pageSelect = products.querySelector('[data-products-page]');
    const previousPage = products.querySelector('[data-products-prev]');
    const nextPage = products.querySelector('[data-products-next]');
    const pageSummary = products.querySelector('[data-products-page-summary]');
    const pageSize = 5;
    const pageCount = Math.max(1, Math.ceil(rows.length / pageSize));
    let page = 0;

    const showPage = (requested) => {
        page = Math.max(0, Math.min(pageCount - 1, requested));
        rows.forEach((row, index) => {
            // Hidden rows keep their enabled controls so selections on every page are submitted.
            row.hidden = Math.floor(index / pageSize) !== page;
        });
        if (pagination) pagination.hidden = rows.length <= pageSize;
        if (pageSelect) pageSelect.value = String(page + 1);
        if (previousPage) previousPage.disabled = page === 0;
        if (nextPage) nextPage.disabled = page === pageCount - 1;
        if (pageSummary) pageSummary.textContent = `${page * pageSize + 1}–${Math.min((page + 1) * pageSize, rows.length)} / ${rows.length} mỹ phẩm`;
    };
    const revealProduct = (id) => {
        const index = rows.findIndex((row) => row.querySelector('[data-product-checkbox]')?.value === String(id));
        if (index >= 0) showPage(Math.floor(index / pageSize));
    };
    const firstInvalidQuantity = () => quantityInputs.find((input) => ! input.disabled && input.validity?.valid === false);
    previousPage?.addEventListener('click', () => showPage(page - 1));
    nextPage?.addEventListener('click', () => showPage(page + 1));
    pageSelect?.addEventListener('change', () => showPage((Number(pageSelect.value) || 1) - 1));
    quantityInputs.forEach((input) => input.addEventListener('invalid', () => {
        // Native validation happens before submit; reveal the FIRST invalid field for browser focus.
        revealProduct((firstInvalidQuantity() || input).dataset.productId);
    }));
    checkboxes[0]?.addEventListener('invalid', () => revealProduct(checkboxes[0].value));

    const isProducts = () => type.value === 'san_pham';
    const selectedProducts = () => checkboxes.filter((checkbox) => checkbox.checked && ! checkbox.disabled);
    const currentGroup = () => groups.find((group) => group.dataset.referenceType === type.value);
    const validReference = () => {
        const selected = (reference.selectedOptions || [])[0];
        return ! isProducts() && !! selected?.value && ! selected.disabled
            && Array.from(currentGroup()?.querySelectorAll('option') || []).includes(selected);
    };
    const emptyMessage = () => type.value === 'mua_the' ? NO_PACKAGES : NO_SERVICES;

    const applyGroups = () => {
        const selected = (reference.selectedOptions || [])[0];
        let firstVisible = null;
        let placeholder = form.querySelector('[data-line-placeholder]');

        groups.forEach((group) => {
            const matches = group.dataset.referenceType === type.value;
            group.hidden = ! matches;
            group.disabled = ! matches;
            group.querySelectorAll('option').forEach((option) => {
                option.hidden = ! matches;
                option.disabled = ! matches || ! option.value || unavailable.has(option);

                if (matches && ! option.value) {
                    placeholder = option;
                }
                if (matches && ! option.disabled && ! firstVisible) {
                    firstVisible = option;
                }
            });
        });

        // Clear by option identity: service and package IDs may have the same value.
        const choice = validReference() ? selected : (firstVisible || placeholder);
        reference.selectedIndex = -1;
        if (choice) choice.selected = true;
    };

    const syncReferenceAndQuantity = () => {
        const productMode = isProducts();
        const enabled = validReference();

        if (single) {
            single.hidden = productMode;
        }

        reference.disabled = ! enabled;
        reference.required = enabled;

        if (quantity) {
            quantity.disabled = ! enabled;
            quantity.required = enabled;

            if (! productMode) {
                quantity.min = '1';
                quantity.max = '1';
                quantity.readOnly = true;

                quantity.value = '1';
            }
        }

        if (hint && ! productMode) {
            hint.textContent = enabled ? 'Gói thẻ chỉ thêm một thẻ mỗi dòng.' : emptyMessage();
        }
    };

    const syncProductQuantity = (checkbox) => {
        const input = quantities.get(String(checkbox.value));

        if (! input) {
            return;
        }

        const enabled = isProducts() && eligible && checkbox.checked;
        input.min = '1';
        input.max = '99';
        input.disabled = ! enabled;
        input.required = enabled;

    };

    const syncFeedback = () => {
        const productMode = isProducts();
        const selected = selectedProducts();

        if (count) {
            count.textContent = productSelectionLabel(selected.length);
        }

        if (validation) {
            validation.textContent = ! productMode || ! eligible
                ? ''
                : checkboxes.length === 0
                    ? NO_PRODUCTS
                    : selected.length === 0
                        ? EMPTY_SELECTION
                        : '';
        }

        if (checkboxes[0]) {
            checkboxes[0].setCustomValidity(productMode && eligible && checkboxes.length > 0 && selected.length === 0 ? EMPTY_SELECTION : '');
        }
    };

    const sync = () => {
        const productMode = isProducts();
        applyGroups();
        syncReferenceAndQuantity();
        products.hidden = ! productMode;

        checkboxes.forEach((checkbox) => {
            checkbox.disabled = ! productMode || ! eligible;
            syncProductQuantity(checkbox);
        });

        if (singleSubmit) {
            singleSubmit.hidden = productMode;
            singleSubmit.disabled = ! validReference();
        }

        if (productsSubmit) {
            productsSubmit.hidden = ! productMode;
            productsSubmit.disabled = ! productMode || ! eligible || checkboxes.length === 0;
        }

        form.action = productMode ? productsUrl : lineUrl;
        syncFeedback();
    };

    type.addEventListener('change', sync);

    reference.addEventListener('change', sync);

    checkboxes.forEach((checkbox) => {
        checkbox.addEventListener('change', () => {
            syncProductQuantity(checkbox);
            syncFeedback();
        });
    });

    form.addEventListener('submit', (event) => {
        if (! isProducts()) {
            if (! validReference()) {
                event?.preventDefault?.();
                sync();
            }
            return;
        }

        if (! eligible) {
            event?.preventDefault?.();

            if (validation) {
                validation.textContent = PRODUCTS_INELIGIBLE;
            }

            return;
        }

        sync();

        if (selectedProducts().length) {
            return;
        }

        if (validation) {
            validation.textContent = checkboxes.length ? EMPTY_SELECTION : NO_PRODUCTS;
        }

        event?.preventDefault?.();

        if (checkboxes[0]) {
            checkboxes[0].focus?.();
            checkboxes[0].reportValidity?.();
        } else {
            productsSubmit?.focus?.();
        }
    });

    sync();
    showPage(0);
    const restored = firstInvalidQuantity() || checkboxes.find((checkbox) => checkbox.checked);
    if (restored) revealProduct(restored.dataset.productId);
}
