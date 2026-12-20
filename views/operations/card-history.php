<?php
$layout='layouts.admin';
$title=match($mode){'usage'=>'Lịch sử sử dụng','renewals'=>'Yêu cầu gia hạn',default=>'Lịch sử điều chỉnh'};
$listRoute=match($mode){'usage'=>'ops.card.usages','renewals'=>'ops.card.requests',default=>'ops.card.adjustments'};
$isManager=(new \App\Policies\OperationsPolicy())->allows(auth()->user(),'manager');
$canRequest=(new \App\Policies\OperationsPolicy())->allows(auth()->user(),'card.request');
$sections['title']=$title.' — FinSpa';
$sections['heading']=$title;
ob_start();
?>
<div class="ops-page-header">
    <div>
        <div class="section-kicker">Thẻ liệu trình</div>
        <h2 class="h4"><?= e($title) ?></h2>
        <p class="ops-note mb-0"><?php if($mode==='usage'): ?>Theo dõi lượt giữ, đã dùng và giải phóng. Số buổi còn lại là số hiện tại của dịch vụ, bao gồm lượt đang giữ.<?php elseif($mode==='renewals'): ?>Tiếp nhận tại chi tiết thẻ. Quản lý phê duyệt hoặc từ chối yêu cầu đang chờ.<?php else: ?>Tra cứu gia hạn, hoàn lượt và thu hồi thẻ. <?= $isManager ? 'Quản lý xác nhận duyệt hoặc từ chối các yêu cầu đang chờ.' : 'Lễ tân gửi yêu cầu gia hạn hoặc hoàn lượt tại chi tiết thẻ để quản lý xác nhận duyệt hoặc từ chối.' ?><?php endif; ?></p>
    </div>
    <a class="btn btn-outline-secondary" href="<?= e(route('ops.cards')) ?>"><?= $mode==='renewals'?'Chọn thẻ tiếp nhận gia hạn':'Thẻ đã cấp' ?></a>
</div>
<?php if($mode==='renewals' && $isManager && !empty($pendingRefundCount)): ?>
<div class="alert alert-info d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <span>Hiện có <strong><?= e($pendingRefundCount) ?></strong> yêu cầu hoàn lượt đang chờ quản lý xác nhận duyệt hoặc từ chối.</span>
    <a class="btn btn-sm btn-outline-primary" href="<?= e(route('ops.card.adjustments',['loai'=>'hoan_luot','trang_thai'=>'pending'])) ?>">Xem yêu cầu hoàn lượt</a>
</div>
<?php endif; ?>
<div class="filter-bar mb-3">
    <form class="row g-2 align-items-end" method="GET" action="<?= e(route($listRoute)) ?>">
        <div class="<?= $mode==='adjustments' ? 'col-12 col-md-5 col-lg-4' : 'col-12 col-md-8 col-lg-6' ?>">
            <label class="form-label" for="card-history-q">Tìm kiếm</label>
            <input class="form-control" id="card-history-q" name="q" type="search" maxlength="100" value="<?= e(request('q')) ?>" placeholder="Mã thẻ, họ tên hoặc số điện thoại">
        </div>
        <?php if($mode==='adjustments'): ?>
        <div class="col-6 col-md-3 col-lg-3">
            <label class="form-label" for="card-history-loai">Loại yêu cầu</label>
            <select class="form-select" id="card-history-loai" name="loai">
                <option value="">Tất cả loại</option>
                <?php foreach(['gia_han'=>'Gia hạn','hoan_luot'=>'Hoàn lượt','thu_hoi'=>'Thu hồi'] as $val=>$label): ?>
                    <option value="<?= e($val) ?>" <?= request('loai')===$val ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-4 col-lg-3">
            <label class="form-label" for="card-history-status">Trạng thái</label>
            <select class="form-select" id="card-history-status" name="trang_thai">
                <option value="">Tất cả trạng thái</option>
                <?php foreach(['pending'=>'Chờ xác nhận','approved'=>'Đã duyệt','rejected'=>'Từ chối'] as $val=>$label): ?>
                    <option value="<?= e($val) ?>" <?= request('trang_thai')===$val ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <?php endif; ?>
        <div class="col-auto d-flex gap-2">
            <button class="btn btn-primary" type="submit">Lọc</button>
            <a class="btn btn-outline-secondary" href="<?= e(route($listRoute)) ?>">Xóa lọc</a>
        </div>
    </form>
