<?php $layout = 'layouts.public'; ?>

<?php $sections['title'] = 'Đặt lịch — FinSpa'; ?>

<?php ob_start(); ?>
<?php
$oldStart = (string) old('bat_dau_at', '');
$oldDate = preg_match('/^\d{4}-\d{2}-\d{2}/', $oldStart, $dateMatch) ? $dateMatch[0] : '';
$chosenDate = $oldDate ?: (string) request('ngay', '');
$chosenService = (string) ($chosenService ?? old('ma_dich_vu', request('dich_vu', '')));
$today = \App\Support\Time::now('Asia/Ho_Chi_Minh')->toDateString();
$lastBookableDay = \App\Support\Time::now('Asia/Ho_Chi_Minh')->addDays(30)->toDateString();
?>

<section class="page-hero">
    <div class="container">
        <div class="row align-items-end g-3">
            <div class="col-lg-8">
                <!-- <div class="section-kicker mb-2">Đặt lịch trước</div> -->
                <h1 class="h2 mb-2">Chọn một khoảng thời gian dành riêng cho bạn</h1>
                <p class="text-secondary mb-0">
                    Chọn dịch vụ, ngày và khung giờ còn trống. Spa sẽ liên hệ xác nhận trước khi buổi hẹn diễn ra.
                </p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <span class="badge text-bg-light px-3 py-2">Không cần thanh toán trước</span>
            </div>
        </div>
    </div>
</section>

