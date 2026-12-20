export function initInlineCheckIn(root = document, options = {}) {
    const fetchImpl = options.fetch || ((...args) => globalThis.fetch(...args));
    const documentRef = root.ownerDocument || root;
    const feedback = root.querySelector?.('[data-inline-checkin-feedback]') || null;

    const showFeedback = (type, message) => {
        if (! feedback) {
            return;
        }
        feedback.classList.remove('d-none', 'alert-success', 'alert-danger');
        feedback.classList.add(type === 'error' ? 'alert-danger' : 'alert-success');
        feedback.setAttribute('role', type === 'error' ? 'alert' : 'status');
        feedback.textContent = message;
    };

    root.querySelectorAll('form[data-inline-checkin]').forEach((form) => {
        form.addEventListener('submit', async (event) => {
            event.preventDefault();

            if (form.dataset.submitting === 'true' || form.dataset.checkedIn === 'true') {
                return;
            }

            const button = form.querySelector('[data-checkin-button]') || form.querySelector('button[type="submit"]');
            if (! button) {
                return;
            }

            const originalLabel = button.dataset.originalLabel || button.textContent.trim();
            button.dataset.originalLabel = originalLabel;
            form.dataset.submitting = 'true';
            form.setAttribute('aria-busy', 'true');
            button.disabled = true;
            button.classList.add('is-loading');
            button.textContent = button.dataset.loadingText || 'Đang check-in...';

            const tokenInput = form.querySelector('input[name="_token"]');
            const metaToken = documentRef.querySelector?.('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const csrfToken = tokenInput?.value || metaToken;

            const body = new URLSearchParams();
            if (csrfToken) {
                body.set('_token', csrfToken);
            }
            const returnInput = form.querySelector('input[name="return_to"]');
            if (returnInput?.value) {
                body.set('return_to', returnInput.value);
            }

            try {
                const headers = {
                    Accept: 'application/json',
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                    'X-Requested-With': 'XMLHttpRequest',
                };
                if (csrfToken) {
                    headers['X-CSRF-TOKEN'] = csrfToken;
                }

                const response = await fetchImpl(form.action, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers,
                    body: body.toString(),
                });

                const payload = await response.json().catch(() => ({}));

                if (! response.ok) {
                    const errorMessage = payload?.message || 'Không thể check-in lúc này. Vui lòng thử lại.';
                    if (response.status === 409 && errorMessage.includes('quá 15 phút')) {
                        button.classList.remove('text-bg-warning', 'is-actionable', 'is-loading');
                        button.classList.add('text-bg-danger');
                        button.type = 'button';
                        button.disabled = true;
                        button.textContent = 'Quá giờ check-in';
                        button.removeAttribute('title');
                        form.dataset.checkedIn = 'true';
                    } else {
                        button.disabled = false;
                        button.classList.remove('is-loading');
                        button.textContent = originalLabel;
                    }
                    showFeedback('error', errorMessage);
                    return;
                }

                const label = payload?.data?.check_in?.label || 'Đã check-in';
                const badgeClass = payload?.data?.check_in?.badge || 'text-bg-success';

                button.classList.remove('text-bg-warning', 'is-actionable', 'is-loading');
                button.classList.add(badgeClass, 'is-checked');
                button.type = 'button';
                button.disabled = true;
                button.textContent = label;
                button.setAttribute('aria-pressed', 'true');
                button.removeAttribute('title');
                form.dataset.checkedIn = 'true';

                const row = form.closest?.('tr');
                row?.querySelector?.('[data-booking-edit-link]')?.remove?.();

                showFeedback('success', payload?.message || 'Đã check-in khách đến.');
            } catch {
                button.disabled = false;
                button.classList.remove('is-loading');
                button.textContent = originalLabel;
                showFeedback('error', 'Không thể kết nối máy chủ để check-in. Vui lòng thử lại.');
            } finally {
                delete form.dataset.submitting;
                form.removeAttribute('aria-busy');
            }
        });
    });
}
