<?php $layout = 'layouts.public'; ?>

<?php $sections['title'] = 'Đã nhận yêu cầu đặt lịch — FinSpa'; ?>

<?php ob_start(); ?>
<section class="page-hero">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8 text-center">
                <div class="section-kicker fs-6 mb-2">Đặt lịch thành công</div>
                <h1 class="h2 ">Spa đã nhận yêu cầu của bạn</h1>
                <!-- <p class="text-secondary mb-0">Lịch hẹn đang chờ xác nhận. Nhân viên sẽ liên hệ theo số điện thoại bạn đã cung cấp.</p> -->
            </div>
        </div>
    </div>
</section>

<section class="pb-5">
    <div class="container">
        <div class="row justify-content-center">
            <div class="col-lg-8">
                <div class="card-spa no-lift p-4 p-lg-5 text-center">
                    <div class="success-mark mx-auto mb-3" aria-hidden="true"><?php component('spa-icon', ['name' => 'check']); ?></div>

                    <h2 class="h4">Mã lịch hẹn của bạn</h2>
                    <p class="booking-code my-3"><?= e($code) ?></p>
                    <p class="text-secondary mb-4">
                        Vui lòng giữ mã này để đối chiếu khi spa xác nhận lịch hẹn.
                    </p>

                    <div class="row g-3 text-start mb-4">
                        <div class="col-md-4">
                            <div class="metric-card">
                                <div class="metric-label">Trạng thái</div>
                                <div class="fw-semibold">Chờ xác nhận</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="metric-card">
                                <div class="metric-label">Bước tiếp theo</div>
                                <div class="fw-semibold">Spa liên hệ</div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="metric-card">
                                <div class="metric-label">Thanh toán</div>
                                <div class="fw-semibold">Tại spa</div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border text-start small mb-4" role="note">
                        <p class="fw-semibold mb-1">Điều gì diễn ra tiếp theo?</p>
                        <ul class="text-secondary mb-0 ps-3">
                            <li>Nhân viên gọi hoặc nhắn tin để xác nhận giờ hẹn và kỹ thuật viên phù hợp.</li>
                            <li>Nếu khung giờ vừa chọn không còn phù hợp, spa sẽ đề xuất giờ thay thế.</li>
                            <li>Vui lòng đến trước giờ hẹn 5–10 phút và mang theo mã lịch hẹn.</li>
                        </ul>
                    </div>

                    <div class="d-flex flex-wrap justify-content-center gap-2">
                        <a class="btn btn-primary px-4" href="<?= e(route('home')) ?>">Về trang chủ</a>
                        <a class="btn btn-outline-secondary px-4" href="<?= e(route('public.booking')) ?>">Đặt lịch khác</a>
                    </div>
                </div>

                <p class="ops-note text-center mt-3 mb-0">
                    Nếu cần hỗ trợ, vui lòng liên hệ trực tiếp spa trong giờ mở cửa.
                </p>
            </div>
        </div>
    </div>
</section>
<?php $sections['content'] = ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>