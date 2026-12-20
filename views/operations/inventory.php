<?php $layout='layouts.admin'; ?>

<?php $sections['title']= 'Tồn kho — FinSpa'; ?>
<?php $sections['heading']= 'Tồn kho'; ?>

<?php ob_start(); ?>
    <?php 
        $canWrite = (new \App\Policies\OperationsPolicy())->allows(auth()->user(), 'manager');
        $lowStock = $products->filter(fn ($product) => (int) $product->ton_kho <= (int) $product->ton_toi_thieu);
     ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Kho mỹ phẩm</div>
            <h2 class="h4">Tồn kho và biến động</h2>
            <p class="ops-note mb-0">Theo dõi tồn kho hiện tại, xuất hàng hư hỏng/hết hạn hoặc ghi nhận kết quả kiểm kê.</p>
        </div>
    </div>

    <?php if($lowStock->isNotEmpty()): ?>
        <div class="alert alert-warning" role="alert">
            <div class="fw-semibold mb-1"><?= e($lowStock->count()) ?> mỹ phẩm sắp hết hàng</div>
            <div class="small"><?= e($lowStock->pluck('ten')->implode(', ')) ?></div>
        </div>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <?php $__empty1=true; foreach($products as $product): $__empty1=false; ?>
            <?php $isLow = (int) $product->ton_kho <= (int) $product->ton_toi_thieu; ?>
            <div class="col-sm-6 col-xl-4">
                <div class="card-spa no-lift p-3 h-100">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <span class="section-kicker"><?= e($product->ma_hien_thi) ?></span>
                        <span class="small text-secondary"><?= e(\App\Support\SpaFormat::money($product->gia_ban)) ?></span>
                    </div>
                    <h3 class="h6 mt-1 mb-2"><?= e($product->ten) ?></h3>
                    <div class="metric-label">Tồn kho</div>
                    <div class="metric-value">
                        <?= e(number_format($product->ton_kho, 0, ',', '.')) ?>
                        <small class="fs-6 text-secondary"><?= e($product->don_vi_tinh) ?></small>
                    </div>
                    <?php if($canWrite): ?><div class="d-flex flex-wrap gap-2 mt-3"><a class="btn btn-outline-danger btn-sm" href="<?= e(route('ops.inventory',['ma_san_pham'=>$product->ma_san_pham,'loai'=>'hu_hong'])) ?>#stock-adjustment">Xuất hư hỏng</a><a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.inventory',['ma_san_pham'=>$product->ma_san_pham,'loai'=>'dieu_chinh'])) ?>#stock-adjustment">Kiểm kê</a></div><?php endif; ?>
                    <?php if($isLow): ?>
                        <div class="mt-2">
                            <span class="badge text-bg-danger">Sắp hết · tối thiểu <?= e(number_format($product->ton_toi_thieu, 0, ',', '.')) ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; if($__empty1): ?>
            <div class="col-12">
                <div class="ops-empty">Chưa có mỹ phẩm. Quản lý có thể thêm sản phẩm trong danh mục.</div>
            </div>
        <?php endif; ?>
    </div>

    <?php if($canWrite): ?>
        <section id="stock-adjustment" style="scroll-margin-top: 6rem" class="card-spa no-lift p-4 mb-4">
            <div class="section-kicker mb-1">Cập nhật</div>
            <h3 class="h5 mb-2">Điều chỉnh tồn kho / xuất hàng hư hỏng</h3><p class="ops-note">Hàng bị hư hoặc hết hạn: nhập số lượng cần loại bỏ, hệ thống tự trừ khỏi tồn kho. Kiểm kê: nhập tổng số lượng thực tế còn trong kho.</p>
            <form method="POST" action="<?= e(route('ops.inventory.store')) ?>" data-submit-once data-inventory-form data-confirm="Xác nhận số lượng và lý do cập nhật tồn kho? Biến động sẽ được lưu vào lịch sử.">
                <?= csrf_field() ?>
                <div class="field-group">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label" for="stock-product">Mỹ phẩm <span class="text-danger">*</span></label>
                            <select class="form-select" name="ma_san_pham" id="stock-product" required>
                                <option value="">Chọn sản phẩm</option>
                                <?php foreach($products as $product): ?>
                                    <option value="<?= e($product->ma_san_pham) ?>" <?= (old('ma_san_pham',request('ma_san_pham'))==$product->ma_san_pham)?'selected':'' ?>><?= e($product->ma_hien_thi) ?> · <?= e($product->ten) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="stock-kind">Thao tác <span class="text-danger">*</span></label>
                            <select class="form-select" id="stock-kind" data-inventory-type name="loai">
                                <option value="hu_hong" <?= old('loai',request('loai','hu_hong'))==='hu_hong'?'selected':'' ?>>Xuất hư hỏng — trừ tồn kho</option><option value="het_han" <?= old('loai',request('loai'))==='het_han'?'selected':'' ?>>Xuất hết hạn — trừ tồn kho</option>
                                <option value="dieu_chinh" <?= (old('loai',request('loai'))==='dieu_chinh')?'selected':'' ?>>Kiểm kê — số lượng thực tế</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="stock-quantity" data-inventory-quantity-label>Số lượng</label>
                            <input class="form-control" type="number" id="stock-quantity" data-inventory-quantity name="so_luong" min="0" step="1" max="2147483647" required value="<?= e(old('so_luong')) ?>" aria-describedby="stock-hint">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="stock-reason">Lý do và căn cứ <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="stock-reason" name="ly_do" maxlength="500" rows="2" required><?= e(old('ly_do')) ?></textarea>
                            <div class="form-text" id="stock-hint" data-inventory-hint aria-live="polite">Hư hỏng/hết hạn: số lượng cần xuất giảm. Nhập hàng mới qua Phiếu nhập. Kiểm kê: tổng số lượng đang có thực tế, có thể bằng 0. Chênh lệch được ghi vào lịch sử.</div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-primary" type="submit" data-loading-text="Đang ghi nhận..." <?= ($products->isEmpty())?'disabled':'' ?>>Ghi nhận biến động</button>
                        </div>
                    </div>
                </div>
            </form>
        </section>
    <?php endif; ?>

    <section class="card-spa no-lift p-3 p-lg-4">
        <div class="section-kicker mb-1">Lịch sử</div>
        <h3 class="h5 mb-3">Biến động kho</h3>

        <form class="filter-bar mb-3" method="GET">
            <div class="row g-2 align-items-end">
                <div class="col-sm-4">
                    <label class="form-label" for="stock-from">Từ ngày</label>
                    <input class="form-control" id="stock-from" type="date" name="tu" value="<?= e(request('tu')) ?>">
                </div>
                <div class="col-sm-4">
                    <label class="form-label" for="stock-to">Đến ngày</label>
                    <input class="form-control" id="stock-to" type="date" name="den" value="<?= e(request('den')) ?>">
                </div>
                <div class="col-sm-4 d-flex align-items-end gap-2">
                    <button class="btn btn-primary" type="submit">Lọc</button>
                    <a class="btn btn-outline-secondary" href="<?= e(route('ops.inventory')) ?>">Xóa lọc</a>
                </div>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <caption class="visually-hidden">Lịch sử biến động kho mỹ phẩm</caption>
                <thead>
                    <tr>
                        <th scope="col">Thời điểm</th>
                        <th scope="col">Mỹ phẩm</th>
                        <th scope="col">Loại</th>
                        <th scope="col" class="num">Trước</th>
                        <th scope="col" class="num">Thay đổi</th>
                        <th scope="col" class="num">Sau</th>
                        <th scope="col">Lý do</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $__empty2=true; foreach($rows as $row): $__empty2=false; ?>
                        <tr>
                            <td class="nowrap"><?= e(\App\Support\SpaFormat::time($row->created_at)) ?></td>
                            <td><?= e($row->ten) ?></td>
                            <td><?= e(\App\Support\SpaFormat::status($row->loai)) ?></td>
                            <td class="num"><?= e($row->so_luong_truoc) ?></td>
                            <td class="num fw-semibold <?= e($row->thay_doi>0?'text-success':'text-danger') ?>"><?= e($row->thay_doi>0?'+':'') ?><?= e($row->thay_doi) ?></td>
                            <td class="num"><?= e($row->so_luong_sau) ?></td>
                            <td><?= e($row->ly_do) ?></td>
                        </tr>
                    <?php endforeach; if($__empty2): ?>
                        <tr>
                            <td colspan="7">
                                <div class="ops-empty mb-0">Chưa có biến động trong khoảng đã chọn.</div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?= $rows->links('operations.partials.pagination') ?>
    </section>
<?php $sections['content']=ob_get_clean(); partial($layout, get_defined_vars()); ?>
