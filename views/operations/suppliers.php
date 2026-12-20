<?php
$layout = 'layouts.admin';
$sections['title'] = 'Nhà cung cấp — FinSpa';
$sections['heading'] = 'Nhà cung cấp';
$canManage = (new \App\Policies\OperationsPolicy())->allows(auth()->user(), 'manager');
$query = $q ?? '';
ob_start();
?>
<section class="card-spa no-lift p-3 p-md-4 receipt-management">
    <div class="ops-page-header mb-4">
        <div>
            <div class="section-kicker">Kho mỹ phẩm · Nhà cung cấp</div>
            <h2 class="h4 mb-1">Danh sách nhà cung cấp</h2>
            <p class="ops-note mb-0">Tra cứu thông tin liên hệ, địa chỉ và lịch sử nhập hàng của từng nhà cung cấp.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipts')) ?>">Danh sách phiếu nhập</a>
            <?php if ($canManage): ?>
                <a class="btn btn-primary rounded-pill" href="<?= e(route('ops.receipt.create')) ?>"><span aria-hidden="true">＋</span> Tạo phiếu nhập</a>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($canManage): ?>
        <details class="card-spa no-lift p-3 mb-4">
            <summary class="fw-semibold">Thêm nhà cung cấp mới</summary>
            <form class="mt-3" method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'supplier'])) ?>" data-submit-once>
                <?= csrf_field() ?>
                <input type="hidden" name="redirect" value="suppliers">
                <div class="row g-3 align-items-end">
                    <div class="col-md-4">
                        <label class="form-label" for="sup-dir-name">Tên nhà cung cấp <span class="text-danger">*</span></label>
                        <input id="sup-dir-name" class="form-control" name="ten" maxlength="150" required value="<?= e(old('ten', '')) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="sup-dir-phone">Số điện thoại</label>
                        <input id="sup-dir-phone" class="form-control" name="so_dien_thoai" maxlength="25" value="<?= e(old('so_dien_thoai', '')) ?>">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="sup-dir-address">Địa chỉ</label>
                        <input id="sup-dir-address" class="form-control" name="dia_chi" maxlength="500" value="<?= e(old('dia_chi', '')) ?>">
                    </div>
                    <div class="col-12">
                        <button class="btn btn-outline-primary rounded-pill" type="submit" data-loading-text="Đang lưu...">Lưu nhà cung cấp</button>
                    </div>
                </div>
            </form>
        </details>
    <?php endif; ?>

    <form class="d-flex gap-2 mb-3" method="GET" action="<?= e(route('ops.receipt.suppliers')) ?>" role="search">
        <label class="visually-hidden" for="supplier-search">Tìm tên, số điện thoại, địa chỉ nhà cung cấp</label>
        <input class="form-control rounded-pill" id="supplier-search" type="search" name="q" maxlength="100" value="<?= e($query) ?>" placeholder="Tìm tên, số điện thoại, địa chỉ nhà cung cấp...">
        <button class="btn btn-outline-primary rounded-pill" type="submit">Tìm</button>
    </form>

    <div class="table-responsive receipt-list-table">
        <table class="table table-spa align-middle mb-0">
            <caption class="visually-hidden">Danh sách nhà cung cấp mỹ phẩm</caption>
            <thead>
                <tr>
                    <th scope="col">Nhà cung cấp</th>
                    <th scope="col">Số điện thoại</th>
                    <th scope="col">Địa chỉ</th>
                    <th scope="col" class="num">Số phiếu nhập</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($suppliers as $supplier): ?>
                    <tr>
                        <td>
                            <a class="fw-semibold text-decoration-none" href="<?= e(route('ops.receipt.supplier', ['id' => $supplier->ma_nha_cung_cap])) ?>"><?= e($supplier->ten) ?></a>
                        </td>
                        <td><?= e($supplier->so_dien_thoai ?: 'Chưa cập nhật') ?></td>
                        <td><?= e($supplier->dia_chi ?: 'Chưa cập nhật') ?></td>
                        <td class="num"><?= e(number_format((int) ($supplier->so_phieu_nhap ?? 0), 0, ',', '.')) ?></td>
                        <td>
                            <span class="badge rounded-pill <?= (bool) $supplier->dang_hoat_dong ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                <?= (bool) $supplier->dang_hoat_dong ? 'Đang hoạt động' : 'Ngừng hoạt động' ?>
                            </span>
                        </td>
                        <td>
                            <a class="btn btn-sm btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipt.supplier', ['id' => $supplier->ma_nha_cung_cap])) ?>">Xem chi tiết</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($suppliers->isEmpty()): ?>
                    <tr>
                        <td colspan="6"><div class="ops-empty">Chưa có nhà cung cấp phù hợp.</div></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= $suppliers->links('operations.partials.pagination') ?>
</section>
<?php $sections['content'] = ob_get_clean(); partial($layout, [], get_defined_vars()); ?>
