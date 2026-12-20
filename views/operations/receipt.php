<?php
$layout = 'layouts.admin';
$sections['title'] = 'Chi tiết phiếu nhập #' . $receipt->ma_phieu_nhap . ' — FinSpa';
$sections['heading'] = 'Chi tiết phiếu nhập';
$isDraft = $receipt->trang_thai === 'draft';
$canConfirm = (new \App\Policies\OperationsPolicy())->allows(auth()->user(), 'manager');
$total = '0';
foreach ($lines as $line) {
    $total = bcadd($total, bcmul((string) $line->gia_nhap, (string) $line->so_luong, 0), 0);
}
ob_start();
?>
<div class="ops-page-header">
    <div>
        <div class="section-kicker">Phiếu nhập #<?= e($receipt->ma_phieu_nhap) ?></div>
        <h2 class="h4 mb-1"><?= e($supplier->ten) ?></h2>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <span class="badge rounded-pill <?= $isDraft ? 'badge-receipt-draft' : 'badge-receipt-confirmed' ?>">
                <?= $isDraft ? 'Nháp — chưa cập nhật tồn kho' : 'Đã xác nhận — không được sửa' ?>
            </span>
            <span class="small text-secondary">Lập lúc <?= e(\App\Support\SpaFormat::time($receipt->created_at)) ?></span>
        </div>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($isDraft && $canConfirm): ?>
            <a class="btn btn-primary rounded-pill" href="<?= e(route('ops.receipt.edit', ['id' => $receipt->ma_phieu_nhap])) ?>">Sửa phiếu</a>
        <?php endif; ?>
        <a class="btn btn-outline-secondary rounded-pill" href="<?= e(route('ops.receipts')) ?>">Danh sách phiếu nhập</a>
    </div>
</div>

<section class="card-spa no-lift p-4 mb-4">
    <div class="section-kicker mb-2">Thông tin chung</div>
    <dl class="row detail-list mb-0">
        <dt class="col-sm-3">Mã phiếu</dt>
        <dd class="col-sm-9">#<?= e($receipt->ma_phieu_nhap) ?></dd>
        <dt class="col-sm-3">Nhà cung cấp</dt>
        <dd class="col-sm-9">
            <a class="fw-semibold text-decoration-none" href="<?= e(route('ops.receipt.supplier', ['id' => $supplier->ma_nha_cung_cap])) ?>"><?= e($supplier->ten) ?></a>
            <?php if (!(bool) $supplier->dang_hoat_dong): ?>
                <span class="badge text-bg-secondary ms-1">Ngừng hoạt động</span>
            <?php endif; ?>
            <a class="small ms-2" href="<?= e(route('ops.receipt.supplier', ['id' => $supplier->ma_nha_cung_cap])) ?>">Xem chi tiết nhà cung cấp</a>
        </dd>
        <dt class="col-sm-3">SĐT nhà cung cấp</dt>
        <dd class="col-sm-9"><?= e($supplier->so_dien_thoai ?: 'Chưa cập nhật') ?></dd>
        <dt class="col-sm-3">Địa chỉ nhà cung cấp</dt>
        <dd class="col-sm-9"><?= e($supplier->dia_chi ?: 'Chưa cập nhật') ?></dd>
        <dt class="col-sm-3">Người lập</dt>
        <dd class="col-sm-9"><?= e($creatorName ?: 'Không xác định') ?> · <?= e(\App\Support\SpaFormat::time($receipt->created_at)) ?></dd>
        <?php if (!$isDraft): ?>
            <dt class="col-sm-3">Xác nhận nhập kho</dt>
            <dd class="col-sm-9"><?= e($confirmerName ?: 'Không xác định') ?> · <?= e(\App\Support\SpaFormat::time($receipt->xac_nhan_at)) ?></dd>
        <?php endif; ?>
        <dt class="col-sm-3">Ghi chú</dt>
        <dd class="col-sm-9"><?= e($receipt->ghi_chu ?: 'Không có') ?></dd>
        <dt class="col-sm-3">Tổng giá trị nhập</dt>
        <dd class="col-sm-9 mb-0 fw-semibold"><?= e(\App\Support\SpaFormat::money($total)) ?></dd>
    </dl>
</section>

