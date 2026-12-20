<?php 
    $catalogPolicy = (new \App\Policies\OperationsPolicy());
    $catalogUser = auth()->user();
    $catalogLinks = [
        'khach-hang' => ['ability' => 'customer.read'],
        'nhan-vien' => ['ability' => 'catalog.read'],
        'dich-vu' => ['ability' => 'catalog.read'],
        'san-pham' => ['ability' => 'catalog.read'],
        'loai-the' => ['ability' => 'catalog.read'],
        'khuyen-mai' => ['ability' => 'catalog.read'],
        'gio-hoat-dong' => ['ability' => 'catalog.read'],
        'ca-lam-viec' => ['ability' => 'catalog.read'],
        'lich-lam-viec' => ['ability' => 'catalog.read'],
        'danh-muc-dich-vu' => ['ability' => 'catalog.read'],
        'danh-muc-san-pham' => ['ability' => 'catalog.read'],
    ];
?>

<?php if($catalogPolicy->allows($catalogUser, 'catalog.read', 'dich-vu') || $catalogPolicy->allows($catalogUser, 'customer.read')): ?>
    <div class="d-flex flex-wrap gap-2 mb-3" role="navigation" aria-label="Danh mục quản trị">
        <?php $parentLoop61=$loop??null; $index61=-1; foreach($catalogLinks as $catalogKind => $link): $loop=(object)["index"=>++$index61]; ?>
            <?php if($catalogPolicy->allows($catalogUser, $link['ability'], $catalogKind)): ?>
                <a class="btn btn-sm <?= e($kind === $catalogKind ? 'btn-primary' : 'btn-outline-secondary') ?>" href="<?= e(route('ops.catalog', ['kind' => $catalogKind])) ?>">
                    <?= e(\App\Services\Spa\CatalogService::TYPES[$catalogKind][2]) ?>
                </a>
            <?php endif; ?>
        <?php endforeach; $loop=$parentLoop61; ?>
    </div>
<?php endif; ?>
