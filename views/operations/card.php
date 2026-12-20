<?php $layout='layouts.admin'; ?>

<?php $sections['title']= $card->ma_the.' — Thẻ liệu trình'; ?>
<?php $sections['heading']= 'Chi tiết thẻ liệu trình'; ?>

<?php ob_start(); ?>
    <?php 
        $policy = (new \App\Policies\OperationsPolicy());
        $user = auth()->user();
        $isManager = $policy->allows($user, 'manager');
        $canRequest = $policy->allows($user, 'card.request');
        $canDecide = $policy->allows($user, 'manager');
        $stateLabels = ['active' => 'Đang hiệu lực', 'expired' => 'Hết hạn', 'completed' => 'Đã dùng hết', 'revoked' => 'Đã thu hồi'];
        $stateBadges = ['active' => 'text-bg-success', 'expired' => 'text-bg-warning', 'completed' => 'text-bg-secondary', 'revoked' => 'text-bg-danger'];
        $detailNames = $details->pluck('ten_dich_vu_snapshot', 'ma_chi_tiet_the');
        $consumedUsages = $usage->filter(fn ($u) => $u->trang_thai === 'consumed' && empty($u->has_invoice));
        $requestedType = request('loai');
        $selectedRequestType = old('loai') ?? (in_array($requestedType, ['gia_han', 'hoan_luot'], true) ? $requestedType : 'gia_han');
        $selectedUsageId = (string) (old('ma_su_dung_the') ?? request('ma_su_dung_the', ''));
        $remainingTotal = (int) $details->sum('so_luot_con_lai');
        $heldTotal = (int) $details->sum('held');
        $availableTotal = max(0, $remainingTotal - $heldTotal);
    ?>

    <div class="ops-page-header">
        <div>
            <div class="section-kicker">Thẻ #<?= e($card->ma_the_lieu_trinh) ?></div>
            <h2 class="h4 mb-1"><code><?= e($card->ma_the) ?></code></h2>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="badge <?= e($stateBadges[$state] ?? 'text-bg-light') ?>"><?= e($stateLabels[$state] ?? $state) ?></span>
                <span class="small text-secondary"><?= e($card->ten_goi_snapshot) ?> · <?= e(\App\Support\SpaFormat::status($card->hinh_thuc_snapshot)) ?></span>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-secondary" href="<?= e(route('ops.cards')) ?>">Quay lại danh sách thẻ</a>
            <a class="btn btn-outline-secondary" href="<?= e(route('ops.customer', ['id' => $customer->ma_khach_hang])) ?>">Hồ sơ khách</a>
        </div>
    </div>

    <?php if($state === 'expired'): ?>
        <div class="alert alert-warning" role="status">Thẻ đã hết hạn. Các số lượt dưới đây được giữ để đối chiếu; thẻ không thể dùng cho lịch mới.</div>
    <?php elseif($state === 'completed'): ?>
        <div class="alert alert-light border" role="status">Thẻ đã dùng hết lượt. Bạn có thể xem lại lịch sử sử dụng và điều chỉnh bên dưới.</div>
    <?php endif; ?>

    <?php if($state === 'revoked'): ?>
        <div class="alert alert-danger" role="alert">Thẻ đã bị thu hồi. Không thể gửi yêu cầu điều chỉnh hoặc sử dụng cho lịch mới.</div>
    <?php endif; ?>

    <section class="card-pass card-spa no-lift p-4 mb-3">
        <div class="row g-4 align-items-start">
            <div class="col-lg-7">
                <div class="section-kicker mb-2">Chủ thẻ và gói</div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <h3 class="h5 mb-0"><a href="<?= e(route('ops.customer', ['id' => $customer->ma_khach_hang])) ?>"><?= e($customer->ho_ten) ?></a></h3>
                    <span class="badge <?= e($stateBadges[$state] ?? 'text-bg-light') ?>"><?= e($stateLabels[$state] ?? $state) ?></span>
                </div>
                <div class="text-secondary mb-2"><?= e($customer->so_dien_thoai) ?><?= e($customer->email ? ' · '.$customer->email : '') ?></div>
                <div class="fw-semibold"><?= e($card->ten_goi_snapshot) ?></div>
                <div class="small text-secondary"><?= e(\App\Support\SpaFormat::status($card->hinh_thuc_snapshot)) ?> · <?= e($card->so_lan_gia_han) ?>/1 lần gia hạn</div>
            </div>
            <div class="col-lg-5">
                <div class="section-kicker mb-1">Hạn hiện tại</div>
                <div class="metric-value"><?= e(\App\Support\SpaFormat::time($card->het_han_at)) ?></div>
                <dl class="row detail-list mb-0 mt-2">
                    <dt class="col-7">Hạn ban đầu</dt>
                    <dd class="col-5 text-end"><?= e(\App\Support\SpaFormat::time($card->het_han_ban_dau_at)) ?></dd>
                    <dt class="col-7">Trạng thái tính toán</dt>
                    <dd class="col-5 text-end mb-0"><span class="badge <?= e($stateBadges[$state] ?? 'text-bg-light') ?>"><?= e($stateLabels[$state] ?? $state) ?></span></dd>
                </dl>
            </div>
        </div>
    </section>

    <div class="row g-3 mb-4">
        <div class="col-sm-4">
            <div class="metric-card card-balance">
                <div class="metric-label">Còn lại</div>
                <div class="metric-value"><?= e(number_format($remainingTotal)) ?></div>
                <div class="small text-secondary">Tổng lượt còn lại theo các dịch vụ.</div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="metric-card card-balance">
                <div class="metric-label">Đang giữ</div>
                <div class="metric-value"><?= e(number_format($heldTotal)) ?></div>
                <div class="small text-secondary">Lượt đang giữ cho lịch chưa hoàn tất.</div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="metric-card card-balance">
                <div class="metric-label">Khả dụng</div>
                <div class="metric-value"><?= e(number_format($availableTotal)) ?></div>
                <div class="small text-secondary">Còn lại trừ lượt đang giữ.</div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-lg-7">
            <div class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-2">Thông tin mua</div>
                <dl class="row detail-list mb-0">
                    <dt class="col-sm-4">Gói đã mua</dt><dd class="col-sm-8"><?= e($card->ten_goi_snapshot) ?> · <?= e(\App\Support\SpaFormat::status($card->hinh_thuc_snapshot)) ?></dd>
                    <dt class="col-sm-4">Giá thực thu</dt><dd class="col-sm-8"><?= e(\App\Support\SpaFormat::money($card->gia_ban_thuc_te)) ?></dd>
                    <dt class="col-sm-4">Thanh toán lúc</dt><dd class="col-sm-8"><?= e(\App\Support\SpaFormat::time($card->thanh_toan_at)) ?></dd>
                    <dt class="col-sm-4">Trạng thái quản trị</dt><dd class="col-sm-8 mb-0"><?= e(\App\Support\SpaFormat::status($card->trang_thai_quan_tri)) ?></dd>
                </dl>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card-spa no-lift p-4 h-100">
                <div class="section-kicker mb-2">Điều kiện gia hạn</div>
                <p class="mb-2">Gia hạn được một lần, trước hạn ban đầu và khi thẻ còn lượt.</p>
                <p class="ops-note mb-0">Hạn mới luôn bằng hạn ban đầu cộng 30 ngày; số lượt không tăng thêm.</p>
            </div>
        </div>
    </div>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Quyền lợi</div>
        <h3 class="h5 mb-3">Số lượt theo dịch vụ</h3>

        <?php if($details->isEmpty()): ?>
            <div class="ops-empty mb-0">Thẻ chưa có chi tiết quyền lợi.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-spa align-middle mb-0">
                    <caption class="visually-hidden">Số lượt còn lại, đang giữ và khả dụng theo từng dịch vụ</caption>
                    <thead>
                        <tr>
                            <th scope="col">Dịch vụ</th>
                            <th scope="col" class="num">Được cấp</th>
                            <th scope="col" class="num">Còn lại</th>
                            <th scope="col" class="num">Đang giữ</th>
                            <th scope="col" class="num">Khả dụng</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $parentLoop20=$loop??null; $index20=-1; foreach($details as $detail): $loop=(object)["index"=>++$index20]; ?>
                            <tr>
                                <td class="fw-semibold"><?= e($detail->ten_dich_vu_snapshot) ?></td>
                                <td class="num"><?= e($detail->so_luot_duoc_cap) ?></td>
                                <td class="num"><?= e($detail->so_luot_con_lai) ?></td>
                                <td class="num"><?= e($detail->held) ?></td>
                                <td class="num fw-semibold"><?= e(max(0, (int) $detail->so_luot_con_lai - (int) $detail->held)) ?></td>
                            </tr>
                        <?php endforeach; $loop=$parentLoop20; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Lịch sử</div>
        <h3 class="h5 mb-3">Lần sử dụng thẻ</h3>

        <?php if($usage->isEmpty()): ?>
            <div class="ops-empty mb-0">Chưa có lần sử dụng nào.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-spa align-middle mb-0">
                    <caption class="visually-hidden">Lịch sử giữ, trừ và giải phóng lượt thẻ</caption>
                    <thead>
                        <tr>
                            <th scope="col">Mã</th>
                            <th scope="col">Dịch vụ</th>
                            <th scope="col">Lịch hẹn</th>
                            <th scope="col">Đang giữ</th>
                            <th scope="col">Đã trừ</th>
                            <th scope="col">Giải phóng</th>
                            <th scope="col">Trạng thái</th>
                            <th scope="col">Lý do</th>
                            <?php if($canRequest && $state !== 'revoked'): ?>
                                <th scope="col">Thao tác</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php $parentLoop21=$loop??null; $index21=-1; foreach($usage as $item): $loop=(object)["index"=>++$index21]; ?>
                            <tr>
                                <td class="text-secondary">#<?= e($item->ma_su_dung_the) ?></td>
                                <td><?= e($detailNames[$item->ma_chi_tiet_the] ?? '#'.$item->ma_chi_tiet_the) ?></td>
                                <td>
                                    <a href="<?= e(route('ops.booking', ['id' => $item->ma_lich_hen])) ?>">#<?= e($item->ma_lich_hen) ?></a>
                                </td>
                                <td class="nowrap"><?= e(\App\Support\SpaFormat::time($item->giu_at)) ?></td>
                                <td class="nowrap"><?= e(\App\Support\SpaFormat::time($item->tru_at)) ?></td>
                                <td class="nowrap"><?= e(\App\Support\SpaFormat::time($item->giai_phong_at)) ?></td>
                                <td><span class="badge text-bg-light"><?= e(\App\Support\SpaFormat::status($item->trang_thai)) ?></span></td>
                                <td class="small text-secondary"><?= e($item->ly_do ?: '—') ?></td>
                                <?php if($canRequest && $state !== 'revoked'): ?>
                                    <td class="nowrap">
                                        <?php if($item->trang_thai === 'consumed'): ?>
                                            <?php if(!empty($item->pending_refund_id)): ?>
                                                <span class="badge text-bg-warning">Chờ duyệt hoàn lượt</span>
                                            <?php elseif(!empty($item->has_invoice)): ?>
                                                <span class="small text-secondary">Đã có chứng từ</span>
                                            <?php else: ?>
                                                <a class="btn btn-sm btn-outline-secondary" href="<?= e(route('ops.card', ['id' => $card->ma_the_lieu_trinh, 'loai' => 'hoan_luot', 'ma_su_dung_the' => $item->ma_su_dung_the]).'#card-adjustments') ?>" data-card-pick-refund="<?= e($item->ma_su_dung_the) ?>">Đề nghị hoàn lượt</a>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <span class="small text-secondary">—</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; $loop=$parentLoop21; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section id="card-adjustments" class="card-spa no-lift p-4 mb-4">
        <div class="section-kicker mb-1">Điều chỉnh</div>
        <h3 class="h5 mb-3">Yêu cầu gia hạn / hoàn lượt / thu hồi</h3>

        <?php if($adjustments->isEmpty()): ?>
            <div class="ops-empty mb-3">Chưa có yêu cầu điều chỉnh.</div>
        <?php else: ?>
            <div class="vstack gap-2 mb-4">
                <?php $parentLoop22=$loop??null; $index22=-1; foreach($adjustments as $adjustment): $loop=(object)["index"=>++$index22]; ?>
                    <div class="ops-subtable">
                        <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <strong><?= e(\App\Support\SpaFormat::status($adjustment->loai)) ?></strong>
                                <span class="badge <?= e($adjustment->trang_thai === 'pending' ? 'text-bg-warning' : ($adjustment->trang_thai === 'approved' ? 'text-bg-success' : 'text-bg-danger')) ?>"><?= e(\App\Support\SpaFormat::status($adjustment->trang_thai)) ?></span>
                                <?php if($adjustment->ma_su_dung_the): ?>
                                    <span class="small text-secondary">Lần dùng #<?= e($adjustment->ma_su_dung_the) ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="small text-secondary">Người gửi: <?= e($adjustment->ten_nguoi_yeu_cau ?? '—') ?> · <?= e(\App\Support\SpaFormat::time($adjustment->yeu_cau_at)) ?></span>
                        </div>
                        <div class="small" style="white-space: pre-line"><?= e($adjustment->ly_do !== '' && $adjustment->ly_do !== null ? 'Lý do: '.$adjustment->ly_do : '—') ?></div>
                        <div class="small text-secondary mt-2">
                            <?php if($adjustment->duyet_at): ?>
                                Quyết định bởi <?= e($adjustment->ten_nguoi_duyet ?? '—') ?> lúc <?= e(\App\Support\SpaFormat::time($adjustment->duyet_at)) ?>
                            <?php else: ?>
                                <?= e($canDecide ? 'Chưa quyết định' : 'Đang chờ quản lý xác nhận duyệt hoặc từ chối.') ?>
                            <?php endif; ?>
                            <?php if($adjustment->het_han_truoc_at || $adjustment->het_han_sau_at): ?>
                                · Hạn trước <?= e(\App\Support\SpaFormat::time($adjustment->het_han_truoc_at)) ?>
                                → sau <?= e(\App\Support\SpaFormat::time($adjustment->het_han_sau_at)) ?>
                            <?php endif; ?>
                        </div>

                        <?php if($adjustment->trang_thai === 'pending' && $canDecide): ?>
                            <div class="row g-2 mt-2">
                                <div class="col-lg-6">
                                    <form method="POST" action="<?= e(route('ops.card.decide', ['id' => $adjustment->ma_dieu_chinh_the, 'decision' => 'duyet'])) ?>" data-confirm="Duyệt yêu cầu điều chỉnh này?" data-confirm-title="Duyệt yêu cầu điều chỉnh" data-submit-once>
                                        <?= csrf_field() ?>
                                        <label class="form-label" for="approve-reason-<?= e($adjustment->ma_dieu_chinh_the) ?>">Lý do duyệt</label>
                                        <div class="d-flex gap-2">
                                            <input class="form-control" id="approve-reason-<?= e($adjustment->ma_dieu_chinh_the) ?>" name="ly_do" type="text" maxlength="500" placeholder="Không bắt buộc">
                                            <button class="btn btn-success" type="submit" data-loading-text="Đang duyệt...">Duyệt</button>
                                        </div>
                                    </form>
                                </div>
                                <div class="col-lg-6">
                                    <form method="POST" action="<?= e(route('ops.card.decide', ['id' => $adjustment->ma_dieu_chinh_the, 'decision' => 'tu-choi'])) ?>" data-confirm="Từ chối yêu cầu điều chỉnh này?" data-confirm-title="Từ chối yêu cầu điều chỉnh" data-submit-once>
                                        <?= csrf_field() ?>
                                        <label class="form-label" for="reject-reason-<?= e($adjustment->ma_dieu_chinh_the) ?>">Lý do từ chối <span class="text-danger">*</span></label>
                                        <div class="d-flex gap-2">
                                            <input class="form-control" id="reject-reason-<?= e($adjustment->ma_dieu_chinh_the) ?>" name="ly_do" type="text" maxlength="500" required>
                                            <button class="btn btn-outline-danger" type="submit" data-loading-text="Đang từ chối...">Từ chối</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; $loop=$parentLoop22; ?>
            </div>
        <?php endif; ?>

        <?php if($canRequest && $state !== 'revoked'): ?>
            <div class="ops-subtable">
                <div class="form-section-title mb-2">Gửi yêu cầu mới</div>
                <form method="POST" action="<?= e(route('ops.card.request', ['id' => $card->ma_the_lieu_trinh])) ?>" data-card-request-form data-submit-once>
                    <?= csrf_field() ?>
                    <div class="field-group">
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label" for="request-type">Loại yêu cầu <span class="text-danger">*</span></label>
                                <select class="form-select" id="request-type" name="loai" data-card-request-type required>
                                    <option value="gia_han" <?= ($selectedRequestType === 'gia_han') ? 'selected' : "" ?>>Gia hạn</option>
                                    <option value="hoan_luot" <?= ($selectedRequestType === 'hoan_luot') ? 'selected' : "" ?>>Hoàn lượt</option>
                                    <?php if($isManager): ?>
                                        <option value="thu_hoi" <?= ($selectedRequestType === 'thu_hoi') ? 'selected' : "" ?>>Thu hồi thẻ</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-md-8">
                                <label class="form-label" for="request-usage">Lần sử dụng cần hoàn</label>
                                <select class="form-select" id="request-usage" name="ma_su_dung_the" data-card-request-usage <?= ($selectedRequestType !== 'hoan_luot') ? 'disabled' : "" ?>>
                                    <option value="">Chọn lần sử dụng đã trừ lượt</option>
                                    <?php $parentLoop23=$loop??null; $index23=-1; foreach($consumedUsages as $item): $loop=(object)["index"=>++$index23]; ?>
                                        <option value="<?= e($item->ma_su_dung_the) ?>" <?= ($selectedUsageId === (string) $item->ma_su_dung_the) ? 'selected' : "" ?>>
                                            #<?= e($item->ma_su_dung_the) ?> · <?= e($detailNames[$item->ma_chi_tiet_the] ?? 'Dịch vụ') ?> · trừ lúc <?= e(\App\Support\SpaFormat::time($item->tru_at)) ?>
                                        </option>
                                    <?php endforeach; $loop=$parentLoop23; ?>
                                </select>
                                <div class="form-text" data-card-request-hint aria-live="polite">Chỉ yêu cầu hoàn lượt mới cần chọn lần sử dụng.</div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="request-reason">Lý do <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="request-reason" name="ly_do" rows="3" maxlength="500" required><?= e(old('ly_do')) ?></textarea>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex justify-content-end mt-3">
                        <button class="btn btn-primary" type="submit" data-loading-text="Đang gửi...">Gửi yêu cầu</button>
                    </div>
                    <p class="ops-note mb-0 mt-3">
                        Gia hạn: cần quản lý duyệt hoặc từ chối; tối đa một lần, trước hạn ban đầu và khi còn lượt.
                        Hoàn lượt: gửi yêu cầu để quản lý duyệt hoặc từ chối; chỉ sửa sai lượt đã trừ và chưa có chứng từ thu tiền.
                        Thu hồi: chỉ quản lý và không áp dụng khi thẻ đang phục vụ.
                    </p>
                </form>
            </div>
        <?php elseif($state === 'revoked'): ?>
            <div class="alert alert-light border mb-0">Thẻ đã thu hồi nên không nhận yêu cầu mới.</div>
        <?php endif; ?>
    </section>
<?php $sections['content']=ob_get_clean(); ?>

<?php partial($layout, [], get_defined_vars()); ?>
