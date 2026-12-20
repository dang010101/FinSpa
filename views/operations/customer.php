<?php $layout='layouts.admin'; ?>

<?php $sections['title']= $customer->ho_ten.' — Khách hàng'; ?>
<?php $sections['heading']= 'Hồ sơ khách hàng'; ?>

<?php ob_start(); ?>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $canEdit = $policy->allows($user, 'customer.write');
        $cardStateLabels = ['active' => 'Đang hiệu lực', 'completed'=>'Hết lượt', 'expired' => 'Hết hạn', 'revoked' => 'Đã thu hồi'];
        $appointmentBadges = ['pending' => 'text-bg-warning', 'confirmed' => 'text-bg-info', 'in_progress' => 'text-bg-primary', 'completed' => 'text-bg-success', 'cancelled' => 'text-bg-danger', 'no_show' => 'text-bg-secondary'];
     ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Khách hàng #<?= e($customer->ma_khach_hang) ?></div>
            <h2 class="h4 mb-1"><?= e($customer->ho_ten) ?></h2>
            <div class="text-secondary"><?= e($customer->so_dien_thoai) ?><?= e($customer->email ? ' · '.$customer->email : '') ?></div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="<?= e(route('ops.catalog', ['kind' => 'khach-hang'])) ?>">Danh sách khách hàng</a>
            <?php if($canEdit): ?>
                <a class="btn btn-primary" href="<?= e(route('ops.catalog.edit', ['kind' => 'khach-hang', 'id' => $customer->ma_khach_hang])) ?>">Sửa hồ sơ</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if(! empty($customer->di_ung)): ?>
        <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
            <span class="fw-bold">CẢNH BÁO DỊ ỨNG:</span>
            <span><?= e($customer->di_ung) ?></span>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-2">Thông tin liên hệ</div>
                <dl class="row detail-list mb-0">
                    <dt class="col-sm-3">Họ tên</dt><dd class="col-sm-9 fw-semibold"><?= e($customer->ho_ten) ?></dd>
                    <dt class="col-sm-3">Điện thoại</dt><dd class="col-sm-9"><?= e($customer->so_dien_thoai) ?></dd>
                    <dt class="col-sm-3">Email</dt><dd class="col-sm-9"><?= e($customer->email ?: 'Chưa cập nhật') ?></dd>
                    <dt class="col-sm-3">Tình trạng da</dt><dd class="col-sm-9"><?= e($customer->tinh_trang_da ?: 'Chưa cập nhật') ?></dd>
                    <dt class="col-sm-3">Trạng thái</dt>
                    <dd class="col-sm-9">
                        <?php if($customer->dang_hoat_dong): ?>
                            <span class="badge text-bg-success">Đang hoạt động</span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Ngừng hoạt động</span>
                        <?php endif; ?>
                    </dd>
                    <dt class="col-sm-3">Ngày tạo</dt><dd class="col-sm-9"><?= e(\App\Support\SpaFormat::time($customer->created_at)) ?></dd>
                    <dt class="col-sm-3">Ghi chú</dt><dd class="col-sm-9 mb-0"><?= e($customer->ghi_chu ?: 'Không có ghi chú.') ?></dd>
                </dl>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-2">Tóm tắt</div>
                <div class="row g-3">
                    <div class="col-6">
                        <div class="metric-card">
                            <div class="metric-label">Lịch hẹn</div>
                            <div class="metric-value"><?= e(number_format($appointments->count(), 0, ',', '.')) ?></div>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="metric-card">
                            <div class="metric-label">Thẻ liệu trình</div>
                            <div class="metric-value"><?= e(number_format($cards->count(), 0, ',', '.')) ?></div>
                        </div>
                    </div>
                </div>
                <p class="ops-note mb-0 mt-3">Lịch sử phục vụ của khách. Kỹ thuật viên chỉ thấy lịch thuộc phân ca của mình.</p>
            </div>
        </div>
    </div>

    <div class="card-spa no-lift p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
                <div class="section-kicker mb-1">Lịch sử</div>
                <h3 class="h5 mb-0">Lịch hẹn</h3>
            </div>
            <?php if($policy->allows($user, 'booking.reception')): ?>
                <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.booking.create')) ?>">Tiếp nhận lịch mới</a>
            <?php endif; ?>
        </div>

        <?php if($appointments->isEmpty()): ?>
            <div class="ops-empty mb-0">Khách chưa có lịch hẹn trong phạm vi bạn được xem.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-spa align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Thời gian</th>
                            <th>Dịch vụ</th>
                            <th>Trạng thái</th>
                            <th>Nguồn</th>
                            <th>Thanh toán</th>
                            <th>Mã tra cứu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($appointments as $appointment): ?>
                            <tr>
                                <td class="nowrap">
                                    <a class="fw-semibold" href="<?= e(route('ops.booking', ['id' => $appointment->ma_lich_hen])) ?>"><?= e(\App\Support\SpaFormat::time($appointment->bat_dau_at)) ?></a>
                                    <div class="small text-secondary"><?= e($appointment->thoi_luong_phut) ?> phút</div>
                                </td>
                                <td>
                                    <div><?= e($appointment->ten_dich_vu) ?></div>
                                    <?php if($appointment->ly_do_ket_thuc): ?>
                                        <div class="small text-secondary">Lý do: <?= e($appointment->ly_do_ket_thuc) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= e($appointmentBadges[$appointment->trang_thai] ?? 'text-bg-light') ?>"><?= e(\App\Support\SpaFormat::status($appointment->trang_thai)) ?></span>
                                </td>
                                <td><?= e(\App\Support\SpaFormat::status($appointment->nguon)) ?></td>
                                <td><?= e(\App\Support\SpaFormat::status($appointment->cach_thanh_toan)) ?></td>
                                <td><code><?= e($appointment->ma_tra_cuu) ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>

    <div class="card-spa no-lift p-4">
        <div class="section-kicker mb-1">Quyền lợi đã cấp</div>
        <h3 class="h5 mb-3">Thẻ liệu trình</h3>

        <?php if($cards->isEmpty()): ?>
            <div class="ops-empty mb-0">Khách chưa được cấp thẻ liệu trình. Thẻ chỉ được tạo sau khi hóa đơn mua gói được thanh toán.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-spa align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Mã thẻ</th>
                            <th>Gói</th>
                            <th>Mua lúc</th>
                            <th>Hạn gốc</th>
                            <th>Hạn hiện tại</th>
                            <th>Trạng thái</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($cards as $card): ?>
                            <?php 
                                $state = $card->trang_thai_hien_thi;
                             ?>
                            <tr>
                                <td><a class="fw-semibold" href="<?= e(route('ops.card', ['id' => $card->ma_the_lieu_trinh])) ?>"><code><?= e($card->ma_the) ?></code></a></td>
                                <td>
                                    <div><?= e($card->ten_goi_snapshot) ?></div>
                                    <div class="small text-secondary"><?= e(\App\Support\SpaFormat::status($card->hinh_thuc_snapshot)) ?></div>
                                </td>
                                <td class="nowrap"><?= e(\App\Support\SpaFormat::time($card->thanh_toan_at)) ?></td>
                                <td class="nowrap"><?= e(\App\Support\SpaFormat::time($card->het_han_ban_dau_at)) ?></td>
                                <td class="nowrap"><?= e(\App\Support\SpaFormat::time($card->het_han_at)) ?></td>
                                <td>
                                    <span class="badge <?= e($state === 'active' ? 'text-bg-success' : ($state === 'expired' ? 'text-bg-warning' : 'text-bg-danger')) ?>"><?= e($cardStateLabels[$state]) ?></span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
<?php $sections['content']=ob_get_clean(); partial($layout, get_defined_vars()); ?>
