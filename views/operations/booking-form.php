<?php $layout='layouts.admin'; ?>

<?php $sections['title']= 'Tiếp nhận lịch tại quầy — FinSpa'; ?>
<?php $sections['heading']= 'Tiếp nhận lịch tại quầy'; ?>

<?php ob_start(); ?>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $chosenServices = old('ma_dich_vu_ids', old('ma_dich_vu') ? [old('ma_dich_vu')] : []);
        $chosenServices = is_array($chosenServices) ? array_map('strval', array_filter($chosenServices, 'is_scalar')) : [];
     ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Lịch hẹn</div>
            <h2 class="h4">Tạo lịch tại quầy</h2>
            <p class="ops-note mb-0">
                Khách được nhận diện theo số điện thoại. Giờ hẹn theo Asia/Ho_Chi_Minh và phải nằm trong phân ca còn chỗ.
            </p>
        </div>
        <a class="btn btn-outline-secondary" href="<?= e(route('ops.bookings')) ?>">Quay lại lịch hẹn</a>
    </div>

    <?php if($shifts->isEmpty()): ?>
        <div class="alert alert-warning" role="alert">
            Hiện không có phân ca kỹ thuật viên đang làm việc trong tương lai. Vui lòng nhờ quản lý bổ sung phân ca trước khi tiếp nhận lịch.
        </div>
    <?php endif; ?>

    <form class="card-spa no-lift p-3 p-lg-4" method="POST" action="<?= e(route('ops.booking.store')) ?>" data-submit-once data-shift-filter>
        <?= csrf_field() ?>

        <div class="row g-3" data-customer-lookup>
            <div class="col-md-6">
                <label class="form-label" for="ho_ten">Họ tên khách <span class="text-danger">*</span></label>
                <input class="form-control" id="ho_ten" name="ho_ten" type="text" maxlength="100" value="<?= e(old('ho_ten')) ?>" required autocomplete="name" data-customer-name>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="so_dien_thoai">Số điện thoại <span class="text-danger">*</span></label>
                <div class="customer-phone-picker">
                    <input class="form-control" id="so_dien_thoai" name="so_dien_thoai" type="tel" maxlength="25" value="<?= e(old('so_dien_thoai')) ?>" required autocomplete="off" placeholder="0901234567" data-customer-phone aria-autocomplete="list" aria-controls="customer-phone-suggestions" aria-expanded="false">
                    <div class="customer-phone-options" id="customer-phone-suggestions" data-customer-suggestions role="listbox" aria-label="Gợi ý khách hàng theo số điện thoại" hidden>
                        <?php foreach($customers ?? [] as $customer): ?>
                            <button type="button" class="customer-phone-option" role="option" data-customer-option data-phone="<?= e($customer->so_dien_thoai) ?>" data-name="<?= e($customer->ho_ten) ?>" data-email="<?= e((string) ($customer->email ?? '')) ?>" hidden>
                                <strong class="d-block"><?= e($customer->so_dien_thoai) ?></strong>
                                <span class="small text-secondary d-block"><?= e($customer->ho_ten) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="form-text">Nhập số điện thoại để chọn hồ sơ khách cũ (tự điền họ tên, email) hoặc nhập số mới cho khách mới. Hệ thống tự chuẩn hóa số Việt Nam 10 chữ số và dùng lại hồ sơ nếu đã có.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="email">Email</label>
                <input class="form-control" id="email" name="email" type="email" maxlength="254" value="<?= e(old('email')) ?>" autocomplete="email" data-customer-email>
            </div>
            <div class="col-md-6">
                <fieldset data-counter-services data-shift-service aria-describedby="service-help service-summary">
                    <legend class="form-label fs-6">Dịch vụ <span class="text-danger">*</span></legend>
                    <div class="form-text mt-0 mb-2" id="service-help">Chọn từ 1 đến 10 dịch vụ. Thực hiện nối tiếp theo thứ tự trong danh sách.</div>
                    <div class="border rounded p-2 overflow-auto" style="max-height: 18rem">
                    <?php foreach($services as $service): ?>
                        <label class="d-flex align-items-center gap-3 p-2 rounded" for="counter-service-<?= e($service->ma_dich_vu) ?>">
                            <input class="form-check-input flex-shrink-0 m-0" type="checkbox" id="counter-service-<?= e($service->ma_dich_vu) ?>" name="ma_dich_vu_ids[]" value="<?= e($service->ma_dich_vu) ?>" data-price="<?= e((int) $service->gia_ban) ?>" data-duration="<?= e($service->thoi_luong_phut) ?>" <?= in_array((string) $service->ma_dich_vu, $chosenServices, true)?'checked':'' ?>>
                            <span><strong><?= e($service->ten) ?></strong><span class="small text-secondary d-block"><?= e(\App\Support\SpaFormat::money($service->gia_ban)) ?> · <?= e($service->thoi_luong_phut) ?> phút</span></span>
                        </label>
                    <?php endforeach; ?>
                    </div>
                    <div class="form-text" id="service-summary" data-counter-summary aria-live="polite">Chọn dịch vụ để xem tổng giá và thời lượng.</div>
                </fieldset>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="bat_dau_at">Giờ hẹn <span class="text-danger">*</span></label>
                <input class="form-control" id="bat_dau_at" name="bat_dau_at" type="datetime-local" step="900" value="<?= e(old('bat_dau_at')) ?>" data-shift-date required>
                <div class="form-text">Bước 15 phút. Hệ thống kiểm tra giờ hoạt động và khoảng giữ chỗ.</div>
            </div>
            <div class="col-md-6">
                <label class="form-label" for="ma_lich_lam_viec">Phân ca / kỹ thuật viên <span class="text-danger">*</span></label>
                <select class="form-select" id="ma_lich_lam_viec" name="ma_lich_lam_viec" required <?= ($shifts->isEmpty())?'disabled':'' ?> data-shift-select aria-describedby="booking-shift-hint">
                    <option value="">Chọn phân ca</option>
                    <?php foreach($shifts as $shift): ?>
                        <option value="<?= e($shift->ma_lich_lam_viec) ?>" data-shift-date="<?= e($shift->ngay_lam_viec) ?>" data-shift-start="<?= e(substr($shift->gio_bat_dau, 0, 5)) ?>" data-shift-end="<?= e(substr($shift->gio_ket_thuc, 0, 5)) ?>" <?= ((string) old('ma_lich_lam_viec') === (string) $shift->ma_lich_lam_viec)?'selected':'' ?>>
                            <?= e(\App\Support\Time::parse($shift->ngay_lam_viec.' '.$shift->gio_bat_dau, 'Asia/Ho_Chi_Minh')->format('d/m/Y H:i')) ?>–<?= e(substr($shift->gio_ket_thuc, 0, 5)) ?> · <?= e($shift->ho_ten) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text" id="booking-shift-hint" data-shift-hint aria-live="polite" aria-atomic="true">Chọn ngày, giờ và dịch vụ để xem phân ca phù hợp.</div>
            </div>
            <div class="col-12">
                <label class="form-label" for="ghi_chu">Ghi chú</label>
                <textarea class="form-control" id="ghi_chu" name="ghi_chu" rows="3" maxlength="5000"><?= e(old('ghi_chu')) ?></textarea>
            </div>
        </div>

        <div class="alert alert-light border mt-3 mb-0">
            Lượt thẻ có thể chọn sau khi tạo lịch tại màn hình chi tiết. Tạo lịch tại quầy không bắt buộc dùng thẻ.
        </div>

        <div class="d-flex flex-wrap justify-content-end gap-2 mt-4 pt-3 border-top">
            <a class="btn btn-outline-secondary" href="<?= e(route('ops.bookings')) ?>">Hủy</a>
            <button class="btn btn-primary" type="submit" data-loading-text="Đang tiếp nhận..." <?= ($shifts->isEmpty())?'disabled':'' ?>>Tiếp nhận lịch</button>
        </div>
    </form>
<?php $sections['content']=ob_get_clean(); partial($layout, get_defined_vars()); ?>
