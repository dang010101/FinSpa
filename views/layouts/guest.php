<!doctype html>
<html lang="vi">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= $sections['title'] ??  'FinSpa — Đăng nhập' ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('images/brand/finspa-mark.svg')) ?>">
    <?= frontend_assets() ?>

</head>

<body class="guest-site">
    <main class="auth-wrap">
        <div class="auth-visual">
            <div class="auth-visual-copy"><img class="finspa-auth-mark" src="<?= e(asset('images/brand/finspa-mark.svg')) ?>" alt="" width="72" height="72">
                <p class="section-kicker">FINSPA · CHĂM SÓC AN NHIÊN</p>
                <h2>Mỗi buổi hẹn,<br>một sự chăm chút.</h2>
                <p>Không gian làm việc dành cho đội ngũ FinSpa.</p>
            </div>
        </div>
        <div class="auth-card">
            <div class="text-center mb-4">
                <a class="d-inline-flex align-items-center gap-2 text-decoration-none" href="<?= e(route('home')) ?>">
                    <?php component('brand-logo', ['tagline' => false]); ?>
                </a>
                <!-- <p class="text-secondary small mt-2 mb-0">Không gian quản trị nội bộ</p> -->
            </div>

            <?= $sections['content'] ?? '' ?>

            <p class="text-center text-secondary small mt-4 mb-0">
                <a href="<?= e(route('home')) ?>">Về trang công khai</a>
            </p>
        </div>
    </main>
    <script type="application/json" id="spa-validation-errors">
        <?= json_html($errors->messages()) ?>
    </script>

</body>

</html>