<?php if($paginator->hasPages()): ?>
    <nav class="mt-3" aria-label="Phân trang">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="small text-secondary">
                Hiển thị <?= e($paginator->firstItem()) ?>–<?= e($paginator->lastItem()) ?> trong <?= e($paginator->total()) ?> kết quả
            </div>
            <ul class="pagination pagination-sm mb-0">
                <li class="page-item <?= e($paginator->onFirstPage() ? 'disabled' : '') ?>">
                    <a class="page-link" href="<?= e($paginator->previousPageUrl() ?? '#') ?>" <?php if($paginator->onFirstPage()): ?> tabindex="-1" aria-disabled="true" <?php endif; ?>>Trước</a>
                </li>
                <?php $parentLoop62=$loop??null; $index62=-1; foreach($elements as $element): $loop=(object)["index"=>++$index62]; ?>
                    <?php if(is_string($element)): ?>
                        <li class="page-item disabled"><span class="page-link"><?= e($element) ?></span></li>
                    <?php elseif(is_array($element)): ?>
                        <?php $parentLoop63=$loop??null; $index63=-1; foreach($element as $page => $url): $loop=(object)["index"=>++$index63]; ?>
                            <li class="page-item <?= e($page == $paginator->currentPage() ? 'active' : '') ?>">
                                <a class="page-link" href="<?= e($url) ?>" <?php if($page == $paginator->currentPage()): ?> aria-current="page" <?php endif; ?>><?= e($page) ?></a>
                            </li>
                        <?php endforeach; $loop=$parentLoop63; ?>
                    <?php endif; ?>
                <?php endforeach; $loop=$parentLoop62; ?>
                <li class="page-item <?= e($paginator->hasMorePages() ? '' : 'disabled') ?>">
                    <a class="page-link" href="<?= e($paginator->nextPageUrl() ?? '#') ?>" <?php if(! $paginator->hasMorePages()): ?> tabindex="-1" aria-disabled="true" <?php endif; ?>>Sau</a>
                </li>
            </ul>
        </div>
    </nav>
<?php endif; ?>
