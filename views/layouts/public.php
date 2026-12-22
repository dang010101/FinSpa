<!doctype html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= $sections['title'] ??  'FinSpa — Chăm sóc an nhiên' ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('images/brand/finspa-mark.svg')) ?>">
    <?= frontend_assets() ?>
    
</head>
<body class="public-site">
    <a class="skip-link" href="#main-content">Đến nội dung chính</a>
    <nav class="navbar navbar-expand-lg navbar-spa sticky-top">
        <div class="container">
            <a class="navbar-brand d-flex align-items-center gap-2" href="<?= e(route('home')) ?>">
                <?php component('brand-logo', []); ?>
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#publicNav" aria-controls="publicNav" aria-expanded="false" aria-label="Mở menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="publicNav">
                <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                    <li class="nav-item"><a class="nav-link <?= e(request()->routeIs('home') ? 'active' : '') ?>" href="<?= e(route('home')) ?>">Trang chủ</a></li>
                    <li class="nav-item">
                        <a class="nav-link <?= e(request()->routeIs('services.index') ? 'active' : '') ?>" href="<?= e(route('services.index')) ?>">Dịch vụ</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= e(request()->routeIs('packages.index') ? 'active' : '') ?>" href="<?= e(route('packages.index')) ?>">Gói thẻ</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= e(request()->routeIs('products.index') ? 'active' : '') ?>" href="<?= e(route('products.index')) ?>">Mỹ phẩm</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= e(request()->routeIs('public.booking*') ? 'active' : '') ?>" href="<?= e(route('public.booking')) ?>">Đặt lịch</a>
                    </li>
                    <li class="nav-item ms-lg-2">
                        <a class="btn btn-primary btn-sm px-3" href="<?= e(route('public.booking')) ?>">Đặt lịch ngay</a>
                    </li>
                    <li class="nav-item ms-lg-2">
                        <a class="btn btn-outline-secondary btn-sm px-3" href="<?= e(route('login')) ?>">Đăng nhập</a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <?php if(session('status')): ?>
        <div class="container mt-3">
            <div class="alert alert-success mb-0" role="status"><?= e(session('status')) ?></div>
        </div>
    <?php endif; ?>

    <?php if($errors->any()): ?>
        <div class="container mt-3">
            <div class="alert alert-danger mb-0" role="alert">
                <div class="fw-semibold mb-1">Vui lòng kiểm tra lại thông tin.</div>
                <ul class="mb-0 ps-3">
                    <?php $parentLoop10=$loop??null; $index10=-1; foreach($errors->all() as $error): $loop=(object)["index"=>++$index10]; ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; $loop=$parentLoop10; ?>
                </ul>
            </div>
        </div>
    <?php endif; ?>

    <main id="main-content" tabindex="-1">
        <?= $sections['content'] ?? '' ?>
    </main>

    <footer class="footer-spa">
        <div class="container"><div class="row g-4 py-5">
            <div class="col-md-6"><a class="footer-brand" href="<?= e(route('home')) ?>"><?php component('brand-logo', ['tagline'=>false]); ?></a><p class="mt-3 footer-description">Một khoảng lặng cho làn da và tinh thần.<br>Chăm sóc da, massage và gội đầu thư giãn.</p></div>
            <div class="col-6 col-md-3"><h2 class="footer-heading">Khám phá</h2><nav class="footer-links" aria-label="Liên kết cuối trang"><a href="<?= e(route('services.index')) ?>">Dịch vụ chăm sóc</a><a href="<?= e(route('packages.index')) ?>">Gói thẻ liệu trình</a><a href="<?= e(route('products.index')) ?>">Mỹ phẩm</a></nav></div>
            <div class="col-6 col-md-3"><h2 class="footer-heading">Hẹn gặp tại FinSpa</h2><p class="small footer-links mb-3"><a href="https://maps.app.goo.gl/ov1Eus4qi1VHJMmE6" target="_blank" rel="noopener noreferrer">Địa chỉ: 180 Cao Lỗ, phường Chánh Hưng, Hồ Chí Minh</a></p><a class="footer-book" href="<?= e(route('public.booking')) ?>">Chọn giờ hẹn <?php component('spa-icon', ['name'=>'arrow']); ?></a></div>
        </div><div class="footer-bottom"><span>© <?= e(now('Asia/Ho_Chi_Minh')->year) ?> FinSpa · Chăm sóc an nhiên</span><a href="<?= e(route('login')) ?>">Dành cho nhân viên</a></div></div>
    </footer>
    <?php component('social-fab', []); ?>
    <script type="application/json" id="spa-validation-errors"><?= json_html($errors->messages()) ?></script>
    
</body>
</html>
