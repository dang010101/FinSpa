<?php $layout = 'layouts.admin'; ?>

<?php $sections['title'] = $title . ' — FinSpa'; ?>
<?php $sections['heading'] = $title; ?>

<?php ob_start(); ?>
<?php partial('operations.partials.catalog-nav', ['kind' => $kind], get_defined_vars()); ?>

<?php
$policy = (new \App\Policies\OperationsPolicy());
$user = auth()->user();
$canWrite = $policy->allows($user, $kind === 'khach-hang' ? 'customer.write' : 'catalog.write', $kind);
$employeeNames = $employees->pluck('ho_ten', 'ma_nhan_vien');
$templateNames = $templates->pluck('ten', 'ma_ca_lam_viec');
$serviceNames = $services->pluck('ten', 'ma_dich_vu');
$serviceCategoryNames = $serviceCategories->pluck('ten', 'ma_danh_muc_dich_vu');
$productCategoryNames = $productCategories->pluck('ten', 'ma_danh_muc_san_pham');
$dayLabels = ['MON' => 'Thứ 2', 'TUE' => 'Thứ 3', 'WED' => 'Thứ 4', 'THU' => 'Thứ 5', 'FRI' => 'Thứ 6', 'SAT' => 'Thứ 7', 'SUN' => 'Chủ nhật'];
$searchPlaceholder = match ($kind) {
    'khach-hang', 'nhan-vien' => 'Tìm theo họ tên',
    'gio-hoat-dong' => 'Tìm theo thứ hoặc ngày',
    'lich-lam-viec' => 'Mã hoặc họ tên nhân viên',
    default => 'Tìm theo tên',
};
$columnCount = match ($kind) {
    'khach-hang', 'khuyen-mai' => 6,
    'nhan-vien' => 6,
    'dich-vu', 'san-pham', 'loai-the', 'lich-lam-viec' => 7,
    'gio-hoat-dong' => 4,
    'ca-lam-viec' => 5,
    'danh-muc-dich-vu', 'danh-muc-san-pham' => 4,
    default => 5,
};
$formatWindow = fn(array $window): string => $window['tu'] . '–' . $window['den'];
?>

