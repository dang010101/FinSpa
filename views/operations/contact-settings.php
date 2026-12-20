<?php
$layout = 'layouts.admin';
$sections['title'] = 'Kênh liên hệ — FinSpa';
$sections['heading'] = 'Kênh liên hệ (Zalo & Facebook)';

$zaloValue = (string) old('zalo_so', $settings['zalo_so'] ?? '');
$facebookValue = (string) old(
    'facebook_url',
    $settings['configured'] ? ($settings['facebook_url'] ?? '') : ''
);
$hasZalo = ! empty($settings['zalo_url']);
$hasFacebook = ! empty($settings['facebook_url']);
ob_start();
?>
<div class="ops-page-header">
    <div>
        <div class="section-kicker">Cấu hình công khai</div>
        <h2 class="h4 mb-1">Nút liên hệ nổi trên trang khách hàng</h2>
        <p class="text-secondary small mb-0">Quản lý số Zalo và đường dẫn Facebook hiển thị tại nút trò chuyện ở góc dưới bên phải trang công khai.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('home')) ?>" target="_blank" rel="noopener noreferrer">Xem trang chủ</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-7">
        <section class="card-spa no-lift p-4 h-100">
            <div class="section-kicker mb-1">Chỉnh sửa</div>
            <h3 class="h5 mb-3">Cập nhật số Zalo và link Facebook</h3>
            <form method="POST" action="<?= e(route('ops.contact.update')) ?>" data-submit-once>
                <?= csrf_field() ?>
                <div class="field-group mb-3">
                    <div class="mb-3">
                        <label class="form-label" for="contact-zalo">Số điện thoại Zalo</label>
                        <input
                            id="contact-zalo"
                            class="form-control"
                            type="text"
                            inputmode="tel"
                            name="zalo_so"
                            maxlength="120"
                            placeholder="VD: 0901234567"
                            value="<?= e($zaloValue) ?>"
                        >
                        <div class="form-text">Nhập 8–15 chữ số điện thoại Zalo (tự tạo link <code>https://zalo.me/...</code>). Để trống nếu muốn ẩn kênh Zalo.</div>
                    </div>
                    <div>
                        <label class="form-label" for="contact-facebook">Link Facebook / Fanpage / Messenger</label>
                        <input
                            id="contact-facebook"
                            class="form-control"
                            type="url"
                            name="facebook_url"
                            maxlength="255"
                            placeholder="VD: https://www.facebook.com/finspa"
                            value="<?= e($facebookValue) ?>"
                        >
                        <div class="form-text">Nhập đường dẫn đầy đủ bắt đầu bằng <code>https://...</code> (hỗ trợ <code>facebook.com</code>, <code>fb.com</code>, <code>fb.me</code>, <code>m.me</code>, <code>messenger.com</code>). Để trống nếu muốn ẩn Facebook.</div>
                    </div>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <button class="btn btn-primary rounded-pill px-4" type="submit">Lưu cấu hình</button>
                    <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('home')) ?>" target="_blank" rel="noopener noreferrer">Xem trang chủ</a>
                </div>
            </form>
        </section>
    </div>

    <div class="col-lg-5">
        <section class="card-spa no-lift p-4 h-100">
            <div class="section-kicker mb-2">Trạng thái hiển thị</div>
            <h3 class="h5 mb-3">Xem trước liên kết công khai</h3>

            <?php if (! $settings['configured']): ?>
                <div class="alert alert-light border small mb-3" role="note">
                    Đang dùng đường dẫn mặc định cho đến khi bạn lưu cấu hình.
                </div>
            <?php endif; ?>

            <dl class="row detail-list mb-0">
                <dt class="col-sm-4">Zalo</dt>
                <dd class="col-sm-8">
                    <?php if ($hasZalo): ?>
                        <span class="badge rounded-pill text-bg-success mb-1">Đang hiển thị</span>
                        <div class="small text-break">
                            <a href="<?= e($settings['zalo_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($settings['zalo_url']) ?></a>
                        </div>
                    <?php else: ?>
                        <span class="badge rounded-pill text-bg-secondary">Đang ẩn</span>
                    <?php endif; ?>
                </dd>

                <dt class="col-sm-4">Facebook</dt>
                <dd class="col-sm-8">
                    <?php if ($hasFacebook): ?>
                        <span class="badge rounded-pill text-bg-success mb-1">Đang hiển thị</span>
                        <div class="small text-break">
                            <a href="<?= e($settings['facebook_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($settings['facebook_url']) ?></a>
                        </div>
                    <?php else: ?>
                        <span class="badge rounded-pill text-bg-secondary">Đang ẩn</span>
                    <?php endif; ?>
                </dd>

                <?php if ($settings['configured']): ?>
                    <dt class="col-sm-4">Cập nhật lúc</dt>
                    <dd class="col-sm-8"><?= e(\App\Support\SpaFormat::time($settings['updated_at'])) ?></dd>

                    <dt class="col-sm-4">Người cập nhật</dt>
                    <dd class="col-sm-8 mb-0"><?= e($settings['updated_by_name'] ?: 'Quản lý') ?></dd>
                <?php endif; ?>
            </dl>
        </section>
    </div>
</div>
<?php $sections['content'] = ob_get_clean(); ?>
<?php require __DIR__.'/../layouts/admin.php'; ?>
