<?php $layout='layouts.admin'; ?>

<?php $sections['title']= 'Báo cáo — FinSpa'; ?>
<?php $sections['heading']= 'Báo cáo hoạt động'; ?>

<?php ob_start(); ?>
    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Góc nhìn kinh doanh</div>
            <h2 class="h4">Tiền, dịch vụ và quyền lợi</h2>
            <p class="ops-note mb-0">Khoản thu ghi theo ngày nhận tiền; khoản hoàn ghi theo ngày hoàn thực tế, bao gồm thu thêm/hoàn tiền riêng. Điều chỉnh tiền được phân loại riêng, không phân bổ vào dòng hàng hay bảng xếp hạng sản phẩm.</p>
        </div>
    </div>

    <form class="filter-bar mb-4" method="GET">
        <div class="row g-3 align-items-end">
            <div class="col-md-4">
                <label class="form-label" for="report-from">Từ ngày</label>
                <input class="form-control" type="date" id="report-from" name="tu" value="<?= e($report['tu']) ?>" required>
            </div>
            <div class="col-md-4">
                <label class="form-label" for="report-to">Đến ngày</label>
                <input class="form-control" type="date" id="report-to" name="den" value="<?= e($report['den']) ?>" required>
            </div>
            <div class="col-md-4 d-flex align-items-end">
                <button class="btn btn-primary" type="submit">Xem báo cáo</button>
            </div>
        </div>
    </form>

    <div class="row g-3 mb-4">
        <?php foreach(['tien_thu' => 'Tổng tiền thu', 'tien_hoan' => 'Tổng tiền hoàn', 'thuc_thu' => 'Tiền thực thu'] as $key => $label): ?>
            <div class="col-md-4">
                <div class="metric-card">
                    <div class="metric-label"><?= e($label) ?></div>
                    <div class="metric-value <?= e($key === 'thuc_thu' && str_starts_with($report[$key], '-') ? 'is-negative' : '') ?>"><?= e(\App\Support\SpaFormat::money($report[$key])) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3 mb-4">
        <?php foreach(['truoc_giam_gia' => 'Doanh thu trước giảm giá', 'giam_gia' => 'Giảm giá'] as $key => $label): ?>
            <div class="col-md-6">
                <div class="metric-card">
                    <div class="metric-label"><?= e($label) ?></div>
                    <div class="metric-value"><?= e(\App\Support\SpaFormat::money($report[$key])) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3 mb-4">
        <?php foreach(['luot_dich_vu' => 'Buổi dịch vụ hoàn thành', 'khach_moi' => 'Hồ sơ khách mới', 'khach_da_phuc_vu' => 'Khách đã phục vụ', 'the_da_cap' => 'Thẻ đã cấp trong kỳ'] as $key => $label): ?>
            <div class="col-6 col-xl-3">
                <div class="metric-card">
                    <div class="metric-label"><?= e($label) ?></div>
                    <div class="metric-value"><?= e(number_format($report[$key], 0, ',', '.')) ?></div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-8">
            <section class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-1">Lịch hẹn</div>
                <h3 class="h5 mb-3">Lịch hẹn theo trạng thái</h3>
                <p class="small text-secondary">Tính theo ngày bắt đầu của lịch hẹn trong kỳ.</p>
                <div class="table-responsive">
                    <table class="table table-spa align-middle mb-0">
                        <caption class="visually-hidden">Số lịch hẹn theo trạng thái, tính theo ngày bắt đầu trong kỳ</caption>
                        <thead>
                            <tr>
                                <th scope="col">Trạng thái</th>
                                <th scope="col" class="num">Số lịch hẹn</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach($report['lich_hen_theo_trang_thai'] as $status => $count): ?>
                                <tr>
                                    <td><?= e(\App\Support\SpaFormat::status($status)) ?></td>
                                    <td class="num"><?= e(number_format($count, 0, ',', '.')) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <th scope="row">Tổng cộng</th>
                                <td class="num fw-semibold"><?= e(number_format($report['tong_lich_hen'], 0, ',', '.')) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-lg-4">
            <section class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-1">Tỷ lệ</div>
                <h3 class="h5 mb-3">Tỷ lệ khách không đến</h3>
                <div class="metric-card">
                    <div class="metric-label">Trên tổng lịch hẹn trong kỳ</div>
                    <div class="metric-value"><?= e($report['ty_le_khong_den']) ?>%</div>
                </div>
                <p class="small text-secondary mb-0">Số lịch không đến chia cho tổng lịch hẹn có ngày bắt đầu trong kỳ.</p>
            </section>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-6">
            <section class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-1">Dịch vụ</div>
                <h3 class="h5 mb-3">Dịch vụ hoàn thành nhiều nhất</h3>
                <div class="table-responsive">
                    <table class="table table-spa align-middle mb-0">
                        <caption class="visually-hidden">Dịch vụ có nhiều lịch hẹn hoàn thành nhất trong kỳ</caption>
                        <thead>
                            <tr>
                                <th scope="col">Dịch vụ</th>
                                <th scope="col" class="num">Số buổi hoàn thành</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__empty1=true; foreach($report['dich_vu_hoan_thanh'] as $row): $__empty1=false; ?>
                                <tr>
                                    <td><?= e($row['ten']) ?></td>
                                    <td class="num"><?= e(number_format($row['so_luong'], 0, ',', '.')) ?></td>
                                </tr>
                            <?php endforeach; if($__empty1): ?>
                                <tr>
                                    <td colspan="2">
                                        <div class="ops-empty mb-0">Chưa có dịch vụ hoàn thành trong kỳ.</div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
        <div class="col-lg-6">
            <section class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-1">Mỹ phẩm</div>
                <h3 class="h5 mb-3">Sản phẩm bán chạy</h3>
                <p class="small text-secondary">Số lượng bán trừ số lượng hoàn, theo ngày bán và ngày hoàn riêng.</p>
                <div class="table-responsive">
                    <table class="table table-spa align-middle mb-0">
                        <caption class="visually-hidden">Sản phẩm có số lượng bán thuần và tiền thuần cao nhất trong kỳ</caption>
                        <thead>
                            <tr>
                                <th scope="col">Sản phẩm</th>
                                <th scope="col" class="num">Số lượng thuần</th>
                                <th scope="col" class="num">Tiền thuần</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__empty2=true; foreach($report['san_pham_ban_chay'] as $row): $__empty2=false; ?>
                                <tr>
                                    <td><?= e($row['ten']) ?></td>
                                    <td class="num"><?= e(number_format($row['so_luong_thuan'], 0, ',', '.')) ?></td>
                                    <td class="num"><?= e(\App\Support\SpaFormat::money($row['tien_thuan'])) ?></td>
                                </tr>
                            <?php endforeach; if($__empty2): ?>
                                <tr>
                                    <td colspan="3">
                                        <div class="ops-empty mb-0">Chưa có sản phẩm bán trong kỳ.</div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    </div>

    <section class="chart-panel card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Dòng tiền</div>
        <h3 class="h5">Thực thu theo ngày</h3>
        <p class="small text-secondary">Giá trị âm là ngày có tiền hoàn nhiều hơn tiền thu.</p>
        <div class="report-chart-frame">
            <canvas id="cash-chart" aria-label="Biểu đồ tiền thực thu theo ngày" role="img"></canvas>
        </div>
        <script id="cash-series" type="application/json"><?= json_html($report['hang_ngay']) ?></script>
        <noscript><p>Bật JavaScript để xem biểu đồ. Các chỉ số và bảng bên dưới vẫn hiển thị đầy đủ.</p></noscript>
    </section>

    <div class="row g-3 mb-4">
        <div class="col-lg-5">
            <section class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-1">Cơ cấu</div>
                <h3 class="h5 mb-3">Phân loại tiền thuần</h3>
                <dl class="mb-0">
                    <?php foreach($report['phan_loai'] as $kind => $amount): ?>
                        <div class="d-flex justify-content-between gap-3 border-bottom py-3">
                            <dt class="fw-normal"><?= e(\App\Support\SpaFormat::status($kind)) ?></dt>
                            <dd class="mb-0 fw-semibold"><?= e(\App\Support\SpaFormat::money($amount)) ?></dd>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </section>
        </div>
        <div class="col-lg-7">
            <section class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-1">Thẻ liệu trình</div>
                <h3 class="h5 mb-3">Thẻ đã cấp theo gói</h3>
                <div class="table-responsive">
                    <table class="table table-spa align-middle mb-0">
                        <caption class="visually-hidden">Số thẻ đã cấp theo gói trong kỳ</caption>
                        <thead>
                            <tr>
                                <th scope="col">Gói tại thời điểm bán</th>
                                <th scope="col">Hình thức</th>
                                <th scope="col" class="num">Số thẻ</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $__empty3=true; foreach($report['the_theo_goi'] as $row): $__empty3=false; ?>
                                <tr>
                                    <td><?= e($row->ten_goi_snapshot) ?></td>
                                    <td><?= e(\App\Support\SpaFormat::status($row->hinh_thuc_snapshot)) ?></td>
                                    <td class="num"><?= e($row->so_the) ?></td>
                                </tr>
                            <?php endforeach; if($__empty3): ?>
                                <tr>
                                    <td colspan="3">
                                        <div class="ops-empty mb-0">Chưa cấp thẻ trong kỳ này.</div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <a class="d-inline-block mt-3" href="<?= e(route('ops.cards')) ?>">Tra cứu hạn và lượt theo từng dịch vụ →</a>
            </section>
        </div>
    </div>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Kho</div>
        <h3 class="h5 mb-3">Đối chiếu tồn kho hiện tại</h3>
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <caption class="visually-hidden">Đối chiếu tồn kho hiện tại với tổng biến động</caption>
                <thead>
                    <tr>
                        <th scope="col">Sản phẩm</th>
                        <th scope="col" class="num">Tồn hiện tại</th>
                        <th scope="col" class="num">Tổng tăng giảm</th>
                        <th scope="col">Đối chiếu</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty4=true; foreach($report['ton_kho'] as $row): $__empty4=false; ?>
                        <tr>
                            <td><?= e($row->ten) ?></td>
                            <td class="num"><?= e($row->ton_kho) ?></td>
                            <td class="num"><?= e($row->tong_bien_dong) ?></td>
                            <td><span class="badge <?= e($row->ton_kho == $row->tong_bien_dong ? 'text-bg-success' : 'text-bg-danger') ?>"><?= e($row->ton_kho == $row->tong_bien_dong ? 'Khớp' : 'Cần kiểm tra') ?></span></td>
                        </tr>
                    <?php endforeach; if($__empty4): ?>
                        <tr>
                            <td colspan="4">
                                <div class="ops-empty mb-0">Chưa có sản phẩm.</div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

    <section class="card-spa no-lift p-4">
        <div class="section-kicker mb-1">Kho</div>
        <h3 class="h5 mb-3">Biến động kho trong kỳ</h3>
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <caption class="visually-hidden">Biến động kho theo mỹ phẩm trong kỳ</caption>
                <thead>
                    <tr>
                        <th scope="col">Mỹ phẩm</th>
                        <th scope="col">Loại biến động</th>
                        <th scope="col" class="num">Tổng thay đổi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty5=true; foreach($report['bien_dong_ky'] as $row): $__empty5=false; ?>
                        <tr>
                            <td><?= e($row->ten) ?></td>
                            <td><?= e(\App\Support\SpaFormat::status($row->loai)) ?></td>
                            <td class="num"><?= e($row->thay_doi>0?'+':'') ?><?= e($row->thay_doi) ?></td>
                        </tr>
                    <?php endforeach; if($__empty5): ?>
                        <tr>
                            <td colspan="3">
                                <div class="ops-empty mb-0">Chưa có biến động trong kỳ.</div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php $sections['content']=ob_get_clean(); partial($layout, get_defined_vars()); ?>
