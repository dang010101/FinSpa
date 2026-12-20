<?php $layout = 'layouts.guest'; ?>

<?php $sections['title'] = 'Đăng nhập — FinSpa'; ?>

<?php ob_start(); ?>
<h1 class="h5 mb-1">Đăng nhập</h1>
<p class="text-secondary small mb-4">Dành cho nhân viên FinSpa.</p>

<?php if ($errors->any()): ?>
    <div class="alert alert-danger py-2 small">
        <?php $parentLoop4 = $loop ?? null;
        $index4 = -1;
        foreach ($errors->all() as $error): $loop = (object)["index" => ++$index4]; ?>
            <div><?= e($error) ?></div>
        <?php endforeach;
        $loop = $parentLoop4; ?>
    </div>
<?php endif; ?>

<?php if (session('status')): ?>
    <div class="alert alert-success py-2 small"><?= e(session('status')) ?></div>
<?php endif; ?>

<form method="POST" action="<?= e(route('login.store')) ?>" class="vstack gap-3">
    <?= csrf_field() ?>
    <div>
        <label class="form-label small fw-semibold" for="ten_dang_nhap">Tên đăng nhập</label>
        <input class="form-control" id="ten_dang_nhap" name="ten_dang_nhap" type="text" value="<?= e(old('ten_dang_nhap')) ?>" autocomplete="username" required autofocus>
    </div>
    <div>
        <label class="form-label small fw-semibold" for="password">Mật khẩu</label>
        <input class="form-control" id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn-primary w-100" type="submit">Đăng nhập</button>
</form>

<!-- <div class="border-top mt-4 pt-3 small text-secondary">
        <div>Tài khoản do quản lý cấp. Nếu quên mật khẩu, vui lòng liên hệ quản lý để được cấp lại mật khẩu tạm.</div>
    </div> -->
<?php $sections['content'] = ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>