<section class="pb-5">
    <div class="container">
        <div class="row g-4">
            <div class="col-lg-7">
                <form
                    class="card-spa no-lift p-3 p-lg-4"
                    method="POST"
                    action="<?= e(route('public.booking.store')) ?>"
                    data-public-booking-form
                    data-availability-url="<?= e(route('public.availability')) ?>"
                    data-old-slot="<?= e($oldStart) ?>"
                    data-closed-schedule="<?= e(json_encode($closedSchedule ?? ['closed_weekdays' => [], 'holidays' => [], 'open_overrides' => []], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>"
                    data-submit-once>
                    <?= csrf_field() ?>

                    <?php if (!empty($packageUnavailable)): ?>
                        <div class="alert alert-warning" role="alert">Gói đã chọn hiện không còn khả dụng. Vui lòng <a href="<?= e(route('packages.index')) ?>">chọn gói khác</a> để yêu cầu tư vấn.</div>
                    <?php endif; ?>
                    <?php if (!empty($package)): ?>
                        <div class="alert alert-light border mb-4" data-package-consultation>
                            <div class="section-kicker mb-1">Tư vấn gói thẻ</div>
                            <h2 class="h5 mb-1">
                                <?= e($package->ten) ?>
                                <span class="badge text-bg-light"><?= e($package->ma_goi) ?></span>
                            </h2>
                            <p class="small text-secondary mb-0">
                                Chọn dịch vụ và giờ hẹn bên dưới. Spa sẽ tư vấn quyền lợi gói trong buổi hẹn và cấp thẻ sau khi thanh toán tại quầy.
                            </p>
                        </div>
                        <input type="hidden" name="ma_goi_tu_van" value="<?= e(old('ma_goi_tu_van', $package->ma_loai_the)) ?>">
                    <?php endif; ?>

                    <div class="booking-step mb-4">
                        <div class="booking-step-head">
                            <span class="booking-step-number" aria-hidden="true">1</span>
                            <div>
                                <h2 class="h5 mb-1">Dịch vụ và thời gian</h2>
                                <p class="ops-note mb-0">Khung giờ hiển thị theo giờ Việt Nam và chỉ gồm các mốc còn phục vụ được.</p>
                            </div>
                        </div>

                        <div class="row g-3 mt-1">
                            <div class="col-12">
                                <fieldset>
                                    <legend class="form-label fs-6">Chọn dịch vụ <span class="text-danger">*</span></legend>
                                    <!-- <p class="small text-secondary">Có thể chọn nhiều dịch vụ cho cùng lượt hẹn (tối đa 10). Dịch vụ được thực hiện nối tiếp theo thứ tự hiển thị.</p> -->
                                    <details class="service-picker" data-service-picker>
                                        <summary class="form-select" aria-describedby="booking-service-summary"><span data-service-picker-label>Chọn dịch vụ</span></summary>
                                        <div class="service-picker-options" data-public-service>
                                            <?php $selectedIds = array_map('strval', ($chosenServices ?? []) instanceof \App\Support\ViewList ? $chosenServices->all() : ($chosenServices ?? []));
                                            if (!$selectedIds && $chosenService !== '') $selectedIds = [$chosenService]; ?>
                                            <?php foreach ($services->sortBy('ten') as $service): ?>
                                                <div><label class="service-picker-option d-flex align-items-start gap-3 w-100" for="booking-service-<?= e($service->ma_dich_vu) ?>">
                                                        <input class="form-check-input flex-shrink-0" id="booking-service-<?= e($service->ma_dich_vu) ?>" type="checkbox" name="ma_dich_vu_ids[]" value="<?= e($service->ma_dich_vu) ?>" data-price="<?= e($service->gia_ban) ?>" data-duration="<?= e($service->thoi_luong_phut) ?>" data-title="<?= e($service->ten) ?>" <?= in_array((string)$service->ma_dich_vu, $selectedIds, true) ? 'checked' : '' ?>>
                                                        <span><strong><?= e($service->ten) ?></strong><span class="small text-secondary d-block"><?= e(\App\Support\SpaFormat::money($service->gia_ban)) ?> · <?= e($service->thoi_luong_phut) ?> phút</span></span>
                                                    </label></div>
                                            <?php endforeach; ?>
                                        </div>
                                    </details>
                                </fieldset>
                                <div class="form-text mt-2" id="booking-service-summary" data-public-services-summary aria-live="polite">Chọn dịch vụ để xem tổng giá và thời gian.</div>
                                <!-- <p class="small text-secondary mt-2 mb-0">Đặt lịch online cần trước giờ hẹn tối thiểu 2 giờ; mốc bắt đầu lượt hẹn được căn theo bước 15 phút. Tổng thời gian giữ chỗ tính đúng bằng tổng thời lượng thực tế của các dịch vụ đã chọn và phải nằm trong khung giờ mở cửa đã cấu hình cùng ca làm việc được phân. Khung giờ mở cửa sớm hơn vẫn được áp dụng.</p> -->

                            </div>

                            <div class="col-12 col-md-6">
                                <label class="form-label" for="booking-date">Ngày mong muốn <span class="text-danger">*</span></label>
                                <input
                                    class="form-control"
                                    id="booking-date"
                                    type="date"
                                    min="<?= e($today) ?>"
                                    max="<?= e($lastBookableDay) ?>"
                                    value="<?= e($chosenDate) ?>"
                                    required
                                    data-public-date>
                                <!-- <div class="form-text">Đặt trước tối thiểu 2 giờ và tối đa 30 ngày.</div> -->
                            </div>

                            <div class="col-12">
                                <span class="form-label d-block">Khung giờ <span class="text-danger">*</span></span>
                                <div class="slot-grid" data-public-slots aria-live="polite" role="radiogroup" aria-label="Khung giờ còn trống"></div>
                                <div class="booking-closed-alert mt-2" data-public-slots-closed role="alert" hidden>
                                    <div class="booking-closed-icon" aria-hidden="true">
                                        <svg width="40" height="40" viewBox="0 0 40 40" fill="none" xmlns="http://www.w3.org/2000/svg">
                                            <rect x="6" y="10" width="24" height="22" rx="4" fill="#FEE2E2" stroke="#EF4444" stroke-width="2.2" />
                                            <path d="M6 16.5H30" stroke="#EF4444" stroke-width="2.2" />
                                            <path d="M12 7V12M24 7V12" stroke="#EF4444" stroke-width="2.2" stroke-linecap="round" />
                                            <path d="M14.5 21.5L21.5 28.5M21.5 21.5L14.5 28.5" stroke="#EF4444" stroke-width="2.4" stroke-linecap="round" />
                                            <path d="M31 6.5L32.5 3.5M34.5 9.5L37.5 8M33 13L36 13.5" stroke="#EF4444" stroke-width="2" stroke-linecap="round" />
                                        </svg>
                                    </div>
                                    <div class="booking-closed-title">Spa không hoạt động vào ngày này.</div>
                                    <div class="booking-closed-subtitle">Vui lòng chọn ngày khác.</div>
                                </div>
                                <div class="ops-empty mt-2 mb-0" data-public-slots-loading role="status" hidden>Đang tải khung giờ...</div>
                                <div class="ops-empty mt-2 mb-0" data-public-slots-empty role="status" hidden>Không đủ khung giờ phục vụ toàn bộ dịch vụ trong khung giờ mở cửa và ca làm việc đã cấu hình (đặt lịch online cần trước tối thiểu 2 giờ). Vui lòng giảm dịch vụ hoặc chọn giờ/ngày khác.</div>
                                <div class="alert alert-danger py-2 small mt-2 mb-0" data-public-slots-error hidden role="alert"></div>
                                <button class="btn btn-outline-primary btn-sm mt-2" type="button" data-public-slots-retry hidden>Thử tải lại giờ trống</button>
                                <p class="ops-note mt-2 mb-0" data-public-slot-summary aria-live="polite">Chọn dịch vụ và ngày để xem khung giờ.</p>
                            </div>
                        </div>
                    </div>

                    <div class="booking-step">
                        <div class="booking-step-head">
                            <span class="booking-step-number" aria-hidden="true">2</span>
                            <div>
                                <h2 class="h5 mb-1">Thông tin liên hệ</h2>
                                <p class="ops-note mb-0">Spa dùng thông tin này để xác nhận lịch hẹn và liên hệ khi cần.</p>
                            </div>
                        </div>

                        <div class="row g-3 mt-1">
                            <div class="col-12 col-md-6">
                                <label class="form-label" for="ho_ten">Họ tên <span class="text-danger">*</span></label>
                                <input
                                    class="form-control <?php if ($errors->has('ho_ten')): $message = $errors->first('ho_ten'); ?> is-invalid <?php endif; ?>"
                                    id="ho_ten"
                                    name="ho_ten"
                                    type="text"
                                    maxlength="100"
                                    value="<?= e(old('ho_ten')) ?>"
                                    autocomplete="name"
                                    required>
                                <?php if ($errors->has('ho_ten')): $message = $errors->first('ho_ten'); ?><div class="invalid-feedback d-block"><?= e($message) ?></div><?php endif; ?>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label" for="so_dien_thoai">Số điện thoại <span class="text-danger">*</span></label>
                                <input
                                    class="form-control <?php if ($errors->has('so_dien_thoai')): $message = $errors->first('so_dien_thoai'); ?> is-invalid <?php endif; ?>"
                                    id="so_dien_thoai"
                                    name="so_dien_thoai"
                                    type="tel"
                                    maxlength="10"
                                    value="<?= e(old('so_dien_thoai')) ?>"
                                    autocomplete="tel"
                                    inputmode="numeric"
                                    pattern="0[0-9]{9}"
                                    title="Số điện thoại gồm 10 chữ số, bắt đầu bằng 0."
                                    placeholder="0901234567"
                                    required>
                                <?php if ($errors->has('so_dien_thoai')): $message = $errors->first('so_dien_thoai'); ?><div class="invalid-feedback d-block"><?= e($message) ?></div><?php endif; ?>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="email">Email</label>
                                <input
                                    class="form-control <?php if ($errors->has('email')): $message = $errors->first('email'); ?> is-invalid <?php endif; ?>"
                                    id="email"
                                    name="email"
                                    type="email"
                                    maxlength="254"
                                    value="<?= e(old('email')) ?>"
                                    autocomplete="email">
                                <?php if ($errors->has('email')): $message = $errors->first('email'); ?><div class="invalid-feedback d-block"><?= e($message) ?></div><?php endif; ?>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="ghi_chu">Ghi chú</label>
                                <textarea
                                    class="form-control <?php if ($errors->has('ghi_chu')): $message = $errors->first('ghi_chu'); ?> is-invalid <?php endif; ?>"
                                    id="ghi_chu"
                                    name="ghi_chu"
                                    rows="3"
                                    maxlength="5000"
                                    placeholder="Ví dụ: da nhạy cảm, muốn phòng yên tĩnh, hoặc mong muốn kỹ thuật viên nữ."><?= e(old('ghi_chu')) ?></textarea>
                                <?php if ($errors->has('ghi_chu')): $message = $errors->first('ghi_chu'); ?><div class="invalid-feedback d-block"><?= e($message) ?></div><?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="booking-confirmation mt-4" role="note"><strong class="d-block mb-1">Xác nhận yêu cầu của bạn</strong>
                        <p class="small mb-2" data-booking-review aria-live="polite">Chọn dịch vụ và khung giờ để xem lại trước khi gửi.</p>
                        Sau khi gửi, lịch hẹn ở trạng thái chờ xác nhận. Spa sẽ gọi theo số điện thoại bạn cung cấp để xác minh lịch.
                    </div>

                    <div class="d-flex flex-wrap justify-content-end gap-2 mt-4 pt-3 border-top">
                        <a class="btn btn-outline-secondary" href="<?= e(route('home')) ?>">Về trang chủ</a>
                        <button class="btn btn-primary px-4" type="submit" data-public-submit data-loading-text="Đang gửi yêu cầu..." disabled>
                            Gửi yêu cầu đặt lịch
                        </button>
                    </div>
                </form>
            </div>

            <div class="col-lg-5">
                <aside class="card-spa no-lift p-4 booking-aside">
                    <img class="booking-aside-photo" src="<?= e(asset('images/spa/ritual.webp')) ?>" width="800" height="520" alt="Ảnh minh họa khăn và tinh dầu cho buổi chăm sóc" loading="lazy">
                    <div class="section-kicker mb-2">Quy trình đặt lịch</div>
                    <ol class="booking-timeline list-unstyled mb-0">
                        <li>
                            <span class="booking-step-number" aria-hidden="true">1</span>
                            <div>
                                <strong>Gửi yêu cầu</strong>
                                <p class="ops-note mb-0">Chọn dịch vụ, ngày và khung giờ còn trống, sau đó để lại thông tin liên hệ.</p>
                            </div>
                        </li>
                        <li>
                            <span class="booking-step-number" aria-hidden="true">2</span>
                            <div>
                                <strong>Spa xác nhận</strong>
                                <p class="ops-note mb-0">Nhân viên liên hệ theo số điện thoại để xác nhận giờ và kỹ thuật viên phù hợp.</p>
                            </div>
                        </li>
                        <li>
                            <span class="booking-step-number" aria-hidden="true">3</span>
                            <div>
                                <strong>Đến đúng hẹn</strong>
                                <p class="ops-note mb-0">Vui lòng đến trước giờ hẹn 5–10 phút để spa chuẩn bị chu đáo.</p>
                            </div>
                        </li>
                    </ol>

                    <hr class="my-4">

                    <div class="small">
                        <p class="fw-semibold mb-2">Bạn cần lưu ý</p>
                        <ul class="text-secondary ps-3 mb-0">
                            <li>Thông tin đặt lịch chỉ dùng để liên hệ và phục vụ buổi hẹn.</li>
                            <li>Nếu cần đổi giờ, hãy phản hồi khi spa gọi xác nhận.</li>
                            <li>Không cần thanh toán trước; chi phí được trao đổi tại spa.</li>
                        </ul>
                    </div>

                    <div class="alert alert-light border small mt-4 mb-0">
                        <strong>Không tìm thấy khung giờ phù hợp?</strong>
                        <div class="text-secondary mt-1">Hãy thử ngày khác hoặc chọn dịch vụ có thời lượng ngắn hơn. Spa sẽ hỗ trợ sắp xếp khi liên hệ.</div>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</section>
<?php $sections['content'] = ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>