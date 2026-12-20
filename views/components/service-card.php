<?php extract(['service'], EXTR_SKIP); ?>
<article class="service-card h-100">
    <div class="service-card-media">
        <?php component('spa-image', ['name'=>$service->ten,'path'=>$service->hinh_anh]); ?>
        <span class="photo-duration">
            <?php component('spa-icon', ['name'=>'clock']); ?> <?= e($service->thoi_luong_phut) ?> phút</span>
    </div>
    <div class="service-card-body">
        <span class="section-kicker"><?= e($service->ma_hien_thi) ?></span>
        <h3 class="h4 mt-2"><?= e($service->ten) ?></h3>
        <?php if($service->mo_ta): ?><p class="text-secondary small"><?= e(str_replace('Spa Sen', 'FinSpa', (string) $service->mo_ta)) ?></p>
        <?php endif; ?>
        <?php if($service->khoang_cach_ngay > 0): ?><p class="small text-secondary">Khoảng cách giữa các buổi: <?= e($service->khoang_cach_ngay) ?> ngày</p>
        <?php endif; ?>
        <div class="service-card-bottom">
            <span class="price-tag"><?= e(\App\Support\SpaFormat::money($service->gia_ban)) ?><small> / buổi</small>
            </span>
            <a class="round-link" href="<?= e(route('public.booking', ['dich_vu' => $service->ma_dich_vu])) ?>" aria-label="Đặt lịch <?= e($service->ten) ?>">
                <?php component('spa-icon', ['name'=>'arrow']); ?>
            </a>
        </div>
    </div>
</article>
