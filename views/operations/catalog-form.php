<?php $layout='layouts.admin'; ?>

<?php $sections['title']= ($row !== null ? 'Cập nhật ' : 'Thêm mới ').$title.' — FinSpa'; ?>
<?php $sections['heading']= ($row !== null ? 'Cập nhật ' : 'Thêm mới ').$title; ?>

<?php ob_start(); ?>
    <?php partial('operations.partials.catalog-nav', ['kind' => $kind], get_defined_vars()); ?>

    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $isEdit = $row !== null;
        $rowId = $isEdit ? $row->{$pk} : null;
        $action = $isEdit
            ? route('ops.catalog.save', ['kind' => $kind, 'id' => $rowId])
            : route('ops.catalog.save', ['kind' => $kind]);
        $field = fn (string $name, mixed $default = null) => old($name, $isEdit ? ($row->{$name} ?? $default) : $default);
        $checked = fn (string $name, bool $default = true): bool => (bool) old($name, $isEdit ? (bool) ($row->{$name} ?? $default) : $default);
        $localDateTime = fn (mixed $value): string => $value
            ? \App\Support\Time::parse($value, 'UTC')->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d\TH:i')
            : '';
        $technicalEmployees = $employees->where('vai_tro', 'ky_thuat');
        $dayLabels = ['MON' => 'Thứ 2', 'TUE' => 'Thứ 3', 'WED' => 'Thứ 4', 'THU' => 'Thứ 5', 'FRI' => 'Thứ 6', 'SAT' => 'Thứ 7', 'SUN' => 'Chủ nhật'];
        $openingKey = old('khoa_ngay', $isEdit && $kind==='gio-hoat-dong' ? $row->khoa_ngay : 'MON');
        $isConcreteDate = ! array_key_exists($openingKey, $dayLabels);
        $isHolidayForm = $kind === 'gio-hoat-dong' && (! $isEdit || ($isConcreteDate && (bool) ($row->dong_cua ?? false)));
        $holidayStart = (string) old('khoa_ngay', $isEdit && $isConcreteDate ? $row->khoa_ngay : '');
        $holidayEnd = (string) old('ngay_ket_thuc', $isEdit && $isConcreteDate ? ($row->ngay_ket_thuc ?? '') : '');
        $holidayReason = (string) old('ly_do', $isEdit && $isConcreteDate ? ($row->ly_do ?? '') : '');
        $holidayMode = (string) old('holiday_mode', $isEdit ? ($holidayEnd !== '' ? 'range' : 'single') : 'range');
        $openingClosed = $checked('dong_cua', false);
        $storedWindows = $isEdit && $kind==='gio-hoat-dong' && ! $row->dong_cua ? (json_decode($row->khung_gio, true) ?: []) : [];
        $openingStartDefault = $storedWindows !== [] ? (string) ($storedWindows[0]['tu'] ?? '08:00') : '08:00';
        $openingEndDefault = $storedWindows !== [] ? (string) ($storedWindows[array_key_last($storedWindows)]['den'] ?? '21:00') : '21:00';
        $openingStart = (string) old('gio_bat_dau', $openingStartDefault);
        $openingEnd = (string) old('gio_ket_thuc', $openingEndDefault);
        $formHeading = $kind === 'gio-hoat-dong'
            ? ($isHolidayForm ? ($isEdit ? 'Cập nhật ngày nghỉ' : 'Thêm ngày nghỉ') : 'Cập nhật giờ hoạt động')
            : (($isEdit ? 'Cập nhật ' : 'Thêm mới ').mb_strtolower($title));
        $submitLabel = $kind === 'gio-hoat-dong'
            ? ($isHolidayForm ? ($isEdit ? 'Lưu thay đổi' : 'Lưu ngày nghỉ') : 'Lưu thay đổi')
            : ($isEdit ? 'Lưu thay đổi' : 'Tạo mới');
        $sections['title'] = $formHeading.' — FinSpa';
        $sections['heading'] = $formHeading;
        $storedComponents = view_list($components)->map(fn ($component) => [
            'ma_dich_vu' => $component->ma_dich_vu,
            'so_buoi' => $component->so_buoi,
        ])->all();
        $componentRows = old('thanh_phan', $storedComponents);
        if (! is_array($componentRows) || count($componentRows) === 0) {
            $componentRows = [['ma_dich_vu' => '', 'so_buoi' => 6]];
        }
        $componentMinSessions = ! empty($soldPackage) ? 1 : 6;
     ?>

    <div class="ops-page-header">
        <div>
            <?php if($kind !== 'gio-hoat-dong'): ?>
                <div class="section-kicker">Danh mục dữ liệu</div>
            <?php endif; ?>
            <h2 class="h4"><?= e($formHeading) ?></h2>
            <?php if($kind !== 'gio-hoat-dong'): ?>
                <p class="ops-note mb-0">
                    Các trường có dấu <span class="text-danger">*</span> là bắt buộc. Thời gian hiển thị theo giờ Việt Nam.
                </p>
            <?php endif; ?>
        </div>
        <a class="btn btn-outline-secondary" href="<?= e(route('ops.catalog', ['kind' => $kind])) ?>">Quay lại danh sách</a>
    </div>

    <form class="card-spa no-lift p-3 p-lg-4" method="POST" action="<?= e($action) ?>" enctype="multipart/form-data" data-submit-once>
        <?= csrf_field() ?>

        <?php if($kind !== 'gio-hoat-dong'): ?>
            <div class="form-section-heading"><span class="section-kicker">THÔNG TIN <?= e($isEdit ? 'CẬP NHẬT' : 'MỚI') ?></span><h3 class="h5 mb-1"><?= e($title) ?></h3><p class="ops-note mb-0">Kiểm tra thông tin trước khi lưu. Những trường bắt buộc được đánh dấu *.</p></div>
        <?php endif; ?>
        <?php switch($kind): case 'khach-hang': ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="ho_ten">Họ tên <span class="text-danger">*</span></label>
                        <input class="form-control" id="ho_ten" name="ho_ten" type="text" maxlength="100" value="<?= e($field('ho_ten')) ?>" required autocomplete="name">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="so_dien_thoai">Số điện thoại <span class="text-danger">*</span></label>
                        <input class="form-control" id="so_dien_thoai" name="so_dien_thoai" type="tel" maxlength="25" value="<?= e($field('so_dien_thoai')) ?>" required autocomplete="tel" inputmode="tel" placeholder="0901234567">
                        <div class="form-text">Hệ thống tự chuẩn hóa số Việt Nam 10 chữ số.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email</label>
                        <input class="form-control" id="email" name="email" type="email" maxlength="254" value="<?= e($field('email')) ?>" autocomplete="email">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label text-danger" for="di_ung">Dị ứng</label>
                        <textarea class="form-control border-danger" id="di_ung" name="di_ung" rows="3" maxlength="5000" placeholder="Ghi rõ tác nhân/thành phần khách dị ứng"><?= e($field('di_ung')) ?></textarea>
                        <div class="form-text text-danger">Thông tin này hiển thị cảnh báo đỏ ở hồ sơ khách và hóa đơn.</div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="tinh_trang_da">Tình trạng da</label>
                        <textarea class="form-control" id="tinh_trang_da" name="tinh_trang_da" rows="3" maxlength="5000"><?= e($field('tinh_trang_da')) ?></textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="ghi_chu">Ghi chú</label>
                        <textarea class="form-control" id="ghi_chu" name="ghi_chu" rows="3" maxlength="5000"><?= e($field('ghi_chu')) ?></textarea>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input type="hidden" name="dang_hoat_dong" value="0">
                            <input class="form-check-input" id="dang_hoat_dong" name="dang_hoat_dong" type="checkbox" value="1" <?= ($checked('dang_hoat_dong'))?'checked':'' ?>>
                            <label class="form-check-label" for="dang_hoat_dong">Đang hoạt động</label>
                        </div>
                        <div class="form-text">Hồ sơ ngừng hoạt động sẽ không thể đặt lịch mới.</div>
                    </div>
                </div>
                <?php break; ?>

            <?php case 'nhan-vien': ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="ho_ten">Họ tên <span class="text-danger">*</span></label>
                        <input class="form-control" id="ho_ten" name="ho_ten" type="text" maxlength="100" value="<?= e($field('ho_ten')) ?>" required autocomplete="name">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="so_dien_thoai">Số điện thoại <span class="text-danger">*</span></label>
                        <input class="form-control" id="so_dien_thoai" name="so_dien_thoai" type="tel" maxlength="25" value="<?= e($field('so_dien_thoai')) ?>" required autocomplete="tel">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="email">Email</label>
                        <input class="form-control" id="email" name="email" type="email" maxlength="254" value="<?= e($field('email')) ?>" autocomplete="email">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="ten_dang_nhap">Tên đăng nhập <span class="text-danger">*</span></label>
                        <input class="form-control" id="ten_dang_nhap" name="ten_dang_nhap" type="text" maxlength="50" value="<?= e($field('ten_dang_nhap')) ?>" required autocomplete="username">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="mat_khau">Mật khẩu tạm <?= e($isEdit ? '' : '*') ?></label>
                        <input class="form-control" id="mat_khau" name="mat_khau" type="password" minlength="10" maxlength="200" autocomplete="new-password" <?php if(! $isEdit): ?> required <?php endif; ?>>
                        <div class="form-text">
                            <?= e($isEdit ? 'Để trống nếu không đổi mật khẩu. Mật khẩu đã lưu không bao giờ hiển thị lại.' : 'Tối thiểu 10 ký tự.') ?>
                            Khi đặt mật khẩu mới, tài khoản sẽ buộc đổi ở lần đăng nhập kế tiếp.
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="vai_tro">Vai trò <span class="text-danger">*</span></label>
                        <select class="form-select" id="vai_tro" name="vai_tro" required>
                            <?php $selectedRole = $field('vai_tro', 'ky_thuat') === 'ke_toan' ? 'le_tan' : $field('vai_tro', 'ky_thuat'); ?>
                            <?php foreach(\App\Support\RoleMatrix::LABELS as $roleValue => $roleLabel): ?>
                                <option value="<?= e($roleValue) ?>" <?= ($selectedRole === $roleValue)?'selected':'' ?>><?= e($roleLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="trang_thai">Trạng thái <span class="text-danger">*</span></label>
                        <select class="form-select" id="trang_thai" name="trang_thai" required>
                            <option value="active" <?= ($field('trang_thai', 'active') === 'active')?'selected':'' ?>>Đang hoạt động</option>
                            <option value="inactive" <?= ($field('trang_thai', 'active') === 'inactive')?'selected':'' ?>>Ngừng hoạt động</option>
                        </select>
                    </div>
                </div>
                <?php break; ?>

            <?php case 'dich-vu': ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="ma_danh_muc_dich_vu">Nhóm dịch vụ <span class="text-danger">*</span></label>
                        <select class="form-select" id="ma_danh_muc_dich_vu" name="ma_danh_muc_dich_vu" required>
                            <option value="">Chọn nhóm dịch vụ</option>
                            <?php foreach($serviceCategories as $category): ?>
                                <option value="<?= e($category->ma_danh_muc_dich_vu) ?>" <?= ((string) $field('ma_danh_muc_dich_vu') === (string) $category->ma_danh_muc_dich_vu)?'selected':'' ?>>
                                    <?= e($category->ten) ?><?= e($category->dang_hoat_dong ? '' : ' (đã ngừng)') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="ma_hien_thi">Mã hiển thị</label>
                        <input class="form-control bg-light" id="ma_hien_thi" <?php if($isEdit): ?>name="ma_hien_thi"<?php endif; ?> type="text" maxlength="20" value="<?= e($isEdit ? $field('ma_hien_thi') : ($nextDisplayCode ?? '')) ?>" readonly>
                        <div class="form-text"><?= e($isEdit ? 'Mã đã cấp tự động, không thể thay đổi.' : 'Mã tự động tăng khi lưu (DV01, DV02...).') ?></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="gia_ban">Giá bán (VND) <span class="text-danger">*</span></label>
                        <input class="form-control" id="gia_ban" name="gia_ban" type="number" min="1" max="999999999999999" step="1" value="<?= e($field('gia_ban')) ?>" required inputmode="numeric">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="ten">Tên dịch vụ <span class="text-danger">*</span></label>
                        <input class="form-control" id="ten" name="ten" type="text" maxlength="150" value="<?= e($field('ten')) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="mo_ta">Mô tả</label>
                        <textarea class="form-control" id="mo_ta" name="mo_ta" rows="4" maxlength="10000"><?= e($field('mo_ta')) ?></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="thoi_luong_phut">Thời lượng (phút) <span class="text-danger">*</span></label>
                        <input class="form-control" id="thoi_luong_phut" name="thoi_luong_phut" type="number" min="1" max="65535" step="1" value="<?= e($field('thoi_luong_phut', 60)) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="khoang_cach_ngay">Giãn cách tối thiểu (ngày) <span class="text-danger">*</span></label>
                        <input class="form-control" id="khoang_cach_ngay" name="khoang_cach_ngay" type="number" min="0" max="65535" step="1" value="<?= e($field('khoang_cach_ngay', 0)) ?>" required>
                        <div class="form-text">Dùng khi khách sử dụng thẻ liệu trình cùng dịch vụ.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="hinh_anh">Ảnh dịch vụ</label>
                        <input class="form-control" id="hinh_anh" name="hinh_anh" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        <div class="form-text">JPG, PNG hoặc WebP, tối đa 5 MB.<?php if($isEdit && $row->hinh_anh): ?> Ảnh hiện tại: <?= e(basename($row->hinh_anh)) ?>.<?php endif; ?></div>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input type="hidden" name="dang_hoat_dong" value="0">
                            <input class="form-check-input" id="dang_hoat_dong" name="dang_hoat_dong" type="checkbox" value="1" <?= ($checked('dang_hoat_dong'))?'checked':'' ?>>
                            <label class="form-check-label" for="dang_hoat_dong">Đang hoạt động</label>
                        </div>
                    </div>
                </div>
                <?php break; ?>

            <?php case 'san-pham': ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="ma_danh_muc_san_pham">Nhóm mỹ phẩm <span class="text-danger">*</span></label>
                        <select class="form-select" id="ma_danh_muc_san_pham" name="ma_danh_muc_san_pham" required>
                            <option value="">Chọn nhóm mỹ phẩm</option>
                            <?php foreach($productCategories as $category): ?>
                                <option value="<?= e($category->ma_danh_muc_san_pham) ?>" <?= ((string) $field('ma_danh_muc_san_pham') === (string) $category->ma_danh_muc_san_pham)?'selected':'' ?>>
                                    <?= e($category->ten) ?><?= e($category->dang_hoat_dong ? '' : ' (đã ngừng)') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="ma_hien_thi">Mã hiển thị</label>
                        <input class="form-control bg-light" id="ma_hien_thi" <?php if($isEdit): ?>name="ma_hien_thi"<?php endif; ?> type="text" maxlength="30" value="<?= e($isEdit ? $field('ma_hien_thi') : ($nextDisplayCode ?? '')) ?>" readonly>
                        <div class="form-text"><?= e($isEdit ? 'Mã đã cấp tự động, không thể thay đổi.' : 'Mã tự động tăng khi lưu (SP01, SP02...).') ?></div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="gia_ban">Giá bán (VND) <span class="text-danger">*</span></label>
                        <input class="form-control" id="gia_ban" name="gia_ban" type="number" min="1" max="999999999999999" step="1" value="<?= e($field('gia_ban')) ?>" required inputmode="numeric">
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="ten">Tên mỹ phẩm <span class="text-danger">*</span></label>
                        <input class="form-control" id="ten" name="ten" type="text" maxlength="150" value="<?= e($field('ten')) ?>" required>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="mo_ta">Mô tả</label>
                        <textarea class="form-control" id="mo_ta" name="mo_ta" rows="4" maxlength="10000"><?= e($field('mo_ta')) ?></textarea>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="don_vi_tinh">Đơn vị tính <span class="text-danger">*</span></label>
                        <input class="form-control" id="don_vi_tinh" name="don_vi_tinh" type="text" maxlength="30" value="<?= e($field('don_vi_tinh')) ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="ton_toi_thieu">Tồn tối thiểu</label>
                        <input class="form-control" id="ton_toi_thieu" name="ton_toi_thieu" type="number" min="0" max="4294967295" step="1" value="<?= e($field('ton_toi_thieu', 5)) ?>">
                        <div class="form-text">Cảnh báo khi tồn kho bằng hoặc thấp hơn mức này.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="hinh_anh">Ảnh mỹ phẩm</label>
                        <input class="form-control" id="hinh_anh" name="hinh_anh" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        <div class="form-text">JPG, PNG hoặc WebP, tối đa 5 MB.<?php if($isEdit && $row->hinh_anh): ?> Ảnh hiện tại: <?= e(basename($row->hinh_anh)) ?>.<?php endif; ?></div>
                    </div>
                    <div class="col-md-3 d-flex align-items-center">
                        <div class="form-check">
                            <input type="hidden" name="dang_ban" value="0">
                            <input class="form-check-input" id="dang_ban" name="dang_ban" type="checkbox" value="1" <?= ($checked('dang_ban'))?'checked':'' ?>>
                            <label class="form-check-label" for="dang_ban">Đang bán</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="alert alert-light border mb-0">
                            Tồn kho không nhập tay tại đây. Mọi thay đổi tồn kho phải đi qua phiếu nhập hoặc kiểm kê tại mục <strong>Kho mỹ phẩm</strong>.
                        </div>
                    </div>
                </div>
                <?php break; ?>

            <?php case 'loai-the': ?>
                <div class="alert alert-light border">
                    <div class="fw-semibold mb-1">Giá và phiên bản gói thẻ</div>
                    <div class="small mb-0">
                        Giá bán được tính tự động bằng 80% tổng giá lẻ của các thành phần; không nhập giá tay.
                        Gói đã bán là bất biến về mã, tên, hình thức, phiên bản và thành phần. Khi cần thay đổi, hãy tạo phiên bản mới.
                        <?php if($isEdit): ?>
                            Giá hiện tại: <strong><?= e(\App\Support\SpaFormat::money($row->gia_ban)) ?></strong>.
                        <?php endif; ?>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="ma_goi">Mã gói <span class="text-danger">*</span></label>
                        <input class="form-control" id="ma_goi" name="ma_goi" type="text" maxlength="30" value="<?= e($field('ma_goi')) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="ten">Tên gói <span class="text-danger">*</span></label>
                        <input class="form-control" id="ten" name="ten" type="text" maxlength="150" value="<?= e($field('ten')) ?>" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="hinh_thuc">Hình thức <span class="text-danger">*</span></label>
                        <select class="form-select" id="hinh_thuc" name="hinh_thuc" required>
                            <option value="chuyen_biet" <?= ($field('hinh_thuc', 'chuyen_biet') === 'chuyen_biet')?'selected':'' ?>>Chuyên biệt</option>
                            <option value="combo" <?= ($field('hinh_thuc', 'chuyen_biet') === 'combo')?'selected':'' ?>>Combo</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="phien_ban">Phiên bản <span class="text-danger">*</span></label>
                        <input class="form-control" id="phien_ban" name="phien_ban" type="number" min="1" max="65535" step="1" value="<?= e($field('phien_ban', 1)) ?>" required>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input type="hidden" name="dang_ban" value="0">
                            <input class="form-check-input" id="dang_ban" name="dang_ban" type="checkbox" value="1" <?= ($checked('dang_ban'))?'checked':'' ?>>
                            <label class="form-check-label" for="dang_ban">Đang bán</label>
                        </div>
                    </div>
                </div>

                <hr class="my-4">

                <div data-repeater data-repeater-counter="1000">
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                        <div>
                            <div class="form-section-title">Thành phần gói</div>
                            <div class="ops-note">Gói chuyên biệt cần đúng 1 thành phần; combo cần từ 2 thành phần trở lên. Số buổi mỗi thành phần phải lớn hơn 5 (từ 6 buổi trở lên) và không chọn trùng dịch vụ.</div>
                        </div>
                        <button class="btn btn-outline-secondary btn-sm" type="button" data-repeater-add>Thêm dịch vụ</button>
                    </div>
                    <div class="vstack gap-2" data-repeater-items>
                        <?php foreach($componentRows as $index => $component): ?>
                            <?php $componentServiceId = data_get($component, 'ma_dich_vu'); ?>
                            <div class="repeater-row" data-repeater-row>
                                <div class="row g-2 align-items-end">
                                    <div class="col-12 col-md-7">
                                        <label class="form-label" for="component-service-<?= e($index) ?>">Dịch vụ</label>
                                        <select class="form-select" id="component-service-<?= e($index) ?>" name="thanh_phan[<?= e($index) ?>][ma_dich_vu]" required>
                                            <option value="">Chọn dịch vụ</option>
                                            <?php foreach($services as $service): ?>
                                                <option value="<?= e($service->ma_dich_vu) ?>" <?= ((string) $componentServiceId === (string) $service->ma_dich_vu)?'selected':'' ?>>
                                                    <?= e($service->ten) ?> — <?= e(\App\Support\SpaFormat::money($service->gia_ban)) ?>
                                                </option>
                                            <?php endforeach; ?>
                                            <?php if($componentServiceId && ! $services->contains('ma_dich_vu', (int) $componentServiceId)): ?>
                                                <option value="<?= e($componentServiceId) ?>" selected>Dịch vụ #<?= e($componentServiceId) ?> (đã ngừng hoạt động)</option>
                                            <?php endif; ?>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-3">
                                        <label class="form-label" for="component-count-<?= e($index) ?>">Số buổi</label>
                                        <input class="form-control" id="component-count-<?= e($index) ?>" name="thanh_phan[<?= e($index) ?>][so_buoi]" type="number" min="<?= e($componentMinSessions) ?>" max="65535" step="1" value="<?= e(data_get($component, 'so_buoi', 6)) ?>" required>
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <button class="btn btn-outline-danger w-100" type="button" data-repeater-remove>Xóa</button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <template data-repeater-template>
                        <div class="repeater-row" data-repeater-row>
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-md-7">
                                    <label class="form-label">Dịch vụ</label>
                                    <select class="form-select" name="thanh_phan[__INDEX__][ma_dich_vu]" required>
                                        <option value="">Chọn dịch vụ</option>
                                        <?php foreach($services as $service): ?>
                                            <option value="<?= e($service->ma_dich_vu) ?>"><?= e($service->ten) ?> — <?= e(\App\Support\SpaFormat::money($service->gia_ban)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-6 col-md-3">
                                    <label class="form-label">Số buổi</label>
                                    <input class="form-control" name="thanh_phan[__INDEX__][so_buoi]" type="number" min="6" max="65535" step="1" value="6" required>
                                </div>
                                <div class="col-6 col-md-2">
                                    <button class="btn btn-outline-danger w-100" type="button" data-repeater-remove>Xóa</button>
                                </div>
                            </div>
                        </div>
                    </template>
                </div>
                <?php break; ?>

            <?php case 'khuyen-mai': ?>
                <div class="row g-3">
                    <?php if($isEdit): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="ma_ap_dung">Mã khuyến mãi</label>
                            <input class="form-control bg-light" id="ma_ap_dung" name="ma_ap_dung" type="text" maxlength="30" value="<?= e($field('ma_ap_dung')) ?>" readonly>
                            <div class="form-text">Mã đã cấp tự động, không thể thay đổi.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="ten">Tên chương trình <span class="text-danger">*</span></label>
                            <input class="form-control" id="ten" name="ten" type="text" maxlength="150" value="<?= e($field('ten')) ?>" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="phan_tram_giam">Giảm giá (%) <span class="text-danger">*</span></label>
                            <input class="form-control" id="phan_tram_giam" name="phan_tram_giam" type="number" min="1" max="100" step="1" value="<?= e($field('phan_tram_giam')) ?>" required>
                        </div>
                    <?php else: ?>
                        <div class="col-md-9">
                            <label class="form-label" for="ten">Tên chương trình <span class="text-danger">*</span></label>
                            <input class="form-control" id="ten" name="ten" type="text" maxlength="150" value="<?= e($field('ten')) ?>" required>
                            <div class="form-text">Mã khuyến mãi sẽ được hệ thống tự động sinh khi lưu (dự kiến: <strong><?= e($nextDisplayCode ?? 'KM01') ?></strong>).</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="phan_tram_giam">Giảm giá (%) <span class="text-danger">*</span></label>
                            <input class="form-control" id="phan_tram_giam" name="phan_tram_giam" type="number" min="1" max="100" step="1" value="<?= e($field('phan_tram_giam')) ?>" required>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-3">
                        <label class="form-label" for="don_toi_thieu">Đơn tối thiểu (VND)</label>
                        <input class="form-control" id="don_toi_thieu" name="don_toi_thieu" type="number" min="0" max="999999999999999" step="1" value="<?= e($field('don_toi_thieu', 0)) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="giam_toi_da">Giảm tối đa (VND)</label>
                        <input class="form-control" id="giam_toi_da" name="giam_toi_da" type="number" min="0" max="999999999999999" step="1" value="<?= e($field('giam_toi_da')) ?>" placeholder="Không giới hạn">
                        <div class="form-text">Để trống nếu không giới hạn.</div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="pham_vi">Phạm vi áp dụng</label>
                        <select class="form-select" id="pham_vi" name="pham_vi">
                            <option value="tat_ca" <?= ($field('pham_vi', 'tat_ca') === 'tat_ca')?'selected':'' ?>>Tất cả</option>
                            <option value="dich_vu" <?= ($field('pham_vi', 'tat_ca') === 'dich_vu')?'selected':'' ?>>Dịch vụ</option>
                            <option value="san_pham" <?= ($field('pham_vi', 'tat_ca') === 'san_pham')?'selected':'' ?>>Sản phẩm</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="gioi_han_luot">Giới hạn lượt</label>
                        <input class="form-control" id="gioi_han_luot" name="gioi_han_luot" type="number" min="1" max="4294967295" step="1" value="<?= e($field('gioi_han_luot')) ?>" placeholder="Không giới hạn">
                        <div class="form-text">Để trống nếu không giới hạn số lượt.</div>
                    </div>
                    <?php if($isEdit): ?>
                        <div class="col-md-3">
                            <label class="form-label" for="so_luot_da_dung">Lượt đã dùng</label>
                            <input class="form-control" id="so_luot_da_dung" type="number" value="<?= e((int) $row->so_luot_da_dung) ?>" readonly disabled>
                            <div class="form-text">Chỉ hiển thị, hệ thống tự cập nhật.</div>
                        </div>
                    <?php endif; ?>
                    <div class="col-md-6">
                        <label class="form-label" for="bat_dau_at">Bắt đầu <span class="text-danger">*</span></label>
                        <input class="form-control" id="bat_dau_at" name="bat_dau_at" type="datetime-local" step="900" value="<?= e(old('bat_dau_at', $isEdit ? $localDateTime($row->bat_dau_at) : '')) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="ket_thuc_at">Kết thúc <span class="text-danger">*</span></label>
                        <input class="form-control" id="ket_thuc_at" name="ket_thuc_at" type="datetime-local" step="900" value="<?= e(old('ket_thuc_at', $isEdit ? $localDateTime($row->ket_thuc_at) : '')) ?>" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="hinh_anh">Hình ảnh khuyến mãi</label>
                        <input class="form-control" id="hinh_anh" name="hinh_anh" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                        <div class="form-text">JPG, PNG hoặc WebP, tối đa 5 MB. Ảnh được hiển thị dạng popup khi khách truy cập trang chủ trong thời gian áp dụng.<?php if($isEdit && !empty($row->hinh_anh)): ?> Ảnh hiện tại: <?= e(basename($row->hinh_anh)) ?>.<?php endif; ?></div>
                        <?php if($isEdit && !empty($row->hinh_anh)): ?>
                            <div class="mt-2 d-flex align-items-center gap-3">
                                <img src="<?= e(asset('storage/'.$row->hinh_anh)) ?>" alt="<?= e($row->ten) ?>" class="rounded border" style="width: 84px; height: 84px; object-fit: cover;">
                                <div class="form-check">
                                    <input class="form-check-input" id="xoa_hinh_anh" name="xoa_hinh_anh" type="checkbox" value="1">
                                    <label class="form-check-label small" for="xoa_hinh_anh">Xóa ảnh hiện tại</label>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input type="hidden" name="dang_ap_dung" value="0">
                            <input class="form-check-input" id="dang_ap_dung" name="dang_ap_dung" type="checkbox" value="1" <?= ($checked('dang_ap_dung'))?'checked':'' ?>>
                            <label class="form-check-label" for="dang_ap_dung">Đang áp dụng</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-text">Nhập ngày giờ theo giờ Việt Nam.</div>
                    </div>
                </div>
                <?php break; ?>

            <?php case 'gio-hoat-dong': ?>
                <?php if($isHolidayForm): ?>
                    <div data-holiday-form>
                        <input type="hidden" name="dong_cua" value="1">
                        <input type="hidden" name="khung_gio" value="[]">
                        <div class="vstack gap-3">
                            <div>
                                <span class="form-label d-block">Hình thức nghỉ</span>
                                <div class="vstack gap-2">
                                    <div class="form-check">
                                        <input class="form-check-input" id="holiday-mode-single" name="holiday_mode" type="radio" value="single" data-holiday-mode <?= $holidayMode === 'single' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="holiday-mode-single">Nghỉ một ngày</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" id="holiday-mode-range" name="holiday_mode" type="radio" value="range" data-holiday-mode <?= $holidayMode !== 'single' ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="holiday-mode-range">Nghỉ theo khoảng thời gian</label>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <label class="form-label" for="holiday-start" data-holiday-start-label><?= e($holidayMode === 'single' ? 'Ngày nghỉ' : 'Ngày bắt đầu') ?> <span class="text-danger">*</span></label>
                                <input class="form-control" id="holiday-start" name="khoa_ngay" type="date" value="<?= e($holidayStart) ?>" data-holiday-start required>
                            </div>

                            <div data-holiday-end-wrap <?= $holidayMode === 'single' ? 'hidden' : '' ?>>
                                <label class="form-label" for="holiday-end">Ngày kết thúc <span class="text-danger">*</span></label>
                                <input class="form-control" id="holiday-end" name="ngay_ket_thuc" type="date" value="<?= e($holidayEnd) ?>" min="<?= e($holidayStart) ?>" data-holiday-end <?= $holidayMode === 'single' ? 'disabled' : 'required' ?>>
                            </div>

                            <div>
                                <label class="form-label" for="holiday-reason">Lý do nghỉ</label>
                                <textarea class="form-control" id="holiday-reason" name="ly_do" rows="3" maxlength="255" placeholder="Nhập lý do nghỉ..."><?= e($holidayReason) ?></textarea>
                            </div>
                        </div>
                    </div>
                <?php else: ?>
                    <div data-opening-form>
                        <div class="mb-4 pb-3 border-bottom">
                            <h3 class="h6 fw-semibold mb-3">Thông tin cập nhật</h3>
                            <?php if($isConcreteDate): ?>
                                <div class="mb-3">
                                    <label class="form-label" for="opening-date">Ngày áp dụng <span class="text-danger">*</span></label>
                                    <input class="form-control" id="opening-date" name="khoa_ngay" type="date" value="<?= e($openingKey) ?>" required>
                                </div>
                            <?php else: ?>
                                <div class="mb-3">
                                    <label class="form-label" for="opening-day">Thứ áp dụng <span class="text-danger">*</span></label>
                                    <select class="form-select" id="opening-day" name="khoa_ngay" data-opening-day required>
                                        <?php foreach($dayLabels as $dayKey => $dayLabel): ?>
                                            <option value="<?= e($dayKey) ?>" <?= ($openingKey === $dayKey)?'selected':'' ?>><?= e($dayLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            <?php endif; ?>
                            <div class="form-check">
                                <input type="hidden" name="dong_cua" value="0">
                                <input class="form-check-input" id="dong_cua" name="dong_cua" type="checkbox" value="1" data-opening-closed <?= ($openingClosed)?'checked':'' ?>>
                                <label class="form-check-label" for="dong_cua">Đóng cửa cả ngày</label>
                            </div>
                        </div>

                        <div>
                            <div class="form-section-title mb-3">Khung giờ hoạt động</div>
                            <div class="row g-3">
                                <div class="col-12 col-sm-6">
                                    <label class="form-label" for="opening-start">Mở cửa từ</label>
                                    <input class="form-control" id="opening-start" name="gio_bat_dau" type="time" step="900" value="<?= e($openingStart) ?>" data-opening-window required <?= $openingClosed ? 'disabled' : '' ?>>
                                </div>
                                <div class="col-12 col-sm-6">
                                    <label class="form-label" for="opening-end">Đóng cửa lúc</label>
                                    <input class="form-control" id="opening-end" name="gio_ket_thuc" type="time" step="900" value="<?= e($openingEnd) ?>" data-opening-window required <?= $openingClosed ? 'disabled' : '' ?>>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                <?php break; ?>

            <?php case 'ca-lam-viec': ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label" for="ten">Tên mẫu ca <span class="text-danger">*</span></label>
                        <input class="form-control" id="ten" name="ten" type="text" maxlength="50" value="<?= e($field('ten')) ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="gio_bat_dau">Bắt đầu <span class="text-danger">*</span></label>
                        <input class="form-control" id="gio_bat_dau" name="gio_bat_dau" type="time" step="900" value="<?= e(substr((string) $field('gio_bat_dau'), 0, 5)) ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="gio_ket_thuc">Kết thúc <span class="text-danger">*</span></label>
                        <input class="form-control" id="gio_ket_thuc" name="gio_ket_thuc" type="time" step="900" value="<?= e(substr((string) $field('gio_ket_thuc'), 0, 5)) ?>" required>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <div class="form-check mb-2">
                            <input type="hidden" name="dang_hoat_dong" value="0">
                            <input class="form-check-input" id="dang_hoat_dong" name="dang_hoat_dong" type="checkbox" value="1" <?= ($checked('dang_hoat_dong'))?'checked':'' ?>>
                            <label class="form-check-label" for="dang_hoat_dong">Đang dùng</label>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="form-text">Ca không được qua nửa đêm. Giờ kết thúc phải sau giờ bắt đầu.</div>
                    </div>
                </div>
                <?php break; ?>

            <?php case 'lich-lam-viec': ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label" for="ma_nhan_vien">Kỹ thuật viên <span class="text-danger">*</span></label>
                        <select class="form-select" id="ma_nhan_vien" name="ma_nhan_vien" required>
                            <option value="">Chọn kỹ thuật viên</option>
                            <?php $selectedShiftEmp = (string) $field('ma_nhan_vien'); ?>
                            <?php foreach($technicalEmployees as $employee): ?>
                                <option
                                    value="<?= e($employee->ma_nhan_vien) ?>"
                                    <?= ($selectedShiftEmp === (string) $employee->ma_nhan_vien)?'selected':'' ?>
                                ><?= e($employee->ho_ten) ?></option>
                            <?php endforeach; ?>
                            <?php if($isEdit && ! $technicalEmployees->contains('ma_nhan_vien', (int) $row->ma_nhan_vien)): ?>
                                <option value="<?= e($row->ma_nhan_vien) ?>" selected>Nhân viên #<?= e($row->ma_nhan_vien) ?> (không còn hoạt động)</option>
                            <?php endif; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="ma_ca_lam_viec">Mẫu ca <span class="text-danger">*</span></label>
                        <select class="form-select" id="ma_ca_lam_viec" name="ma_ca_lam_viec" required>
                            <option value="">Chọn mẫu ca</option>
                            <?php foreach($templates as $template): ?>
                                <option value="<?= e($template->ma_ca_lam_viec) ?>" <?= ((string) $field('ma_ca_lam_viec') === (string) $template->ma_ca_lam_viec)?'selected':'' ?>>
                                    <?= e($template->ten) ?> (<?= e(substr($template->gio_bat_dau, 0, 5)) ?>–<?= e(substr($template->gio_ket_thuc, 0, 5)) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="ngay_lam_viec">Ngày làm việc <span class="text-danger">*</span></label>
                        <?php if($isEdit): ?>
                            <input class="form-control" id="ngay_lam_viec" name="ngay_lam_viec" type="date" value="<?= e($field('ngay_lam_viec')) ?>" required>
                        <?php else: ?>
                            <?php
                                $shiftDatesOld = old('ngay_lam_viec', '');
                                if (is_array($shiftDatesOld)) {
                                    $shiftDatesOld = implode(',', array_map('strval', $shiftDatesOld));
                                } else {
                                    $shiftDatesOld = (string) $shiftDatesOld;
                                }
                            ?>
                            <input class="form-control" id="ngay_lam_viec" name="ngay_lam_viec" type="text" value="<?= e($shiftDatesOld) ?>" placeholder="Chọn một hoặc nhiều ngày" data-multi-date-picker autocomplete="off" required>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="trang_thai">Trạng thái <span class="text-danger">*</span></label>
                        <select class="form-select" id="trang_thai" name="trang_thai" required>
                            <option value="working" <?= ($field('trang_thai', 'working') === 'working')?'selected':'' ?>>Làm việc</option>
                            <option value="off" <?= ($field('trang_thai', 'working') === 'off')?'selected':'' ?>>Nghỉ</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="gio_bat_dau">Giờ bắt đầu riêng</label>
                        <input class="form-control" id="gio_bat_dau" name="gio_bat_dau" type="time" step="900" value="<?= e(old('gio_bat_dau', $isEdit ? substr($row->gio_bat_dau, 0, 5) : '')) ?>">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label" for="gio_ket_thuc">Giờ kết thúc riêng</label>
                        <input class="form-control" id="gio_ket_thuc" name="gio_ket_thuc" type="time" step="900" value="<?= e(old('gio_ket_thuc', $isEdit ? substr($row->gio_ket_thuc, 0, 5) : '')) ?>">
                    </div>
                    <div class="col-12">
                        <div class="form-text">
                            <?php if(! $isEdit): ?>
                                Có thể chọn một hoặc nhiều ngày trên lịch (nhấn lại ngày đã chọn để bỏ chọn, nhấn Xong để xác nhận).
                            <?php endif; ?>
                            Chỉ phân ca cho kỹ thuật viên đang hoạt động. Hai ô giờ riêng là tùy chọn: khi tạo mới, để trống cả hai để lấy giờ từ mẫu ca; khi sửa, để trống để giữ giờ hiện tại.
                            Hệ thống chặn phân ca giao nhau.
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="alert alert-light border mb-0 small">
                            Mẫu ca và giờ riêng của phân ca <strong>không mở rộng giờ hoạt động</strong> của spa. Lịch hẹn chỉ được đặt khi nằm trong khung đã cấu hình tại
                            <a href="<?= e(route('ops.catalog', ['kind' => 'gio-hoat-dong'])) ?>">Giờ hoạt động</a>
                            và đồng thời trong ca làm việc đã phân; cần kiểm tra cả hai khi muốn phục vụ tới 22:00. Giờ mẫu được quản lý tại
                            <a href="<?= e(route('ops.catalog', ['kind' => 'ca-lam-viec'])) ?>">Mẫu ca</a>.
                        </div>
                    </div>
                </div>
                <?php break; ?>

            <?php default: ?>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label" for="ten">Tên nhóm <span class="text-danger">*</span></label>
                        <input class="form-control" id="ten" name="ten" type="text" maxlength="100" value="<?= e($field('ten')) ?>" required>
                    </div>
                    <div class="col-12">
                        <div class="form-check">
                            <input type="hidden" name="dang_hoat_dong" value="0">
                            <input class="form-check-input" id="dang_hoat_dong" name="dang_hoat_dong" type="checkbox" value="1" <?= ($checked('dang_hoat_dong'))?'checked':'' ?>>
                            <label class="form-check-label" for="dang_hoat_dong">Đang hoạt động</label>
                        </div>
                    </div>
                </div>
        <?php endswitch; ?>

        <div class="d-flex flex-wrap justify-content-end gap-2 mt-4 pt-3 border-top">
            <a class="btn btn-outline-secondary" href="<?= e(route('ops.catalog', ['kind' => $kind])) ?>">Hủy</a>
            <button class="btn btn-primary" type="submit" data-loading-text="Đang lưu..."><?= e($submitLabel) ?></button>
        </div>
    </form>
<?php $sections['content']=ob_get_clean(); partial($layout, get_defined_vars()); ?>
