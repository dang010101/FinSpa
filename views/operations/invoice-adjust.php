<?php $layout='layouts.admin'; $sections['title']='Điều chỉnh hóa đơn — FinSpa'; $sections['heading']='Điều chỉnh hóa đơn'; ob_start(); ?>
<div class="ops-page-header"><div><h2 class="h4"><?= e($invoice->so_hoa_don) ?></h2><p class="ops-note"><?= e($customer->ho_ten) ?></p></div><a class="btn btn-outline-secondary" href="<?= e(route('ops.invoice',['id'=>$invoice->ma_hoa_don])) ?>">Xem hóa đơn gốc</a></div>
<section class="card-spa no-lift p-4 mb-4"><h3 class="h5">Ghi nhận thu thêm / hoàn tiền</h3>
<p class="ops-note">Chỉ ghi nhận khi đã thu hoặc hoàn tiền thực tế. Hoàn tối đa <?= e(\App\Support\SpaFormat::money($balance['remaining'])) ?>. Hóa đơn gốc và các dòng hàng được giữ nguyên.</p>
<form method="POST" action="<?= e(route('ops.invoice.adjust.store',['id'=>$invoice->ma_hoa_don])) ?>" data-submit-once data-confirm="Xác nhận khoản thu thêm hoặc hoàn tiền thực tế?">
<?= csrf_field() ?><input type="hidden" name="idempotency_key" value="<?= e(old('idempotency_key',uuid())) ?>">
<div class="row g-3">
<div class="col-md-4"><label class="form-label" for="adjust-type">Loại giao dịch</label><select id="adjust-type" name="loai" class="form-select" required><?php foreach(['thu_them'=>'Thu thêm','hoan_tien'=>'Hoàn tiền'] as $v=>$label): ?><option value="<?= e($v) ?>" <?= old('loai')===$v?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="col-md-4"><label class="form-label" for="adjust-amount">Số tiền (₫)</label><input id="adjust-amount" class="form-control" name="so_tien" type="number" min="1" max="999999999999999" step="1" required value="<?= e(old('so_tien')) ?>"></div>
<div class="col-md-4"><label class="form-label" for="adjust-method">Phương thức</label><select id="adjust-method" class="form-select" name="phuong_thuc" required><?php foreach(['tien_mat'=>'Tiền mặt','chuyen_khoan'=>'Chuyển khoản'] as $v=>$label): ?><option value="<?= e($v) ?>" <?= old('phuong_thuc')===$v?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div>
<div class="col-12"><label class="form-label" for="adjust-reason">Lý do (10–500 ký tự)</label><textarea id="adjust-reason" class="form-control" name="ly_do" minlength="10" maxlength="500" required><?= e(old('ly_do')) ?></textarea></div>
<div class="col-12"><div class="form-check"><input id="adjust-confirm" class="form-check-input" type="checkbox" name="xac_nhan" value="1" required <?= old('xac_nhan')?'checked':'' ?>><label class="form-check-label" for="adjust-confirm">Tôi đã kiểm chứng khoản thu/hoàn thực tế và xác nhận ghi nhận</label></div></div>
</div><button class="btn btn-primary mt-3" type="submit" data-loading-text="Đang ghi nhận...">Ghi nhận điều chỉnh</button>
</form></section>
<?php partial('operations.invoice-adjustments',get_defined_vars()); ?>
<?php $sections['content']=ob_get_clean(); partial($layout,[],get_defined_vars()); ?>
