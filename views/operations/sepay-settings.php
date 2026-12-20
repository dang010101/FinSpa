<?php
$layout = 'layouts.admin';
$sections['title'] = 'Thanh toán VietQR (SePay) — FinSpa';
$sections['heading'] = 'Cấu hình thanh toán VietQR (SePay)';

$bankCodeValue = trim((string) old('bank_code', $settings['bank_code'] ?? ''));
$accountNumberValue = trim((string) old('account_number', $settings['account_number'] ?? ''));
$accountNameValue = trim((string) old('account_name', $settings['account_name'] ?? ''));
$codePrefixValue = trim((string) old('code_prefix', $settings['code_prefix'] ?? 'FINSPA'));
$expireMinutesValue = (string) old('expire_minutes', (string) ($settings['expire_minutes'] ?? 15));

$isKnownBank = $bankCodeValue !== '' && array_key_exists($bankCodeValue, $banks);
$isCustomBank = $bankCodeValue !== '' && ! $isKnownBank;
$showCustomBankInput = $isCustomBank || $errors->has('bank_code');

$previewPrefixRaw = strtoupper(\App\Services\Spa\SepaySettingsService::stripVietnameseAccents($codePrefixValue));
$previewPrefix = substr(preg_replace('/[^A-Z0-9]/', '', $previewPrefixRaw) ?: 'FINSPA', 0, 12);
$previewAccountClean = preg_replace('/[\s-]+/', '', $accountNumberValue) ?? '';
$hasPreviewQr = $bankCodeValue !== '' && $previewAccountClean !== '';
$previewQrUrl = $hasPreviewQr
    ? 'https://qr.sepay.vn/img?' . http_build_query([
        'acc' => $previewAccountClean,
        'bank' => $bankCodeValue,
        'amount' => '10000',
        'des' => $previewPrefix . 'TEST',
        'template' => 'compact',
    ])
    : '';

