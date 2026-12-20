<?php if(in_array($kind,\App\Services\Spa\CatalogService::DELETABLE,true)): ?>
    <form class="d-inline-block m-0" method="POST" action="<?= e(route('ops.catalog.delete',['kind'=>$kind,'id'=>$row->{$pk}])) ?>" data-submit-once data-confirm="<?= e('Xóa '.($row->ho_ten ?? $row->ten ?? '#'.$row->{$pk}).'? Bản ghi đã liên kết dữ liệu sẽ không thể xóa.') ?>" data-confirm-title="Xóa bản ghi">
    <?= csrf_field() ?><button type="submit" class="btn btn-outline-danger btn-sm" aria-label="<?= e('Xóa '.($row->ho_ten ?? $row->ten ?? '#'.$row->{$pk})) ?>">Xóa</button>
    </form>
<?php endif; ?>