<section class="card-spa no-lift p-4 mb-4">
    <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
        <div>
            <div class="section-kicker mb-1">Chi tiết</div>
            <h3 class="h5 mb-0">Danh sách mỹ phẩm nhập kho</h3>
        </div>
        <span class="small text-secondary"><?= e($lines->count()) ?> dòng</span>
    </div>
    <?php if ($lines->isEmpty()): ?>
        <div class="ops-empty mb-0">
            Phiếu nhập chưa có sản phẩm nào.
            <?php if ($isDraft && $canConfirm): ?>
                <a href="<?= e(route('ops.receipt.edit', ['id' => $receipt->ma_phieu_nhap])) ?>">Thêm sản phẩm vào phiếu nháp</a>.
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <caption class="visually-hidden">Chi tiết nhập hàng</caption>
                <thead>
                    <tr>
                        <th scope="col">Sản phẩm</th>
                        <th scope="col">Đơn vị</th>
                        <th scope="col" class="num">Số lượng</th>
                        <th scope="col" class="num">Giá nhập</th>
                        <th scope="col" class="num">Thành tiền</th>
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
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="4" class="text-end">Tổng cộng</th>
                        <th class="num invoice-total"><?= e(\App\Support\SpaFormat::money($total)) ?></th>
                    </tr>
                </tfoot>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php if ($isDraft && $canConfirm): ?>
    <section class="card-spa no-lift p-4">
        <div class="section-kicker mb-1">Xử lý phiếu nháp</div>
        <h3 class="h5 mb-2">Xác nhận nhập kho hoặc chỉnh sửa</h3>
        <p class="ops-note mb-3">Tồn kho chỉ được cộng khi quản lý bấm xác nhận nhập kho. Sau khi xác nhận, phiếu nhập sẽ khóa và không thể sửa hoặc hủy.</p>
        <div class="d-flex flex-wrap gap-2">
            <form method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'confirm', 'id' => $receipt->ma_phieu_nhap])) ?>" data-confirm="Xác nhận nhập kho cho phiếu #<?= e($receipt->ma_phieu_nhap) ?>? Tồn kho sẽ được cộng và phiếu không thể sửa sau bước này." data-confirm-title="Xác nhận nhập kho" data-submit-once>
                <?= csrf_field() ?>
                <button class="btn btn-primary rounded-pill" type="submit" <?= $lines->isEmpty() ? 'disabled' : '' ?> data-loading-text="Đang xác nhận...">Xác nhận nhập kho</button>
            </form>
            <a class="btn btn-outline-primary rounded-pill" href="<?= e(route('ops.receipt.edit', ['id' => $receipt->ma_phieu_nhap])) ?>">Sửa phiếu</a>
            <form method="POST" action="<?= e(route('ops.receipt.action', ['action' => 'cancel', 'id' => $receipt->ma_phieu_nhap])) ?>" data-confirm="Hủy phiếu nhập nháp #<?= e($receipt->ma_phieu_nhap) ?>? Toàn bộ dòng hàng nháp của phiếu sẽ bị xóa." data-confirm-title="Hủy phiếu nhập nháp" data-submit-once>
                <?= csrf_field() ?>
                <button class="btn btn-outline-danger rounded-pill" type="submit" data-loading-text="Đang hủy...">Hủy phiếu nháp</button>
            </form>
        </div>
        <?php if ($lines->isEmpty()): ?>
            <div class="form-text mt-2">Cần ít nhất một sản phẩm trong phiếu trước khi xác nhận nhập kho.</div>
        <?php endif; ?>
    </section>
<?php elseif ($isDraft): ?>
    <div class="alert alert-light border mb-0" role="status">
        Phiếu nhập đang ở trạng thái nháp. Chỉ quản lý mới có quyền tạo, chỉnh sửa, hủy hoặc xác nhận nhập kho.
    </div>
<?php else: ?>
    <div class="alert alert-light border mb-0" role="status">
        Phiếu nhập đã xác nhận và cộng tồn kho. Phiếu đã xác nhận không thể sửa hoặc hủy; nếu có sai lệch tồn thực tế, quản lý thao tác tại mục <a href="<?= e(route('ops.inventory')) ?>">Kho mỹ phẩm → Tồn kho</a>.
    </div>
<?php endif; ?>
<?php $sections['content'] = ob_get_clean(); partial($layout, [], get_defined_vars()); ?>