$accountSourceLabel = match ($settings['account_source'] ?? 'none') {
    'db' => 'Đang dùng từ trang quản trị',
    'config' => 'Đang dùng từ config/local.php',
    default => 'Chưa cấu hình',
};
$webhookKeySourceLabel = match ($settings['webhook_key_source'] ?? 'none') {
    'db' => 'Đang dùng từ trang quản trị',
    'config' => 'Đang dùng từ config/local.php',
    default => 'Chưa cấu hình',
};
ob_start();
?>
<div class="ops-page-header">
    <div>
        <div class="section-kicker">Thanh toán tự động</div>
        <h2 class="h4 mb-1">Tài khoản nhận tiền VietQR &amp; Webhook SePay</h2>
        <p class="text-secondary small mb-0">Thiết lập tài khoản ngân hàng nhận chuyển khoản và API Key để hóa đơn tự động xác nhận thanh toán khi khách quét mã VietQR.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('ops.invoices')) ?>">Danh sách hóa đơn</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="card-spa no-lift p-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <div class="section-kicker mb-1">Thiết lập tài khoản</div>
                    <h3 class="h5 mb-0">Thông tin ngân hàng &amp; bảo mật Webhook</h3>
                </div>
                <?php if ($settings['configured']): ?>
                    <span class="badge rounded-pill text-bg-success"><?= e($accountSourceLabel) ?></span>
                <?php else: ?>
                    <span class="badge rounded-pill text-bg-secondary"><?= e($accountSourceLabel) ?></span>
                <?php endif; ?>
            </div>

            <?php if (($settings['account_source'] ?? 'none') === 'config'): ?>
                <div class="alert alert-light border small mb-3" role="note">
                    Hệ thống đang dùng thông tin từ <code>config/local.php</code>. Khi bạn lưu tại đây, cấu hình lưu trong trang quản trị sẽ được ưu tiên sử dụng.
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(route('ops.sepay.update')) ?>" data-submit-once data-sepay-settings-form>
                <?= csrf_field() ?>

                <div class="field-group mb-3">
                    <div class="mb-3">
                        <label class="form-label" for="sepay-bank-select">Ngân hàng nhận tiền</label>
                        <select class="form-select" id="sepay-bank-select" data-sepay-bank-select>
                            <option value="" <?= $bankCodeValue === '' ? 'selected' : '' ?>>-- Chọn ngân hàng (hoặc để trống nếu chưa bật VietQR) --</option>
                            <?php foreach ($banks as $code => $label): ?>
                                <option value="<?= e($code) ?>" <?= $bankCodeValue === $code ? 'selected' : '' ?>><?= e($label) ?> (<?= e($code) ?>)</option>
                            <?php endforeach; ?>
                            <option value="__other__" <?= $isCustomBank ? 'selected' : '' ?>>Ngân hàng khác (nhập mã thủ công)...</option>
                        </select>
                        <div class="form-text">Chọn đúng ngân hàng đã liên kết với tài khoản SePay của spa.</div>
                    </div>

                    <div class="mb-3" data-sepay-bank-custom-wrap <?= $showCustomBankInput ? '' : 'hidden' ?>>
                        <label class="form-label" for="sepay-bank-code">Mã ngân hàng theo chuẩn SePay / VietQR</label>
                        <input
                            id="sepay-bank-code"
                            class="form-control"
                            type="text"
                            name="bank_code"
                            maxlength="30"
                            placeholder="VD: MBBank, VCB, ACB"
                            value="<?= e($bankCodeValue) ?>"
                            data-sepay-bank-code
                        >
                        <div class="form-text">Chỉ gồm chữ cái, chữ số, dấu gạch ngang hoặc gạch dưới (2–30 ký tự).</div>
                    </div>

                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="sepay-account-number">Số tài khoản ngân hàng</label>
                            <input
                                id="sepay-account-number"
                                class="form-control"
                                type="text"
                                inputmode="numeric"
                                name="account_number"
                                maxlength="40"
                                placeholder="VD: 0123456789"
                                value="<?= e($accountNumberValue) ?>"
                                data-sepay-account-number
                            >
                            <div class="form-text">Hệ thống tự bỏ khoảng trắng hoặc dấu gạch ngang thừa.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="sepay-account-name">Tên chủ tài khoản</label>
                            <input
                                id="sepay-account-name"
                                class="form-control"
                                type="text"
                                name="account_name"
                                maxlength="120"
                                placeholder="VD: NGUYEN THI SEN"
                                value="<?= e($accountNameValue) ?>"
                                data-sepay-account-name
                            >
                            <div class="form-text">Hiển thị để thu ngân và khách hàng đối chiếu khi quét mã.</div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="sepay-code-prefix">Tiền tố nội dung chuyển khoản <span class="text-danger">*</span></label>
                            <input
                                id="sepay-code-prefix"
                                class="form-control text-uppercase"
                                type="text"
                                name="code_prefix"
                                maxlength="12"
                                required
                                placeholder="FINSPA"
                                value="<?= e($codePrefixValue) ?>"
                                data-sepay-code-prefix
                            >
                            <div class="form-text">2–12 ký tự chữ in hoa không dấu hoặc số (VD: <code>FINSPA</code>).</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="sepay-expire-minutes">Thời hạn mã QR (phút) <span class="text-danger">*</span></label>
                            <input
                                id="sepay-expire-minutes"
                                class="form-control"
                                type="number"
                                name="expire_minutes"
                                min="1"
                                max="120"
                                step="1"
                                required
                                value="<?= e($expireMinutesValue) ?>"
                                data-sepay-expire-minutes
                            >
                            <div class="form-text">Từ 1 đến 120 phút (khuyên dùng 15 phút).</div>
                        </div>
                    </div>
                </div>

                <div class="field-group mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <label class="form-label mb-0" for="sepay-webhook-api-key">Webhook API Key</label>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <?php if ($settings['has_webhook_api_key']): ?>
                                <span class="badge rounded-pill text-bg-success">Đã cấu hình API Key</span>
                            <?php else: ?>
                                <span class="badge rounded-pill text-bg-secondary">Chưa cấu hình</span>
                            <?php endif; ?>
                            <span class="small text-secondary"><?= e($webhookKeySourceLabel) ?></span>
                        </div>
                    </div>

                    <input
                        id="sepay-webhook-api-key"
                        class="form-control font-monospace"
                        type="text"
                        name="webhook_api_key"
                        maxlength="200"
                        autocomplete="new-password"
                        value=""
                        placeholder="<?= e($settings['has_webhook_api_key'] ? 'Để trống để giữ nguyên API Key hiện tại, hoặc nhập/tạo key mới' : 'Nhập tối thiểu 16 ký tự hoặc bấm Tạo API Key ngẫu nhiên') ?>"
                        data-sepay-api-key-input
                    >
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                        <button class="btn btn-outline-primary btn-sm rounded-pill" type="button" data-sepay-generate-key>Tạo API Key ngẫu nhiên</button>
                        <button class="btn btn-outline-secondary btn-sm rounded-pill" type="button" data-sepay-copy-key disabled>Sao chép API Key</button>
                    </div>
                    <div class="form-text">Key cũ không bao giờ hiển thị lại vì lý do bảo mật. Để trống ô này nếu chỉ muốn đổi thông tin ngân hàng và giữ nguyên key đang dùng.</div>

                    <?php if ($settings['has_db_webhook_api_key']): ?>
                        <div class="form-check mt-2">
                            <input class="form-check-input" id="sepay-clear-api-key" type="checkbox" name="xoa_webhook_api_key" value="1" data-sepay-clear-key>
                            <label class="form-check-label small" for="sepay-clear-api-key">Xóa Webhook API Key đang lưu trong trang quản trị</label>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                    <button class="btn btn-primary rounded-pill px-4" type="submit" data-loading-text="Đang lưu...">Lưu cấu hình</button>
                    <?php if ($settings['has_db_record']): ?>
                        <div class="small text-secondary">
                            Cập nhật gần nhất: <?= e(\App\Support\SpaFormat::time($settings['updated_at'])) ?>
                            · <?= e($settings['updated_by_name'] ?: 'Quản lý') ?>
                        </div>
                    <?php endif; ?>
                </div>
            </form>
        </section>
    </div>

    <div class="col-lg-5 d-flex flex-column gap-4">
        <section class="card-spa no-lift p-4" data-sepay-preview>
            <div class="section-kicker mb-1">Kiểm tra nhanh</div>
            <h3 class="h5 mb-2">Xem trước mã VietQR mẫu</h3>
            <p class="small text-secondary mb-3">Quét thử bằng ứng dụng ngân hàng để kiểm tra đúng tên chủ tài khoản và số tài khoản trước khi thu tiền khách.</p>

            <div class="sepay-preview-box mb-3">
                <img
                    class="sepay-preview-img"
                    <?= $hasPreviewQr ? 'src="'.e($previewQrUrl).'"' : 'hidden' ?>
                    alt="Mã VietQR xem trước cho tài khoản nhận tiền SePay"
                    data-sepay-preview-img
                >
                <div class="sepay-preview-empty" data-sepay-preview-empty <?= $hasPreviewQr ? 'hidden' : '' ?>>
                    Chọn ngân hàng và nhập số tài khoản để xem trước mã VietQR mẫu (10.000 ₫).
                </div>
            </div>

            <dl class="row detail-list small mb-0">
                <dt class="col-sm-5">Ngân hàng</dt>
                <dd class="col-sm-7" data-sepay-preview-bank><?= e($bankCodeValue !== '' ? $bankCodeValue : '—') ?></dd>

                <dt class="col-sm-5">Số tài khoản</dt>
                <dd class="col-sm-7 font-monospace" data-sepay-preview-account><?= e($previewAccountClean !== '' ? $previewAccountClean : '—') ?></dd>

                <dt class="col-sm-5">Chủ tài khoản</dt>
                <dd class="col-sm-7" data-sepay-preview-account-name><?= e($accountNameValue !== '' ? $accountNameValue : '—') ?></dd>

                <dt class="col-sm-5">Số tiền mẫu</dt>
                <dd class="col-sm-7 fw-semibold">10.000 ₫</dd>

                <dt class="col-sm-5">Nội dung mẫu</dt>
                <dd class="col-sm-7 mb-0"><code class="vietqr-ref-code" data-sepay-preview-des><?= e($previewPrefix . 'TEST') ?></code></dd>
            </dl>
        </section>

        <section class="card-spa no-lift p-4">
            <div class="section-kicker mb-1">Kết nối SePay</div>
            <h3 class="h5 mb-2">Thông tin gắn lên SePay Dashboard</h3>
            <p class="small text-secondary mb-3">Thực hiện 4 bước sau tại <code>my.sepay.vn</code> để nhận thông báo giao dịch tự động:</p>

            <div class="mb-3">
                <label class="form-label small fw-semibold" for="sepay-webhook-url">Webhook URL của spa</label>
                <div class="input-group sepay-webhook-group">
                    <input
                        id="sepay-webhook-url"
                        class="form-control form-control-sm font-monospace"
                        type="text"
                        readonly
                        value="<?= e($settings['webhook_url']) ?>"
                        data-sepay-webhook-url
                    >
                    <button
                        class="btn btn-outline-secondary btn-sm"
                        type="button"
                        data-sepay-copy-webhook
                        data-copy-value="<?= e($settings['webhook_url']) ?>"
                    >Sao chép</button>
                </div>
            </div>

            <ol class="sepay-steps small text-secondary mb-0 ps-3">
                <li>Đăng nhập <strong>my.sepay.vn</strong>, liên kết tài khoản ngân hàng trùng khớp với mã ngân hàng và số tài khoản bên trái.</li>
                <li>Vào mục <strong>Tích hợp Webhook</strong> → chọn <strong>Thêm Webhook</strong> và dán <strong>Webhook URL</strong> ở trên.</li>
                <li>Chọn sự kiện bắn Webhook là <strong>Có tiền vào</strong> (chỉ nhận giao dịch tiền vào).</li>
                <li>Chọn kiểu chứng thực <strong>API Key</strong>, dán chính xác <strong>Webhook API Key</strong> bạn đã tạo và bấm <strong>Lưu</strong> ở cả SePay lẫn trang này.</li>
            </ol>
        </section>
    </div>
</div>
<?php $sections['content'] = ob_get_clean(); ?>
<?php require __DIR__.'/../layouts/admin.php'; ?>
