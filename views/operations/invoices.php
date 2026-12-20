<?php
$layout='layouts.admin';
$sections['title']='Quản lý hóa đơn — FinSpa';$sections['heading']='Quản lý hóa đơn';
$isManager=(new \App\Policies\OperationsPolicy())->allows(auth()->user(),'manager');
$selected=request('trang_thai','');$query=request('q','');
ob_start();
?>
<section class="card-spa no-lift p-3 p-md-4 invoice-management">
    <div class="ops-page-header mb-4">
        <div><h2 class="h4 mb-1">Quản lý hóa đơn</h2><p class="ops-note mb-0">Theo dõi hóa đơn và thanh toán tại spa</p></div>
        <a class="btn btn-primary rounded-pill" href="<?= e(route('ops.invoice.create')) ?>"><span aria-hidden="true">＋</span> Lập hóa đơn</a>
    </div>
    <div class="row g-3 mb-4" aria-label="Thống kê hóa đơn">
        <?php foreach(['total'=>'Tổng hóa đơn','paid'=>'Đã thanh toán','cancelled'=>'Đã hủy'] as $key=>$label): ?>
        <div class="col-4"><div class="metric-label"><?= e($label) ?></div><div class="stat-value mt-1"><?= e(number_format($stats->$key,0,',','.')) ?></div></div>
        <?php endforeach; ?>
    </div>
    <form class="d-flex gap-2 mb-3" method="GET" action="<?= e(route('ops.invoices')) ?>" role="search">
        <label class="visually-hidden" for="invoice-search">Tìm mã hóa đơn, khách hàng</label>
        <input class="form-control rounded-pill" id="invoice-search" type="search" name="q" maxlength="100" value="<?= e($query) ?>" placeholder="Tìm mã hóa đơn, khách hàng...">
        <?php if($selected): ?><input type="hidden" name="trang_thai" value="<?= e($selected) ?>"><?php endif; ?>
        <button class="btn btn-outline-primary rounded-pill" type="submit">Tìm</button>
    </form>
    <nav class="invoice-filters d-flex flex-wrap gap-2 mb-3" aria-label="Lọc hóa đơn">
        <?php foreach([''=>'Tất cả','paid'=>'Đã thanh toán','cancelled'=>'Đã hủy','hoan_tien'=>'Hoàn tiền','thu_them'=>'Thu thêm'] as $value=>$label): ?>
        <a class="btn rounded-pill flex-fill <?= $selected===$value?'btn-primary':'btn-light' ?>" href="<?= e(route('ops.invoices',array_filter(['q'=>$query,'trang_thai'=>$value],fn($v)=>$v!==''))) ?>" <?= $selected===$value?'aria-current="page"':'' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="table-responsive invoice-list-table">
        <table class="table table-spa align-middle mb-0">
            <caption class="visually-hidden">Hóa đơn đã thanh toán và đã hủy</caption>
            <thead><tr><th scope="col">Mã HĐ</th><th scope="col">Khách hàng</th><th scope="col" class="num">Tổng tiền</th><th scope="col">Trạng thái</th><th scope="col">Thao tác</th></tr></thead>
            <tbody>
            <?php foreach($rows as $row): ?>
                <tr>
                    <td><a class="fw-semibold" href="<?= e(route('ops.invoice',['id'=>$row->ma_hoa_don])) ?>"><?= e($row->so_hoa_don) ?></a></td>
                    <td><?= e($row->ho_ten) ?></td>
                    <td class="num fw-semibold"><?= e(\App\Support\SpaFormat::money($row->tong_thanh_toan)) ?></td>
                    <td><span class="badge <?= $row->trang_thai==='paid'?'text-bg-success':'text-bg-danger' ?>"><?= $row->trang_thai==='paid'?'Đã thu':'Đã hủy' ?></span></td>
                    <td><div class="d-flex gap-2 flex-nowrap">
                        <a class="btn btn-sm btn-outline-secondary rounded-pill" href="<?= e(route('ops.invoice',['id'=>$row->ma_hoa_don])) ?>">Xem</a>
                        <?php if($row->trang_thai==='paid' && $isManager): ?>
                            <a class="btn btn-sm btn-outline-primary rounded-pill" href="<?= e(route('ops.invoice.adjust',['id'=>$row->ma_hoa_don])) ?>">Điều chỉnh</a>
                            <a class="btn btn-sm btn-outline-danger rounded-pill" href="<?= e(route('ops.invoice.void-form',['id'=>$row->ma_hoa_don])) ?>">Hủy</a>
                        <?php endif; ?>
                    </div></td>
                </tr>
            <?php endforeach; ?>
            <?php if($rows->isEmpty()): ?><tr><td colspan="5"><div class="ops-empty">Chưa có hóa đơn phù hợp.</div></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
    <?= $rows->links() ?>
</section>
<?php $sections['content']=ob_get_clean(); partial($layout,[],get_defined_vars()); ?>
