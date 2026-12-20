<?php $layout='layouts.admin'; ?>

<?php $sections['title']= 'Lịch hẹn — FinSpa'; ?>
<?php $sections['heading']= 'Lịch hẹn'; ?>

<?php ob_start(); ?>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $canReception = $policy->allows($user, 'booking.reception');
        $currentQuery = array_filter([
            'q' => request('q'),
            'trang_thai' => request('trang_thai'),
            'ngay' => request('ngay'),
            'page' => request('page'),
        ], static fn ($value) => $value !== null && $value !== '');
        $currentListUrl = route('ops.bookings', $currentQuery);
        $statuses = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'in_progress' => 'Đang phục vụ', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy', 'no_show' => 'Không đến'];
        $filterStatuses = [
            'pending' => 'Chờ xác nhận',
            'confirmed' => 'Đã xác nhận',
            'chua_check_in' => 'Chưa check-in',
            'qua_gio_check_in' => 'Quá giờ check-in',
            'completed' => 'Hoàn thành',
            'cancelled' => 'Đã hủy',
        ];
        $badges = ['pending' => 'text-bg-warning', 'confirmed' => 'text-bg-info', 'in_progress' => 'text-bg-primary', 'completed' => 'text-bg-success', 'cancelled' => 'text-bg-danger', 'no_show' => 'text-bg-secondary'];
    ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Điều phối</div>
            <h2 class="h4">Danh sách lịch hẹn</h2>
            <p class="ops-note mb-0">Kỹ thuật viên chỉ thấy các lịch thuộc phân ca của mình. Giờ hiển thị theo giờ Việt Nam.</p>
        </div>
        <?php if($policy->allows($user, 'booking.reception')): ?>
            <a class="btn btn-primary" href="<?= e(route('ops.booking.create')) ?>">Tiếp nhận tại quầy</a>
        <?php endif; ?>
    </div>

    <nav class="view-shortcuts mb-3" aria-label="Chọn nhanh lịch hẹn">
        <a href="<?= e(route('ops.bookings')) ?>" class="<?= e(!request('ngay') && !request('trang_thai') ? 'active' : '') ?>">Tất cả lịch hẹn</a>
        <a href="<?= e(route('ops.bookings', ['ngay' => now('Asia/Ho_Chi_Minh')->toDateString()])) ?>" class="<?= e(request('ngay') === now('Asia/Ho_Chi_Minh')->toDateString() ? 'active' : '') ?>">Hôm nay</a>
        <a href="<?= e(route('ops.bookings', ['trang_thai' => 'pending'])) ?>" class="<?= e(request('trang_thai') === 'pending' ? 'active' : '') ?>">Chờ xác nhận</a>
    </nav>
    <div class="filter-bar mb-3">
        <form class="row g-2 align-items-end" method="GET" action="<?= e(route('ops.bookings')) ?>">
            <div class="col-12 col-md-4">
                <label class="form-label" for="booking-q">Tìm kiếm</label>
                <input class="form-control" id="booking-q" name="q" type="search" maxlength="100" value="<?= e(request('q')) ?>" placeholder="Mã lịch, họ tên, số điện thoại hoặc mã tra cứu">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label" for="booking-status">Trạng thái</label>
                <select class="form-select" id="booking-status" name="trang_thai">
                    <option value="">Tất cả trạng thái</option>
                    <?php $parentLoop18=$loop??null; $index18=-1; foreach($filterStatuses as $value => $label): $loop=(object)["index"=>++$index18]; ?>
                        <option value="<?= e($value) ?>" <?= (request('trang_thai') === $value) ? 'selected' : "" ?>><?= e($label) ?></option>
                    <?php endforeach; $loop=$parentLoop18; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label" for="booking-date">Ngày</label>
                <input class="form-control" id="booking-date" name="ngay" type="date" value="<?= e(request('ngay')) ?>">
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button class="btn btn-primary flex-grow-1" type="submit">Lọc</button>
                <a class="btn btn-outline-secondary" href="<?= e(route('ops.bookings')) ?>">Xóa lọc</a>
            </div>
        </form>
    </div>

    <?php if($canReception): ?>
        <div class="alert d-none mb-3" data-inline-checkin-feedback role="status" aria-live="polite"></div>
    <?php endif; ?>

    <div class="card-spa no-lift overflow-hidden">
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <thead>
                    <tr>
                        <th>Mã</th>
                        <th>Thời gian</th>
                        <th>Khách</th>
                        <th>Dịch vụ</th>
                        <th>Kỹ thuật</th>
                        <th>Trạng thái</th>
                        <th>Check-in</th>
                        <th>Nguồn</th>
                        <th>Mã tra cứu</th>
                        <th>Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $parentLoop19=$loop??null; $index19=-1; $empty19=true; foreach($rows as $row): $loop=(object)["index"=>++$index19]; $empty19=false; $checkIn = \App\Services\Spa\BookingService::checkInStatus($row, $checkInNow ?? null); ?>
                        <tr>
                            <td class="text-secondary nowrap">#<?= e($row->ma_lich_hen) ?></td>
                            <td class="nowrap">
                                <a class="fw-semibold" href="<?= e(route('ops.booking', ['id' => $row->ma_lich_hen])) ?>"><?= e(\App\Support\SpaFormat::time($row->bat_dau_at)) ?></a>
                                <div class="small text-secondary"><?= e($row->thoi_luong_phut) ?> phút</div>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($row->ho_ten) ?></div>
                                <div class="small text-secondary"><?= e($row->so_dien_thoai) ?></div>
                            </td>
                            <td><?= e($row->ten_dich_vu) ?><?php if($row->ma_nhom_dat): ?><div class="small text-secondary">Thuộc lượt đặt nhiều dịch vụ</div><?php endif; ?></td>
                            <td><?= e($row->ten_ky_thuat ?: 'Chưa phân công') ?></td>
                            <td>
                                <span class="badge <?= e($badges[$row->trang_thai] ?? 'text-bg-light') ?>"><?= e($statuses[$row->trang_thai] ?? $row->trang_thai) ?></span>
                                <?php if($row->trang_thai === 'in_progress' && \App\Support\Time::now('UTC')->gt(\App\Support\Time::parse($row->ket_thuc_giu_cho_at, 'UTC'))): ?>
                                    <div class="small text-danger mt-1">Đã quá giờ giữ chỗ</div>
                                <?php endif; ?>
                            </td>
                            <td class="nowrap">
                                <?php if($checkIn['label'] === 'Chưa check-in'): ?>
                                    <?php if($canReception): ?>
                                        <form class="d-inline" method="POST" action="<?= e(route('ops.booking.action', ['id' => $row->ma_lich_hen, 'action' => 'check-in'])) ?>" data-inline-checkin data-submit-once="false">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="return_to" value="<?= e($currentListUrl) ?>">
                                            <button class="badge <?= e($checkIn['badge']) ?> checkin-btn is-actionable" type="submit" data-checkin-button data-loading-text="Đang check-in..." title="Bấm để check-in khách đến"><?= e($checkIn['label']) ?></button>
                                        </form>
                                    <?php else: ?>
                                        <button class="badge <?= e($checkIn['badge']) ?> checkin-btn" type="button" disabled title="Chỉ quản lý hoặc lễ tân mới được check-in"><?= e($checkIn['label']) ?></button>
                                    <?php endif; ?>
                                <?php elseif($checkIn['label'] === 'Đã check-in'): ?>
                                    <button class="badge <?= e($checkIn['badge']) ?> checkin-btn is-checked" type="button" disabled aria-pressed="true"><?= e($checkIn['label']) ?></button>
                                <?php elseif($checkIn['badge']): ?>
                                    <span class="badge <?= e($checkIn['badge']) ?>"><?= e($checkIn['label']) ?></span>
                                <?php else: ?>
                                    <span class="text-secondary"><?= e($checkIn['label']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= e(\App\Support\SpaFormat::status($row->nguon)) ?></td>
                            <td><code><?= e($row->ma_tra_cuu) ?></code></td>
                            <td class="nowrap">
                                <div class="d-flex gap-1">
                                    <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.booking', ['id' => $row->ma_lich_hen])) ?>">Chi tiết</a>
                                    <?php if($canReception && \App\Services\Spa\BookingService::editable($row)): ?>
                                        <a class="btn btn-outline-primary btn-sm" href="<?= e(route('ops.booking.edit', ['id' => $row->ma_lich_hen])) ?>" data-booking-edit-link>Sửa</a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; $loop=$parentLoop19; if($empty19): ?>
                        <tr>
                            <td colspan="10">
                                <div class="ops-empty">
                                    Chưa có lịch hẹn phù hợp bộ lọc.
                                    <?php if($policy->allows($user, 'booking.reception')): ?>
                                        <a href="<?= e(route('ops.booking.create')) ?>">Tiếp nhận lịch tại quầy</a>.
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
<?php $sections['content']=ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>
