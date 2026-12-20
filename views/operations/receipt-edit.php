<?php
$layout = 'layouts.admin';
$sections['title'] = 'Sửa phiếu nhập #' . $receipt->ma_phieu_nhap . ' — FinSpa';
$sections['heading'] = 'Sửa phiếu nhập';
$canConfirm = (new \App\Policies\OperationsPolicy())->allows(auth()->user(), 'manager');
$selectedSupplier = (string) old('ma_nha_cung_cap', $receipt->ma_nha_cung_cap);
$noteValue = (string) old('ghi_chu', $receipt->ghi_chu ?? '');
$selectedProduct = (string) old('ma_san_pham', '');
$total = '0';
foreach ($lines as $line) {
    $total = bcadd($total, bcmul((string) $line->gia_nhap, (string) $line->so_luong, 0), 0);
}
ob_start();
?>
<div class="ops-page-header">
    <div>
        <div class="section-kicker">Phiếu nhập #<?= e($receipt->ma_phieu_nhap) ?></div>
        <h2 class="h4 mb-1">Sửa phiếu nhập #<?= e($receipt->ma_phieu_nhap) ?></h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge rounded-pill badge-receipt-draft">Nháp — chưa cập nhật tồn kho</span>
            <span class="small text-secondary"><?= e($supplier->ten) ?></span>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipt', ['id' => $receipt->ma_phieu_nhap])) ?>">Xem chi tiết</a>
        <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipts')) ?>">Quay lại danh sách</a>
    </div>
</div>

<section class="card-spa no-lift p-4 mb-4">
    <div class="section-kicker mb-1">Thông tin chung</div>
    <h3 class="h5 mb-3">Nhà cung cấp & ghi chú</h3>
    <form method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'update', 'id' => $receipt->ma_phieu_nhap])) ?>" data-submit-once>
        <?= csrf_field() ?>
        <div class="field-group mb-3">
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label" for="edit-receipt-supplier">Nhà cung cấp <span class="text-danger">*</span></label>
                    <select id="edit-receipt-supplier" class="form-select" name="ma_nha_cung_cap" data-supplier-select required>
                        <?php foreach ($suppliers as $item): ?>
                            <option
                                value="<?= e($item->ma_nha_cung_cap) ?>"
                                data-phone="<?= e($item->so_dien_thoai ?? '') ?>"
                                data-address="<?= e($item->dia_chi ?? '') ?>"
                                data-detail-url="<?= e(route('ops.receipt.supplier', ['id' => $item->ma_nha_cung_cap])) ?>"
                                <?= $selectedSupplier === (string) $item->ma_nha_cung_cap ? 'selected' : '' ?>
                            >
                                <?= e($item->ten) ?><?= !(bool) $item->dang_hoat_dong ? ' (đã ngừng hoạt động)' : '' ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <div class="small text-secondary mt-2" data-supplier-preview>
                        <span>SĐT: <strong class="fw-medium text-body" data-supplier-phone><?= e($supplier->so_dien_thoai ?: 'Chưa cập nhật') ?></strong></span>
                        <span class="mx-1">·</span>
                        <span>Địa chỉ: <strong class="fw-medium text-body" data-supplier-address><?= e($supplier->dia_chi ?: 'Chưa cập nhật') ?></strong></span>
                        <a class="ms-2" data-supplier-link href="<?= e(route('ops.receipt.supplier', ['id' => $supplier->ma_nha_cung_cap])) ?>">Xem chi tiết NCC</a>
                    </div>
                </div>
                <div class="col-md-7">
                    <label class="form-label" for="edit-receipt-note">Ghi chú</label>
                    <input id="edit-receipt-note" class="form-control" type="text" name="ghi_chu" maxlength="500" value="<?= e($noteValue) ?>" placeholder="Ghi chú phiếu nhập...">
                </div>
            </div>
        </div>
        <button class="btn btn-outline-primary rounded-pill" type="submit" data-loading-text="Đang lưu...">Lưu thông tin phiếu</button>
    </form>
</section>

