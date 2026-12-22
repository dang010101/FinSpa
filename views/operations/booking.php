<?php $layout='layouts.admin'; ?>

<?php $sections['title']= 'Lịch hẹn '.$a->ma_tra_cuu.' — FinSpa'; ?>
<?php $sections['heading']= 'Chi tiết lịch hẹn'; ?>

<?php ob_start(); ?>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $isManager = $user->vai_tro === 'quan_ly';
        $isTechnician = $user->isKyThuat();
        $isOnline = $a->nguon === 'online';
        $canReception = $policy->allows($user, 'booking.reception');
        $canCompleteAction = $policy->allows($user, 'booking.complete');
        $canConfirmOnline = \App\Support\RoleMatrix::allows($user, \App\Support\RoleMatrix::CONFIRM_ONLINE_BOOKING);
        $currentShift = $shifts->firstWhere('ma_lich_lam_viec', $a->ma_lich_lam_viec);
        $shiftTechnicianId = $currentShift?->ma_nhan_vien;
        $canServeThis = $canCompleteAction && ($canReception || ($isTechnician && $shiftTechnicianId && (int) $shiftTechnicianId === (int) $user->ma_nhan_vien));
        $canConfirm = $canReception && in_array($a->trang_thai, ['pending', 'confirmed'], true) && (! $isOnline || $canConfirmOnline);
        $canEdit = $canReception && \App\Services\Spa\BookingService::editable($a);
        $currentHeldId = $usage && $usage->trang_thai === 'held' ? $usage->ma_chi_tiet_the : null;
        $selectedShift = old('ma_lich_lam_viec', $a->ma_lich_lam_viec);
        $selectedBenefit = old('ma_chi_tiet_the', $currentHeldId);
        $appointmentLocal = \App\Support\Time::parse($a->bat_dau_at, 'UTC')->setTimezone('Asia/Ho_Chi_Minh');
        $selectedStart = old('bat_dau_at', $appointmentLocal->format('Y-m-d\TH:i'));
        $now = \App\Support\Time::now('UTC');
        $overdue = $a->trang_thai === 'in_progress' && $now->gt(\App\Support\Time::parse($a->ket_thuc_giu_cho_at, 'UTC'));
        $confirmationDeadline = \App\Services\Spa\BookingService::deadlineFor($a);
        $confirmationExpired = $a->trang_thai === 'pending' && $confirmationDeadline && $now->gte($confirmationDeadline);
        $noShowEligible = $a->trang_thai === 'confirmed' && ! $a->den_at && $now->gt(\App\Support\Time::parse($a->bat_dau_at, 'UTC')->addMinutes(15));
        $canCheckIn = $canReception && $a->trang_thai === 'confirmed' && ! $a->den_at && !$noShowEligible;
        $canComplete = $canServeThis && ($a->trang_thai === 'in_progress' || ($a->trang_thai === 'confirmed' && $a->den_at));
        $canCancel = $canReception && (in_array($a->trang_thai, ['pending', 'confirmed'], true) || ($a->trang_thai === 'in_progress' && $isManager));
        $canNoShow = $canReception && $noShowEligible;
        $statuses = ['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'in_progress' => 'Đang phục vụ', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy', 'no_show' => 'Không đến'];
        $badges = ['pending' => 'text-bg-warning', 'confirmed' => 'text-bg-info', 'in_progress' => 'text-bg-primary', 'completed' => 'text-bg-success', 'cancelled' => 'text-bg-danger', 'no_show' => 'text-bg-secondary'];
        $progressSteps = [
            ['key' => 'pending', 'label' => 'Chờ xác nhận'],
            ['key' => 'confirmed', 'label' => 'Đã xác nhận'],
            ['key' => 'in_progress', 'label' => 'Đang phục vụ'],
            ['key' => 'completed', 'label' => 'Hoàn thành'],
        ];
        $effectiveProgressKey = ($a->trang_thai === 'confirmed' && $a->den_at) ? 'in_progress' : $a->trang_thai;
        $progressIndex = array_search($effectiveProgressKey, array_column($progressSteps, 'key'), true);
        $isTerminal = in_array($a->trang_thai, ['cancelled', 'no_show'], true);
        $terminalLabel = $statuses[$a->trang_thai] ?? $a->trang_thai;
        $nextAction = match (true) {
            $a->trang_thai === 'pending' && $confirmationExpired => 'Hạn xác nhận đã qua. Không thể xác nhận lại lịch này; hãy liên hệ khách để tiếp nhận lịch mới hoặc xử lý theo chính sách.',
            $a->trang_thai === 'pending' && $canConfirm => 'Chọn phân ca và giờ hẹn trong mục Xác nhận bên dưới, sau đó xác nhận lịch.',
            $a->trang_thai === 'pending' => 'Lịch đang chờ người có quyền xác nhận. Chưa thể check-in hoặc phục vụ.',
            $a->trang_thai === 'confirmed' && $noShowEligible => 'Khách chưa check-in và đã quá 15 phút so với giờ hẹn. Kiểm tra thực tế và đánh dấu không đến nếu phù hợp.',
            $a->trang_thai === 'confirmed' && ! $a->den_at && $canCheckIn => 'Check-in tại danh sách lịch hẹn khi khách đến để phục vụ và hoàn thành dịch vụ.',
            $a->trang_thai === 'confirmed' && ! $a->den_at => 'Lịch đã xác nhận nhưng chưa check-in. Chưa thể hoàn thành dịch vụ.',
            $a->trang_thai === 'confirmed' && ! $canComplete => 'Đã check-in khách đến. Kỹ thuật viên phụ trách, lễ tân hoặc quản lý sẽ hoàn thành dịch vụ khi kết thúc.',
            $a->trang_thai === 'confirmed' => 'Đã check-in khách đến. Hoàn thành dịch vụ khi kết thúc.',
            $a->trang_thai === 'in_progress' && $overdue => 'Lịch đã vượt mốc giữ chỗ. Kiểm tra thực tế và hoàn thành dịch vụ khi kết thúc.',
            $a->trang_thai === 'in_progress' => 'Đang phục vụ. Hoàn thành dịch vụ khi kết thúc.',
            $a->trang_thai === 'completed' => 'Lịch đã hoàn thành; không còn thao tác phục vụ.',
            $a->trang_thai === 'cancelled' && $a->bat_dau_thuc_te_at && $a->cach_thanh_toan === 'tien' && $isManager => 'Quản lý có thể duyệt phí phần dịch vụ đã thực hiện bên dưới trước khi lập hóa đơn.',
            $a->trang_thai === 'cancelled' => 'Lịch đã hủy. Có thể xem lại thông tin và lịch sử.',
            $a->trang_thai === 'no_show' => 'Đã ghi nhận khách không đến. Không còn thao tác phục vụ.',
            default => 'Kiểm tra thông tin lịch hẹn và quyền thao tác của bạn.',
        };
     ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Lịch hẹn #<?= e($a->ma_lich_hen) ?></div>
            <h2 class="h4 mb-1"><?= e($a->ma_tra_cuu) ?></h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge <?= e($badges[$a->trang_thai] ?? 'text-bg-light') ?>"><?= e($statuses[$a->trang_thai] ?? $a->trang_thai) ?></span>
                <span class="small text-secondary"><?= e(\App\Support\SpaFormat::status($a->nguon)) ?> · <?= e(\App\Support\SpaFormat::status($a->cach_thanh_toan)) ?></span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <?php if($canEdit): ?>
                <a class="btn btn-outline-primary" href="<?= e(route('ops.booking.edit', ['id' => $a->ma_lich_hen])) ?>">Sửa lịch hẹn</a>
            <?php endif; ?>
            <a class="btn btn-outline-secondary" href="<?= e(route('ops.bookings')) ?>">Quay lại lịch hẹn</a>
        </div>
    </div>

    <?php if(!empty($customer->di_ung)): ?>
        <div class="alert alert-danger" role="alert"><strong>CẢNH BÁO DỊ ỨNG:</strong> <?= e($customer->di_ung) ?></div>
    <?php endif; ?>
    <?php if($overdue): ?>
        <div class="alert alert-warning" role="alert">
            <div class="fw-semibold">Lịch đang phục vụ đã vượt mốc giữ chỗ.</div>
            <div class="small mb-0">Mốc kết thúc dự kiến là <?= e(\App\Support\SpaFormat::time($a->ket_thuc_giu_cho_at)) ?>. Vui lòng kiểm tra thực tế, hoàn thành hoặc xử lý theo chính sách.</div>
        </div>
    <?php endif; ?>

    <?php if($confirmationExpired): ?>
        <div class="alert alert-danger" role="alert">
            Lịch chờ xác nhận đã quá hạn. Hệ thống không cho xác nhận lại lịch này; cần tiếp nhận lịch mới hoặc xử lý theo chính sách.
        </div>
    <?php endif; ?>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
            <div>
                <div class="section-kicker mb-1">Tiến trình</div>
                <h3 class="h5 mb-0">Trạng thái lịch hẹn</h3>
            </div>
            <span class="badge <?= e($badges[$a->trang_thai] ?? 'text-bg-light') ?>"><?= e($statuses[$a->trang_thai] ?? $a->trang_thai) ?></span>
        </div>

        <?php if($isTerminal): ?>
            <ol class="booking-progress" aria-label="Trạng thái lịch hẹn">
                <li class="booking-progress-step is-current" aria-current="step">
                    <span class="booking-progress-label"><?= e($terminalLabel) ?></span>
                    <span class="visually-hidden">— trạng thái hiện tại</span>
                </li>
            </ol>
        <?php else: ?>
            <ol class="booking-progress" aria-label="Tiến trình lịch hẹn">
                <?php foreach($progressSteps as $index => $step): ?>
                    <?php 
                        $isDone = $a->trang_thai === 'completed' || ($progressIndex !== false && $index < $progressIndex);
                        $isCurrent = $a->trang_thai !== 'completed' && $progressIndex === $index;
                     ?>
                    <li class="booking-progress-step <?= e($isDone ? 'is-done' : '') ?> <?= e($isCurrent ? 'is-current' : '') ?>" <?php if($isCurrent): ?> aria-current="step" <?php endif; ?>>
                        <span class="booking-progress-label"><?= e($step['label']) ?></span>
                        <?php if($isDone): ?>
                            <span class="visually-hidden">— đã hoàn tất</span>
                        <?php endif; ?>
                        <?php if($isCurrent): ?>
                            <span class="visually-hidden">— bước hiện tại</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <div class="alert alert-light border mt-3 mb-0">
            <div class="fw-semibold mb-1">Bước tiếp theo</div>
            <p class="small mb-0"><?= e($nextAction) ?></p>
        </div>
    </section>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-2">Khách hàng</div>
                <h3 class="h5 mb-1">
                    <a href="<?= e(route('ops.customer', ['id' => $customer->ma_khach_hang])) ?>"><?= e($customer->ho_ten) ?></a>
                </h3>
                <div class="text-secondary mb-3"><?= e($customer->so_dien_thoai) ?><?= e($customer->email ? ' · '.$customer->email : '') ?></div>
                <dl class="row detail-list mb-0">
                    <dt class="col-sm-4">Dịch vụ</dt>
                    <dd class="col-sm-8"><?= e($service->ten) ?> · <?= e(\App\Support\SpaFormat::money($service->gia_ban)) ?></dd>
                    <dt class="col-sm-4">Thời lượng</dt>
                    <dd class="col-sm-8"><?= e($a->thoi_luong_phut) ?> phút · giãn cách <?= e($a->khoang_cach_ngay) ?> ngày</dd>
                    <dt class="col-sm-4">Ghi chú</dt>
                    <dd class="col-sm-8 mb-0"><?= e($a->ghi_chu ?: 'Không có ghi chú.') ?></dd>
                    <?php if($a->ly_do_ket_thuc): ?>
                        <dt class="col-sm-4">Lý do kết thúc</dt>
                        <dd class="col-sm-8 mb-0"><?= e($a->ly_do_ket_thuc) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-2">Mốc thời gian</div>
                <dl class="row detail-list mb-0">
                    <dt class="col-6">Giờ hẹn</dt><dd class="col-6 text-end"><?= e(\App\Support\SpaFormat::time($a->bat_dau_at)) ?></dd>
                    <dt class="col-6">Giữ chỗ đến</dt><dd class="col-6 text-end"><?= e(\App\Support\SpaFormat::time($a->ket_thuc_giu_cho_at)) ?></dd>
                    <dt class="col-6">Check-in</dt><dd class="col-6 text-end"><?= e(\App\Support\SpaFormat::time($a->den_at)) ?></dd>
                    <dt class="col-6">Bắt đầu thực tế</dt><dd class="col-6 text-end"><?= e(\App\Support\SpaFormat::time($a->bat_dau_thuc_te_at)) ?></dd>
                    <dt class="col-6">Hoàn thành</dt><dd class="col-6 text-end"><?= e(\App\Support\SpaFormat::time($a->hoan_thanh_at)) ?></dd>
                    <?php if($confirmationDeadline): ?>
                        <dt class="col-6">Hạn xác nhận</dt><dd class="col-6 text-end"><?= e(\App\Support\SpaFormat::time($confirmationDeadline)) ?></dd>
                    <?php endif; ?>
                    <dt class="col-6">Kỹ thuật</dt>
                    <dd class="col-6 text-end">
                        <?php if($shiftTechnicianId): ?>
                            <?= e($shifts->firstWhere('ma_lich_lam_viec', $a->ma_lich_lam_viec)?->ho_ten ?? '#'.$shiftTechnicianId) ?>
                        <?php else: ?>
                            Chưa phân công
                        <?php endif; ?>
                    </dd>
                    <dt class="col-6">Tạo lúc</dt><dd class="col-6 text-end mb-0"><?= e(\App\Support\SpaFormat::time($a->created_at)) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
            <div>
                <div class="section-kicker mb-1">Quyền lợi</div>
                <h3 class="h5 mb-0">Lượt thẻ phù hợp với dịch vụ</h3>
            </div>
            <?php if($usage): ?>
                <span class="badge <?= e($usage->trang_thai === 'held' ? 'text-bg-warning' : 'text-bg-light') ?>">Lượt của lịch: <?= e(\App\Support\SpaFormat::status($usage->trang_thai)) ?></span>
            <?php endif; ?>
        </div>

        <?php if($benefits->isEmpty()): ?>
            <div class="ops-empty mb-0">Khách không có thẻ còn hiệu lực cho dịch vụ này. Lịch sẽ trả tiền tại quầy.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-spa align-middle mb-0">
                    <caption class="visually-hidden">Lượt thẻ phù hợp với dịch vụ của lịch hẹn</caption>
                    <thead>
                        <tr>
                            <th scope="col">Mã thẻ</th>
                            <th scope="col">Hạn thẻ</th>
                            <th scope="col" class="num">Cấp</th>
                            <th scope="col" class="num">Còn lại</th>
                            <th scope="col" class="num">Đang giữ</th>
                            <th scope="col" class="num">Khả dụng</th>
                            <th scope="col">Quản trị</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($benefits as $benefit): ?>
                            <tr>
                                <td>
                                    <code><?= e($benefit->ma_the) ?></code>
                                    <?php if((string) $benefit->ma_chi_tiet_the === (string) $currentHeldId): ?>
                                        <span class="badge text-bg-warning ms-1">Đang giữ cho lịch này</span>
                                    <?php endif; ?>
                                </td>
                                <td class="nowrap"><?= e(\App\Support\SpaFormat::time($benefit->het_han_at)) ?></td>
                                <td class="num"><?= e($benefit->so_luot_duoc_cap) ?></td>
                                <td class="num"><?= e($benefit->so_luot_con_lai) ?></td>
                                <td class="num"><?= e($benefit->held) ?></td>
                                <td class="num fw-semibold"><?= e(max(0, (int) $benefit->so_luot_con_lai - (int) $benefit->held)) ?></td>
                                <td><?= e(\App\Support\SpaFormat::status($benefit->trang_thai_quan_tri)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if($isOnline && in_array($a->trang_thai, ['pending', 'confirmed'], true) && ! $canConfirmOnline): ?>
        <div class="alert alert-info" role="status">
            Lịch online do quản lý hoặc lễ tân xác nhận và phân công.
        </div>
    <?php endif; ?>

    <?php if($isManager && $a->trang_thai === 'cancelled' && $a->bat_dau_thuc_te_at && $a->cach_thanh_toan === 'tien'): ?>
        <section class="card-spa no-lift p-4 mb-4"><h3 class="h5">Duyệt phí phần dịch vụ đã thực hiện</h3>
            <p>Phí đã duyệt: <?= e($a->phi_dung_dich_vu === null ? 'Chưa duyệt' : \App\Support\SpaFormat::money($a->phi_dung_dich_vu)) ?></p>
            <form method="POST" action="<?= e(route('ops.booking.action', ['id'=>$a->ma_lich_hen,'action'=>'duyet-phi'])) ?>"><?= csrf_field() ?>
                <label class="form-label" for="stopped-fee">Số tiền</label><input id="stopped-fee" class="form-control mb-2" name="so_tien" type="number" min="0" max="<?= e($service->gia_ban) ?>" required>
                <label class="form-label" for="stopped-reason">Lý do (10–500 ký tự)</label><textarea id="stopped-reason" class="form-control mb-2" name="ly_do" minlength="10" maxlength="500" required></textarea><button class="btn btn-primary">Duyệt phí</button>
            </form>
        </section>
    <?php endif; ?>
    <?php if($canConfirm && !$confirmationExpired): ?>
        <section class="card-spa no-lift p-4 mb-4">
            <div class="section-kicker mb-1">Xác nhận</div>
            <h3 class="h5 mb-2"><?= e($a->trang_thai === 'pending' ? 'Xác nhận lịch' : 'Đổi lịch') ?></h3>
            <p class="ops-note">Chọn phân ca phù hợp với giờ hẹn. Có thể chọn lượt thẻ để giữ; để trống nếu khách trả tiền tại quầy.<?php if($canEdit): ?> Cần đổi dịch vụ hoặc ghi chú? <a href="<?= e(route('ops.booking.edit', ['id' => $a->ma_lich_hen])) ?>">Sửa lịch hẹn</a>.<?php endif; ?></p>

            <form method="POST" action="<?= e(route('ops.booking.action', ['id' => $a->ma_lich_hen, 'action' => $a->trang_thai==='pending'?'xac-nhan':'doi-lich'])) ?>" data-submit-once data-shift-filter data-shift-duration="<?= e((int) $service->thoi_luong_phut) ?>">
                <?= csrf_field() ?>
                <div class="field-group">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="confirm-shift">Phân ca / kỹ thuật viên <span class="text-danger">*</span></label>
                            <select class="form-select" id="confirm-shift" name="ma_lich_lam_viec" required data-shift-select aria-describedby="confirm-shift-hint">
                                <option value="">Chọn phân ca</option>
                                <?php foreach($shifts as $shift): ?>
                                    <?php if($isOnline && !$canConfirmOnline && $shift->ma_lich_lam_viec!=$a->ma_lich_lam_viec) continue; ?>
                                    <option value="<?= e($shift->ma_lich_lam_viec) ?>" data-shift-date="<?= e($shift->ngay_lam_viec) ?>" data-shift-start="<?= e(substr($shift->gio_bat_dau, 0, 5)) ?>" data-shift-end="<?= e(substr($shift->gio_ket_thuc, 0, 5)) ?>" <?= ((string) $selectedShift === (string) $shift->ma_lich_lam_viec)?'selected':'' ?>>
                                        <?= e(\App\Support\Time::parse($shift->ngay_lam_viec.' '.$shift->gio_bat_dau, 'Asia/Ho_Chi_Minh')->format('d/m/Y H:i')) ?>–<?= e(substr($shift->gio_ket_thuc, 0, 5)) ?> · <?= e($shift->ho_ten) ?>
                                    </option>
                                <?php endforeach; ?>
                                <?php if($selectedShift && ! $shifts->contains('ma_lich_lam_viec', (int) $selectedShift)): ?>
                                    <option value="<?= e($selectedShift) ?>" selected data-shift-historical data-shift-date="<?= e($appointmentLocal->format('Y-m-d')) ?>" data-shift-start="<?= e($appointmentLocal->format('H:i')) ?>">Phân ca hiện tại #<?= e($selectedShift) ?> (ngoài danh sách khả dụng)</option>
                                <?php endif; ?>
                            </select>
                            <div class="form-text" id="confirm-shift-hint" data-shift-hint aria-live="polite" aria-atomic="true">Chọn giờ hẹn để xem phân ca phù hợp.</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="confirm-start">Giờ hẹn (giờ Việt Nam) <span class="text-danger">*</span></label>
                            <input class="form-control" id="confirm-start" name="bat_dau_at" type="datetime-local" step="<?= $a->ma_nhom_dat !== null ? 60 : 900 ?>" value="<?= e($selectedStart) ?>" data-shift-date required>
                            <div class="form-text">Khi đổi giờ, chọn mốc cách nhau 15 phút. Lịch con nối tiếp được giữ nguyên giờ đã đặt. Hệ thống kiểm tra giờ hoạt động, phân ca và trùng lịch.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="confirm-benefit">Dùng lượt thẻ</label>
                            <select class="form-select" id="confirm-benefit" name="ma_chi_tiet_the">
                                <option value="" <?= ((string) $selectedBenefit === '')?'selected':'' ?>>Không dùng thẻ — trả tiền tại quầy</option>
                                <?php foreach($benefits as $benefit): ?>
                                    <option value="<?= e($benefit->ma_chi_tiet_the) ?>" <?= ((string) $selectedBenefit === (string) $benefit->ma_chi_tiet_the)?'selected':'' ?>>
                                        <?= e($service->ten) ?> · thẻ <?= e($benefit->ma_the) ?> · còn <?= e(max(0, (int) $benefit->so_luot_con_lai - (int) $benefit->held)) ?> khả dụng · hết hạn <?= e(\App\Support\SpaFormat::time($benefit->het_han_at)) ?>
                                        <?= e((string) $benefit->ma_chi_tiet_the === (string) $currentHeldId ? ' (đang giữ)' : '') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?php if($currentHeldId): ?>
                                <div class="form-text">Lượt đang giữ cho lịch này được chọn sẵn để tránh vô tình giải phóng. Chỉ đổi sang phương án khác khi thật sự cần.</div>
                            <?php elseif($benefits->isEmpty()): ?>
                                <div class="form-text">Không có thẻ phù hợp; lịch sẽ trả tiền tại quầy.</div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="d-flex justify-content-end mt-3">
                    <button class="btn btn-primary" type="submit" data-loading-text="Đang cập nhật..."><?= e($a->trang_thai === 'pending' ? 'Xác nhận lịch' : 'Lưu đổi lịch') ?></button>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Phục vụ</div>
        <h3 class="h5 mb-3">Thao tác tại quầy</h3>

        <div class="d-flex flex-wrap gap-2">
            <?php if($canComplete): ?>
                <form method="POST" action="<?= e(route('ops.booking.action', ['id' => $a->ma_lich_hen, 'action' => 'hoan-thanh'])) ?>" data-submit-once>
                    <?= csrf_field() ?>
                    <button class="btn btn-success" type="submit" data-loading-text="Đang hoàn thành...">Hoàn thành dịch vụ</button>
                </form>
            <?php endif; ?>

            <?php if(! $canComplete): ?>
                <span class="ops-note">Không có thao tác phục vụ khả dụng ở trạng thái hiện tại.</span>
            <?php endif; ?>
        </div>

        <?php if($a->trang_thai === 'confirmed' && ! $a->den_at): ?>
            <div class="form-text mt-2">Cần check-in tại <a href="<?= e(route('ops.bookings')) ?>">danh sách lịch hẹn</a> trước khi hoàn thành dịch vụ. Check-in chỉ hợp lệ trong 15 phút đầu so với giờ hẹn.</div>
        <?php endif; ?>

        <?php if($isTechnician && ! $canServeThis): ?>
            <div class="alert alert-light border mt-3 mb-0">Bạn chỉ được hoàn thành lịch thuộc phân ca của mình.</div>
        <?php endif; ?>
    </section>

    <?php if($canCancel || $canNoShow): ?>
        <section class="card-spa no-lift p-4">
            <details>
                <summary class="fw-semibold text-danger">Kết thúc lịch</summary>
                <p class="ops-note mt-2">Hủy hoặc đánh dấu không đến sẽ giải phóng lượt thẻ đang giữ theo quy định. Vui lòng ghi lý do.</p>

                <?php if($canCancel): ?>
                    <form class="mt-3 field-group" method="POST" action="<?= e(route('ops.booking.action', ['id' => $a->ma_lich_hen, 'action' => 'huy'])) ?>" data-confirm="Hủy lịch hẹn này? Lượt thẻ đang giữ sẽ được giải phóng." data-confirm-title="Hủy lịch hẹn" data-submit-once>
                        <?= csrf_field() ?>
                        <div class="mb-2">
                            <label class="form-label" for="cancel-reason">Lý do hủy <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="cancel-reason" name="ly_do" rows="2" maxlength="500" required><?= e(old('ly_do')) ?></textarea>
                        </div>
                        <button class="btn btn-outline-danger" type="submit" data-loading-text="Đang hủy...">Hủy lịch</button>
                    </form>
                <?php endif; ?>

                <?php if($canNoShow): ?>
                    <form class="mt-4 field-group" method="POST" action="<?= e(route('ops.booking.action', ['id' => $a->ma_lich_hen, 'action' => 'khong-den'])) ?>" data-confirm="Đánh dấu khách không đến?" data-confirm-title="Đánh dấu khách không đến" data-submit-once>
                        <?= csrf_field() ?>
                        <div class="mb-2">
                            <label class="form-label" for="no-show-reason">Lý do không đến <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="no-show-reason" name="ly_do" rows="2" maxlength="500" required><?= e(old('ly_do')) ?></textarea>
                        </div>
                        <button class="btn btn-outline-secondary" type="submit" data-loading-text="Đang ghi nhận...">Đánh dấu không đến</button>
                    </form>
                <?php endif; ?>
            </details>
        </section>
    <?php endif; ?>
<?php $sections['content']=ob_get_clean(); partial($layout, get_defined_vars()); ?>
