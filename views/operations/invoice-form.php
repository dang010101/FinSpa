<?php $layout='layouts.admin'; $sections['title']='Lập hóa đơn — FinSpa'; $sections['heading']='Lập hóa đơn'; $isManager=(new \App\Policies\OperationsPolicy())->allows(auth()->user(),'manager'); ob_start(); ?>
<div class="ops-page-header"><div><h2 class="h4">Lập hóa đơn</h2><p class="ops-note mb-0">Chọn khách hàng; hệ thống tự nhập các dịch vụ đã dùng còn thiếu. Sau đó thêm mỹ phẩm hoặc thẻ liệu trình nếu cần và kiểm tra tổng tiền trước khi xác nhận thanh toán.</p></div><a class="btn btn-outline-secondary" href="<?= e(route('ops.invoices')) ?>">Quay lại hóa đơn</a></div>
<?php if(!$unfinished->isEmpty()): ?>
<details class="card-spa no-lift p-3 mb-4"><summary>Tiếp tục hóa đơn đang lập (<?= e($unfinished->count()) ?>)</summary><div class="d-flex flex-wrap gap-2 mt-3"><?php foreach($unfinished as $item): ?><a class="btn btn-outline-secondary btn-sm" href="<?= e(route('ops.invoice',['id'=>$item->ma_hoa_don])) ?>"><?= e($item->ho_ten) ?> · <?= e($item->so_hoa_don) ?></a><?php endforeach; ?></div></details>
<?php endif; ?>
    <section class="card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Tạo mới</div>
        <h3 class="h5 mb-3">Lập hóa đơn</h3>

        <form method="POST" action="<?= e(route('ops.invoice.store')) ?>" data-submit-once data-invoice-services-form data-invoice-services-url="<?= e(route('ops.invoice.services')) ?>" data-invoice-draft-url-template="<?= e(route('ops.invoice',['id'=>'__ID__'])) ?>">
            <?= csrf_field() ?>
            <div class="field-group">
                <div class="row g-3">
                    <?php
                        $selectedCustomerId = (string) old('ma_khach_hang', $replacement?->ma_khach_hang);
                        $selectedCustomer = null;
                        foreach ($customers as $c) {
                            if ((string) $c->ma_khach_hang === $selectedCustomerId) {
                                $selectedCustomer = $c;
                                break;
                            }
                        }
                        $selectedCustomerLabel = $selectedCustomer ? ($selectedCustomer->ho_ten . ' · ' . $selectedCustomer->so_dien_thoai) : '';
                    ?>
                    <div class="col-md-<?= $replacement?4:5 ?>">
                        <label class="form-label" for="invoice-customer">Khách hàng <span class="text-danger">*</span></label>
                        <div class="customer-phone-picker" data-invoice-customer-picker>
                            <input
                                class="form-control"
                                id="invoice-customer"
                                type="search"
                                autocomplete="off"
                                placeholder="Nhập họ tên hoặc số điện thoại để tìm..."
                                value="<?= e($selectedCustomerLabel) ?>"
                                data-invoice-customer-search
                                aria-autocomplete="list"
                                aria-controls="invoice-customer-options"
                                aria-expanded="false"
                                <?= ($customers->isEmpty()) ? 'disabled' : '' ?>
                            >
                            <input type="hidden" name="ma_khach_hang" value="<?= e($selectedCustomer ? (string) $selectedCustomer->ma_khach_hang : '') ?>" data-invoice-customer>
                            <div class="customer-phone-options" id="invoice-customer-options" data-invoice-customer-options role="listbox" aria-label="Danh sách khách hàng" hidden>
                                <?php $parentLoop51=$loop??null; $index51=-1; foreach($customers as $customer): $loop=(object)["index"=>++$index51]; ?>
                                    <button
                                        type="button"
                                        class="customer-phone-option"
                                        role="option"
                                        data-invoice-customer-option
                                        data-id="<?= e($customer->ma_khach_hang) ?>"
                                        data-name="<?= e($customer->ho_ten) ?>"
                                        data-phone="<?= e($customer->so_dien_thoai) ?>"
                                        data-label="<?= e($customer->ho_ten . ' · ' . $customer->so_dien_thoai) ?>"
                                    >
                                        <strong class="d-block"><?= e($customer->ho_ten) ?></strong>
                                        <span class="small text-secondary d-block"><?= e($customer->so_dien_thoai) ?><?= !empty($customer->email) ? ' · ' . e($customer->email) : '' ?></span>
                                    </button>
                                <?php endforeach; $loop=$parentLoop51; ?>
                                <div class="px-3 py-2 small text-secondary" data-invoice-customer-empty hidden>Không tìm thấy khách hàng phù hợp.</div>
                            </div>
                        </div>
                        <?php if($customers->isEmpty()): ?>
                            <div class="form-text text-danger">Chưa có khách hàng. Hãy tiếp nhận lịch hoặc tạo hồ sơ khách trước.</div>
                        <?php else: ?>
                            <div class="form-text">Nhập tên hoặc số điện thoại rồi bấm chọn khách hàng trong danh sách bên dưới.</div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-<?= $replacement?4:5 ?>">
                        <label class="form-label" for="invoice-promotion">Khuyến mãi</label>
                        <select class="form-select" id="invoice-promotion" name="ma_khuyen_mai">
                            <option value="">Không áp dụng</option>
                            <?php $parentLoop52=$loop??null; $index52=-1; foreach($promotions as $promotion): $loop=(object)["index"=>++$index52]; ?>
                                <option value="<?= e($promotion->ma_khuyen_mai) ?>" <?= ((string) old('ma_khuyen_mai') === (string) $promotion->ma_khuyen_mai) ? 'selected' : "" ?>>
                                    <?= e($promotion->ten) ?> · <?= e($promotion->phan_tram_giam) ?>%
                                </option>
                            <?php endforeach; $loop=$parentLoop52; ?>
                        </select>
                        <div class="form-text">Chỉ hiển thị chương trình đang bật; hiệu lực thực tế được kiểm tra khi tính tiền.</div>
                    </div>
                    <?php if($isManager && $replacement): ?>
                    <div class="col-md-2">
                        <label class="form-label" for="invoice-original">Hóa đơn gốc</label>
                        <input class="form-control" id="invoice-original" name="ma_hoa_don_goc" type="number" min="1" step="1" value="<?= e(old('ma_hoa_don_goc',$replacement?->ma_hoa_don)) ?>" inputmode="numeric">
                        <div class="form-text">Chỉ dùng khi lập hóa đơn thay thế.</div>
                    </div>
                    <?php endif; ?>
                    <div class="col-md-2 d-flex align-items-end">
                        <button class="btn btn-primary w-100" type="submit" data-loading-text="Đang lập..." <?= ($customers->isEmpty()) ? 'disabled' : "" ?>>Lập hóa đơn</button>
                    </div>
                </div>
            </div>
            <?php if($isManager && $replacement): ?><div class="form-text mt-2">Hóa đơn gốc phải cùng khách và đã ở trạng thái đã hủy. Hệ thống kiểm tra lại khi lưu.</div><?php endif; ?>

            <div class="mt-4" data-invoice-services-preview>
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <div class="section-kicker mb-1">Dịch vụ đã dùng</div>
                        <h4 class="h6 mb-0">Dịch vụ sẽ được tự nhập</h4>
                    </div>
                    <span class="badge text-bg-light text-start text-wrap mw-100" data-invoice-services-summary role="status" aria-live="polite">Chọn khách hàng để xem dịch vụ sẽ được tự nhập.</span>
                </div>
                <div class="alert alert-light border mb-0" data-invoice-services-idle>Chọn khách hàng để xem các dịch vụ đã hoàn thành hoặc dừng có phí sẽ được nhập vào hóa đơn.</div>
                <div data-invoice-services-loading hidden>
                    <div class="d-flex align-items-center gap-2 py-2">
                        <span class="spinner-border spinner-border-sm" aria-hidden="true"></span>
                        <span>Đang tải dịch vụ đã dùng...</span>
                    </div>
                </div>
                <div class="ops-empty" data-invoice-services-empty hidden>Khách hàng chưa có dịch vụ đã dùng nào cần nhập. Bạn vẫn có thể lập hóa đơn để mua gói thẻ hoặc thêm mỹ phẩm khi đủ điều kiện.</div>
                <div class="alert alert-danger mb-0" data-invoice-services-error role="alert" hidden>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span data-invoice-services-error-message>Không tải được dịch vụ đã dùng.</span>
                        <button class="btn btn-sm btn-outline-danger" type="button" data-invoice-services-retry>Thử lại</button>
                    </div>
                </div>
                <div class="table-responsive" data-invoice-services-table hidden>
                    <table class="table table-spa align-middle mb-0">
                        <caption class="visually-hidden">Dịch vụ đã dùng sẽ được tự nhập vào hóa đơn</caption>
                        <thead>
                            <tr>
                                <th scope="col">Dịch vụ</th>
                                <th scope="col">Bắt đầu</th>
                                <th scope="col">Hoàn thành</th>
                                <th scope="col" class="num">Giá bán</th>
                                <th scope="col">Trạng thái</th>
                            </tr>
                        </thead>
                        <tbody data-invoice-services-body></tbody>
                    </table>
                </div>
                <p class="ops-note mb-0 mt-2">Khi bấm Lập hóa đơn, hệ thống tự nhập các dịch vụ đã dùng còn thiếu. Tạm tính trên chỉ gồm dịch vụ và chưa áp dụng khuyến mãi. Dịch vụ trả bằng thẻ, lịch đã có hóa đơn thanh toán hoặc đang nằm trong hóa đơn đang lập không bị thu lại. Chưa ghi nhận thanh toán cho đến khi bạn xác nhận thanh toán.</p>
            </div>
        </form>
    </section>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <div class="section-kicker mb-1">Cần thu</div>
                <h3 class="h5 mb-0">Dịch vụ chờ thu</h3>
            </div>
            <span class="badge text-bg-warning"><?= e($unpaidAppointments->count()) ?> dịch vụ</span>
        </div>
        <div class="table-responsive">
            <table class="table table-spa align-middle mb-0">
                <caption class="visually-hidden">Dịch vụ đã hoàn thành và đang chờ thu tiền</caption>
                <thead>
                    <tr>
                        <th scope="col">Khách hàng</th>
                        <th scope="col">Dịch vụ</th>
                        <th scope="col">Hoàn thành</th>
                        <th scope="col">Thu tiền</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $parentLoop50=$loop??null; $index50=-1; $empty50=true; foreach($unpaidAppointments as $waiting): $loop=(object)["index"=>++$index50]; $empty50=false; ?>
                        <tr>
                            <td class="fw-semibold"><?= e($waiting->ho_ten) ?></td>
                            <td><?= e($waiting->ten_dich_vu) ?></td>
                            <td class="nowrap"><?= e(\App\Support\SpaFormat::time($waiting->hoan_thanh_at ?? $waiting->bat_dau_at)) ?></td>
                            <td>
                                <?php if($waiting->ma_hoa_don_nhap): ?>
                                    <a class="btn btn-sm btn-outline-primary" href="<?= e(route('ops.invoice', ['id' => $waiting->ma_hoa_don_nhap])) ?>">Tiếp tục lập hóa đơn</a>
                                <?php else: ?>
                                    <form method="POST" action="<?= e(route('ops.invoice.store')) ?>" data-submit-once>
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="ma_khach_hang" value="<?= e($waiting->ma_khach_hang) ?>">
                                        <button class="btn btn-sm btn-primary" type="submit" data-loading-text="Đang tạo...">Lập hóa đơn cho khách</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; $loop=$parentLoop50; if($empty50): ?>
                        <tr>
                            <td colspan="4">
                                <div class="ops-empty mb-0">Không có dịch vụ chờ thu.</div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>

<?php $sections['content']=ob_get_clean(); partial($layout,[],get_defined_vars()); ?>
