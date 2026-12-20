<?php $layout='layouts.admin'; ?>

<?php $sections['title']= 'Sửa lịch hẹn '.$a->ma_tra_cuu.' — FinSpa'; ?>
<?php $sections['heading']= 'Sửa lịch hẹn'; ?>

<?php ob_start(); ?>
    <?php
        $statuses = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'in_progress' => 'Đang phục vụ', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy', 'no_show' => 'Không đến'];
        $badges = ['pending' => 'text-bg-warning', 'confirmed' => 'text-bg-info', 'in_progress' => 'text-bg-primary', 'completed' => 'text-bg-success', 'cancelled' => 'text-bg-danger', 'no_show' => 'text-bg-secondary'];
        $isConfirmed = $a->trang_thai === 'confirmed';
        $currentHeldId = ($usage && $usage->trang_thai === 'held') ? (string) $usage->ma_chi_tiet_the : '';
        $selectedService = (string) old('ma_dich_vu', $a->ma_dich_vu);
        $selectedShift = (string) old('ma_lich_lam_viec', $a->ma_lich_lam_viec ?? '');
        $selectedBenefit = (string) old('ma_chi_tiet_the', $currentHeldId);
        $appointmentLocal = \App\Support\Time::parse($a->bat_dau_at, 'UTC')->setTimezone('Asia/Ho_Chi_Minh');
        $selectedStart = old('bat_dau_at', $appointmentLocal->format('Y-m-d\TH:i'));
        $currentServiceActive = $services->contains('ma_dich_vu', (int) $service->ma_dich_vu);
    ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Lịch hẹn #<?= e($a->ma_lich_hen) ?></div>
            <h2 class="h4 mb-1"><?= e($a->ma_tra_cuu) ?></h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge <?= e($badges[$a->trang_thai] ?? 'text-bg-light') ?>"><?= e($statuses[$a->trang_thai] ?? $a->trang_thai) ?></span>
                <span class="small text-secondary"><?= e($customer->ho_ten) ?> · <?= e($customer->so_dien_thoai) ?> · <?= e(\App\Support\SpaFormat::status($a->nguon)) ?></span>
            </div>
        </div>
        <a class="btn btn-outline-secondary" href="<?= e(route('ops.booking', ['id' => $a->ma_lich_hen])) ?>">Quay lại chi tiết lịch</a>
    </div>

    <?php if(!empty($customer->di_ung)): ?>
        <div class="alert alert-danger" role="alert"><strong>CẢNH BÁO DỊ ỨNG:</strong> <?= e($customer->di_ung) ?></div>
    <?php endif; ?>

    <?php if($groupMembers->count() > 1): ?>
        <div class="alert alert-info" role="status">
            <div class="fw-semibold mb-1">Lịch này thuộc lượt đặt nhiều dịch vụ (<?= e($groupMembers->count()) ?> dịch vụ)</div>
            <p class="small mb-2">Thay đổi ở biểu mẫu này chỉ áp dụng cho dịch vụ đang mở. Nếu đổi thời gian hoặc thời lượng, vui lòng kiểm tra các dịch vụ còn lại trong cùng lượt để tránh trùng giờ khách:</p>
            <ul class="small mb-0 ps-3">
                <?php foreach($groupMembers as $member): ?>
                    <li>
                        <?php if((int) $member->ma_lich_hen === (int) $a->ma_lich_hen): ?>
                            <strong><?= e($member->ten_dich_vu) ?></strong> — <?= e(\App\Support\SpaFormat::time($member->bat_dau_at)) ?> (đang sửa)
                        <?php else: ?>
                            <a href="<?= e(route('ops.booking', ['id' => $member->ma_lich_hen])) ?>"><?= e($member->ten_dich_vu) ?></a> — <?= e(\App\Support\SpaFormat::time($member->bat_dau_at)) ?> (<?= e($statuses[$member->trang_thai] ?? $member->trang_thai) ?>)
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form
        class="card-spa no-lift p-3 p-lg-4"
        method="POST"
        action="<?= e(route('ops.booking.update', ['id' => $a->ma_lich_hen])) ?>"
        data-submit-once
        data-shift-filter
        data-booking-edit-form
        data-booking-status="<?= e($a->trang_thai) ?>"
        data-held-benefit-id="<?= e($currentHeldId) ?>"
        data-held-service-id="<?= e($currentHeldId ? (string) $a->ma_dich_vu : '') ?>"
    >
        <?= csrf_field() ?>

        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label" for="edit-service">Dịch vụ <span class="text-danger">*</span></label>
                <select class="form-select" id="edit-service" name="ma_dich_vu" required data-shift-service data-service-select data-service-summary="#edit-service-summary">
                    <?php if(! $currentServiceActive): ?>
                        <option value="<?= e($service->ma_dich_vu) ?>" disabled <?= ($selectedService === (string) $service->ma_dich_vu) ? 'selected' : '' ?>>
                            <?= e($service->ten) ?> (đã ngừng hoạt động — vui lòng chọn dịch vụ khác)
                        </option>
                    <?php endif; ?>
                    <?php foreach($services as $item): ?>
                        <option
                            value="<?= e($item->ma_dich_vu) ?>"
                            data-price="<?= e((int) $item->gia_ban) ?>"
                            data-duration="<?= e((int) $item->thoi_luong_phut) ?>"
                            <?= ($selectedService === (string) $item->ma_dich_vu) ? 'selected' : '' ?>
                        >
                            <?= e($item->ten) ?> — <?= e(\App\Support\SpaFormat::money($item->gia_ban)) ?> · <?= e($item->thoi_luong_phut) ?> phút
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text" id="edit-service-summary" aria-live="polite">
                    Giá niêm yết: <?= e(\App\Support\SpaFormat::money($service->gia_ban)) ?> · Thời lượng: <?= e($service->thoi_luong_phut) ?> phút
                </div>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="edit-start">Giờ hẹn (giờ Việt Nam) <span class="text-danger">*</span></label>
                <input
                    class="form-control"
                    id="edit-start"
                    name="bat_dau_at"
                    type="datetime-local"
                    step="<?= $a->ma_nhom_dat !== null ? 60 : 900 ?>"
                    value="<?= e($selectedStart) ?>"
                    data-shift-date
                    required
                >
                <div class="form-text">Bước 15 phút (tối đa 30 ngày tới). Hệ thống kiểm tra giờ mở cửa, công suất và trùng lịch.</div>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="edit-shift">
                    Phân ca / kỹ thuật viên
                    <?php if($isConfirmed): ?>
                        <span class="text-danger">*</span>
                    <?php else: ?>
                        <span class="text-secondary fw-normal">(tùy chọn — chọn để xác nhận luôn)</span>
                    <?php endif; ?>
                </label>
                <select class="form-select" id="edit-shift" name="ma_lich_lam_viec" <?= $isConfirmed ? 'required' : '' ?> data-shift-select aria-describedby="edit-shift-hint">
                    <option value=""><?= e($isConfirmed ? 'Chọn phân ca' : 'Giữ trạng thái chờ xác nhận (chưa phân ca)') ?></option>
                    <?php foreach($shifts as $shift): ?>
                        <option
                            value="<?= e($shift->ma_lich_lam_viec) ?>"
                            data-shift-date="<?= e($shift->ngay_lam_viec) ?>"
                            data-shift-start="<?= e(substr($shift->gio_bat_dau, 0, 5)) ?>"
                            data-shift-end="<?= e(substr($shift->gio_ket_thuc, 0, 5)) ?>"
                            <?= ($selectedShift === (string) $shift->ma_lich_lam_viec) ? 'selected' : '' ?>
                        >
                            <?= e(\App\Support\Time::parse($shift->ngay_lam_viec.' '.$shift->gio_bat_dau, 'Asia/Ho_Chi_Minh')->format('d/m/Y H:i')) ?>–<?= e(substr($shift->gio_ket_thuc, 0, 5)) ?> · <?= e($shift->ho_ten) ?>
                        </option>
                    <?php endforeach; ?>
                    <?php if($selectedShift !== '' && ! $shifts->contains('ma_lich_lam_viec', (int) $selectedShift)): ?>
                        <option value="<?= e($selectedShift) ?>" selected data-shift-historical data-shift-date="<?= e($appointmentLocal->format('Y-m-d')) ?>" data-shift-start="<?= e($appointmentLocal->format('H:i')) ?>">
                            Phân ca hiện tại #<?= e($selectedShift) ?> (ngoài danh sách khả dụng)
                        </option>
                    <?php endif; ?>
                </select>
                <div class="form-text" id="edit-shift-hint" data-shift-hint aria-live="polite" aria-atomic="true">Chọn dịch vụ và giờ hẹn để xem phân ca phù hợp.</div>
            </div>

            <div class="col-md-6">
                <label class="form-label" for="edit-benefit">Dùng lượt thẻ</label>
                <select class="form-select" id="edit-benefit" name="ma_chi_tiet_the" data-booking-edit-benefit aria-describedby="edit-benefit-hint">
                    <option value="" <?= ($selectedBenefit === '') ? 'selected' : '' ?>>Không dùng thẻ — trả tiền tại quầy</option>
                    <?php foreach($benefits as $benefit): ?>
                        <option
                            value="<?= e($benefit->ma_chi_tiet_the) ?>"
                            data-service-id="<?= e($benefit->ma_dich_vu) ?>"
                            <?= ($selectedBenefit === (string) $benefit->ma_chi_tiet_the) ? 'selected' : '' ?>
                        >
                            <?= e($benefit->ten_dich_vu) ?> · thẻ <?= e($benefit->ma_the) ?> · còn <?= e(max(0, (int) $benefit->so_luot_con_lai - (int) $benefit->held)) ?> khả dụng · hết hạn <?= e(\App\Support\SpaFormat::time($benefit->het_han_at)) ?><?= e((string) $benefit->ma_chi_tiet_the === $currentHeldId ? ' (đang giữ)' : '') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="form-text" id="edit-benefit-hint" data-booking-edit-benefit-hint aria-live="polite">
                    <?php if(! $isConfirmed && $selectedShift === ''): ?>
                        Chọn phân ca để xác nhận và áp dụng lượt thẻ; nếu để trống phân ca, lịch sẽ giữ trạng thái chờ xác nhận.
                    <?php elseif($currentHeldId !== ''): ?>
                        Lượt thẻ đang giữ cho lịch này được chọn sẵn. Nếu đổi sang dịch vụ khác, lượt thẻ cũ sẽ được giải phóng.
                    <?php else: ?>
                        Có thể chọn lượt thẻ phù hợp với dịch vụ đã chọn hoặc để trống để trả tiền tại quầy.
                    <?php endif; ?>
                </div>
            </div>

            <div class="col-12">
                <label class="form-label" for="edit-note">Ghi chú</label>
                <textarea class="form-control" id="edit-note" name="ghi_chu" rows="3" maxlength="5000"><?= e(old('ghi_chu', $a->ghi_chu ?? '')) ?></textarea>
            </div>
        </div>

        <div class="d-flex flex-wrap justify-content-end gap-2 mt-4 pt-3 border-top">
            <a class="btn btn-outline-secondary" href="<?= e(route('ops.booking', ['id' => $a->ma_lich_hen])) ?>">Hủy</a>
            <button class="btn btn-primary" type="submit" data-loading-text="Đang lưu...">Lưu thay đổi</button>
        </div>
    </form>
<?php $sections['content']=ob_get_clean(); partial($layout, get_defined_vars()); ?>
