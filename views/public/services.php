<?php $layout='layouts.public'; ?>

<?php $sections['title']= 'Dịch vụ — FinSpa'; ?>

<?php ob_start(); ?>
    <section class="page-hero">
        <div class="container">
            <div class="section-kicker mb-2">Danh mục dịch vụ</div>
            <h1 class="display-5 mb-3">Chăm sóc vừa đủ, đúng nhịp</h1>
            <p class="text-secondary mb-0">Giá niêm yết theo buổi. Thời lượng đã bao gồm thời gian chuẩn bị và nghỉ giữa các buổi.</p>
        </div>
    </section>

    <section class="pb-5">
        <div class="container">
            <nav class="view-shortcuts mb-4" aria-label="Nhóm dịch vụ">
                <?php $parentLoop71=$loop??null; $index71=-1; foreach($services->groupBy(fn ($service) => $service->danhMuc?->ten ?? 'Dịch vụ') as $category => $items): $loop=(object)["index"=>++$index71]; ?>
                    <a href="#service-group-<?= e($loop->index) ?>"><?= e($category) ?> <span class="small">(<?= e($items->count()) ?>)</span></a>
                <?php endforeach; $loop=$parentLoop71; ?>
            </nav>
            <?php $parentLoop72=$loop??null; $index72=-1; $empty72=true; foreach($services->groupBy(fn ($service) => $service->danhMuc?->ten ?? 'Dịch vụ') as $category => $items): $loop=(object)["index"=>++$index72]; $empty72=false; ?>
                <div class="mb-5 service-group" id="service-group-<?= e($loop->index) ?>">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <h2 class="h5 mb-0"><?= e($category) ?></h2>
                        <span class="text-secondary small"><?= e($items->count()) ?> dịch vụ</span>
                    </div>
                    <div class="row g-3">
                        <?php $parentLoop73=$loop??null; $index73=-1; foreach($items as $service): $loop=(object)["index"=>++$index73]; ?>
                            <div class="col-sm-6 col-lg-4">
                                <?php component('service-card', ['service'=>$service]); ?>
                            </div>
                        <?php endforeach; $loop=$parentLoop73; ?>
                    </div>
                </div>
            <?php endforeach; $loop=$parentLoop72; if($empty72): ?>
                <div class="alert alert-light border">Hiện chưa có dịch vụ đang hoạt động.</div>
            <?php endif; ?>
        </div>
    </section>
<?php $sections['content']=ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>