</div>
<div class="card-spa no-lift overflow-hidden">
    <div class="table-responsive card-history-table">
        <table class="table table-spa align-middle mb-0">
            <caption class="visually-hidden"><?= e($title) ?></caption>
            <thead><tr>
                <th scope="col">Thẻ / Khách hàng</th>
                <?php if($mode==='usage'): ?>
                    <th scope="col">Dịch vụ / Lịch hẹn</th><th scope="col">Số buổi hiện tại</th><th scope="col">Thời gian</th><th scope="col">Trạng thái / Lý do</th>
                <?php else: ?>
                    <th scope="col">Yêu cầu</th><th scope="col">Tiếp nhận / Quyết định</th><th scope="col">Trạng thái / Lý do</th><th scope="col">Xử lý</th>
                <?php endif; ?>
            </tr></thead>
            <tbody>
            <?php foreach($rows as $item): ?>
                <tr>
                    <td><a href="<?= e(route('ops.card',['id'=>$item->ma_the_lieu_trinh])) ?>"><code><?= e($item->ma_the) ?></code></a><div><?= e($item->ho_ten) ?></div><div class="small text-secondary"><?= e($item->so_dien_thoai) ?></div></td>
                    <?php if($mode==='usage'): ?>
                        <td><?= e($item->ten_dich_vu_snapshot) ?><div><a href="<?= e(route('ops.booking',['id'=>$item->ma_lich_hen])) ?>">Lịch #<?= e($item->ma_lich_hen) ?></a> · Lượt #<?= e($item->ma_su_dung_the) ?></div></td>
                        <td><div>Đã dùng: <?= e($item->so_luot_duoc_cap-$item->so_luot_con_lai) ?></div><div>Còn lại: <?= e($item->so_luot_con_lai) ?> / <?= e($item->so_luot_duoc_cap) ?></div></td>
                        <td class="small"><div>Giữ: <?= e(\App\Support\SpaFormat::time($item->giu_at)) ?></div><div>Trừ: <?= e(\App\Support\SpaFormat::time($item->tru_at)) ?></div><div>Giải phóng: <?= e(\App\Support\SpaFormat::time($item->giai_phong_at)) ?></div></td>
                        <td><span class="badge text-bg-light"><?= e(\App\Support\SpaFormat::status($item->trang_thai)) ?></span><div class="small text-secondary" style="white-space:pre-line"><?= e($item->ly_do ? 'Lý do: '.$item->ly_do : '—') ?></div><?php if($canRequest && $item->trang_thai==='consumed'): ?><?php if(!empty($item->pending_refund_id)): ?><a class="btn btn-sm btn-outline-warning mt-2" href="<?= e(route('ops.card',['id'=>$item->ma_the_lieu_trinh]).'#card-adjustments') ?>">Chờ duyệt hoàn lượt</a><?php elseif(!empty($item->has_invoice)): ?><div class="small text-secondary mt-1">Đã có chứng từ thu tiền</div><?php elseif(($item->trang_thai_quan_tri ?? 'active') !== 'revoked'): ?><a class="btn btn-sm btn-outline-secondary mt-2" href="<?= e(route('ops.card',['id'=>$item->ma_the_lieu_trinh,'loai'=>'hoan_luot','ma_su_dung_the'=>$item->ma_su_dung_the]).'#card-adjustments') ?>">Đề nghị hoàn buổi</a><?php endif; ?><?php endif; ?></td>
                    <?php else: ?>
                        <td>#<?= e($item->ma_dieu_chinh_the) ?> · <?= e(\App\Support\SpaFormat::status($item->loai)) ?><?php if($item->ma_su_dung_the): ?><div class="small">Lượt #<?= e($item->ma_su_dung_the) ?></div><?php endif; ?><?php if($item->het_han_truoc_at): ?><div class="small">Hạn trước: <?= e(\App\Support\SpaFormat::time($item->het_han_truoc_at)) ?><br>Hạn sau: <?= e(\App\Support\SpaFormat::time($item->het_han_sau_at)) ?></div><?php endif; ?></td>
                        <td class="small"><div><?= e($item->ten_nguoi_yeu_cau ?? '—') ?></div><div><?= e(\App\Support\SpaFormat::time($item->yeu_cau_at)) ?></div><div>Quyết định: <?= e(\App\Support\SpaFormat::time($item->duyet_at)) ?><?= !empty($item->ten_nguoi_duyet) ? ' · '.e($item->ten_nguoi_duyet) : '' ?></div></td>
                        <td><span class="badge <?= e($item->trang_thai==='pending'?'text-bg-warning':($item->trang_thai==='approved'?'text-bg-success':'text-bg-danger')) ?>"><?= e(\App\Support\SpaFormat::status($item->trang_thai)) ?></span><div class="small text-secondary" style="white-space:pre-line"><?= e($item->ly_do !== '' && $item->ly_do !== null ? 'Lý do: '.$item->ly_do : '—') ?></div></td>
                        <td>
                            <a class="btn btn-sm btn-outline-secondary" href="<?= e(route('ops.card',['id'=>$item->ma_the_lieu_trinh]).'#card-adjustments') ?>">Chi tiết thẻ</a>
                            <?php if(in_array($mode,['renewals','adjustments'],true) && $isManager && $item->trang_thai==='pending'): ?>
                                <?php $kindLabel = mb_strtolower(\App\Support\SpaFormat::status($item->loai)); ?>
                                <form class="mt-2" method="POST" action="<?= e(route('ops.card.decide',['id'=>$item->ma_dieu_chinh_the,'decision'=>'duyet'])) ?>" data-submit-once data-confirm="Duyệt yêu cầu <?= e($kindLabel) ?> này?">
                                    <?= csrf_field() ?>
                                    <label class="form-label small" for="approve-<?= e($item->ma_dieu_chinh_the) ?>">Lý do duyệt</label>
                                    <input class="form-control form-control-sm" id="approve-<?= e($item->ma_dieu_chinh_the) ?>" name="ly_do" maxlength="500" placeholder="Không bắt buộc">
                                    <button class="btn btn-sm btn-success mt-1" type="submit">Duyệt</button>
                                </form>
                                <form class="mt-2" method="POST" action="<?= e(route('ops.card.decide',['id'=>$item->ma_dieu_chinh_the,'decision'=>'tu-choi'])) ?>" data-submit-once data-confirm="Từ chối yêu cầu <?= e($kindLabel) ?> này?">
                                    <?= csrf_field() ?>
                                    <label class="form-label small" for="reject-<?= e($item->ma_dieu_chinh_the) ?>">Lý do từ chối</label>
                                    <input class="form-control form-control-sm" id="reject-<?= e($item->ma_dieu_chinh_the) ?>" name="ly_do" maxlength="500" required>
                                    <button class="btn btn-sm btn-outline-danger mt-1" type="submit">Từ chối</button>
                                </form>
                            <?php elseif(!$isManager && $item->trang_thai==='pending'): ?>
                                <div class="small text-secondary mt-1">Chờ quản lý duyệt</div>
                            <?php endif; ?>
                        </td>
                    <?php endif; ?>
                </tr>
            <?php endforeach; ?>
            <?php if($rows->isEmpty()): ?><tr><td colspan="5"><div class="ops-empty">Chưa có dữ liệu phù hợp.</div></td></tr><?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $rows->links() ?>
<?php $sections['content']=ob_get_clean(); partial($layout,[],get_defined_vars()); ?>
