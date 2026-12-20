<?php
$layout = 'layouts.admin';
$sections['title'] = 'Tạo phiếu nhập — FinSpa';
$sections['heading'] = 'Tạo phiếu nhập';
$canManage = (new \App\Policies\OperationsPolicy())->allows(auth()->user(), 'manager');
$selectedSupplier = (string) old('ma_nha_cung_cap', '');
ob_start();
?>
<div class="ops-page-header">
    <div>
        <div class="section-kicker">Tạo mới</div>
        <h2 class="h4">Tạo phiếu nhập</h2>
        <p class="ops-note mb-0">Chọn nhà cung cấp để tạo phiếu nháp, sau đó thêm từng mỹ phẩm và số lượng nhập kho.</p>
    </div>
    <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipts')) ?>">Quay lại danh sách</a>
</div>

<?php if ($drafts->isNotEmpty()): ?>
    <details class="card-spa no-lift p-3 mb-4">
        <summary>Tiếp tục phiếu nhập nháp (<?= e($drafts->count()) ?>)</summary>
        <div class="d-flex flex-wrap gap-2 mt-3">
            <?php foreach ($drafts as $draft): ?>
                <a class="btn btn-outline-secondary btn-sm rounded-pill" href="<?= e(route('ops.receipt.edit', ['id' => $draft->ma_phieu_nhap])) ?>">
                    #<?= e($draft->ma_phieu_nhap) ?> · <?= e($draft->ten_nha_cung_cap) ?>
                </a>
            <?php endforeach; ?>
        </div>
    </details>
<?php endif; ?>

<div class="row g-4 mb-4">
    <div class="<?= $canManage ? 'col-lg-7' : 'col-lg-8' ?>">
        <section class="card-spa no-lift p-4 h-100">
            <div class="section-kicker mb-1">Phiếu nhập hàng</div>
            <h3 class="h5 mb-3">Lập phiếu nhập</h3>
            <form method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'draft'])) ?>" data-submit-once>
                <?= csrf_field() ?>
                <div class="field-group mb-3">
                    <div class="mb-3">
                        <label class="form-label" for="receipt-supplier">Nhà cung cấp <span class="text-danger">*</span></label>
                        <select id="receipt-supplier" class="form-select" name="ma_nha_cung_cap" data-supplier-select required <?= $suppliers->isEmpty() ? 'disabled' : '' ?>>
                            <option value="">Chọn nhà cung cấp</option>
                            <?php foreach ($suppliers as $supplier): ?>
                                <option
                                    value="<?= e($supplier->ma_nha_cung_cap) ?>"
                                    data-phone="<?= e($supplier->so_dien_thoai ?? '') ?>"
                                    data-address="<?= e($supplier->dia_chi ?? '') ?>"
                                    data-detail-url="<?= e(route('ops.receipt.supplier', ['id' => $supplier->ma_nha_cung_cap])) ?>"
                                    <?= $selectedSupplier === (string) $supplier->ma_nha_cung_cap ? 'selected' : '' ?>
                                >
                                    <?= e($supplier->ten) ?><?= !empty($supplier->so_dien_thoai) ? ' · ' . e($supplier->so_dien_thoai) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="small text-secondary mt-2" data-supplier-preview hidden>
                            <span>SĐT: <strong class="fw-medium text-body" data-supplier-phone>Chưa cập nhật</strong></span>
                            <span class="mx-1">·</span>
                            <span>Địa chỉ: <strong class="fw-medium text-body" data-supplier-address>Chưa cập nhật</strong></span>
                            <a class="ms-2" data-supplier-link href="#">Xem chi tiết NCC</a>
                        </div>
                        <?php if ($suppliers->isEmpty()): ?>
                            <div class="form-text text-danger">Chưa có nhà cung cấp đang hoạt động. <?= $canManage ? 'Thêm nhà cung cấp ở khung bên cạnh trước khi lập phiếu.' : 'Vui lòng liên hệ quản lý để thêm nhà cung cấp.' ?></div>
                        <?php endif; ?>
                    </div>
                    <div>
                        <label class="form-label" for="receipt-note">Ghi chú</label>
                        <textarea id="receipt-note" class="form-control" name="ghi_chu" rows="3" maxlength="500" placeholder="Số chứng từ giao hàng, đợt nhập hoặc lưu ý kiểm nhận..."><?= e(old('ghi_chu', '')) ?></textarea>
                    </div>
                </div>
                <button class="btn btn-primary rounded-pill" type="submit" <?= $suppliers->isEmpty() ? 'disabled' : '' ?> data-loading-text="Đang tạo...">Tạo phiếu nháp</button>
            </form>
        </section>
    </div>

    <?php if ($canManage): ?>
        <div class="col-lg-5">
            <section id="supplier-create" class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-1">Nhà cung cấp</div>
                <h3 class="h5 mb-3">Thêm nhà cung cấp mới</h3>
                <form method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'supplier'])) ?>" data-submit-once>
                    <?= csrf_field() ?>
                    <div class="field-group mb-3">
                        <div class="mb-3">
                            <label class="form-label" for="supplier-name">Tên nhà cung cấp <span class="text-danger">*</span></label>
                            <input id="supplier-name" class="form-control" name="ten" maxlength="150" required value="<?= e(old('ten', '')) ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="supplier-phone">Điện thoại</label>
                            <input id="supplier-phone" class="form-control" name="so_dien_thoai" maxlength="25" value="<?= e(old('so_dien_thoai', '')) ?>">
                        </div>
                        <div>
                            <label class="form-label" for="supplier-address">Địa chỉ</label>
                            <input id="supplier-address" class="form-control" name="dia_chi" maxlength="500" value="<?= e(old('dia_chi', '')) ?>">
                        </div>
                    </div>
                    <button class="btn btn-outline-primary rounded-pill" type="submit" data-loading-text="Đang lưu...">Lưu nhà cung cấp</button>
                </form>
            </section>
        </div>
    <?php endif; ?>
