<?php
$settings = (new \App\Services\Spa\ContactSettingsService())->current();
$zaloUrl = $settings['zalo_url'] ?? null;
$facebookUrl = $settings['facebook_url'] ?? null;
if ($zaloUrl === null && $facebookUrl === null) {
    return;
}
$channelNames = [];
if ($zaloUrl !== null) {
    $channelNames[] = 'Zalo';
}
if ($facebookUrl !== null) {
    $channelNames[] = 'Facebook';
}
$toggleLabel = 'Mở kênh liên hệ ' . implode(' và ', $channelNames);
?>
<div class="social-fab" data-social-fab>
    <div class="social-fab-menu" id="social-fab-menu" data-social-fab-menu role="menu" aria-label="Kênh liên hệ FinSpa" hidden>
        <?php if ($zaloUrl !== null): ?>
            <a class="social-fab-item" href="<?= e($zaloUrl) ?>" target="_blank" rel="noopener noreferrer" role="menuitem">
                <span class="social-fab-badge social-fab-badge-zalo" aria-hidden="true">
                    <svg viewBox="0 0 36 36" width="32" height="32" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="18" cy="18" r="18" fill="#0068FF"/>
                        <text x="18" y="22" text-anchor="middle" fill="#FFFFFF" font-family="system-ui, -apple-system, 'Segoe UI', Arial, sans-serif" font-size="11.5" font-weight="700" letter-spacing="-0.2">Zalo</text>
                    </svg>
                </span>
                <span class="social-fab-label">Zalo</span>
            </a>
        <?php endif; ?>
        <?php if ($facebookUrl !== null): ?>
            <a class="social-fab-item" href="<?= e($facebookUrl) ?>" target="_blank" rel="noopener noreferrer" role="menuitem">
                <span class="social-fab-badge social-fab-badge-facebook" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="32" height="32" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="12" cy="12" r="12" fill="#1877F2"/>
                        <path fill="#FFFFFF" d="M14.2 21v-7.6h2.55l.38-2.95H14.2V8.56c0-.85.24-1.44 1.46-1.44h1.56V4.48c-.27-.04-1.2-.12-2.28-.12-2.26 0-3.8 1.38-3.8 3.91v2.18H8.58v2.95h2.56V21h3.06Z"/>
                    </svg>
                </span>
                <span class="social-fab-label">Facebook</span>
            </a>
        <?php endif; ?>
    </div>
    <button
        type="button"
        class="social-fab-toggle"
        data-social-fab-toggle
        aria-expanded="false"
        aria-controls="social-fab-menu"
        aria-label="<?= e($toggleLabel) ?>"
    >
        <span class="social-fab-icon social-fab-icon-chat" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.85" stroke-linejoin="round" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 4.25c-4.56 0-8.25 3.35-8.25 7.48 0 1.8.71 3.45 1.89 4.74-.14 1.18-.62 2.28-1.29 3.09a.5.5 0 0 0 .42.82c1.66-.1 3.12-.57 4.26-1.23.92.28 1.92.43 2.97.43 4.56 0 8.25-3.35 8.25-7.48S16.56 4.25 12 4.25Z"/>
            </svg>
        </span>
        <span class="social-fab-icon social-fab-icon-close" aria-hidden="true">
            <svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" xmlns="http://www.w3.org/2000/svg">
                <path d="M6 6l12 12M18 6L6 18"/>
            </svg>
        </span>
    </button>
</div>