<section class="card-spa no-lift p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <div class="section-kicker mb-1">Chi tiết hàng hóa</div>
            <h3 class="h5 mb-0">Sản phẩm trong phiếu nhập</h3>
        </div>
        <span class="small text-secondary"><?= e($lines->count()) ?> dòng · Tổng <?= e(\App\Support\SpaFormat::money($total)) ?></span>
    </div>

    <?php if ($lines->isEmpty()): ?>
        <div class="ops-empty mb-4">Chưa có sản phẩm nào trong phiếu nháp. Thêm sản phẩm ở biểu mẫu bên dưới.</div>
    <?php else: ?>
        <div class="table-responsive mb-4">
            <table class="table table-spa align-middle mb-0">
                <caption class="visually-hidden">Các dòng sản phẩm trong phiếu nhập nháp</caption>
                <thead>
                    <tr>
                        <th scope="col">Sản phẩm</th>
                        <th scope="col">Đơn vị</th>
                        <th scope="col" class="num">Số lượng</th>
                        <th scope="col" class="num">Giá nhập</th>
                        <th scope="col" class="num">Thành tiền</th>
                        <th scope="col">Thao tác</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($lines as $line): ?>
                        <?php $subtotal = bcmul((string) $line->gia_nhap, (string) $line->so_luong, 0); ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e($line->ten) ?></div>
                                <?php if (!empty($line->ma_hien_thi)): ?>
                                    <div class="small text-secondary"><?= e($line->ma_hien_thi) ?></div>
                                <?php endif; ?>
                            </td>
                            <td><?= e($line->don_vi_tinh) ?></td>
                            <td class="num"><?= e(number_format((int) $line->so_luong, 0, ',', '.')) ?></td>
                            <td class="num"><?= e(\App\Support\SpaFormat::money($line->gia_nhap)) ?></td>
                            <td class="num fw-semibold"><?= e(\App\Support\SpaFormat::money($subtotal)) ?></td>
                            <td>
                                <div class="d-flex gap-2 flex-nowrap align-items-center">
                                    <button
                                        class="btn btn-sm btn-outline-primary rounded-pill"
                                        type="button"
                                        data-receipt-pick-line
                                        data-product-id="<?= e($line->ma_san_pham) ?>"
                                        data-quantity="<?= e($line->so_luong) ?>"
                                        data-cost="<?= e($line->gia_nhap) ?>"
                                    >Chọn sửa</button>
                                    <form class="d-inline" method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'line', 'id' => $receipt->ma_phieu_nhap])) ?>" data-confirm="Xóa sản phẩm <?= e($line->ten) ?> khỏi phiếu nháp?" data-confirm-title="Xóa dòng hàng" data-submit-once>
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="ma_san_pham" value="<?= e($line->ma_san_pham) ?>">
                                        <input type="hidden" name="so_luong" value="0">
                                        <input type="hidden" name="gia_nhap" value="0">
                                        <button class="btn btn-sm btn-outline-danger rounded-pill" type="submit" data-loading-text="Đang xóa...">Xóa</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4" class="text-end">Tổng cộng</th>
                        <th class="num invoice-total"><?= e(\App\Support\SpaFormat::money($total)) ?></th>
                        <th></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>

    <div class="border-top pt-4">
        <h4 class="h6 mb-2">Thêm hoặc cập nhật dòng hàng</h4>
        <p class="ops-note mb-3">Chọn sản phẩm để thêm mới hoặc cập nhật số lượng và giá nhập. Nhập số lượng 0 để xóa dòng khỏi phiếu nháp.</p>
        <form method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'line', 'id' => $receipt->ma_phieu_nhap])) ?>" data-receipt-line-form data-submit-once>
            <?= csrf_field() ?>
            <div class="field-group mb-3">
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label" for="receipt-product">Sản phẩm <span class="text-danger">*</span></label>
                        <select id="receipt-product" class="form-select" name="ma_san_pham" required <?= $products->isEmpty() ? 'disabled' : '' ?>>
                            <option value="">Chọn sản phẩm</option>
                            <?php foreach ($products as $product): ?>
                                <option value="<?= e($product->ma_san_pham) ?>" <?= $selectedProduct === (string) $product->ma_san_pham ? 'selected' : '' ?>>
                                    <?= e($product->ma_hien_thi) ?> · <?= e($product->ten) ?> (<?= e($product->don_vi_tinh) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="receipt-quantity">Số lượng <span class="text-danger">*</span></label>
                        <input id="receipt-quantity" class="form-control" name="so_luong" type="number" min="0" max="2147483647" step="1" required value="<?= e(old('so_luong', '')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="receipt-cost">Giá nhập một đơn vị (đồng) <span class="text-danger">*</span></label>
                        <input id="receipt-cost" class="form-control" name="gia_nhap" type="number" min="0" max="999999999999999" step="1" required value="<?= e(old('gia_nhap', '')) ?>">
                    </div>
                </div>
            </div>
            <button class="btn btn-primary rounded-pill" type="submit" <?= $products->isEmpty() ? 'disabled' : '' ?> data-loading-text="Đang lưu...">Lưu dòng hàng</button>
        </form>
    </div>
</section>

<section class="card-spa no-lift p-4">
    <div class="section-kicker mb-1">Hoàn tất hoặc hủy</div>
    <h3 class="h5 mb-2">Xử lý phiếu nháp</h3>
    <p class="ops-note mb-3">Kiểm tra kỹ sản phẩm, số lượng và giá nhập trước khi xác nhận. Sau khi xác nhận, tồn kho sẽ tăng và phiếu không thể sửa hoặc hủy.</p>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($canConfirm): ?>
            <form method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'confirm', 'id' => $receipt->ma_phieu_nhap])) ?>" data-confirm="Xác nhận nhập kho cho phiếu #<?= e($receipt->ma_phieu_nhap) ?>? Phiếu sẽ không thể sửa sau bước này." data-confirm-title="Xác nhận nhập kho" data-submit-once>
                <?= csrf_field() ?>
                <button class="btn btn-primary rounded-pill" type="submit" <?= $lines->isEmpty() ? 'disabled' : '' ?> data-loading-text="Đang xác nhận...">Xác nhận nhập kho</button>
            </form>
        <?php endif; ?>
        <form method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'cancel', 'id' => $receipt->ma_phieu_nhap])) ?>" data-confirm="Hủy phiếu nhập nháp #<?= e($receipt->ma_phieu_nhap) ?>? Toàn bộ dòng hàng nháp của phiếu sẽ bị xóa." data-confirm-title="Hủy phiếu nhập nháp" data-submit-once>
            <?= csrf_field() ?>
            <button class="btn btn-outline-danger rounded-pill" type="submit" data-loading-text="Đang hủy...">Hủy phiếu nháp</button>
        </form>
    </div>
    <?php if (!$canConfirm): ?>
        <div class="form-text mt-2">Chỉ quản lý mới có quyền xác nhận nhập kho.</div>
    <?php elseif ($lines->isEmpty()): ?>
        <div class="form-text mt-2">Thêm ít nhất một sản phẩm vào phiếu trước khi xác nhận nhập kho.</div>
    <?php endif; ?>
</section>
<?php $sections['content'] = ob_get_clean(); partial($layout, [], get_defined_vars()); ?>