<?php if ($kind === 'gio-hoat-dong'): ?>
    <?php
    $formatHolidayRange = static function (object $holiday): string {
        $start = \App\Support\Time::parse($holiday->khoa_ngay, 'Asia/Ho_Chi_Minh');
        if (empty($holiday->ngay_ket_thuc) || $holiday->ngay_ket_thuc === $holiday->khoa_ngay) {
            return $start->format('d/m/Y');
        }
        $end = \App\Support\Time::parse($holiday->ngay_ket_thuc, 'Asia/Ho_Chi_Minh');
        if ($start->format('Y') === $end->format('Y')) {
            return $start->format('d/m') . '–' . $end->format('d/m/Y');
        }

        return $start->format('d/m/Y') . '–' . $end->format('d/m/Y');
    };
    ?>
    <div class="ops-page-header mb-3">
        <div>
            <h2 class="h4 mb-0">Giờ hoạt động</h2>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-lg-3">
            <div class="card-spa no-lift p-3 h-100">
                <div class="small text-secondary mb-1">Ngày mở cửa</div>
                <div class="h3 fw-bold mb-0"><?= e($openDayCount ?? 0) ?></div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-3">
            <div class="card-spa no-lift p-3 h-100">
                <div class="small text-secondary mb-1">Ngày nghỉ</div>
                <div class="h3 fw-bold mb-0"><?= e($holidayCount ?? 0) ?></div>
            </div>
        </div>
    </div>

    <div class="card-spa no-lift overflow-hidden mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 px-lg-4 py-3 border-bottom">
            <h3 class="h5 mb-0">Giờ hoạt động định kỳ</h3>
            <span class="badge rounded-pill text-bg-light border"><?= e($openDayCount ?? 0) ?> ngày/tuần</span>
        </div>
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <thead>
                    <tr>
                        <th>Ngày</th>
                        <th>Khung giờ hoạt động</th>
                        <th>Trạng thái</th>
                        <th class="text-end"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach (($regularHours ?? []) as $row): ?>
                        <?php
                        $openingWindows = $row->dong_cua ? [] : (json_decode($row->khung_gio, true) ?: []);
                        $isOpen = ! $row->dong_cua && count($openingWindows) > 0;
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= e($dayLabels[$row->khoa_ngay] ?? $row->khoa_ngay) ?></td>
                            <td><?= e($isOpen ? view_list($openingWindows)->map($formatWindow)->implode(' · ') : 'Đóng cửa') ?></td>
                            <td>
                                <span class="badge <?= e($isOpen ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= e($isOpen ? 'Mở cửa' : 'Đóng cửa') ?></span>
                            </td>
                            <td class="text-end">
                                <?php if ($canWrite): ?>
                                    <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_gio_hoat_dong])) ?>">Sửa</a>
                                <?php else: ?>
                                    <span class="small text-secondary">Chỉ xem</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card-spa no-lift overflow-hidden">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 px-lg-4 py-3 border-bottom">
            <h3 class="h5 mb-0">Ngày nghỉ</h3>
            <?php if ($canWrite): ?>
                <a class="btn btn-primary btn-sm" href="<?= e(route('ops.catalog.create', ['kind' => $kind])) ?>">+ Thêm ngày nghỉ</a>
            <?php endif; ?>
        </div>
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <thead>
                    <tr>
                        <th>Thời gian nghỉ</th>
                        <th>Lý do</th>
                        <th class="text-end">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($holidays)): ?>
                        <tr>
                            <td colspan="3">
                                <div class="ops-empty">
                                    Chưa có ngày nghỉ nào được thiết lập.
                                    <?php if ($canWrite): ?>
                                        <a href="<?= e(route('ops.catalog.create', ['kind' => $kind])) ?>">Thêm ngày nghỉ đầu tiên</a>.
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($holidays as $holiday): ?>
                            <?php $holidayRangeLabel = $formatHolidayRange($holiday); ?>
                            <tr>
                                <td class="fw-semibold nowrap"><?= e($holidayRangeLabel) ?></td>
                                <td><?= e($holiday->ly_do ?: '—') ?></td>
                                <td class="text-end">
                                    <?php if ($canWrite): ?>
                                        <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                            <a class="btn btn-link btn-sm text-decoration-none px-1" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $holiday->ma_gio_hoat_dong])) ?>">Sửa</a>
                                            <span class="text-secondary" aria-hidden="true">·</span>
                                            <form class="d-inline" method="POST" action="<?= e(route('ops.catalog.delete', ['kind' => $kind, 'id' => $holiday->ma_gio_hoat_dong])) ?>" data-confirm="Xác nhận xóa ngày nghỉ <?= e($holidayRangeLabel) ?>?" data-confirm-title="Xóa ngày nghỉ" data-confirm-context="<?= e($holidayRangeLabel) ?>">
                                                <?= csrf_field() ?>
                                                <button class="btn btn-link btn-sm text-danger text-decoration-none px-1" type="submit">Xóa</button>
                                            </form>
                                        </div>
                                    <?php else: ?>
                                        <span class="small text-secondary">Chỉ xem</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php else: ?>
    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Danh mục dữ liệu</div>
            <h2 class="h4"><?= e($title) ?></h2>
            <p class="ops-note mb-0">
                <?= in_array($kind, \App\Services\Spa\CatalogService::DELETABLE, true) ? 'Thêm, sửa hoặc xóa bản ghi chưa sử dụng. Bản ghi đã liên kết dữ liệu được giữ lại để đối chiếu; có thể chuyển sang trạng thái ngừng hoạt động.' : 'Tra cứu và cập nhật thông tin. Với danh mục ngừng sử dụng, hãy chuyển sang trạng thái ngừng hoạt động.' ?>
            </p>
        </div>
        <?php if ($canWrite): ?>
            <a class="btn btn-primary" href="<?= e(route('ops.catalog.create', ['kind' => $kind])) ?>">Thêm mới</a>
        <?php endif; ?>
    </div>

    <div class="filter-bar mb-3">
        <form class="row g-2 align-items-end" method="GET" action="<?= e(route('ops.catalog', ['kind' => $kind])) ?>">
            <?php if ($kind === 'lich-lam-viec'): ?>
                <div class="col-12 col-md-4">
                    <label class="form-label" for="catalog-q">Tìm kiếm</label>
                    <input class="form-control" id="catalog-q" name="q" type="search" maxlength="100" value="<?= e(request('q')) ?>" placeholder="<?= e($searchPlaceholder) ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label" for="shift-template">Mẫu ca</label>
                    <select class="form-select" id="shift-template" name="ma_ca_lam_viec">
                        <option value="">Tất cả mẫu ca</option>
                        <?php foreach ($templates as $template): ?>
                            <option value="<?= e($template->ma_ca_lam_viec) ?>" <?= ((string) request('ma_ca_lam_viec') === (string) $template->ma_ca_lam_viec) ? 'selected' : '' ?>><?= e($template->ten) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label" for="shift-date">Ngày</label>
                    <input class="form-control" id="shift-date" name="ngay" type="date" value="<?= e(request('ngay')) ?>">
                </div>
                <div class="col-12 col-md-3 d-flex gap-2">
                    <button class="btn btn-primary flex-grow-1" type="submit">Lọc</button>
                    <a class="btn btn-outline-secondary" href="<?= e(route('ops.catalog', ['kind' => $kind])) ?>">Xóa lọc</a>
                </div>
            <?php else: ?>
                <div class="col-12 col-md-6 col-lg-4">
                    <label class="form-label" for="catalog-q">Tìm kiếm</label>
                    <input class="form-control" id="catalog-q" name="q" type="search" maxlength="100" value="<?= e(request('q')) ?>" placeholder="<?= e($searchPlaceholder) ?>">
                </div>
                <div class="col-auto d-flex gap-2">
                    <button class="btn btn-primary" type="submit">Lọc</button>
                    <a class="btn btn-outline-secondary" href="<?= e(route('ops.catalog', ['kind' => $kind])) ?>">Xóa lọc</a>
                </div>
            <?php endif; ?>
        </form>
    </div>

    <div class="card-spa no-lift overflow-hidden">
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <thead>
                    <tr>
                        <?php switch ($kind):
                            case 'khach-hang': ?>
                                <th>Mã</th>
                                <th>Khách hàng</th>
                                <th>Liên hệ</th>
                                <th>Ghi chú</th>
                                <th>Tạo lúc</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            case 'nhan-vien': ?>
                                <th>Mã</th>
                                <th>Nhân sự</th>
                                <th>Tài khoản</th>
                                <th>Vai trò</th>
                                <th>Trạng thái</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            case 'dich-vu': ?>
                                <th>Mã</th>
                                <th>Dịch vụ</th>
                                <th class="num">Giá bán</th>
                                <th>Thời lượng</th>
                                <th>Giãn cách</th>
                                <th>Hoạt động</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            case 'san-pham': ?>
                                <th>Mã</th>
                                <th>Mỹ phẩm</th>
                                <th class="num">Giá bán</th>
                                <th>Đơn vị</th>
                                <th class="num">Tồn kho</th>
                                <th>Đang bán</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            case 'loai-the': ?>
                                <th>Mã gói</th>
                                <th>Gói thẻ</th>
                                <th>Hình thức</th>
                                <th>Phiên bản</th>
                                <th class="num">Giá bán</th>
                                <th>Đang bán</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            case 'khuyen-mai': ?>
                                <th>Mã</th>
                                <th>Chương trình</th>
                                <th>Giảm</th>
                                <th>Thời gian</th>
                                <th>Áp dụng</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            case 'gio-hoat-dong': ?>
                                <th>Khóa ngày</th>
                                <th>Khung giờ</th>
                                <th>Trạng thái</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            case 'ca-lam-viec': ?>
                                <th>Mẫu ca</th>
                                <th>Bắt đầu</th>
                                <th>Kết thúc</th>
                                <th>Hoạt động</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            case 'lich-lam-viec': ?>
                                <th>Mã</th>
                                <th>Nhân viên</th>
                                <th>Mẫu ca</th>
                                <th>Ngày</th>
                                <th>Giờ</th>
                                <th>Trạng thái</th>
                                <th></th>
                                <?php break; ?>
                            <?php
                            default: ?>
                                <th>Tên</th>
                                <th>Hoạt động</th>
                                <th>Tạo lúc</th>
                                <th></th>
                        <?php endswitch; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php $parentLoop37 = $loop ?? null;
                    $index37 = -1;
                    $empty37 = true;
                    foreach ($rows as $row): $loop = (object)["index" => ++$index37];
                        $empty37 = false; ?>
                        <tr>
                            <?php switch ($kind):
                                case 'khach-hang': ?>
                                    <td class="text-secondary">#<?= e($row->ma_khach_hang) ?></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($row->ho_ten) ?></div>
                                        <div class="small text-secondary"><?= e($row->email ?: 'Chưa có email') ?></div>
                                    </td>
                                    <td class="nowrap"><?= e($row->so_dien_thoai) ?></td>
                                    <td class="small text-secondary"><?= e(text_limit((string) $row->ghi_chu, 70) ?: '—') ?></td>
                                    <td class="nowrap small text-secondary"><?= e(\App\Support\SpaFormat::time($row->created_at)) ?></td>
                                    <td class="text-end">
                                        <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                            <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.customer', ['id' => $row->ma_khach_hang])) ?>">Hồ sơ</a>
                                            <?php if ($canWrite): ?>
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_khach_hang])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <?php break; ?>
                                <?php
                                case 'nhan-vien': ?>
                                    <td class="text-secondary">#<?= e($row->ma_nhan_vien) ?></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($row->ho_ten) ?></div>
                                        <div class="small text-secondary"><?= e($row->so_dien_thoai) ?><?= e($row->email ? ' · ' . $row->email : '') ?></div>
                                    </td>
                                    <td><?= e($row->ten_dang_nhap) ?></td>
                                    <td><?= e(\App\Support\SpaFormat::status($row->vai_tro)) ?></td>
                                    <td>
                                        <span class="badge <?= e($row->trang_thai === 'active' ? 'text-bg-success' : 'text-bg-secondary') ?>">
                                            <?= e(\App\Support\SpaFormat::status($row->trang_thai)) ?>
                                        </span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_nhan_vien])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php break; ?>
                                <?php
                                case 'dich-vu': ?>
                                    <td><span class="badge text-bg-light"><?= e($row->ma_hien_thi) ?></span></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($row->ten) ?></div>
                                        <div class="small text-secondary"><?= e($serviceCategoryNames[$row->ma_danh_muc_dich_vu] ?? 'Chưa phân nhóm') ?></div>
                                    </td>
                                    <td class="num"><?= e(\App\Support\SpaFormat::money($row->gia_ban)) ?></td>
                                    <td><?= e($row->thoi_luong_phut) ?> phút</td>
                                    <td><?= e($row->khoang_cach_ngay > 0 ? $row->khoang_cach_ngay . ' ngày' : 'Không giãn') ?></td>
                                    <td>
                                        <span class="badge <?= e($row->dang_hoat_dong ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= e($row->dang_hoat_dong ? 'Đang hoạt động' : 'Ngừng hoạt động') ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_dich_vu])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php break; ?>
                                <?php
                                case 'san-pham': ?>
                                    <td><span class="badge text-bg-light"><?= e($row->ma_hien_thi) ?></span></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($row->ten) ?></div>
                                        <div class="small text-secondary"><?= e($productCategoryNames[$row->ma_danh_muc_san_pham] ?? 'Chưa phân nhóm') ?></div>
                                    </td>
                                    <td class="num"><?= e(\App\Support\SpaFormat::money($row->gia_ban)) ?></td>
                                    <td><?= e($row->don_vi_tinh) ?></td>
                                    <td class="num"><?= e(number_format((int) $row->ton_kho, 0, ',', '.')) ?></td>
                                    <td>
                                        <span class="badge <?= e($row->dang_ban ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= e($row->dang_ban ? 'Đang bán' : 'Ngừng bán') ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_san_pham])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php break; ?>
                                <?php
                                case 'loai-the': ?>
                                    <td><span class="badge text-bg-light"><?= e($row->ma_goi) ?></span></td>
                                    <td class="fw-semibold"><?= e($row->ten) ?></td>
                                    <td><?= e(\App\Support\SpaFormat::status($row->hinh_thuc)) ?></td>
                                    <td><?= e($row->phien_ban) ?></td>
                                    <td class="num"><?= e(\App\Support\SpaFormat::money($row->gia_ban)) ?></td>
                                    <td>
                                        <span class="badge <?= e($row->dang_ban ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= e($row->dang_ban ? 'Đang bán' : 'Ngừng bán') ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_loai_the])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php break; ?>
                                <?php
                                case 'khuyen-mai': ?>
                                    <td><span class="badge text-bg-light"><?= e($row->ma_ap_dung) ?></span></td>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <?php if (!empty($row->hinh_anh)): ?>
                                                <img src="<?= e(asset('storage/' . $row->hinh_anh)) ?>" alt="<?= e($row->ten) ?>" class="rounded border flex-shrink-0" style="width: 44px; height: 44px; object-fit: cover;">
                                            <?php endif; ?>
                                            <div>
                                                <div class="fw-semibold"><?= e($row->ten) ?></div>
                                                <?php if (!empty($row->hinh_anh)): ?>
                                                    <div class="small text-secondary">Có ảnh popup</div>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="num"><?= e($row->phan_tram_giam) ?>%</td>
                                    <td class="small">
                                        <div><?= e(\App\Support\SpaFormat::time($row->bat_dau_at)) ?></div>
                                        <div class="text-secondary">đến <?= e(\App\Support\SpaFormat::time($row->ket_thuc_at)) ?></div>
                                    </td>
                                    <td>
                                        <span class="badge <?= e($row->dang_ap_dung ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= e($row->dang_ap_dung ? 'Đang áp dụng' : 'Tạm dừng') ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_khuyen_mai])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php break; ?>
                                <?php
                                case 'gio-hoat-dong': ?>
                                    <?php
                                    $openingWindows = $row->dong_cua ? [] : (json_decode($row->khung_gio, true) ?: []);
                                    $openingLabel = $dayLabels[$row->khoa_ngay] ?? (preg_match('/^\d{4}-\d{2}-\d{2}$/', $row->khoa_ngay) ? \App\Support\Time::parse($row->khoa_ngay, 'Asia/Ho_Chi_Minh')->format('d/m/Y') : $row->khoa_ngay);
                                    ?>
                                    <td class="fw-semibold"><?= e($openingLabel) ?></td>
                                    <td><?= e($openingWindows ? view_list($openingWindows)->map($formatWindow)->implode(' · ') : 'Không có khung giờ') ?></td>
                                    <td>
                                        <span class="badge <?= e($row->dong_cua ? 'text-bg-secondary' : 'text-bg-success') ?>"><?= e($row->dong_cua ? 'Đóng cửa' : 'Mở cửa') ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_gio_hoat_dong])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php break; ?>
                                <?php
                                case 'ca-lam-viec': ?>
                                    <td class="fw-semibold"><?= e($row->ten) ?></td>
                                    <td><?= e(substr($row->gio_bat_dau, 0, 5)) ?></td>
                                    <td><?= e(substr($row->gio_ket_thuc, 0, 5)) ?></td>
                                    <td>
                                        <span class="badge <?= e($row->dang_hoat_dong ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= e($row->dang_hoat_dong ? 'Đang hoạt động' : 'Ngừng hoạt động') ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_ca_lam_viec])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php break; ?>
                                <?php
                                case 'lich-lam-viec': ?>
                                    <td class="text-secondary">#<?= e($row->ma_lich_lam_viec) ?></td>
                                    <td><?= e($employeeNames[$row->ma_nhan_vien] ?? '#' . $row->ma_nhan_vien) ?></td>
                                    <td><?= e($templateNames[$row->ma_ca_lam_viec] ?? '#' . $row->ma_ca_lam_viec) ?></td>
                                    <td class="nowrap"><?= e(\App\Support\Time::parse($row->ngay_lam_viec, 'Asia/Ho_Chi_Minh')->format('d/m/Y')) ?></td>
                                    <td class="nowrap"><?= e(substr($row->gio_bat_dau, 0, 5)) ?>–<?= e(substr($row->gio_ket_thuc, 0, 5)) ?></td>
                                    <td>
                                        <span class="badge <?= e($row->trang_thai === 'working' ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= e(\App\Support\SpaFormat::status($row->trang_thai)) ?></span>
                                    </td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->ma_lich_lam_viec])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php break; ?>
                                <?php
                                default: ?>
                                    <td class="fw-semibold"><?= e($row->ten) ?></td>
                                    <td>
                                        <span class="badge <?= e($row->dang_hoat_dong ? 'text-bg-success' : 'text-bg-secondary') ?>"><?= e($row->dang_hoat_dong ? 'Đang hoạt động' : 'Ngừng hoạt động') ?></span>
                                    </td>
                                    <td class="nowrap small text-secondary"><?= e(\App\Support\SpaFormat::time($row->created_at)) ?></td>
                                    <td class="text-end">
                                        <?php if ($canWrite): ?>
                                            <div class="d-inline-flex align-items-center flex-nowrap gap-2">
                                                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.catalog.edit', ['kind' => $kind, 'id' => $row->{$pk}])) ?>">Sửa</a>
                                                <?php partial('operations.partials.catalog-delete', get_defined_vars()); ?>
                                            </div>
                                        <?php else: ?>
                                            <span class="small text-secondary">Chỉ xem</span>
                                        <?php endif; ?>
                                    </td>
                            <?php endswitch; ?>
                        </tr>
                    <?php endforeach;
                    $loop = $parentLoop37;
                    if ($empty37): ?>
                        <tr>
                            <td colspan="<?= e($columnCount) ?>">
                                <div class="ops-empty">
                                    Chưa có dữ liệu <?= e(mb_strtolower($title)) ?> phù hợp.
                                    <?php if ($canWrite): ?>
                                        <a href="<?= e(route('ops.catalog.create', ['kind' => $kind])) ?>">Thêm bản ghi đầu tiên</a>.
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?= $rows->links('operations.partials.pagination') ?>

    <?php if ($kind === 'loai-the'): ?>
        <p class="ops-note mt-3 mb-0">
            Giá bán gói thẻ do hệ thống tính tự động bằng 80% tổng giá lẻ của các thành phần.
            Gói đã bán không thể đổi cấu trúc; hãy tạo phiên bản mới khi cần thay đổi.
        </p>
    <?php endif; ?>
<?php endif; ?>
<?php $sections['content'] = ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>