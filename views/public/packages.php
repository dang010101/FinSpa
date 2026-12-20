<?php $layout='layouts.public'; ?>

<?php $sections['title']= 'Gói thẻ — FinSpa'; ?>

<?php ob_start(); ?>
    <section class="page-hero">
        <div class="container">
            <div class="section-kicker mb-2">Gói thẻ liệu trình</div>
            <h1 class="display-5 mb-3">Chọn gói phù hợp với nhịp chăm sóc</h1>
            <p class="text-secondary mb-0">Mỗi gói có thời hạn 6 tháng kể từ khi thanh toán. Số buổi được tính riêng theo từng dịch vụ.</p>
        </div>
    </section>

    <section class="pb-5">
        <div class="container mb-4"><div class="collection-banner"><?php component('spa-image', ['kind'=>'package']); ?><div><span class="section-kicker">CHĂM SÓC ĐỀU ĐẶN</span><h2 class="h3">Dành riêng một nhịp chăm sóc cho bạn</h2><p class="mb-0 text-secondary">Lựa chọn gói chuyên biệt hoặc kết hợp nhiều dịch vụ. Mỗi dịch vụ có số lượt riêng.</p></div></div></div>
        <div class="container">
            <div class="row g-3">
                <?php $parentLoop68=$loop??null; $index68=-1; $empty68=true; foreach($packages as $package): $loop=(object)["index"=>++$index68]; $empty68=false; ?>
                    <div class="col-md-6 col-xl-4">
                        <article class="package-card h-100"><?php component('spa-icon', ['class'=>'mb-3']); ?>
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                <span class="badge text-bg-light"><?= e($package->ma_goi) ?></span>
                                <span class="small text-secondary"><?= e($package->hinh_thuc === 'combo' ? 'Combo' : 'Chuyên biệt') ?></span>
                            </div>
                            <h2 class="h4"><?= e($package->ten) ?></h2>
                            <ul class="small text-secondary ps-3 mb-3">
                                <?php $parentLoop69=$loop??null; $index69=-1; foreach($package->chiTietLoaiThe as $detail): $loop=(object)["index"=>++$index69]; ?>
                                    <li><?= e($detail->so_buoi) ?> × <?= e($detail->dichVu?->ten ?? 'Dịch vụ') ?></li>
                                <?php endforeach; $loop=$parentLoop69; ?>
                            </ul>
                            <details class="border rounded p-3 mb-3"><summary class="fw-semibold">Xem chi tiết liệu trình</summary><div class="mt-3">
                                <?php foreach($package->chiTietLoaiThe as $component): ?>
                                <section class="mb-3"><h3 class="h6"><?= e($component->ten) ?> · <?= e($component->so_buoi) ?> buổi</h3><p class="small mb-2" style="white-space:pre-line"><?= e($component->mo_ta ?: 'Thông tin chăm sóc chi tiết sẽ được spa tư vấn khi tiếp nhận.') ?></p><p class="small text-secondary mb-0">Mỗi buổi <?= e($component->thoi_luong_phut) ?> phút. <?= e($component->khoang_cach_ngay>0?'Các buổi của dịch vụ này cách nhau ít nhất '.$component->khoang_cach_ngay.' ngày.':'Dịch vụ này không quy định số ngày giãn cách trong gói.') ?></p></section>
                                <?php endforeach; ?>
                                <p class="small text-secondary mb-0">Quyền lợi được tính riêng cho từng dịch vụ. Spa sẽ sắp xếp các buổi theo thời gian và khoảng cách của từng dịch vụ trong thời hạn thẻ 6 tháng.</p>
                            </div></details>
                            <div class="d-flex justify-content-between align-items-end mt-auto">
                                <div>
                                    <div class="small text-secondary">Tổng <?= e($package->chiTietLoaiThe->sum('so_buoi')) ?> buổi</div>
                                    <div class="price-tag"><?= e(number_format((int) $package->gia_ban, 0, ',', '.')) ?> đ</div>
                                </div>
                                <span class="small text-secondary">6 tháng</span>
                            </div>
                            <a class="btn btn-sm btn-outline-primary mt-3 align-self-start" href="<?= e(route('public.booking', ['goi_the' => $package->ma_loai_the])) ?>">Đặt lịch tư vấn gói</a>
                        </article>
                    </div>
                <?php endforeach; $loop=$parentLoop68; if($empty68): ?>
                    <div class="col-12">
                        <div class="alert alert-light border">Hiện chưa có gói thẻ đang bán.</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php $sections['content']=ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>
