<?php $layout='layouts.guest'; ?>

<?php $sections['title']= 'Đổi mật khẩu — FinSpa'; ?>

<?php ob_start(); ?>
    <h1 class="h5 mb-1">Đổi mật khẩu</h1>
    <p class="text-secondary small mb-4">
        Tài khoản <strong><?= e(auth()->user()->ten_dang_nhap) ?></strong> cần đặt mật khẩu mới trước khi tiếp tục.
    </p>

    <?php if(session('status')): ?>
        <div class="alert alert-success py-2 small"><?= e(session('status')) ?></div>
    <?php endif; ?>

    <?php if($errors->any()): ?>
        <div class="alert alert-danger py-2 small">
            <?php $parentLoop3=$loop??null; $index3=-1; foreach($errors->all() as $error): $loop=(object)["index"=>++$index3]; ?>
                <div><?= e($error) ?></div>
            <?php endforeach; $loop=$parentLoop3; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="<?= e(route('password.update')) ?>" class="vstack gap-3">
        <?= csrf_field() ?>
        <div>
            <label class="form-label small fw-semibold" for="current_password">Mật khẩu hiện tại</label>
            <input class="form-control" id="current_password" name="current_password" type="password" autocomplete="current-password" required>
        </div>
        <div>
            <label class="form-label small fw-semibold" for="password">Mật khẩu mới</label>
            <input class="form-control" id="password" name="password" type="password" autocomplete="new-password" minlength="10" required>
            <div class="form-text">Tối thiểu 10 ký tự.</div>
        </div>
        <div>
            <label class="form-label small fw-semibold" for="password_confirmation">Xác nhận mật khẩu mới</label>
            <input class="form-control" id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="10" required>
        </div>
        <button class="btn btn-primary w-100" type="submit">Lưu mật khẩu mới</button>
    </form>

    <form method="POST" action="<?= e(route('logout')) ?>" class="mt-3">
        <?= csrf_field() ?>
        <button class="btn btn-link btn-sm w-100 text-secondary" type="submit">Đăng xuất</button>
    </form>
<?php $sections['content']=ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>