</div>

<section class="card-spa no-lift p-4">
    <div class="ops-page-header mb-3">
        <div>
            <div class="section-kicker mb-1">Danh bạ</div>
            <h3 class="h5 mb-0">Danh sách nhà cung cấp đã lưu</h3>
        </div>
        <a class="btn btn-outline-secondary btn-sm rounded-pill" href="<?= e(route('ops.receipt.suppliers')) ?>">Mở trang nhà cung cấp</a>
    </div>
    <?php if ($allSuppliers->isEmpty()): ?>
        <div class="ops-empty mb-0">Chưa có nhà cung cấp nào.</div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <caption class="visually-hidden">Danh sách nhà cung cấp đã lưu</caption>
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
                    <?php foreach ($allSuppliers as $item): ?>
                        <tr>
                            <td>
                                <a class="fw-semibold text-decoration-none" href="<?= e(route('ops.receipt.supplier', ['id' => $item->ma_nha_cung_cap])) ?>"><?= e($item->ten) ?></a>
                            </td>
                            <td><?= e($item->so_dien_thoai ?: 'Chưa cập nhật') ?></td>
                            <td><?= e($item->dia_chi ?: 'Chưa cập nhật') ?></td>
                            <td class="num"><?= e(number_format((int) ($item->so_phieu_nhap ?? 0), 0, ',', '.')) ?></td>
                            <td>
                                <span class="badge rounded-pill <?= (bool) $item->dang_hoat_dong ? 'text-bg-success' : 'text-bg-secondary' ?>">
                                    <?= (bool) $item->dang_hoat_dong ? 'Đang hoạt động' : 'Ngừng hoạt động' ?>
                                </span>
                            </td>
                            <td>
                                <a class="btn btn-sm btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipt.supplier', ['id' => $item->ma_nha_cung_cap])) ?>">Xem chi tiết</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
<?php $sections['content'] = ob_get_clean(); partial($layout, [], get_defined_vars()); ?>
