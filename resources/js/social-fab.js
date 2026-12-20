export function initSocialFab(root = document) {
    if (! root || typeof root.querySelectorAll !== 'function') {
        return;
    }

    root.querySelectorAll('[data-social-fab]').forEach((widget) => {
        if (widget.dataset?.socialFabReady === 'true') {
            return;
        }

        const toggle = widget.querySelector('[data-social-fab-toggle]');
        const menu = widget.querySelector('[data-social-fab-menu]');
        if (! toggle || ! menu) {
            return;
        }

        widget.dataset.socialFabReady = 'true';

        const defaultLabel = toggle.getAttribute('aria-label') || 'Mở kênh liên hệ Zalo và Facebook';
        const isOpen = () => widget.classList.contains('is-open');

        const setOpen = (open) => {
            widget.classList.toggle('is-open', open);
            menu.hidden = ! open;
            toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
            toggle.setAttribute('aria-label', open ? 'Đóng kênh liên hệ' : defaultLabel);
        };

        toggle.addEventListener('click', () => {
            setOpen(! isOpen());
        });

        menu.addEventListener('click', (event) => {
            const target = event.target;
            const link = target && typeof target.closest === 'function'
                ? target.closest('.social-fab-item, a')
                : null;
            if (link) {
                setOpen(false);
            }
        });

        root.addEventListener('click', (event) => {
            if (! isOpen()) {
                return;
            }
            if (typeof widget.contains === 'function' && ! widget.contains(event.target)) {
                setOpen(false);
            }
        });

        root.addEventListener('keydown', (event) => {
            if (event.key === 'Escape' && isOpen()) {
                setOpen(false);
                if (typeof toggle.focus === 'function') {
                    toggle.focus();
                }
            }
        });
    });
}
