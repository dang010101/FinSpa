<?php
$layout = 'layouts.admin';
$sections['title'] = 'Quản lý phiếu nhập — FinSpa';
$sections['heading'] = 'Quản lý phiếu nhập';
$canManage = (new \App\Policies\OperationsPolicy())->allows(auth()->user(), 'manager');
$selected = request('trang_thai', '');
$query = request('q', '');
ob_start();
?>
<section class="card-spa no-lift p-3 p-md-4 receipt-management">
    <div class="ops-page-header mb-4">
        <div>
            <h2 class="h4 mb-1">Quản lý phiếu nhập</h2>
            <p class="ops-note mb-0">Theo dõi phiếu nhập hàng từ nhà cung cấp</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-primary rounded-pill" href="<?= e(route('ops.receipt.suppliers')) ?>">Nhà cung cấp</a>
            <?php if ($canManage): ?>
                <a class="btn btn-primary rounded-pill" href="<?= e(route('ops.receipt.create')) ?>"><span aria-hidden="true">＋</span> Tạo phiếu nhập</a>
            <?php endif; ?>
        </div>
    </div>
    <div class="row g-3 mb-4" aria-label="Thống kê phiếu nhập">
        <?php foreach (['total' => 'Tổng phiếu nhập', 'confirmed' => 'Đã xác nhận', 'draft' => 'Nháp'] as $key => $label): ?>
            <div class="col-4">
                <div class="metric-label"><?= e($label) ?></div>
                <div class="stat-value mt-1"><?= e(number_format((int) ($stats->$key ?? 0), 0, ',', '.')) ?></div>
            </div>
        <?php endforeach; ?>
    </div>
    <form class="d-flex gap-2 mb-3" method="GET" action="<?= e(route('ops.receipts')) ?>" role="search">
        <label class="visually-hidden" for="receipt-search">Tìm mã phiếu nhập, nhà cung cấp</label>
        <input class="form-control rounded-pill" id="receipt-search" type="search" name="q" maxlength="100" value="<?= e($query) ?>" placeholder="Tìm mã phiếu nhập, nhà cung cấp...">
        <?php if ($selected): ?><input type="hidden" name="trang_thai" value="<?= e($selected) ?>"><?php endif; ?>
        <button class="btn btn-outline-primary rounded-pill" type="submit">Tìm</button>
    </form>
    <nav class="receipt-filters invoice-filters d-flex gap-2 mb-3" aria-label="Lọc trạng thái phiếu nhập">
        <?php foreach (['' => 'Tất cả', 'confirmed' => 'Đã xác nhận', 'draft' => 'Nháp'] as $value => $label): ?>
            <a class="btn rounded-pill flex-fill <?= $selected === $value ? 'btn-primary' : 'btn-light' ?>" href="<?= e(route('ops.receipts', array_filter(['q' => $query, 'trang_thai' => $value], fn ($v) => $v !== ''))) ?>" <?= $selected === $value ? 'aria-current="page"' : '' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="table-responsive receipt-list-table">
        <table class="table table-spa align-middle mb-0">
            <caption class="visually-hidden">Danh sách phiếu nhập hàng từ nhà cung cấp</caption>
            <thead>
                <tr>
                    <th scope="col">Phiếu</th>
                    <th scope="col">Nhà cung cấp</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($receipts as $receipt): ?>
                    <?php $isDraft = $receipt->trang_thai === 'draft'; ?>
                    <tr>
                        <td>
                            <a class="fw-semibold" href="<?= e(route('ops.receipt', ['id' => $receipt->ma_phieu_nhap])) ?>">#<?= e($receipt->ma_phieu_nhap) ?></a>
                        </td>
                        <td>
                            <a class="fw-medium text-decoration-none" href="<?= e(route('ops.receipt.supplier', ['id' => $receipt->ma_nha_cung_cap])) ?>"><?= e($receipt->ten) ?></a>
                            <?php if (!empty($receipt->so_dien_thoai) || !empty($receipt->dia_chi)): ?>
                                <div class="small text-secondary">
                                    <?= e($receipt->so_dien_thoai ?: '') ?><?= !empty($receipt->so_dien_thoai) && !empty($receipt->dia_chi) ? ' · ' : '' ?><?= e($receipt->dia_chi ?: '') ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge rounded-pill <?= $isDraft ? 'badge-receipt-draft' : 'badge-receipt-confirmed' ?>">
                                <?= $isDraft ? 'Nháp' : 'Đã xác nhận' ?>
                            </span>
                        </td>
                        <td>
                            <div class="d-flex gap-2 flex-nowrap align-items-center">
                                <a class="btn btn-sm btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipt', ['id' => $receipt->ma_phieu_nhap])) ?>">Xem</a>
                                <?php if ($isDraft && $canManage): ?>
                                    <a class="btn btn-sm btn-outline-primary rounded-pill" href="<?= e(route('ops.receipt.edit', ['id' => $receipt->ma_phieu_nhap])) ?>">Sửa</a>
                                    <form class="d-inline" method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'cancel', 'id' => $receipt->ma_phieu_nhap])) ?>" data-confirm="Hủy phiếu nhập nháp #<?= e($receipt->ma_phieu_nhap) ?>? Toàn bộ dòng hàng chưa xác nhận của phiếu sẽ bị xóa." data-confirm-title="Hủy phiếu nhập nháp" data-submit-once>
                                        <?= csrf_field() ?>
                                        <button class="btn btn-sm btn-outline-danger rounded-pill" type="submit" data-loading-text="Đang hủy...">Hủy</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($receipts->isEmpty()): ?>
                    <tr>
                        <td colspan="4"><div class="ops-empty">Chưa có phiếu nhập phù hợp.</div></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= $receipts->links('operations.partials.pagination') ?>
</section>
<?php $sections['content'] = ob_get_clean(); partial($layout, [], get_defined_vars()); ?>
