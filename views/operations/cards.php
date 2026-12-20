<?php $layout='layouts.admin'; ?>

<?php $sections['title']= 'Thẻ đã cấp — FinSpa'; ?>
<?php $sections['heading']= 'Thẻ đã cấp'; ?>

<?php ob_start(); ?>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $canSell = $policy->allows($user, 'money');
        $stateLabels = ['active' => 'Đang hiệu lực', 'completed'=>'Hết lượt', 'expired' => 'Hết hạn', 'revoked' => 'Đã thu hồi'];
    ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Quyền lợi khách hàng</div>
            <h2 class="h4">Danh sách thẻ đã cấp</h2>
            <p class="ops-note mb-0">Thẻ chỉ được cấp sau khi hóa đơn mua gói được thanh toán. Không cấp thẻ thủ công.</p>
        </div>
        <?php if($canSell): ?>
            <a class="btn btn-primary" href="<?= e(route('ops.invoices')) ?>">Bán / cấp thẻ</a>
        <?php endif; ?>
    </div>

    <div class="filter-bar mb-3">
        <form class="row g-2 align-items-end" method="GET" action="<?= e(route('ops.cards')) ?>">
            <div class="col-12 col-md-6 col-lg-4">
                <label class="form-label" for="card-q">Tìm kiếm</label>
                <input class="form-control" id="card-q" name="q" type="search" maxlength="100" value="<?= e(request('q')) ?>" placeholder="Mã thẻ, họ tên hoặc số điện thoại">
            </div>
            <div class="col-auto d-flex gap-2">
                <button class="btn btn-primary" type="submit">Lọc</button>
                <a class="btn btn-outline-secondary" href="<?= e(route('ops.cards')) ?>">Xóa lọc</a>
            </div>
        </form>
    </div>

    <div class="card-spa no-lift overflow-hidden">
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <thead>
                    <tr>
                        <th>Mã thẻ</th>
                        <th>Khách hàng</th>
                        <th>Gói</th>
                        <th>Mua lúc</th>
                        <th>Hạn gốc</th>
                        <th>Hạn hiện tại</th>
                        <th>Trạng thái</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $parentLoop24=$loop??null; $index24=-1; $empty24=true; foreach($rows as $row): $loop=(object)["index"=>++$index24]; $empty24=false; ?>
                        <?php 
                            $state = $row->trang_thai_hien_thi;
                        ?>
                        <tr>
                            <td>
                                <a class="fw-semibold" href="<?= e(route('ops.card', ['id' => $row->ma_the_lieu_trinh])) ?>"><code><?= e($row->ma_the) ?></code></a>
                                <?php if($row->so_lan_gia_han > 0): ?>
                                    <div class="small text-secondary">Đã gia hạn 1 lần</div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="fw-semibold"><?= e($row->ho_ten) ?></div>
                                <div class="small text-secondary"><?= e($row->so_dien_thoai) ?></div>
                            </td>
                            <td>
                                <div><?= e($row->ten_goi_snapshot) ?></div>
                                <div class="small text-secondary"><?= e(\App\Support\SpaFormat::status($row->hinh_thuc_snapshot)) ?></div>
                            </td>
                            <td class="nowrap"><?= e(\App\Support\SpaFormat::time($row->thanh_toan_at)) ?></td>
                            <td class="nowrap"><?= e(\App\Support\SpaFormat::time($row->het_han_ban_dau_at)) ?></td>
                            <td class="nowrap"><?= e(\App\Support\SpaFormat::time($row->het_han_at)) ?></td>
                            <td>
                                <span class="badge <?= e($state === 'active' ? 'text-bg-success' : ($state === 'expired' ? 'text-bg-warning' : 'text-bg-danger')) ?>"><?= e($stateLabels[$state]) ?></span>
                                <div class="small text-secondary"><?= e(\App\Support\SpaFormat::status($row->trang_thai_quan_tri)) ?></div>
                            </td>
                        </tr>
                    <?php endforeach; $loop=$parentLoop24; if($empty24): ?>
                        <tr>
                            <td colspan="7">
                                <div class="ops-empty">Chưa có thẻ phù hợp. Thẻ được tạo tự động khi hóa đơn mua gói được thanh toán.</div>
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
