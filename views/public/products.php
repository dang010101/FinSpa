<?php $layout='layouts.public'; ?>

<?php $sections['title']= 'Mỹ phẩm — FinSpa'; ?>

<?php ob_start(); ?>
    <section class="page-hero">
        <div class="container">
            <div class="section-kicker mb-2">Mỹ phẩm</div>
            <h1 class="display-5 mb-3">Sản phẩm chăm sóc tại nhà</h1>
            <p class="text-secondary mb-0">Khám phá sản phẩm chăm sóc tại nhà. Nhân viên sẽ tư vấn lựa chọn và hướng dẫn sử dụng tại spa.</p>
        </div>
    </section>

    <section class="pb-5">
        <div class="container">
            <div class="row g-3">
                <?php $parentLoop70=$loop??null; $index70=-1; $empty70=true; foreach($products as $product): $loop=(object)["index"=>++$index70]; $empty70=false; ?>
                    <div class="col-sm-6 col-lg-4">
                        <article class="service-card h-100"><?php component('spa-image', ['kind'=>'product','name'=>$product->ten,'path'=>$product->hinh_anh]); ?><div class="service-card-body">
                            <div class="small text-secondary mb-1"><?= e($product->danhMuc?->ten ?? 'Mỹ phẩm') ?></div>
                            <h2 class="h4"><?= e($product->ten) ?></h2>
                            <p class="small text-secondary"><?= e(str_replace('Spa Sen', 'FinSpa', (string) $product->mo_ta)) ?></p>
                            <div class="mt-auto small text-secondary">Đơn vị: <?= e($product->don_vi_tinh) ?></div><a class="text-link mt-3" href="<?= e(route('public.booking')) ?>">Đặt lịch tư vấn <?php component('spa-icon', ['name'=>'arrow']); ?></a>
                        </div></article>
                    </div>
                <?php endforeach; $loop=$parentLoop70; if($empty70): ?>
                    <div class="col-12">
                        <div class="alert alert-light border">Hiện chưa có sản phẩm đang bán.</div>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
<?php $sections['content']=ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>
