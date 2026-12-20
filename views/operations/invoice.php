<?php $layout='layouts.admin'; ?>

<?php $sections['title']= $invoice->so_hoa_don.' — Hóa đơn'; ?>
<?php $sections['heading']= $invoice->trang_thai==='draft'?'Lập hóa đơn':(request()->routeIs('ops.invoice.void-form')?'Hủy hóa đơn':'Chi tiết hóa đơn'); ?>

<?php ob_start(); ?>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $isDraft = $invoice->trang_thai === 'draft';
        $isPaid = $invoice->trang_thai === 'paid';
        $isCancelled = $invoice->trang_thai === 'cancelled';
        $canPay = $isDraft && $policy->allows($user, 'money');
        $canVoid = $isPaid && $policy->allows($user, 'manager');
        $hasProducts = $lines->contains('loai', 'san_pham');
        $serviceTotal = $productTotal = $cardTotal = 0;
        foreach ($lines as $item) {
            if ($item->loai === 'dich_vu') $serviceTotal += (int)$item->tien_hang;
            elseif ($item->loai === 'san_pham') $productTotal += (int)$item->tien_hang;
            elseif ($item->loai === 'mua_the') $cardTotal += (int)$item->tien_hang;
        }
        $reservedServices = [];
        $availableServices = [];
        foreach ($appointments as $item) {
            if (($item->ma_hoa_don_nhap ?? null) && $item->ma_hoa_don_nhap != $invoice->ma_hoa_don) $reservedServices[] = $item;
            elseif (!($item->ma_hoa_don_nhap ?? null)) $availableServices[] = $item;
        }
        $revision = $revision ?? '';
        $total = (int) $invoice->tong_thanh_toan;
        $paymentOptions = $total === 0 ? ['khong_thu' => 'Không thu tiền'] : ['tien_mat' => 'Tiền mặt', 'chuyen_khoan' => 'Chuyển khoản'];
        $paymentAmount = (int) $balance['remaining'];
        $voidOptions = $paymentAmount === 0 ? ['khong_thu' => 'Không thu tiền'] : ['tien_mat' => 'Tiền mặt', 'chuyen_khoan' => 'Chuyển khoản'];
        $selectedLineType = old('loai', 'san_pham');
        $selectedLineType = in_array($selectedLineType, ['san_pham', 'mua_the'], true) ? $selectedLineType : 'san_pham';
        $selectedReference = old('tham_chieu');
        $selectedReference = is_scalar($selectedReference) ? (string) $selectedReference : '';
        $validReferences = [];
        if ($selectedLineType === 'mua_the') {
            foreach ($packages as $package) $validReferences[] = (string) $package->ma_loai_the;
        }
        if (! in_array($selectedReference, $validReferences, true)) $selectedReference = $validReferences[0] ?? '';
        $hasSingleReference = count($validReferences) > 0;
        $singleEmptyMessage = 'Không có gói thẻ đang bán';
        $bookedServices = $bookedServices ?? [];
        $oldProductSelection = old('ma_san_pham', []);
        $oldProductSelection = is_array($oldProductSelection) ? array_map('strval', array_filter($oldProductSelection, fn ($value) => is_string($value) || is_int($value))) : [];
        $oldProductQuantities = old('so_luong_my_pham', []);
        $oldProductQuantities = is_array($oldProductQuantities) ? $oldProductQuantities : [];
        $canBuyProducts = $canBuyProducts ?? false;
        $customerBookingsUrl = $customerBookingsUrl ?? route('ops.bookings');
        $isProductLine = $selectedLineType === 'san_pham';
        $lineUrl = route('ops.invoice.line', ['id' => $invoice->ma_hoa_don]);
        $productBatchUrl = route('ops.invoice.products', ['id' => $invoice->ma_hoa_don]);
        $hasSellingProducts = count($products) > 0;
        $productControlsEnabled = $isProductLine && $canBuyProducts;
        $selectedProductCount = 0;
        foreach ($products as $product) {
            if (in_array((string) $product->ma_san_pham, $oldProductSelection, true)) {
                $selectedProductCount++;
            }
        }
        $sepayConfig = $sepayConfig ?? ['configured' => false, 'bank_code' => '', 'account_number' => '', 'account_name' => '', 'expire_minutes' => 15];
        $selectedPayMethod = (string) old('phuong_thuc', array_key_first($paymentOptions));
        $showVietQr = $total > 0;
        $vietQrInitialVisible = $showVietQr && $selectedPayMethod === 'chuyen_khoan';
        $vietQrCreateUrl = route('ops.invoice.vietqr', ['id' => $invoice->ma_hoa_don]);
        $vietQrStatusUrl = route('ops.invoice.vietqr.status', ['id' => $invoice->ma_hoa_don]);
        $badges = ['draft' => 'text-bg-warning', 'paid' => 'text-bg-success', 'cancelled' => 'text-bg-danger'];
        $hasVoidRequest = $invoice->yeu_cau_huy_at !== null;
        $promotionName = $invoice->ten_khuyen_mai_snapshot ?? ($promotions->firstWhere('ma_khuyen_mai', $invoice->ma_khuyen_mai)?->ten);
        $promotionCode = $invoice->ma_khuyen_mai_snapshot ?? ($invoice->ma_khuyen_mai ? '#'.$invoice->ma_khuyen_mai : null);
     ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Hóa đơn #<?= e($invoice->ma_hoa_don) ?></div>
            <h2 class="h4 mb-1"><?= e($invoice->so_hoa_don) ?></h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge <?= e($badges[$invoice->trang_thai] ?? 'text-bg-light') ?>"><?= e($isDraft?'Chưa xác nhận thanh toán':\App\Support\SpaFormat::status($invoice->trang_thai)) ?></span>
                <span class="small text-secondary">Lập lúc <?= e(\App\Support\SpaFormat::time($invoice->created_at)) ?></span>
            </div>
        </div>
        <a class="btn btn-outline-secondary" href="<?= e(route('ops.invoices')) ?>">Quay lại hóa đơn</a>
    </div>

    <?php if(! empty($customer->di_ung)): ?>
        <div class="alert alert-danger d-flex align-items-start gap-2" role="alert">
            <span class="fw-bold">CẢNH BÁO DỊ ỨNG:</span>
            <span><?= e($customer->di_ung) ?></span>
        </div>
    <?php endif; ?>

    <?php if($isDraft): ?>
        <div class="alert alert-light border" role="status">
            Đang lập hóa đơn: có thể thêm/xóa dòng hàng, cập nhật giá hiện tại và xác nhận thanh toán. Số tiền được tính tự động từ dòng hàng.
        </div>
    <?php endif; ?>

    <?php if($isDraft): ?>
        <form method="POST" action="<?= e(route('ops.invoice.services.sync', ['id'=>$invoice->ma_hoa_don])) ?>" data-invoice-auto-sync class="alert alert-light border" aria-busy="true">
            <?= csrf_field() ?>
            <span data-sync-status role="status" aria-live="polite">Đang kiểm tra dịch vụ vừa hoàn thành…</span>
            <button type="submit" class="btn btn-outline-primary btn-sm ms-2" data-sync-retry hidden>Thử lại đồng bộ</button>
            <noscript><p class="mb-0">Dịch vụ mới sẽ được tự bổ sung trước thanh toán; hệ thống yêu cầu xem lại nếu hóa đơn thay đổi.</p></noscript>
        </form>
        <?php if($reservedServices): ?>
            <div class="alert alert-warning" role="status">
                <?php foreach($reservedServices as $reserved): ?>
                    <div><?= e($reserved->ten_dich_vu) ?> · <?= e(\App\Support\SpaFormat::time($reserved->bat_dau_at)) ?> thuộc <a href="<?= e(route('ops.invoice',['id'=>$reserved->ma_hoa_don_nhap])) ?>">hóa đơn #<?= e($reserved->ma_hoa_don_nhap) ?></a>, không cộng lại.</div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-2">Khách hàng</div>
                <h3 class="h5 mb-1"><a href="<?= e(route('ops.customer', ['id' => $customer->ma_khach_hang])) ?>"><?= e($customer->ho_ten) ?></a></h3>
                <div class="text-secondary mb-3"><?= e($customer->so_dien_thoai) ?><?= e($customer->email ? ' · '.$customer->email : '') ?></div>
                <dl class="row detail-list mb-0">
                    <dt class="col-sm-4">Hóa đơn gốc</dt>
                    <dd class="col-sm-8">
                        <?php if($invoice->ma_hoa_don_goc): ?>
                            <a href="<?= e(route('ops.invoice', ['id' => $invoice->ma_hoa_don_goc])) ?>">#<?= e($invoice->ma_hoa_don_goc) ?></a>
                        <?php else: ?>
                            Không có
                        <?php endif; ?>
                    </dd>
                    <dt class="col-sm-4">Thanh toán lúc</dt>
                    <dd class="col-sm-8"><?= e(\App\Support\SpaFormat::time($invoice->thanh_toan_at)) ?></dd>
                    <dt class="col-sm-4">Khuyến mãi</dt>
                    <dd class="col-sm-8">
                        <?php if($promotionName || $promotionCode): ?>
                            <?= e($promotionName ?? 'Không áp dụng') ?>
                            <?php if($promotionCode): ?>
                                <span class="text-secondary">· mã <?= e($promotionCode) ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            Không áp dụng
                        <?php endif; ?>
                    </dd>
                    <dt class="col-sm-4">Tình trạng da</dt>
                    <dd class="col-sm-8"><?= e($customer->tinh_trang_da ?: 'Chưa cập nhật') ?></dd>
                    <dt class="col-sm-4">In hóa đơn</dt>
                    <dd class="col-sm-8 mb-0 small text-secondary">
                        <?= e($invoice->so_hoa_don) ?> · Lập <?= e(\App\Support\SpaFormat::time($invoice->created_at)) ?>
                        <?php if($collectorName): ?> · Thu ngân <?= e($collectorName) ?> <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="row g-2">
                <div class="col-12 col-sm-6">
                    <div class="metric-card">
                        <div class="metric-label">Tổng tiền hàng</div>
                        <div class="small text-secondary">Dịch vụ: <?= e(\App\Support\SpaFormat::money($serviceTotal)) ?></div>
                        <div class="small text-secondary">Mỹ phẩm: <?= e(\App\Support\SpaFormat::money($productTotal)) ?></div>
                        <div class="small text-secondary">Mua thẻ: <?= e(\App\Support\SpaFormat::money($cardTotal)) ?></div>
                        <div class="metric-value"><?= e(\App\Support\SpaFormat::money($invoice->tong_tien_hang)) ?></div>
                    </div>
                </div>
                <div class="col-12 col-sm-6">
                    <div class="metric-card">
                        <div class="metric-label">Giảm giá</div>
                        <div class="metric-value"><?= e(\App\Support\SpaFormat::money($invoice->tong_tien_giam)) ?></div>
                    </div>
                </div>
                <div class="col-12">
                    <div class="metric-card invoice-total">
                        <div class="metric-label">Tổng thanh toán</div>
                        <div class="metric-value"><?= e(\App\Support\SpaFormat::money($invoice->tong_thanh_toan)) ?></div>
                        <div class="small text-secondary"><?= e($isDraft?'Chưa xác nhận thanh toán':\App\Support\SpaFormat::status($invoice->trang_thai)) ?></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
            <div>
                <div class="section-kicker mb-1">Chi tiết</div>
                <h3 class="h5 mb-0">Dòng hàng đã có trong hóa đơn</h3>
            </div>
            <span class="small text-secondary"><?= e($lines->count()) ?> dòng</span>
        </div>

        <?php if($lines->isEmpty()): ?>
            <div class="ops-empty">Hóa đơn chưa có dòng hàng.<?= $isDraft && $availableServices ? ' Hệ thống đang tự bổ sung dịch vụ đủ điều kiện.' : '' ?><?= $isDraft ? ' Có thể chọn mua gói thẻ hoặc thêm mỹ phẩm khi khách đủ điều kiện.' : '' ?></div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-spa align-middle mb-0">
                    <caption class="visually-hidden">Các dòng hàng và thành tiền của hóa đơn</caption>
                    <thead>
                        <tr>
                            <th scope="col">Loại</th>
                            <th scope="col">Tên hàng</th>
                            <th scope="col" class="num">SL</th>
                            <th scope="col" class="num">Đơn giá</th>
                            <th scope="col" class="num">Giảm</th>
                            <th scope="col" class="num">Thành tiền</th>
                            <?php if($isDraft): ?>
                                <th scope="col"></th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($lines as $line): ?>
                            <tr>
                                <td><?= e(\App\Support\SpaFormat::status($line->loai)) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($line->ten_snapshot) ?></div>
                                    <?php if($line->don_vi_snapshot): ?>
                                        <div class="small text-secondary">Đơn vị: <?= e($line->don_vi_snapshot) ?></div>
                                    <?php endif; ?>
                                    <?php if($line->ma_lich_hen): ?>
                                        <div class="small text-secondary">Lịch #<?= e($line->ma_lich_hen) ?></div>
                                        <div class="small text-secondary">Sử dụng: <?= e(\App\Support\SpaFormat::time($line->su_dung_at ?? null)) ?> · Hoàn thành: <?= e(\App\Support\SpaFormat::time($line->dich_vu_hoan_thanh_at ?? null)) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="num"><?= e(number_format($line->so_luong, 0, ',', '.')) ?></td>
                                <td class="num"><?= e(\App\Support\SpaFormat::money($line->don_gia)) ?></td>
                                <td class="num"><?= e(\App\Support\SpaFormat::money($line->tien_giam)) ?></td>
                                <td class="num fw-semibold"><?= e(\App\Support\SpaFormat::money($line->thanh_tien)) ?></td>
                                <?php if($isDraft): ?>
                                    <td class="text-end">
                                        <form class="d-inline" method="POST" action="<?= e(route('ops.invoice.remove', ['id' => $invoice->ma_hoa_don, 'line' => $line->ma_chi_tiet_hoa_don])) ?>" data-confirm="Xóa dòng hàng này khỏi hóa đơn chưa xác nhận?" data-confirm-title="Xóa dòng hàng" data-submit-once>
                                            <?= csrf_field() ?>
                                            <button class="btn btn-outline-danger btn-sm" type="submit" data-loading-text="Đang xóa...">Xóa</button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <th colspan="<?= e($isDraft ? 5 : 4) ?>" class="text-end">Tổng cộng</th>
                            <th class="num invoice-total"><?= e(\App\Support\SpaFormat::money($invoice->tong_thanh_toan)) ?></th>
                            <?php if($isDraft): ?>
                                <th></th>
                            <?php endif; ?>
                        </tr>
                    </tfoot>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <?php if($isDraft): ?>
        <section class="card-spa no-lift p-4 mb-4" data-booked-services>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h3 class="h5 mb-0">Dịch vụ đã đặt, chưa hoàn thành</h3>
                <a href="<?= e($customerBookingsUrl) ?>">Xem lịch hẹn của khách</a>
            </div>
            <?php if(count($bookedServices) === 0): ?>
                <p class="ops-note mb-0">Khách hiện không có dịch vụ đang chờ xác nhận, đã xác nhận hoặc đang phục vụ.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-spa align-middle mb-0">
                        <caption class="visually-hidden">Dịch vụ khách đã đặt, hiển thị để theo dõi</caption>
                        <thead><tr><th scope="col" class="nowrap">Dịch vụ</th><th scope="col" class="nowrap">Giờ hẹn</th><th scope="col" class="nowrap">Trạng thái</th><th scope="col" class="nowrap">Hình thức</th></tr></thead>
                        <tbody>
                            <?php foreach($bookedServices as $booked): ?>
                                <tr data-booked-service="<?= e($booked->ma_lich_hen) ?>">
                                    <td class="nowrap"><a href="<?= e(route('ops.booking', ['id'=>$booked->ma_lich_hen])) ?>"><?= e($booked->ten_dich_vu) ?></a></td>
                                    <td class="nowrap"><?= e(\App\Support\SpaFormat::time($booked->bat_dau_at)) ?></td>
                                    <td class="nowrap"><?= e(\App\Support\SpaFormat::status($booked->trang_thai)) ?></td>
                                    <td class="nowrap"><?= e(\App\Support\SpaFormat::status($booked->cach_thanh_toan)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="ops-note mt-3 mb-0">Dịch vụ xuất hiện ngay khi khách đặt lịch. Danh sách này để theo dõi, chưa cộng vào tổng tiền hóa đơn. Dịch vụ trả tiền được đưa vào phần thanh toán sau khi hoàn thành, hoặc dừng có phí được quản lý duyệt; dịch vụ dùng thẻ không thu tiền lần nữa.</p>
            <?php endif; ?>
        </section>

        <?php if($availableServices): ?>
            <section class="card-spa no-lift p-4 mb-4" data-ready-services>
                <h3 class="h5 mb-3">Dịch vụ chờ đưa vào hóa đơn</h3>
                <p class="ops-note">Các dịch vụ dưới đây đã đủ điều kiện thu tiền và chưa thuộc hóa đơn đang lập hoặc đã thanh toán nào. Dòng đã nhập được liệt kê trong phần Dòng hàng đã có trong hóa đơn ở trên.</p>
                <div class="table-responsive">
                    <table class="table table-spa align-middle mb-0">
                        <caption class="visually-hidden">Dịch vụ đủ điều kiện thu tiền chưa được nhập</caption>
                        <thead><tr><th scope="col">Dịch vụ</th><th scope="col">Giờ hẹn</th><th scope="col">Hoàn thành</th><th scope="col">Trạng thái</th><th scope="col" class="num">Giá bán</th></tr></thead>
                        <tbody>
                            <?php foreach($availableServices as $appointment): ?>
                                <tr>
                                    <td><div class="fw-semibold"><?= e($appointment->ten_dich_vu) ?></div><div class="small text-secondary">Lịch #<?= e($appointment->ma_lich_hen) ?></div></td>
                                    <td class="nowrap"><?= e(\App\Support\SpaFormat::time($appointment->bat_dau_at)) ?></td>
                                    <td class="nowrap"><?= e(\App\Support\SpaFormat::time($appointment->hoan_thanh_at)) ?></td>
                                    <td><?= e($appointment->trang_thai === 'cancelled' ? 'Đã dừng · phí được duyệt' : \App\Support\SpaFormat::status($appointment->trang_thai)) ?></td>
                                    <td class="num"><?= e(\App\Support\SpaFormat::money($appointment->gia_ban)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="ops-note mt-3 mb-0">Hệ thống tự bổ sung các dịch vụ đủ điều kiện. Nếu tổng tiền thay đổi trước thanh toán, bạn cần kiểm tra và xác nhận lại.</p>
            </section>
        <?php endif; ?>

        <div class="row g-3 mb-4">
            <div class="col-xl-7">
                <section class="card-spa no-lift p-4 h-100">
                    <div class="section-kicker mb-1">Đang lập</div>
                    <h3 class="h5 mb-3">Thêm dòng hàng</h3>

                    <form method="POST" action="<?= e($isProductLine ? $productBatchUrl : $lineUrl) ?>" data-invoice-line-form data-invoice-line-url="<?= e($lineUrl) ?>" data-invoice-products-url="<?= e($productBatchUrl) ?>" data-products-eligible="<?= $canBuyProducts ? 'true' : 'false' ?>" data-submit-once>
                        <?= csrf_field() ?>
                        <div class="field-group">
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label" for="invoice-line-type">Loại dòng <span class="text-danger">*</span></label>
                                    <select class="form-select" id="invoice-line-type" name="loai" data-line-type aria-controls="invoice-line-single invoice-line-products" required>
                                        <option value="san_pham" <?= ($selectedLineType === 'san_pham')?'selected':'' ?>>Mỹ phẩm</option>
                                        <option value="mua_the" <?= ($selectedLineType === 'mua_the')?'selected':'' ?>>Mua gói thẻ</option>
                                    </select>
                                </div>
                                <div class="col-md-8" id="invoice-line-single" data-line-single <?= $isProductLine ? 'hidden' : '' ?>>
                                    <div class="row g-3">
                                        <div class="col-md-8">
                                            <label class="form-label" for="invoice-reference">Tham chiếu <span class="text-danger">*</span></label>
                                            <select class="form-select" id="invoice-reference" name="tham_chieu" data-line-reference aria-describedby="invoice-line-hint" <?= $hasSingleReference ? 'required' : 'disabled' ?>>
                                                <option value="" data-line-placeholder hidden disabled <?= $isProductLine ? 'selected' : '' ?>>Chọn tham chiếu theo loại dòng</option>
                                                <optgroup label="Gói thẻ đang bán" data-reference-type="mua_the" <?= $selectedLineType === 'mua_the' ? '' : 'hidden disabled' ?>>
                                                    <?php $__empty2=true; foreach($packages as $package): $__empty2=false; ?>
                                                        <option value="<?= e($package->ma_loai_the) ?>" data-type="mua_the" <?= ($selectedLineType === 'mua_the' && (string) $selectedReference === (string) $package->ma_loai_the)?'selected':'' ?>>
                                                            <?= e($package->ten) ?> · <?= e(\App\Support\SpaFormat::money($package->gia_ban)) ?>
                                                        </option>
                                                    <?php endforeach; if($__empty2): ?>
                                                        <option value="" disabled <?= $selectedLineType === 'mua_the' ? 'selected' : '' ?>>Không có gói thẻ đang bán</option>
                                                    <?php endif; ?>
                                                </optgroup>
                                            </select>
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label" for="invoice-quantity">Số lượng <span class="text-danger">*</span></label>
                                            <input class="form-control" id="invoice-quantity" name="so_luong" type="number" min="1" max="1" step="1" value="1" data-line-quantity <?= $hasSingleReference ? 'required' : 'disabled' ?> readonly>
                                        </div>
                                    </div>
                                    <div class="form-text" id="invoice-line-hint" data-line-hint aria-live="polite"><?= e($hasSingleReference ? 'Gói thẻ chỉ thêm một thẻ mỗi dòng.' : $singleEmptyMessage) ?></div>
                                </div>
                                <fieldset class="col-12 border rounded p-3 m-0" id="invoice-line-products" data-line-products aria-describedby="invoice-products-validation" <?= $isProductLine ? '' : 'hidden' ?>>
                                    <legend class="form-label float-none w-auto px-1 mb-2">Mỹ phẩm đang bán</legend>
                                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                        <span class="small text-secondary">Chọn một hoặc nhiều mỹ phẩm và nhập số lượng riêng cho từng loại.</span>
                                        <span class="badge text-bg-light text-wrap mw-100" data-products-count role="status" aria-live="polite"><?= e($selectedProductCount > 0 ? 'Đã chọn '.$selectedProductCount.' loại mỹ phẩm.' : 'Chưa chọn mỹ phẩm nào.') ?></span>
                                    </div>
                                    <?php if($canBuyProducts): ?>
                                        <div class="alert alert-light border small mb-3" role="status" data-products-policy>
                                            Mỹ phẩm dành cho khách đã hoàn thành ít nhất một dịch vụ trong lịch sử, kể cả dịch vụ đã hoàn thành từ trước và không cần nằm trong hóa đơn này.
                                            Lịch đang chờ xác nhận, đã xác nhận hoặc đang thực hiện không đủ điều kiện.
                                        </div>
                                    <?php else: ?>
                                        <div class="alert alert-warning mb-3" role="alert" data-products-ineligible>
                                            <div class="fw-semibold mb-1">Khách chưa đủ điều kiện mua mỹ phẩm</div>
                                            <p class="small mb-2">
                                                Khách chưa hoàn thành dịch vụ nào trong lịch sử nên chưa thể thêm mỹ phẩm. Lịch đang chờ xác nhận, đã xác nhận hoặc đang thực hiện không thay thế được điều kiện này.
                                            </p>
                                            <p class="small mb-2">Hãy hoàn tất một dịch vụ thực tế cho khách, sau đó tải lại hóa đơn để thêm mỹ phẩm.</p>
                                            <a class="btn btn-outline-secondary btn-sm" href="<?= e($customerBookingsUrl) ?>" data-products-ineligible-link>Xem lịch hẹn của khách</a>
                                        </div>
                                    <?php endif; ?>
                                    <?php if(! $hasSellingProducts): ?>
                                        <div class="ops-empty mb-0" data-products-empty>Chưa có mỹ phẩm đang bán để thêm vào hóa đơn.</div>
                                    <?php else: ?>
                                        <div class="d-flex justify-content-between small text-secondary mb-1 px-2"><span>Mỹ phẩm</span><span>Số lượng</span></div>
                                        <ul class="list-unstyled border rounded mb-0 invoice-product-list" id="invoice-product-list" data-products-list>
                                            <?php foreach($products as $product):
                                                $productId = (int) $product->ma_san_pham;
                                                $productChecked = in_array((string) $productId, $oldProductSelection, true);
                                                $productQuantityRaw = $oldProductQuantities[$productId] ?? 1;
                                                $productQuantity = is_scalar($productQuantityRaw) ? (string) $productQuantityRaw : '';
                                                $productStock = isset($product->ton_kho) && $product->ton_kho !== null ? (int) $product->ton_kho : null;
                                            ?>
                                                <li class="invoice-product-row" data-product-row>
                                                    <div class="form-check mb-0">
                                                        <input class="form-check-input" type="checkbox" id="invoice-product-<?= e($productId) ?>" name="ma_san_pham[]" value="<?= e($productId) ?>" data-product-checkbox data-product-id="<?= e($productId) ?>" <?= $productChecked ? 'checked' : '' ?> <?= $productControlsEnabled ? '' : 'disabled' ?>>
                                                        <label class="form-check-label" for="invoice-product-<?= e($productId) ?>">
                                                            <span class="fw-semibold d-block"><?= e($product->ten) ?></span>
                                                            <span class="small text-secondary"><?= e(\App\Support\SpaFormat::money($product->gia_ban)) ?>/<?= e($product->don_vi_tinh) ?>
                                                                <?php if($productStock !== null): ?> · Tồn <?= e(number_format($productStock, 0, ',', '.')) ?><?php endif; ?>
                                                            </span>
                                                        </label>
                                                    </div>
                                                    <div>
                                                        <label class="visually-hidden" for="invoice-product-qty-<?= e($productId) ?>">Số lượng — <?= e($product->ten) ?></label>
                                                        <input class="form-control form-control-sm" type="number" id="invoice-product-qty-<?= e($productId) ?>" name="so_luong_my_pham[<?= e($productId) ?>]" value="<?= e($productQuantity) ?>" min="1" max="99" step="1" data-product-quantity data-product-id="<?= e($productId) ?>" <?= ($productChecked && $productControlsEnabled) ? 'required' : 'disabled' ?>>
                                                    </div>
                                                </li>
                                            <?php endforeach; ?>
                                        </ul>
                                        <nav class="mt-2" aria-label="Phân trang mỹ phẩm" data-products-pagination hidden>
                                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                                                <span class="small text-secondary" data-products-page-summary role="status" aria-live="polite"></span>
                                                <div class="d-flex align-items-center gap-2">
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" data-products-prev aria-controls="invoice-product-list">Trước</button>
                                                    <label class="visually-hidden" for="invoice-products-page">Trang mỹ phẩm</label>
                                                    <select class="form-select form-select-sm w-auto" id="invoice-products-page" data-products-page aria-controls="invoice-product-list">
                                                        <?php for($page = 1; $page <= (int) ceil(count($products) / 5); $page++): ?>
                                                            <option value="<?= e($page) ?>"><?= e($page) ?> / <?= e((int) ceil(count($products) / 5)) ?></option>
                                                        <?php endfor; ?>
                                                    </select>
                                                    <button class="btn btn-outline-secondary btn-sm" type="button" data-products-next aria-controls="invoice-product-list">Sau</button>
                                                </div>
                                            </div>
                                        </nav>
                                    <?php endif; ?>
                                    <div class="form-text mt-2" id="invoice-products-validation" data-products-validation role="alert"></div>
                                    <p class="ops-note mb-0 mt-2">Giữ lựa chọn khi chuyển trang. Nút thêm sẽ thêm tất cả mỹ phẩm đã chọn ở mọi trang; số lượng từ 1 đến 99 mỗi loại.</p>
                                </fieldset>
                                <div class="col-12 d-flex flex-wrap align-items-center gap-2">
                                    <button class="btn btn-primary" type="submit" data-line-submit data-loading-text="Đang thêm..." <?= $isProductLine ? 'hidden' : '' ?> <?= $hasSingleReference ? '' : 'disabled' ?>>Thêm dòng</button>
                                    <button class="btn btn-primary" type="submit" data-products-submit data-loading-text="Đang thêm mỹ phẩm..." <?= $isProductLine ? '' : 'hidden' ?> <?= ($productControlsEnabled && $hasSellingProducts) ? '' : 'disabled' ?>>Thêm mỹ phẩm đã chọn</button>
                                </div>
                            </div>
                        </div>
                        <p class="ops-note mb-0 mt-3">
                            Mỹ phẩm yêu cầu khách đã hoàn thành ít nhất một dịch vụ trong lịch sử, không cần thuộc hóa đơn này.
                        </p>
                    </form>
                </section>
            </div>

            <div class="col-xl-5">
                <section class="card-spa no-lift p-4 h-100">
                    <div class="section-kicker mb-1">Kiểm tra giá</div>
                    <h3 class="h5 mb-3">Cập nhật giá và khuyến mãi</h3>
                    <form method="POST" action="<?= e(route('ops.invoice.refresh', ['id' => $invoice->ma_hoa_don])) ?>" data-submit-once>
                        <?= csrf_field() ?>
                        <div class="field-group">
                            <label class="form-label" for="refresh-promotion">Khuyến mãi</label>
                            <select class="form-select mb-3" id="refresh-promotion" name="ma_khuyen_mai">
                                <option value="">Không áp dụng</option>
                                <?php foreach($promotions as $promotion): ?>
                                    <option value="<?= e($promotion->ma_khuyen_mai) ?>" <?= ((string) old('ma_khuyen_mai', $invoice->ma_khuyen_mai) === (string) $promotion->ma_khuyen_mai)?'selected':'' ?>>
                                        <?= e($promotion->ten) ?> · <?= e($promotion->phan_tram_giam) ?>%
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <button class="btn btn-outline-secondary w-100" type="submit" data-loading-text="Đang cập nhật...">Tính lại theo giá hiện tại</button>
                        <p class="ops-note mb-0 mt-3">Dùng khi giá danh mục hoặc khuyến mãi đã thay đổi. Hệ thống tính lại toàn bộ dòng và tổng tiền.</p>
                    </form>
                </section>
            </div>
        </div>

        <section class="card-spa no-lift p-4 mb-4">
            <div class="section-kicker mb-1">Thu tiền</div>
            <h3 class="h5 mb-2">Xác nhận thanh toán</h3>

            <?php if($lines->isEmpty()): ?>
                <div class="alert alert-light border mb-0">Thêm ít nhất một dòng hàng trước khi thanh toán.</div>
            <?php elseif($canPay): ?>
                <div class="d-flex flex-wrap align-items-end gap-3 mb-3">
                    <div>
                        <div class="metric-label">Số tiền phải thu</div>
                        <div class="metric-value invoice-total"><?= e(\App\Support\SpaFormat::money($invoice->tong_thanh_toan)) ?></div>
                    </div>
                    <div class="ops-note">Số tiền được tính tự động từ dòng hàng và khuyến mãi đã áp dụng.</div>
                </div>

                <form method="POST" action="<?= e(route('ops.invoice.pay', ['id' => $invoice->ma_hoa_don])) ?>" data-invoice-pay-form data-submit-once>
                    <input type="hidden" name="revision" value="<?= e($revision) ?>">
                    <?= csrf_field() ?>
                    <input name="idempotency_key" type="hidden" value="<?= e(old('idempotency_key', (string) uuid())) ?>">
                    <div class="field-group">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label" for="pay-method">Phương thức <span class="text-danger">*</span></label>
                                <select class="form-select" id="pay-method" name="phuong_thuc" data-pay-method required>
                                    <?php foreach($paymentOptions as $methodValue => $methodLabel): ?>
                                        <option value="<?= e($methodValue) ?>" <?= ($selectedPayMethod === $methodValue)?'selected':'' ?>><?= e($methodLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <?php if($total === 0): ?>
                                    <div class="form-text">Tổng tiền bằng 0 chỉ được ghi nhận không thu tiền.</div>
                                <?php endif; ?>
                            </div>
                            <div class="col-md-6 d-flex align-items-end">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" id="pay-confirm" name="xac_nhan" type="checkbox" value="1" required>
                                    <label class="form-check-label" for="pay-confirm">Đã kiểm chứng tiền thực nhận</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-3">
                        <button class="btn btn-primary" type="submit" data-pay-submit data-loading-text="Đang ghi nhận...">Xác nhận thanh toán</button>
                    </div>
                </form>

                <?php if($showVietQr): ?>
                    <div class="vietqr-panel mt-4" data-invoice-vietqr data-vietqr-create-url="<?= e($vietQrCreateUrl) ?>" data-vietqr-status-url="<?= e($vietQrStatusUrl) ?>" data-vietqr-revision="<?= e($revision) ?>" data-vietqr-invoice-code="<?= e($invoice->so_hoa_don) ?>" data-vietqr-configured="<?= $sepayConfig['configured'] ? 'true' : 'false' ?>" data-csrf-token="<?= e(csrf_token()) ?>" <?= $vietQrInitialVisible ? '' : 'hidden' ?>>
                        <div class="vietqr-panel-header">
                            <div>
                                <div class="section-kicker mb-1">SePay VietQR</div>
                                <h4 class="h6 mb-1">Thanh toán chuyển khoản quét mã VietQR</h4>
                                <p class="ops-note mb-0">Khi khách chuyển khoản đúng số tiền và nội dung, hệ thống tự động đối khớp và chốt hóa đơn.</p>
                            </div>
                            <?php if($sepayConfig['configured']): ?>
                                <button class="btn btn-primary" type="button" data-vietqr-generate>Tạo mã VietQR</button>
                            <?php endif; ?>
                        </div>

                        <?php if(!$sepayConfig['configured']): ?>
                            <div class="alert alert-warning mt-3 mb-0" role="status">
                                <div class="fw-semibold mb-1">Chưa cấu hình tài khoản ngân hàng SePay</div>
                                <?php if($policy->allows($user, 'manager')): ?>
                                    <p class="small mb-2">Vui lòng thiết lập tài khoản ngân hàng và Webhook API Key tại trang cấu hình Thanh toán VietQR (hoặc khai báo mục <code>sepay</code> trong <code>config/local.php</code>) để bật quét mã tự động. Bạn vẫn có thể xác nhận chuyển khoản thủ công bằng biểu mẫu phía trên.</p>
                                    <a class="btn btn-outline-primary btn-sm rounded-pill" href="<?= e(route('ops.sepay')) ?>">Cấu hình thanh toán VietQR</a>
                                <?php else: ?>
                                    <p class="small mb-0">Vui lòng liên hệ Quản lý để thiết lập tài khoản ngân hàng SePay cho hệ thống. Bạn vẫn có thể xác nhận chuyển khoản thủ công bằng biểu mẫu phía trên.</p>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="alert alert-danger mt-3 mb-0" role="alert" data-vietqr-error hidden></div>

                            <div class="alert alert-warning mt-3 mb-0" role="alert" data-vietqr-warning hidden>
                                <div class="fw-semibold mb-1" data-vietqr-warning-title>Cảnh báo đối khớp VietQR</div>
                                <p class="small mb-2" data-vietqr-warning-message></p>
                                <div class="d-flex flex-wrap gap-2">
                                    <button class="btn btn-outline-secondary btn-sm" type="button" data-vietqr-reload hidden>Tải lại hóa đơn</button>
                                    <button class="btn btn-primary btn-sm" type="button" data-vietqr-regenerate hidden>Tạo mã VietQR mới</button>
                                </div>
                            </div>

                            <div class="vietqr-stage mt-3" data-vietqr-stage hidden>
                                <div class="vietqr-qr-box">
                                    <div class="vietqr-qr-loading" data-vietqr-img-loading>Đang tải mã QR…</div>
                                    <img class="vietqr-qr-img" data-vietqr-img alt="Mã VietQR thanh toán hóa đơn <?= e($invoice->so_hoa_don) ?>" hidden>
                                    <div class="alert alert-light border small mb-0 mt-2" data-vietqr-img-error hidden>Không tải được ảnh mã QR. Vui lòng nhập đúng thông tin chuyển khoản bên cạnh hoặc bấm tạo lại mã.</div>
                                </div>
                                <div class="vietqr-details">
                                    <div class="vietqr-status-row mb-3">
                                        <span class="vietqr-status-pill" data-vietqr-poll-status role="status" aria-live="polite">Đang chờ khách quét mã thanh toán...</span>
                                        <span class="vietqr-countdown" data-vietqr-countdown aria-label="Thời gian còn lại của mã QR">--:--</span>
                                    </div>
                                    <dl class="row detail-list mb-0">
                                        <dt class="col-sm-5">Ngân hàng</dt>
                                        <dd class="col-sm-7 fw-semibold" data-vietqr-bank><?= e($sepayConfig['bank_code']) ?></dd>
                                        <dt class="col-sm-5">Số tài khoản</dt>
                                        <dd class="col-sm-7">
                                            <span class="fw-semibold" data-vietqr-account><?= e($sepayConfig['account_number']) ?></span>
                                            <button class="btn btn-outline-secondary btn-sm ms-2" type="button" data-vietqr-copy data-copy-target="account">Sao chép</button>
                                        </dd>
                                        <dt class="col-sm-5">Chủ tài khoản</dt>
                                        <dd class="col-sm-7" data-vietqr-account-name><?= e($sepayConfig['account_name'] ?: '—') ?></dd>
                                        <dt class="col-sm-5">Số tiền</dt>
                                        <dd class="col-sm-7 fw-bold text-success" data-vietqr-amount><?= e(\App\Support\SpaFormat::money($invoice->tong_thanh_toan)) ?></dd>
                                        <dt class="col-sm-5">Nội dung chuyển khoản</dt>
                                        <dd class="col-sm-7">
                                            <code class="vietqr-ref-code" data-vietqr-reference></code>
                                            <button class="btn btn-outline-secondary btn-sm ms-2" type="button" data-vietqr-copy data-copy-target="reference">Sao chép</button>
                                        </dd>
                                        <dt class="col-sm-5">Hết hạn lúc</dt>
                                        <dd class="col-sm-7 mb-0" data-vietqr-expires></dd>
                                    </dl>
                                    <p class="ops-note mt-3 mb-0">Phương án dự phòng: nếu đã kiểm tra sao kê ngân hàng nhận tiền nhưng chưa thấy tự động cập nhật, thu ngân có thể tick xác nhận và bấm nút Xác nhận thanh toán phía trên.</p>
                                </div>
                            </div>

                            <div class="vietqr-success-banner mt-3" role="status" aria-live="assertive" data-vietqr-success hidden>
                                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
                                    <div>
                                        <div class="vietqr-success-kicker" data-vietqr-success-kicker>SePay đã xác nhận</div>
                                        <h4 class="h5 mb-1">Đã thanh toán thành công</h4>
                                        <p class="mb-0">
                                            Hóa đơn <strong data-vietqr-success-invoice><?= e($invoice->so_hoa_don) ?></strong> ·
                                            Số tiền <strong data-vietqr-success-amount><?= e(\App\Support\SpaFormat::money($invoice->tong_thanh_toan)) ?></strong> ·
                                            <span data-vietqr-success-method>Chuyển khoản VietQR</span> ·
                                            Lúc <span data-vietqr-success-time></span>
                                        </p>
                                    </div>
                                    <button class="btn btn-primary" type="button" data-vietqr-reload>Xem hóa đơn đã thanh toán</button>
                                </div>
                            </div>

                            <div class="vietqr-modal-backdrop" role="dialog" aria-modal="true" aria-labelledby="vietqr-success-modal-title" data-vietqr-success-modal hidden>
                                <div class="vietqr-modal-card">
                                    <div class="vietqr-success-icon" aria-hidden="true">✓</div>
                                    <h4 class="h4 mb-2" id="vietqr-success-modal-title">Đã thanh toán thành công</h4>
                                    <p class="text-secondary mb-3" data-vietqr-modal-description>Hệ thống đã tự động đối khớp giao dịch chuyển khoản VietQR và hoàn tất hóa đơn.</p>
                                    <dl class="row detail-list text-start mb-4">
                                        <dt class="col-5">Số hóa đơn</dt>
                                        <dd class="col-7 fw-semibold" data-vietqr-modal-invoice><?= e($invoice->so_hoa_don) ?></dd>
                                        <dt class="col-5">Số tiền đã thu</dt>
                                        <dd class="col-7 fw-bold text-success" data-vietqr-modal-amount><?= e(\App\Support\SpaFormat::money($invoice->tong_thanh_toan)) ?></dd>
                                        <dt class="col-5">Phương thức</dt>
                                        <dd class="col-7" data-vietqr-modal-method>Chuyển khoản VietQR</dd>
                                        <dt class="col-5">Thời điểm thu</dt>
                                        <dd class="col-7 mb-0" data-vietqr-modal-time></dd>
                                    </dl>
                                    <div class="d-flex flex-wrap justify-content-center gap-2">
                                        <button class="btn btn-primary" type="button" data-vietqr-reload>Tải lại hóa đơn</button>
                                        <button class="btn btn-outline-secondary" type="button" data-vietqr-modal-close>Đóng thông báo</button>
                                    </div>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="alert alert-light border mb-0">Bạn không có quyền xác nhận thanh toán cho hóa đơn này.</div>
            <?php endif; ?>
        </section>

        <section class="card-spa no-lift p-4 mb-4">
            <div class="section-kicker mb-1">Bỏ biểu mẫu</div>
            <h3 class="h5 mb-2">Bỏ hóa đơn chưa xác nhận</h3>
            <p class="ops-note">Biểu mẫu chưa xác nhận thanh toán. Xóa sẽ gỡ toàn bộ dòng hàng và không thể hoàn tác.</p>
            <form method="POST" action="<?= e(route('ops.invoice.delete', ['id' => $invoice->ma_hoa_don])) ?>" data-confirm="Bỏ hóa đơn chưa xác nhận này? Thao tác không thể hoàn tác." data-confirm-title="Bỏ hóa đơn chưa xác nhận" data-submit-once>
                <?= csrf_field() ?>
                <button class="btn btn-outline-danger" type="submit" data-loading-text="Đang xóa...">Bỏ hóa đơn chưa xác nhận</button>
            </form>
        </section>
    <?php endif; ?>

    <?php if($payment): ?>
        <section class="card-spa no-lift p-4 mb-4">
            <div class="section-kicker mb-1">Đã thu</div>
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
                <h3 class="h5 mb-0">Tóm tắt thanh toán</h3>
                <div class="metric-value"><?= e(\App\Support\SpaFormat::money($payment->so_tien)) ?></div>
            </div>
            <dl class="row detail-list mb-0">
                <dt class="col-sm-3">Phương thức</dt><dd class="col-sm-9"><?= e(\App\Support\SpaFormat::status($payment->phuong_thuc)) ?></dd>
                <dt class="col-sm-3">Thu ngân</dt><dd class="col-sm-9"><?= e($collectorName ?: 'Không xác định') ?></dd>
                <dt class="col-sm-3">Thời điểm</dt><dd class="col-sm-9 mb-0"><?= e(\App\Support\SpaFormat::time($payment->thu_at)) ?></dd>
            </dl>
        </section>
    <?php endif; ?>

    <?php if($refund): ?>
        <section class="card-spa no-lift p-4 mb-4">
            <div class="section-kicker mb-1">Hoàn tiền</div>
            <div class="d-flex flex-wrap align-items-end justify-content-between gap-2 mb-3">
                <h3 class="h5 mb-0">Tóm tắt hoàn tiền</h3>
                <div class="metric-value"><?= e(\App\Support\SpaFormat::money($refund->so_tien_hoan)) ?></div>
            </div>
            <dl class="row detail-list mb-0">
                <dt class="col-sm-3">Phương thức</dt><dd class="col-sm-9"><?= e(\App\Support\SpaFormat::status($refund->phuong_thuc_hoan)) ?></dd>
                <dt class="col-sm-3">Thời điểm</dt><dd class="col-sm-9"><?= e(\App\Support\SpaFormat::time($refund->hoan_at)) ?></dd>
                <dt class="col-sm-3">Lý do</dt><dd class="col-sm-9 mb-0"><?= e($refund->ly_do) ?></dd>
            </dl>
        </section>
    <?php endif; ?>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Bản in</div>
        <h3 class="h5 mb-3">Thông tin in hóa đơn</h3>
        <dl class="row detail-list mb-0">
            <dt class="col-sm-3">Số hóa đơn</dt><dd class="col-sm-9"><?= e($invoice->so_hoa_don) ?></dd>
            <dt class="col-sm-3">Ngày lập</dt><dd class="col-sm-9"><?= e(\App\Support\SpaFormat::time($invoice->created_at)) ?></dd>
            <dt class="col-sm-3">Khách hàng</dt><dd class="col-sm-9"><?= e($customer->ho_ten) ?> · <?= e($customer->so_dien_thoai) ?></dd>
            <dt class="col-sm-3">Thu ngân</dt><dd class="col-sm-9"><?= e($collectorName ?: 'Chưa thu tiền') ?></dd>
            <dt class="col-sm-3">Khuyến mãi</dt><dd class="col-sm-9"><?= e($promotionName ? $promotionName.($promotionCode ? ' · '.$promotionCode : '') : 'Không áp dụng') ?></dd>
            <dt class="col-sm-3">Tổng thanh toán</dt><dd class="col-sm-9 mb-0 fw-semibold"><?= e(\App\Support\SpaFormat::money($invoice->tong_thanh_toan)) ?></dd>
        </dl>
    </section>

    <?php if(!$isDraft): partial('operations.invoice-adjustments',get_defined_vars()); endif; ?>
    <?php if($isCancelled && $policy->allows($user,'manager')): ?>
        <div class="mb-4"><a class="btn btn-outline-primary" href="<?= e(route('ops.invoice.create',['ma_hoa_don_goc'=>$invoice->ma_hoa_don])) ?>">Lập hóa đơn thay thế</a></div>
    <?php endif; ?>
    <?php if($isCancelled): ?>
        <div class="alert alert-danger" role="alert">
            Hóa đơn đã hủy. Khoản hoàn khi hủy là số dư còn lại sau các lần thu thêm/hoàn tiền riêng.
        </div>
    <?php endif; ?>

    <?php if($isPaid && request()->routeIs('ops.invoice.void-form')): ?>
        <section class="card-spa no-lift p-4">
            <div class="section-kicker mb-1">Hủy hóa đơn</div>
            <h3 class="h5 mb-2">Hủy và hoàn số tiền còn giữ</h3>
            <p class="ops-note">
                Chỉ quản lý được hủy hóa đơn đã thanh toán. Hệ thống hoàn số dư còn lại sau các khoản điều chỉnh tiền riêng.
                <?php if($hasProducts): ?>
                    Phải nhận lại đầy đủ mỹ phẩm để nhập kho trước khi hủy.
                <?php endif; ?>
            </p>

            <?php if($hasVoidRequest && $user->vai_tro === 'quan_ly'): ?>
                <div class="alert alert-warning" role="status">
                    <div class="fw-semibold mb-1">Đã có yêu cầu hủy chờ quản lý xử lý</div>
                    <dl class="row detail-list mb-0">
                        <dt class="col-sm-3">Người yêu cầu</dt><dd class="col-sm-9"><?= e($requestedByName ?: 'Không xác định') ?></dd>
                        <dt class="col-sm-3">Thời điểm</dt><dd class="col-sm-9"><?= e(\App\Support\SpaFormat::time($invoice->yeu_cau_huy_at)) ?></dd>
                        <dt class="col-sm-3">Lý do</dt><dd class="col-sm-9 mb-0"><?= e($invoice->ly_do_yeu_cau_huy) ?></dd>
                    </dl>
                </div>
            <?php endif; ?>

            <?php if($canVoid): ?>
                <form method="POST" action="<?= e(route('ops.invoice.void', ['id' => $invoice->ma_hoa_don])) ?>" data-confirm="Hủy toàn bộ hóa đơn và hoàn tiền? Thao tác này không thể hoàn tác." data-confirm-title="Hủy hóa đơn và hoàn tiền" data-submit-once>
                    <?= csrf_field() ?>
                    <input name="idempotency_key" type="hidden" value="<?= e(old('idempotency_key', (string) uuid())) ?>">
                    <div class="field-group">
                        <div class="row g-3">
                            <div class="col-md-8">
                                <label class="form-label" for="void-reason">Lý do hủy <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="void-reason" name="ly_do" rows="3" minlength="10" maxlength="500" required><?= e(old('ly_do')) ?></textarea>
                                <div class="form-text">Tối thiểu 10 ký tự.</div>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label" for="void-method">Phương thức hoàn <span class="text-danger">*</span></label>
                                <select class="form-select" id="void-method" name="phuong_thuc" required>
                                    <?php foreach($voidOptions as $methodValue => $methodLabel): ?>
                                        <option value="<?= e($methodValue) ?>" <?= (old('phuong_thuc', array_key_first($voidOptions)) === $methodValue)?'selected':'' ?>><?= e($methodLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="form-text">Hoàn đúng <?= e(\App\Support\SpaFormat::money($balance['remaining'])) ?>.</div>
                            </div>
                            <?php if($hasProducts): ?>
                                <div class="col-12">
                                    <div class="form-check">
                                        <input type="hidden" name="da_nhan_lai" value="0">
                                        <input class="form-check-input" id="void-returned" name="da_nhan_lai" type="checkbox" value="1" required <?= (old('da_nhan_lai'))?'checked':'' ?>>
                                        <label class="form-check-label" for="void-returned">Đã nhận lại đầy đủ mỹ phẩm và nhập lại kho</label>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div class="col-12">
                                <div class="form-check">
                                    <input class="form-check-input" id="void-confirm" name="xac_nhan" type="checkbox" value="1" required <?= (old('xac_nhan'))?'checked':'' ?>>
                                    <label class="form-check-label" for="void-confirm">Tôi đã kiểm chứng hoàn tiền thực tế và xác nhận hủy toàn bộ</label>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-3">
                        <button class="btn btn-danger" type="submit" data-loading-text="Đang hủy...">Hủy và hoàn số dư</button>
                    </div>
                </form>
            <?php else: ?>
                <div class="alert alert-light border mb-0">Chỉ quản lý được hủy hóa đơn đã thanh toán.</div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
<?php $sections['content']=ob_get_clean(); partial($layout, get_defined_vars()); ?>
