<?php $layout='layouts.public'; ?>
<?php $sections['title']= 'FinSpa — Một khoảng lặng, một chút an nhiên'; ?>
<?php ob_start(); ?>
    <section class="sen-hero">
        <div class="container">
            <div class="row g-5 align-items-center">
                <div class="col-lg-6 hero-copy">
                    <div class="eyebrow">
                        <span>
                        </span> CHẠM VÀO SỰ AN NHIÊN</div>
                    <h1>Một khoảng lặng.<br>Một chút <em>an nhiên.</em>
                    </h1>
                    <p class="hero-description">Tạm gác nhịp sống vội vã. Dành thời gian lắng nghe cơ thể, nâng niu làn da và tìm lại sự thư thái cùng FinSpa.</p>
                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <a class="btn btn-primary hero-cta" href="<?= e(route('public.booking')) ?>">Đặt lịch chăm sóc <?php component('spa-icon', ['name'=>'arrow']); ?>
                        </a>
                        <a class="text-link" href="<?= e(route('services.index')) ?>">Khám phá dịch vụ</a>
                    </div>
                    <div class="hero-footnote">
                        <?php component('spa-icon', ['name'=>'leaf']); ?>
                        <span>Chăm sóc da · Massage · Gội đầu dưỡng sinh</span>
                    </div>
                </div>
                <div class="col-lg-6">
                    <figure class="hero-visual mb-0">
                        <img class="hero-photo" src="<?= e(asset('images/spa/hero.webp')) ?>" width="1672" height="941" fetchpriority="high" alt="Ảnh minh họa không gian spa yên tĩnh với giường ivory và ánh sáng tự nhiên">
                        <div class="hours-card">
                            <span class="hours-icon">
                                <?php component('spa-icon', ['name'=>'clock']); ?>
                            </span>
                            <div>
                                <span class="small text-secondary">Giờ mở cửa hôm nay · <?= e($localNow->format('d/m')) ?></span>
                                <?php if($todayHours && $todayHours->dong_cua): ?><strong>Hôm nay spa nghỉ</strong>
                                <?php elseif(count($todayWindows)): ?> <?php $parentLoop64=$loop??null; $index64=-1; foreach($todayWindows as $window): $loop=(object)["index"=>++$index64]; ?><strong><?= e($window['tu']) ?> — <?= e($window['den']) ?></strong>
                                    <?php endforeach; $loop=$parentLoop64; ?>
                                <?php else: ?><strong>Chưa cập nhật giờ mở cửa</strong>
                                <?php endif; ?>
                                <a href="<?= e(route('public.booking')) ?>" class="small">Chọn giờ hẹn của bạn <span aria-hidden="true">→</span>
                                </a>
                            </div>
                        </div>
                    </figure>
                </div>
            </div>
        </div>
    </section>
    <div class="care-strip">
        <div class="container">
            <span>
                <?php component('spa-icon', ['name'=>'leaf']); ?> Chăm sóc theo nhu cầu</span>
            <span>
                <?php component('spa-icon', ['name'=>'calendar']); ?> Chủ động chọn giờ hẹn</span>
            <span>
                <?php component('spa-icon', ['name'=>'check']); ?> Thanh toán tại spa</span>
        </div>
    </div>
    <section class="sen-section">
        <div class="container">
            <div class="section-heading">
                <div>
                    <div class="section-kicker">DÀNH MỘT CHÚT THỜI GIAN CHO BẠN</div>
                    <h2>Chăm sóc theo cách bạn cần</h2>
                </div>
                <a class="text-link" href="<?= e(route('services.index')) ?>">Tất cả dịch vụ <?php component('spa-icon', ['name'=>'arrow']); ?>
                </a>
            </div>
            <div class="row g-4">
                <?php $parentLoop65=$loop??null; $index65=-1; $empty65=true; foreach($services as $service): $loop=(object)["index"=>++$index65]; $empty65=false; ?><div class="col-md-6 col-xl-3">
                        <?php component('service-card', ['service'=>$service]); ?>
                    </div>
                <?php endforeach; $loop=$parentLoop65; if($empty65): ?><div class="col-12">
                        <div class="ops-empty">Dịch vụ đang được cập nhật. Vui lòng quay lại sau.</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <section class="ritual-section sen-section">
        <div class="container">
            <div class="row g-5 align-items-center">
                <div class="col-lg-5">
                    <img class="ritual-photo" src="<?= e(asset('images/spa/ritual.webp')) ?>" width="800" height="600" loading="lazy" alt="Ảnh minh họa tinh dầu, khăn và đá massage trên nền đá tự nhiên">
                </div>
                <div class="col-lg-7">
                    <div class="section-kicker">NHẸ NHÀNG TỪ NHỮNG ĐIỀU NHỎ</div>
                    <h2 class="editorial-heading">Chậm lại một nhịp,<br>chăm mình thêm một chút.</h2>
                    <p class="text-secondary">Một buổi chăm sóc bắt đầu từ việc chọn đúng dịch vụ và khoảng thời gian phù hợp. Spa sẽ liên hệ để xác nhận, giúp bạn sắp xếp buổi hẹn thật thoải mái.</p>
                    <ol class="care-journey">
                        <li>
                            <span>01</span>
                            <div>
                                <strong>Chọn buổi chăm sóc</strong>
                                <p>Tham khảo dịch vụ, thời lượng và giá niêm yết.</p>
                            </div>
                        </li>
                        <li>
                            <span>02</span>
                            <div>
                                <strong>Hẹn một khoảng riêng</strong>
                                <p>Chọn ngày, giờ trống và để lại thông tin liên hệ.</p>
                            </div>
                        </li>
                        <li>
                            <span>03</span>
                            <div>
                                <strong>Đến và thư giãn</strong>
                                <p>Chờ spa xác nhận. Đến trước giờ hẹn 5–10 phút.</p>
                            </div>
                        </li>
                    </ol>
                    <a class="text-link" href="<?= e(route('public.booking')) ?>">Bắt đầu đặt lịch <?php component('spa-icon', ['name'=>'arrow']); ?>
                    </a>
                </div>
            </div>
        </div>
    </section>
    <section class="sen-section">
        <div class="container">
            <div class="section-heading">
                <div>
                    <div class="section-kicker">ĐỒNG HÀNH CÙNG NHỊP CHĂM SÓC</div>
                    <h2>Một liệu trình, nhiều lần nâng niu</h2>
                </div>
                <a class="text-link" href="<?= e(route('packages.index')) ?>">Khám phá gói thẻ <?php component('spa-icon', ['name'=>'arrow']); ?>
                </a>
            </div>
            <div class="row g-4">
                <?php $parentLoop66=$loop??null; $index66=-1; $empty66=true; foreach($packages as $package): $loop=(object)["index"=>++$index66]; $empty66=false; ?><div class="col-lg-4">
                        <article class="package-card h-100">
                            <div class="d-flex justify-content-between gap-2">
                                <?php component('spa-icon', []); ?>
                                <span class="package-type"><?= e($package->hinh_thuc === 'combo' ? 'Combo' : 'Chuyên biệt') ?></span>
                            </div>
                            <h3 class="h4 mt-4"><?= e($package->ten) ?></h3>
                            <p class="small text-secondary"><?= e($package->chiTietLoaiThe->sum('so_buoi')) ?> buổi · Thời hạn 6 tháng</p>
                            <ul class="package-benefits">
                                <?php $parentLoop67=$loop??null; $index67=-1; foreach($package->chiTietLoaiThe as $detail): $loop=(object)["index"=>++$index67]; ?><li><?= e($detail->so_buoi) ?> × <?= e($detail->dichVu?->ten) ?></li>
                                <?php endforeach; $loop=$parentLoop67; ?>
                            </ul>
                            <div class="price-tag mt-auto"><?= e(\App\Support\SpaFormat::money($package->gia_ban)) ?></div>
                            <a class="btn btn-outline-primary mt-3" href="<?= e(route('public.booking')) ?>">Đặt lịch tư vấn <?php component('spa-icon', ['name'=>'arrow']); ?>
                            </a>
                        </article>
                    </div>
                <?php endforeach; $loop=$parentLoop66; if($empty66): ?><div class="col-12 ops-empty">Gói thẻ đang được cập nhật.</div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <section class="container mb-5">
        <div class="booking-banner">
            <div>
                <div class="section-kicker">KHOẢNG THỜI GIAN CỦA RIÊNG BẠN</div>
                <h2>Sẵn sàng cho một buổi thư giãn?</h2>
                <p>Chọn dịch vụ bạn yêu thích. Để FinSpa chuẩn bị cho buổi hẹn.</p>
            </div>
            <a class="btn btn-light" href="<?= e(route('public.booking')) ?>">Đặt lịch ngay <?php component('spa-icon', ['name'=>'arrow']); ?>
            </a>
        </div>
    </section>

    <?php if(!empty($popupPromotion) && !empty($popupPromotion->hinh_anh)): ?>
        <div
            class="promo-popup-backdrop"
            data-promo-popup
            role="dialog"
            aria-modal="true"
            aria-label="<?= e($popupPromotion->ten) ?>"
        >
            <div class="promo-popup-dialog">
                <button
                    class="promo-popup-close"
                    type="button"
                    data-promo-popup-close
                    aria-label="Đóng thông báo khuyến mãi"
                >
                    <span aria-hidden="true">&times;</span>
                </button>
                <div class="promo-popup-media">
                    <img
                        class="promo-popup-image"
                        src="<?= e(asset('storage/'.$popupPromotion->hinh_anh)) ?>"
                        alt="<?= e($popupPromotion->ten) ?>"
                        decoding="async"
                    >
                </div>
                <div class="promo-popup-actions">
                    <a class="promo-popup-cta" href="<?= e(route('public.booking')) ?>">
                        <?php component('spa-icon', ['name'=>'calendar']); ?>
                        <span>ĐẶT LỊCH NGAY</span>
                    </a>
                    <button class="promo-popup-dismiss" type="button" data-promo-popup-close>
                        KHÔNG, CẢM ƠN!
                    </button>
                </div>
            </div>
        </div>
    <?php endif; ?>
<?php $sections['content']=ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>
