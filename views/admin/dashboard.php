<?php $layout='layouts.admin'; ?>

<?php $sections['title']= 'Tổng quan — FinSpa'; ?>
<?php $sections['heading']= 'Tổng quan vận hành'; ?>

<?php ob_start(); ?>
<?php if((new \App\Policies\OperationsPolicy())->allows(auth()->user(),'report') && ($stats['san_pham_ton_thap']??0)>0): ?>
<div class="alert alert-warning"><a href="<?= e(route('ops.inventory')) ?>">Có <?= e($stats['san_pham_ton_thap']) ?> mỹ phẩm tồn kho thấp, cần kiểm tra và nhập bổ sung.</a></div>
<?php endif; ?>
<?php if((new \App\Policies\OperationsPolicy())->allows(auth()->user(),'manager') && ($stats['yeu_cau_the_cho_duyet']??0)>0): ?>
<div class="alert alert-info"><a href="<?= e(route('ops.card.adjustments',['trang_thai'=>'pending'])) ?>">Có <?= e($stats['yeu_cau_the_cho_duyet']) ?> yêu cầu điều chỉnh thẻ đang chờ quản lý xác nhận duyệt hoặc từ chối.</a></div>
<?php endif; ?>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $today = \App\Support\Time::now('Asia/Ho_Chi_Minh');
        $statusLabels = [
            'pending' => 'Chờ xác nhận',
            'confirmed' => 'Đã xác nhận',
            'in_progress' => 'Đang phục vụ',
            'completed' => 'Đã xong',
            'cancelled' => 'Đã hủy',
            'no_show' => 'Không đến',
        ];
        $statusBadges = [
            'pending' => 'text-bg-warning',
            'confirmed' => 'text-bg-info',
            'in_progress' => 'text-bg-primary',
            'completed' => 'text-bg-success',
            'cancelled' => 'text-bg-danger',
            'no_show' => 'text-bg-secondary',
        ];
        $quickLinks = [];

        if ($policy->allows($user, 'booking.read')) {
            $quickLinks[] = ['href' => route('ops.bookings', ['ngay' => $today->toDateString()]), 'label' => 'Lịch hẹn hôm nay'];
        }
        if ($policy->allows($user, 'booking.reception')) {
            $quickLinks[] = ['href' => route('ops.booking.create'), 'label' => 'Tiếp nhận tại quầy'];
        }
        if ($policy->allows($user, 'card.read')) {
            $quickLinks[] = ['href' => route('ops.cards'), 'label' => 'Thẻ liệu trình'];
        }
        if ($policy->allows($user, 'money')) {
            $quickLinks[] = ['href' => route('ops.invoices'), 'label' => 'Hóa đơn'];
        }
        if ($policy->allows($user, 'customer.read')) {
            $quickLinks[] = ['href' => route('ops.catalog', ['kind' => 'khach-hang']), 'label' => 'Khách hàng'];
        }
        if ($policy->allows($user, 'report')) {
            $quickLinks[] = ['href' => route('ops.inventory'), 'label' => 'Tồn kho'];
            $quickLinks[] = ['href' => route('ops.receipts'), 'label' => 'Phiếu nhập hàng'];
            $quickLinks[] = ['href' => route('ops.report'), 'label' => 'Báo cáo'];
        }
    ?>

    <section class="dashboard-welcome card-spa no-lift p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="section-kicker mb-1">Hôm nay, <?= e($today->format('d/m/Y')) ?></div>
                <h2 class="h4 mb-1">Chào <?= e($user->ho_ten) ?></h2>
                <p class="ops-note mb-0">Ưu tiên lịch hẹn trong ngày trước khi xem số liệu danh mục.</p>
            </div>
            <?php if($quickLinks !== []): ?>
                <nav class="dashboard-quicklinks d-flex flex-wrap gap-2" aria-label="Truy cập nhanh">
                    <?php $parentLoop1=$loop??null; $index1=-1; foreach($quickLinks as $link): $loop=(object)["index"=>++$index1]; ?>
                        <a class="btn btn-outline-secondary btn-sm" href="<?= e($link['href']) ?>"><?= e($link['label']) ?></a>
                    <?php endforeach; $loop=$parentLoop1; ?>
                </nav>
            <?php endif; ?>
        </div>
    </section>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="metric-card">
                <div class="metric-label"><?= e($user->isKyThuat() ? 'Lịch của bạn hôm nay' : 'Lịch hẹn hôm nay') ?></div>
                <div class="metric-value"><?= e(number_format($stats['lich_hom_nay'])) ?></div>
                <div class="small text-secondary">Tất cả trạng thái trong ngày.</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="metric-card">
                <div class="metric-label">Chờ xác nhận hôm nay</div>
                <div class="metric-value"><?= e(number_format($stats['cho_xac_nhan'])) ?></div>
                <div class="small text-secondary">Cần xử lý trước giờ hẹn.</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="metric-card">
                <div class="metric-label">Thẻ còn hiệu lực</div>
                <div class="metric-value"><?= e(number_format($stats['the_active'])) ?></div>
                <div class="small text-secondary">Còn lượt và chưa quá hạn.</div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="metric-card">
                <div class="metric-label">Thực thu tháng này</div>
                <?php if($revenue !== null): ?>
                    <div class="metric-value"><?= e(\App\Support\SpaFormat::money($revenue)) ?></div>
                    <div class="small text-secondary">Tiền thu trừ tiền hoàn trong tháng.</div>
                <?php else: ?>
                    <div class="text-secondary small mt-2">Chỉ quản lý và lễ tân được xem.</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <section class="mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
            <div>
                <div class="section-kicker mb-1">Danh mục</div>
                <h2 class="h5 mb-0">Đang phục vụ</h2>
            </div>
            <span class="small text-secondary">Số lượng thực tế, không phải doanh thu.</span>
        </div>
        <div class="row g-3">
            <div class="col-6 col-xl-3">
                <div class="metric-card">
                    <div class="metric-label">Dịch vụ đang hoạt động</div>
                    <div class="metric-value"><?= e(number_format($stats['dich_vu'])) ?></div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="metric-card">
                    <div class="metric-label">Gói thẻ đang bán</div>
                    <div class="metric-value"><?= e(number_format($stats['goi_the'])) ?></div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="metric-card">
                    <div class="metric-label">Mỹ phẩm đang bán</div>
                    <div class="metric-value"><?= e(number_format($stats['my_pham'])) ?></div>
                </div>
            </div>
            <div class="col-6 col-xl-3">
                <div class="metric-card">
                    <div class="metric-label">Nhân sự đang hoạt động</div>
                    <div class="metric-value"><?= e(number_format($stats['nhan_su'])) ?></div>
                </div>
            </div>
        </div>
    </section>

    <div class="row g-3">
        <div class="col-xl-7">
            <section class="card-spa no-lift p-4 h-100">
                <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
                    <div>
                        <div class="section-kicker mb-1">Lịch hẹn</div>
                        <h2 class="h5 mb-0">Danh sách hôm nay</h2>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="small text-secondary">Giờ Việt Nam</span>
                        <?php if($policy->allows($user, 'booking.read')): ?>
                            <a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.bookings', ['ngay' => $today->toDateString()])) ?>">Xem tất cả</a>
                        <?php endif; ?>
                    </div>
                </div>

                <?php if($recent->isEmpty()): ?>
                    <div class="ops-empty mb-0">
                        Hôm nay chưa có lịch hẹn.
                        <?php if($policy->allows($user, 'booking.reception')): ?>
                            <a href="<?= e(route('ops.booking.create')) ?>">Tiếp nhận lịch tại quầy</a>.
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-spa align-middle mb-0">
                            <caption class="visually-hidden">Danh sách lịch hẹn trong ngày theo giờ Việt Nam</caption>
                            <thead>
                                <tr>
                                    <th scope="col">Giờ</th>
                                    <th scope="col">Khách</th>
                                    <th scope="col">Dịch vụ</th>
                                    <th scope="col">Trạng thái</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php $parentLoop2=$loop??null; $index2=-1; foreach($recent as $appointment): $loop=(object)["index"=>++$index2]; ?>
                                    <tr>
                                        <td class="nowrap">
                                            <a class="fw-semibold" href="<?= e(route('ops.booking', ['id' => $appointment->ma_lich_hen])) ?>">
                                                <?= e(\App\Support\Time::parse($appointment->bat_dau_at, 'UTC')->setTimezone('Asia/Ho_Chi_Minh')->format('H:i')) ?>
                                            </a>
                                        </td>
                                        <td>
                                            <div class="fw-semibold"><?= e($appointment->khach_hang) ?></div>
                                            <div class="small text-secondary"><?= e($appointment->so_dien_thoai) ?></div>
                                        </td>
                                        <td class="small"><?= e($appointment->dich_vu) ?></td>
                                        <td>
                                            <span class="badge <?= e($statusBadges[$appointment->trang_thai] ?? 'text-bg-light') ?>"><?= e($statusLabels[$appointment->trang_thai] ?? $appointment->trang_thai) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; $loop=$parentLoop2; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </div>

        <div class="col-xl-5">
            <section class="chart-panel card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-1">Danh mục</div>
                <h2 class="h5 mb-3">Số lượng đang hoạt động</h2>
                <div class="dashboard-chart-frame">
                    <canvas
                        id="dashboard-chart"
                        role="img"
                        aria-label="Biểu đồ số lượng dịch vụ, gói thẻ và mỹ phẩm đang hoạt động"
                        data-services="<?= e($stats['dich_vu']) ?>"
                        data-packages="<?= e($stats['goi_the']) ?>"
                        data-products="<?= e($stats['my_pham']) ?>"
                    ></canvas>
                </div>
                <ul class="list-unstyled small mb-0 mt-3">
                    <li class="d-flex justify-content-between gap-3 border-bottom py-1">
                        <span>Dịch vụ</span>
                        <strong class="num"><?= e(number_format($stats['dich_vu'])) ?></strong>
                    </li>
                    <li class="d-flex justify-content-between gap-3 border-bottom py-1">
                        <span>Gói thẻ</span>
                        <strong class="num"><?= e(number_format($stats['goi_the'])) ?></strong>
                    </li>
                    <li class="d-flex justify-content-between gap-3 py-1">
                        <span>Mỹ phẩm</span>
                        <strong class="num"><?= e(number_format($stats['my_pham'])) ?></strong>
                    </li>
                </ul>
                <p class="small text-secondary mb-0 mt-2">Số liệu danh mục đang hoạt động, không phải doanh thu.</p>
            </section>
        </div>
    </div>
<?php $sections['content']=ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>
