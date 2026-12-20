<section class="card-spa no-lift p-4 mb-4">
<h3 class="h5">Lịch sử điều chỉnh tiền</h3>
<div class="row g-3 mb-3">
<?php foreach(['original'=>'Thu ban đầu','extra'=>'Thu thêm','refunded'=>'Hoàn riêng','voided'=>'Hoàn khi hủy','remaining'=>'Số tiền còn giữ'] as $key=>$label): ?>
<div class="col-6 col-lg"><div class="small text-secondary"><?= e($label) ?></div><strong><?= e(\App\Support\SpaFormat::money($balance[$key])) ?></strong></div>
<?php endforeach; ?></div>
<p class="ops-note">Các khoản điều chỉnh tiền được ghi nhận riêng; dòng hàng, kho và quyền lợi thẻ của hóa đơn gốc được giữ nguyên.</p>
<div class="table-responsive"><table class="table table-spa align-middle"><thead><tr><th>Thời điểm / Người xử lý</th><th>Loại / Phương thức</th><th class="num">Số tiền</th><th>Lý do</th></tr></thead><tbody>
<?php foreach($entries as $entry): ?><tr><td><?= e(\App\Support\SpaFormat::time($entry->thuc_hien_at)) ?><br><?= e($entry->ten_nguoi_xu_ly) ?></td><td><?= e(\App\Support\SpaFormat::status($entry->loai)) ?><br><?= e(\App\Support\SpaFormat::status($entry->phuong_thuc)) ?></td><td class="num"><?= e(\App\Support\SpaFormat::money($entry->so_tien)) ?></td><td><?= e($entry->ly_do) ?></td></tr><?php endforeach; ?>
<?php if(count($entries)===0): ?><tr><td colspan="4" class="text-secondary">Chưa có điều chỉnh tiền.</td></tr><?php endif; ?>
</tbody></table></div></section>
