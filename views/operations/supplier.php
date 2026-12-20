<?php
$layout = 'layouts.admin';
$sections['title'] = $supplier->ten . ' — Nhà cung cấp — FinSpa';
$sections['heading'] = 'Chi tiết nhà cung cấp';
$canManage = (new \App\Policies\OperationsPolicy())->allows(auth()->user(), 'manager');
$isActive = (bool) $supplier->dang_hoat_dong;
$nameValue = (string) old('ten', $supplier->ten);
$phoneValue = (string) old('so_dien_thoai', $supplier->so_dien_thoai ?? '');
$addressValue = (string) old('dia_chi', $supplier->dia_chi ?? '');
$activeValue = (string) old('dang_hoat_dong', $isActive ? '1' : '0');
ob_start();
?>
<div class="ops-page-header">
    <div>
        <div class="section-kicker">Nhà cung cấp #<?= e($supplier->ma_nha_cung_cap) ?></div>
        <h2 class="h4 mb-1"><?= e($supplier->ten) ?></h2>
        <span class="badge rounded-pill <?= $isActive ? 'text-bg-success' : 'text-bg-secondary' ?>">
            <?= $isActive ? 'Đang hoạt động' : 'Ngừng hoạt động' ?>
        </span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipt.suppliers')) ?>">Danh sách nhà cung cấp</a>
        <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipts')) ?>">Danh sách phiếu nhập</a>
        <?php if ($canManage): ?>
            <a class="btn btn-primary rounded-pill" href="<?= e(route('ops.receipt.create')) ?>"><span aria-hidden="true">＋</span> Tạo phiếu nhập</a>
        <?php endif; ?>
    </div>
</div>

<section class="card-spa no-lift p-4 mb-4">
    <div class="section-kicker mb-2">Thông tin chi tiết</div>
    <dl class="row detail-list mb-0">
        <dt class="col-sm-3">Mã nhà cung cấp</dt>
        <dd class="col-sm-9">#<?= e($supplier->ma_nha_cung_cap) ?></dd>
        <dt class="col-sm-3">Tên nhà cung cấp</dt>
        <dd class="col-sm-9 fw-semibold"><?= e($supplier->ten) ?></dd>
        <dt class="col-sm-3">Số điện thoại</dt>
        <dd class="col-sm-9"><?= e($supplier->so_dien_thoai ?: 'Chưa cập nhật') ?></dd>
        <dt class="col-sm-3">Địa chỉ</dt>
        <dd class="col-sm-9"><?= e($supplier->dia_chi ?: 'Chưa cập nhật') ?></dd>
        <dt class="col-sm-3">Trạng thái</dt>
        <dd class="col-sm-9"><?= $isActive ? 'Đang hoạt động' : 'Ngừng hoạt động' ?></dd>
        <dt class="col-sm-3">Ngày tạo</dt>
        <dd class="col-sm-9"><?= e(\App\Support\SpaFormat::time($supplier->created_at)) ?></dd>
        <dt class="col-sm-3">Cập nhật lần cuối</dt>
        <dd class="col-sm-9 mb-0"><?= e(\App\Support\SpaFormat::time($supplier->updated_at)) ?></dd>
    </dl>
</section>

<?php if ($canManage): ?>
    <section class="card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Chỉnh sửa</div>
        <h3 class="h5 mb-3">Cập nhật thông tin nhà cung cấp</h3>
        <form method="POST" action="<?= e(route('ops.receipt.supplier.update', ['id' => $supplier->ma_nha_cung_cap])) ?>" data-submit-once>
            <?= csrf_field() ?>
            <div class="field-group mb-3">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label" for="edit-supplier-name">Tên nhà cung cấp <span class="text-danger">*</span></label>
                        <input id="edit-supplier-name" class="form-control" name="ten" maxlength="150" required value="<?= e($nameValue) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="edit-supplier-phone">Số điện thoại</label>
                        <input id="edit-supplier-phone" class="form-control" name="so_dien_thoai" maxlength="25" value="<?= e($phoneValue) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="edit-supplier-status">Trạng thái</label>
                        <select id="edit-supplier-status" class="form-select" name="dang_hoat_dong">
                            <option value="1" <?= $activeValue === '1' ? 'selected' : '' ?>>Đang hoạt động</option>
                            <option value="0" <?= $activeValue === '0' ? 'selected' : '' ?>>Ngừng hoạt động</option>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label" for="edit-supplier-address">Địa chỉ</label>
                        <input id="edit-supplier-address" class="form-control" name="dia_chi" maxlength="500" value="<?= e($addressValue) ?>">
                    </div>
                </div>
            </div>
            <button class="btn btn-outline-primary rounded-pill" type="submit" data-loading-text="Đang lưu...">Lưu cập nhật</button>
        </form>
    </section>
<?php endif; ?>

<section class="card-spa no-lift p-4">
    <div class="section-kicker mb-1">Lịch sử nhập hàng</div>
    <h3 class="h5 mb-3">Phiếu nhập từ nhà cung cấp này</h3>
    <div class="table-responsive">
        <table class="table table-spa align-middle mb-0">
            <caption class="visually-hidden">Danh sách phiếu nhập của nhà cung cấp <?= e($supplier->ten) ?></caption>
            <thead>
                <tr>
                    <th scope="col">Phiếu</th>
                    <th scope="col">Ngày lập</th>
                    <th scope="col">Người lập</th>
                    <th scope="col">Ghi chú</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Thao tác</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($receipts as $receipt): ?>
                    <?php $isDraft = $receipt->trang_thai === 'draft'; ?>
                    <tr>
                        <td><a class="fw-semibold" href="<?= e(route('ops.receipt', ['id' => $receipt->ma_phieu_nhap])) ?>">#<?= e($receipt->ma_phieu_nhap) ?></a></td>
                        <td><?= e(\App\Support\SpaFormat::time($receipt->created_at)) ?></td>
                        <td><?= e($receipt->ten_nv_lap ?: 'Không xác định') ?></td>
                        <td><?= e($receipt->ghi_chu ?: 'Không có') ?></td>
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
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if ($receipts->isEmpty()): ?>
                    <tr>
                        <td colspan="6"><div class="ops-empty">Nhà cung cấp này chưa có phiếu nhập nào.</div></td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= $receipts->links('operations.partials.pagination') ?>
</section>
<?php $sections['content'] = ob_get_clean(); partial($layout, [], get_defined_vars()); ?>
