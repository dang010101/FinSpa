<?php

namespace App\Services\Spa;

use App\Support\RoleMatrix;
use App\Support\Time;
use App\Support\Database as DB;
use App\Support\Random;

/** Thu tiền, xuất kho và cấp snapshot thẻ chung một transaction; UUID chống gửi lặp. */
class CheckoutService
{
    public function __construct(private InventoryService $inventory) {}

    /** Booked services for draft visibility only; these are not invoice lines or amounts due. */
    public function bookedServices(int $customer): array
    {
        return DB::all("SELECT a.ma_lich_hen,a.bat_dau_at,a.trang_thai,a.cach_thanh_toan,s.ten AS ten_dich_vu
            FROM lich_hen a JOIN dich_vu s ON s.ma_dich_vu=a.ma_dich_vu
            WHERE a.ma_khach_hang=? AND a.trang_thai IN ('pending','confirmed','in_progress')
            ORDER BY a.bat_dau_at,a.ma_lich_hen", [$customer]);
    }

    /** Completed (and manager-approved stopped-fee) cash services waiting for collection; card usage is never charged twice. */
    public function usedServices(?int $customer = null, bool $includeReserved = false): array
    {
        $activeInvoice = $includeReserved ? "h.trang_thai='paid'" : "h.trang_thai IN ('draft','paid')";
        return DB::all("SELECT a.ma_lich_hen,a.ma_khach_hang,a.bat_dau_at,a.hoan_thanh_at,a.trang_thai,
            c.ho_ten,s.ten,s.ten AS ten_dich_vu,
            CASE WHEN a.trang_thai='cancelled' THEN a.phi_dung_dich_vu ELSE s.gia_ban END AS gia_ban,
            (SELECT MIN(h.ma_hoa_don) FROM chi_tiet_hoa_don d JOIN hoa_don h ON h.ma_hoa_don=d.ma_hoa_don
                WHERE d.ma_lich_hen=a.ma_lich_hen AND h.trang_thai='draft') AS ma_hoa_don_nhap
            FROM lich_hen a JOIN khach_hang c ON c.ma_khach_hang=a.ma_khach_hang
            JOIN dich_vu s ON s.ma_dich_vu=a.ma_dich_vu
            WHERE a.cach_thanh_toan='tien'
                AND (a.trang_thai='completed' OR (a.trang_thai='cancelled' AND a.bat_dau_thuc_te_at IS NOT NULL
                    AND a.ma_nv_duyet_phi IS NOT NULL AND a.phi_dung_dich_vu IS NOT NULL))
                AND NOT EXISTS(SELECT 1 FROM lich_su_dung_the u WHERE u.ma_lich_hen=a.ma_lich_hen AND u.trang_thai IN ('held','consumed'))
                AND NOT EXISTS(SELECT 1 FROM chi_tiet_hoa_don d JOIN hoa_don h ON h.ma_hoa_don=d.ma_hoa_don
                    WHERE d.ma_lich_hen=a.ma_lich_hen AND $activeInvoice)"
            .($customer !== null ? ' AND a.ma_khach_hang=?' : '')
            .' ORDER BY COALESCE(a.hoan_thanh_at,a.bat_dau_at),a.ma_lich_hen', $customer !== null ? [$customer] : []);
    }

    /** Keep the empty-draft primitive for purchases; the reception flow imports used services atomically. */
    public function draftWithUsedServices(int $customer, $actor, ?int $promotion = null, ?int $original = null): int
    {
        return DB::transaction(function () use ($customer, $actor, $promotion, $original) {
            $id = $this->draft($customer, $actor, $promotion, $original);
            $this->appendUsedServices($id, $actor);
            return $id;
        }, 3);
    }

    public function appendUsedServices(int $id, $actor): int
    {
        Domain::role($actor, RoleMatrix::DESK);
        return DB::transaction(function () use ($id, $actor) {
            Domain::scheduleLock();
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $id);
            Domain::row('khach_hang', 'ma_khach_hang', $invoice->ma_khach_hang, true);
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            Domain::require($invoice->trang_thai === 'draft', 'Chỉ lấy dịch vụ vào hóa đơn đang lập.');
            $services = $this->usedServices($invoice->ma_khach_hang);
            foreach ($services as $service) {
                $this->addLine($id, 'dich_vu', $service->ma_lich_hen, 1, $actor);
            }
            return count($services);
        }, 3);
    }

    public function draft(int $customer, $actor, ?int $promotion = null, ?int $original = null): int
    {
        Domain::role($actor, RoleMatrix::DESK);

        return DB::transaction(function () use ($customer, $actor, $promotion, $original) {
            Domain::scheduleLock();
            Domain::row('khach_hang', 'ma_khach_hang', $customer, true);
            if ($original) {
                Domain::role($actor, ['quan_ly']);
                $old = Domain::row('hoa_don', 'ma_hoa_don', $original);
                Domain::require($old->trang_thai === 'cancelled' && $old->ma_khach_hang == $customer, 'Hóa đơn thay thế phải cùng khách và hóa đơn gốc đã hủy.');
            }
            if ($promotion) {
                Domain::row('khuyen_mai', 'ma_khuyen_mai', $promotion);
            }
            $id = Domain::insert('hoa_don', ['so_hoa_don' => 'HD-'.Domain::now()->setTimezone('Asia/Ho_Chi_Minh')->format('Ymd').'-'.strtoupper(Random::string(10)), 'ma_khach_hang' => $customer, 'ma_nv_lap' => $actor->ma_nhan_vien, 'ma_khuyen_mai' => $promotion, 'ma_hoa_don_goc' => $original, 'trang_thai' => 'draft', 'tong_tien_hang' => 0, 'tong_tien_giam' => 0, 'tong_thanh_toan' => 0, 'thanh_toan_at' => null]);
            Domain::audit($actor, 'invoice.draft', 'hoa_don', $id, null, ['ma_khach_hang' => $customer]);

            return $id;
        }, 3);
    }

    public function package(int $id): object
    {
        $package = Domain::row('loai_the', 'ma_loai_the', $id);
        Domain::require(DB::scalar('SELECT 1 FROM loai_the t WHERE t.ma_loai_the=? AND '.PackageAvailability::SQL, [$id]) !== null, 'Gói thẻ không còn bán hoặc thành phần không hợp lệ.');

        return $package;
    }

    public function canBuyProducts(int $customer): bool
    {
        return DB::scalar('SELECT 1 FROM lich_hen WHERE ma_khach_hang=? AND trang_thai=? LIMIT 1', [$customer, 'completed']) !== null;
    }

    private function validateLine(object $invoice, string $type, int $reference, int $quantity): array
    {
        Domain::require(in_array($type, ['dich_vu', 'san_pham', 'mua_the']) && $quantity > 0 && $quantity <= 99 && ($type === 'san_pham' || $quantity === 1), 'Loại dòng hoặc số lượng không hợp lệ (tối đa 99).', 422);
        $fields = ['ma_dich_vu' => null, 'ma_san_pham' => null, 'ma_loai_the' => null, 'ma_lich_hen' => null];
        if ($type === 'dich_vu') {
            $a = Domain::row('lich_hen', 'ma_lich_hen', $reference, true);
            Domain::require($this->billable($a) && $a->ma_khach_hang == $invoice->ma_khach_hang, 'Chỉ thu dịch vụ hoàn thành hoặc đã dừng có phí được quản lý duyệt.');
            Domain::require(! (DB::scalar('SELECT 1 FROM chi_tiet_hoa_don as d JOIN hoa_don as h ON h.ma_hoa_don = d.ma_hoa_don WHERE d.ma_lich_hen = ? AND h.trang_thai IN ('.(DB::placeholders(['draft', 'paid'])).') LIMIT '.(1), [$reference, ...array_values(['draft', 'paid'])]) !== null), 'Lịch đã có dòng hóa đơn hiệu lực.');
            Domain::require(! (DB::scalar("SELECT 1 FROM lich_su_dung_the WHERE ma_lich_hen = ? AND trang_thai IN ('held','consumed') LIMIT 1", [$reference]) !== null), 'Lịch dùng thẻ không được thu tiền.');
            $item = Domain::row('dich_vu', 'ma_dich_vu', $a->ma_dich_vu);
            if ($a->trang_thai === 'cancelled') {
                $item->gia_ban = $a->phi_dung_dich_vu;
            }
            $fields['ma_dich_vu'] = $a->ma_dich_vu;
            $fields['ma_lich_hen'] = $reference;
        } elseif ($type === 'san_pham') {
            Domain::require($this->canBuyProducts($invoice->ma_khach_hang), 'Khách chưa có dịch vụ ở trạng thái Đã hoàn thành. Vui lòng kiểm tra lịch hẹn của khách; sau khi hoàn thành dịch vụ thực tế, tải lại hóa đơn để thêm mỹ phẩm.');
            $item = Domain::row('san_pham', 'ma_san_pham', $reference);
            Domain::require((bool) $item->dang_ban, 'Sản phẩm đã ngừng bán.');
            $already = (int) DB::scalar('SELECT COALESCE(SUM(so_luong),0) FROM chi_tiet_hoa_don WHERE ma_hoa_don = ? AND ma_san_pham = ?', [$invoice->ma_hoa_don, $reference]);
            Domain::require($already + $quantity <= $item->ton_kho, 'Tồn kho hiện tại: '.$item->ton_kho.'. Số lượng nháp vượt tồn.');
            $fields['ma_san_pham'] = $reference;
        } else {
            $item = $this->package($reference);
            $fields['ma_loai_the'] = $reference;
        }

        return $fields + ['loai' => $type, 'ten_snapshot' => $item->ten, 'don_vi_snapshot' => $type === 'san_pham' ? $item->don_vi_tinh : ($type === 'mua_the' ? 'Thẻ' : 'Lượt'), 'so_luong' => $quantity, 'don_gia' => Money::amount($item->gia_ban), 'tien_hang' => Money::multiply($item->gia_ban, $quantity), 'tien_giam' => 0, 'thanh_tien' => Money::multiply($item->gia_ban, $quantity)];
    }

    public function addLine(int $id, string $type, int $reference, int $quantity, $actor): int
    {
        Domain::role($actor, RoleMatrix::DESK);

        return DB::transaction(function () use ($id, $type, $reference, $quantity, $actor) {
            Domain::scheduleLock();
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id);
            Domain::row('khach_hang', 'ma_khach_hang', $i->ma_khach_hang, true);
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            Domain::require($i->trang_thai === 'draft', 'Chỉ sửa hóa đơn nháp.');
            $data = $this->validateLine($i, $type, $reference, $quantity);
            $line = Domain::insert('chi_tiet_hoa_don', ['ma_hoa_don' => $id] + $data);
            $this->recalculate($i);
            $this->cancelPendingVietQr($id);
            Domain::audit($actor, 'invoice.line.add', 'chi_tiet_hoa_don', $line, null, $data);

            return $line;
        }, 3);
    }

    /** Add selected quantities atomically, retaining server pricing and stock checks. */
    public function addProducts(int $id, array $products, $actor): int
    {
        Domain::role($actor, RoleMatrix::DESK);
        Domain::require(count($products) >= 1 && count($products) <= 100, 'Chọn từ 1 đến 100 loại mỹ phẩm.', 422);
        foreach ($products as $reference => $quantity) {
            Domain::require(is_int($reference) && $reference > 0 && is_int($quantity) && $quantity >= 1 && $quantity <= 99, 'Mỹ phẩm hoặc số lượng không hợp lệ (từ 1 đến 99).', 422);
        }
        return DB::transaction(function () use ($id, $products, $actor) {
            Domain::scheduleLock();
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $id);
            Domain::row('khach_hang', 'ma_khach_hang', $invoice->ma_khach_hang, true);
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            Domain::require($invoice->trang_thai === 'draft', 'Chỉ thêm mỹ phẩm vào hóa đơn đang lập.');
            foreach ($products as $reference => $quantity) {
                $this->addLine($id, 'san_pham', $reference, $quantity, $actor);
            }
            return count($products);
        }, 3);
    }

    public function removeLine(int $id, int $line, $actor): void
    {
        Domain::role($actor, RoleMatrix::DESK);
        DB::transaction(function () use ($id, $line, $actor) {
            Domain::scheduleLock();
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id);
            Domain::row('khach_hang', 'ma_khach_hang', $i->ma_khach_hang, true);
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            Domain::require($i->trang_thai === 'draft', 'Chỉ xóa dòng nháp.');
            $d = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $line, true);
            Domain::require($d->ma_hoa_don == $id, 'Dòng không thuộc hóa đơn.', 404);
            Domain::audit($actor, 'invoice.line.remove', 'chi_tiet_hoa_don', $line, $d, null);
            DB::execute('DELETE FROM chi_tiet_hoa_don WHERE ma_chi_tiet_hoa_don = ?', [$line]);
            $this->recalculate($i);
            $this->cancelPendingVietQr($id);
        }, 3);
    }

    public function billable(object $a): bool
    {
        return $a->cach_thanh_toan === 'tien' && ($a->trang_thai === 'completed' || ($a->trang_thai === 'cancelled' && $a->bat_dau_thuc_te_at && $a->ma_nv_duyet_phi && $a->phi_dung_dich_vu !== null));
    }

    public function deleteDraft(int $id, $actor): void
    {
        Domain::role($actor, RoleMatrix::DESK);
        DB::transaction(function () use ($id, $actor) {
            Domain::scheduleLock();
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id);
            Domain::row('khach_hang', 'ma_khach_hang', $i->ma_khach_hang, true);
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            Domain::require($i->trang_thai === 'draft', 'Chỉ xóa hóa đơn nháp.');
            $this->cancelPendingVietQr($id);
            $vietQrSessions = DB::all('SELECT ma_yeu_cau_vietqr, ma_tham_chieu, so_tien, trang_thai FROM yeu_cau_vietqr WHERE ma_hoa_don = ?', [$id]);
            if ($vietQrSessions) {
                Domain::audit($actor, 'invoice.vietqr.delete_draft', 'hoa_don', $id, ['sessions' => $vietQrSessions], null);
            }
            Domain::audit($actor, 'invoice.delete_draft', 'hoa_don', $id, $i, null);
            DB::execute('DELETE FROM yeu_cau_vietqr WHERE ma_hoa_don = ?', [$id]);
            DB::execute('DELETE FROM chi_tiet_hoa_don WHERE ma_hoa_don = ?', [$id]);
            DB::execute('DELETE FROM hoa_don WHERE ma_hoa_don = ?', [$id]);
        }, 3);
    }

    public function requestVoid(int $id, string $reason, $actor): void
    {
        Domain::role($actor, RoleMatrix::DESK);
        $reason = trim($reason);
        Domain::require(mb_strlen($reason) >= 10 && mb_strlen($reason) <= 500, 'Lý do cần từ 10 đến 500 ký tự.', 422);
        DB::transaction(function () use ($id, $reason, $actor) {
            Domain::scheduleLock();
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            Domain::require($i->trang_thai === 'paid' && $i->thanh_toan_at && Domain::now() <= Time::parse($i->thanh_toan_at, 'UTC')->addDays(7), 'Chỉ yêu cầu hủy hóa đơn đã thu trong 7 ngày.');
            Domain::require(! $i->yeu_cau_huy_at, 'Hóa đơn đã có yêu cầu hủy.');
            Domain::update('hoa_don', 'ma_hoa_don', $id, ['ma_nv_yeu_cau_huy' => $actor->ma_nhan_vien, 'ly_do_yeu_cau_huy' => $reason, 'yeu_cau_huy_at' => Domain::stamp(Domain::now())]);
            Domain::audit($actor, 'invoice.request_void', 'hoa_don', $id, null, ['ly_do' => $reason]);
        }, 3);
    }

    private function recalculate(object $invoice, bool $final = false): array
    {
        $percent = 0;
        $p = null;
        if ($invoice->ma_khuyen_mai) {
            $p = Domain::row('khuyen_mai', 'ma_khuyen_mai', $invoice->ma_khuyen_mai);
            Domain::require($p->dang_ap_dung && Domain::now() >= Time::parse($p->bat_dau_at, 'UTC') && Domain::now() < Time::parse($p->ket_thuc_at, 'UTC'), 'Khuyến mãi không còn hiệu lực; cập nhật lại nháp.');
            $percent = $p->phan_tram_giam;
        }
        $lines = DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don = ? ORDER BY ma_chi_tiet_hoa_don ASC', [$invoice->ma_hoa_don]);
        $total = Money::sum(array_column($lines, 'tien_hang'));
        $eligible = array_values(array_filter($lines, fn ($d) => ! $p || $p->pham_vi === 'tat_ca' || $p->pham_vi === $d->loai));
        Domain::require(! $final || ! $p || (bool) $eligible, 'Hóa đơn không có dòng thuộc phạm vi khuyến mãi.');
        if ($p && (bccomp((string) $total, (string) $p->don_toi_thieu, 0) < 0 || ($p->gioi_han_luot !== null && $p->so_luot_da_dung >= $p->gioi_han_luot))) {
            Domain::require(! $final, 'Đơn hàng chưa đạt tối thiểu hoặc khuyến mãi hết lượt.');
            $percent = 0;
        }
        $allocation = Money::allocate(array_column($eligible, 'tien_hang', 'ma_chi_tiet_hoa_don'), $percent, $p && $p->giam_toi_da !== null ? (int) $p->giam_toi_da : null);
        $allocation['total'] = $total;
        $allocation['payable'] = $total - $allocation['discount'];
        foreach ($lines as $line) {
            $allocation['lines'][$line->ma_chi_tiet_hoa_don] ??= 0;
        }
        foreach ($lines as $d) {
            Domain::update('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $d->ma_chi_tiet_hoa_don, ['tien_giam' => $allocation['lines'][$d->ma_chi_tiet_hoa_don], 'thanh_tien' => (int) $d->tien_hang - $allocation['lines'][$d->ma_chi_tiet_hoa_don]]);
        }
        Domain::update('hoa_don', 'ma_hoa_don', $invoice->ma_hoa_don, ['ten_khuyen_mai_snapshot' => $p ? $p->ten : null, 'ma_khuyen_mai_snapshot' => $p ? $p->ma_ap_dung : null]);
        Domain::update('hoa_don', 'ma_hoa_don', $invoice->ma_hoa_don, ['tong_tien_hang' => $allocation['total'], 'tong_tien_giam' => $allocation['discount'], 'tong_thanh_toan' => $allocation['payable']]);

        return $allocation;
    }

    public function refresh(int $id, $actor, ?int $promotion = null): void
    {
        Domain::role($actor, RoleMatrix::DESK);
        DB::transaction(function () use ($id, $actor, $promotion) {
            Domain::scheduleLock();
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id);
            Domain::row('khach_hang', 'ma_khach_hang', $i->ma_khach_hang, true);
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            Domain::require($i->trang_thai === 'draft', 'Chỉ cập nhật giá nháp.');
            Domain::update('hoa_don', 'ma_hoa_don', $id, ['ma_khuyen_mai' => $promotion]);
            $i->ma_khuyen_mai = $promotion;
            foreach (DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don = ?', [$id]) as $d) {
                $item = $d->loai === 'mua_the' ? $this->package($d->ma_loai_the) : Domain::row($d->loai === 'san_pham' ? 'san_pham' : 'dich_vu', $d->loai === 'san_pham' ? 'ma_san_pham' : 'ma_dich_vu', $d->ma_san_pham ?? $d->ma_dich_vu);
                if ($d->loai === 'dich_vu') {
                    $a = Domain::row('lich_hen', 'ma_lich_hen', $d->ma_lich_hen);
                    Domain::require($this->billable($a), 'Lịch không đủ điều kiện thu.');
                    if ($a->trang_thai === 'cancelled') {
                        $item->gia_ban = $a->phi_dung_dich_vu;
                    }
                }
                Domain::update('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $d->ma_chi_tiet_hoa_don, ['ten_snapshot' => $item->ten, 'don_vi_snapshot' => $d->loai === 'san_pham' ? $item->don_vi_tinh : ($d->loai === 'mua_the' ? 'Thẻ' : 'Lượt'), 'don_gia' => $item->gia_ban, 'tien_hang' => Money::multiply($item->gia_ban, $d->so_luong), 'tien_giam' => 0, 'thanh_tien' => Money::multiply($item->gia_ban, $d->so_luong)]);
            }
            $this->recalculate($i);
            $this->cancelPendingVietQr($id, null);
            Domain::audit($actor, 'invoice.refresh', 'hoa_don', $id, null, ['ma_khuyen_mai' => $promotion]);
        }, 3);
    }

    /** Revision of the values actually rendered to the cashier; timestamps are deliberately excluded. */
    public static function revisionFor(object $invoice, array $lines): string
    {
        usort($lines, fn($a, $b) => $a->ma_chi_tiet_hoa_don <=> $b->ma_chi_tiet_hoa_don);
        $values = [(string)$invoice->ma_hoa_don, $invoice->trang_thai, (string)$invoice->ma_khuyen_mai,
            (string)$invoice->tong_tien_hang, (string)$invoice->tong_tien_giam, (string)$invoice->tong_thanh_toan];
        foreach ($lines as $line) {
            $values[] = array_map(fn($field) => (string)($line->$field ?? ''), ['ma_chi_tiet_hoa_don','loai','ma_lich_hen',
                'ma_dich_vu','ma_san_pham','ma_loai_the','ten_snapshot','don_vi_snapshot','so_luong','don_gia','tien_hang','tien_giam','thanh_tien']);
        }
        return hash('sha256', json_encode($values, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    public function revision(int $id): string
    {
        return self::revisionFor(Domain::row('hoa_don', 'ma_hoa_don', $id), DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don=?', [$id]));
    }

    public function pay(int $id, string $method, string $key, bool $verified, $actor, ?string $revision = null): bool
    {
        Domain::role($actor, RoleMatrix::DESK);
        Domain::require(Random::isUuid($key) && $verified, 'Cần UUID và xác nhận tiền đã được kiểm chứng.', 422);
        return DB::transaction(function () use ($id, $method, $key, $actor, $revision) {
            Domain::scheduleLock();
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id);
            Domain::row('khach_hang', 'ma_khach_hang', $i->ma_khach_hang, true);
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            $payment = DB::one('SELECT * FROM thanh_toan WHERE idempotency_key = ? LIMIT '.(1), [$key]);
            if ($payment) {
                Domain::require($payment->ma_hoa_don == $id && $payment->phuong_thuc === $method, 'Khóa thao tác đã dùng cho ý định khác.');

                return true;
            }
            Domain::require($i->trang_thai === 'draft', 'Hóa đơn không còn là nháp.');
            // Commit newly eligible lines, but never charge against an unseen revision.
            if ($this->appendUsedServices($id, $actor) > 0) return false;
            if ($revision !== null && !hash_equals($this->revision($id), $revision)) return false;
            $lines = DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don = ? ORDER BY ma_chi_tiet_hoa_don ASC', [$id]);
            Domain::require((bool) $lines, 'Hóa đơn chưa có dòng hàng.', 422);
            $productIds = array_values(array_filter(array_column($lines, 'ma_san_pham')));
            DB::all('SELECT * FROM san_pham WHERE ma_san_pham IN ('.(DB::placeholders($productIds)).') ORDER BY ma_san_pham ASC FOR UPDATE', [...array_values($productIds)]);
            // Serialize the final catalog snapshot with manager edits. Otherwise a
            // package could change components between validation and card issue.
            $packageIds = array_values(array_filter(array_column($lines, 'ma_loai_the')));
            DB::all('SELECT * FROM loai_the WHERE ma_loai_the IN ('.(DB::placeholders($packageIds)).') ORDER BY ma_loai_the ASC FOR UPDATE', [...array_values($packageIds)]);
            $benefits = DB::all('SELECT * FROM chi_tiet_loai_the WHERE ma_loai_the IN ('.(DB::placeholders($packageIds)).') ORDER BY ma_chi_tiet_loai_the ASC FOR UPDATE', [...array_values($packageIds)]);
            $serviceIds = array_values(array_unique(array_merge(array_filter(array_column($lines, 'ma_dich_vu')), array_column($benefits, 'ma_dich_vu'))));
            DB::all('SELECT * FROM dich_vu WHERE ma_dich_vu IN ('.(DB::placeholders($serviceIds)).') ORDER BY ma_dich_vu ASC FOR UPDATE', [...array_values($serviceIds)]);
            if ($i->ma_khuyen_mai) {
                Domain::row('khuyen_mai', 'ma_khuyen_mai', $i->ma_khuyen_mai, true);
            }
            foreach ($lines as $d) {
                Domain::require($d->so_luong >= 1 && $d->so_luong <= 99, 'Số lượng mỗi dòng phải từ 1 đến 99.', 422);
                $item = $d->loai === 'mua_the' ? $this->package($d->ma_loai_the) : Domain::row($d->loai === 'san_pham' ? 'san_pham' : 'dich_vu', $d->loai === 'san_pham' ? 'ma_san_pham' : 'ma_dich_vu', $d->ma_san_pham ?? $d->ma_dich_vu);
                if ($d->loai === 'dich_vu') {
                    $a = Domain::row('lich_hen', 'ma_lich_hen', $d->ma_lich_hen, true);
                    if ($a->trang_thai === 'cancelled') {
                        $item->gia_ban = $a->phi_dung_dich_vu;
                    }
                }
                Domain::require((string) $item->gia_ban === (string) $d->don_gia && $item->ten === $d->ten_snapshot, 'Danh mục hoặc giá đã đổi; cập nhật nháp và xác nhận lại.');
                Domain::require($d->loai !== 'san_pham' || $item->dang_ban, 'Sản phẩm đã ngừng bán.');
                if ($d->loai === 'dich_vu') {
                    $a = Domain::row('lich_hen', 'ma_lich_hen', $d->ma_lich_hen, true);
                    Domain::require($this->billable($a) && $a->ma_khach_hang == $i->ma_khach_hang, 'Dịch vụ không đủ điều kiện thu.');
                    Domain::require(DB::scalar("SELECT 1 FROM lich_su_dung_the WHERE ma_lich_hen=? AND trang_thai IN ('held','consumed') LIMIT 1", [$a->ma_lich_hen]) === null, 'Lịch dùng thẻ không được thu tiền.');
                    Domain::require(DB::scalar("SELECT 1 FROM chi_tiet_hoa_don d JOIN hoa_don h ON h.ma_hoa_don=d.ma_hoa_don WHERE d.ma_lich_hen=? AND d.ma_chi_tiet_hoa_don<>? AND h.trang_thai IN ('draft','paid') LIMIT 1", [$a->ma_lich_hen, $d->ma_chi_tiet_hoa_don]) === null, 'Lịch đã có dòng hóa đơn hiệu lực.');
                }
                if ($d->loai === 'san_pham') {
                    Domain::require((DB::scalar('SELECT 1 FROM lich_hen WHERE ma_khach_hang = ? AND trang_thai = ? LIMIT '.(1), [$i->ma_khach_hang, 'completed']) !== null), 'Khách chưa hoàn thành dịch vụ.');
                }
            }
            $allocation = $this->recalculate($i, true);
            Domain::require($allocation['payable'] == $i->tong_thanh_toan, 'Tiền nháp đã đổi; vui lòng xem lại và xác nhận.');
            Domain::require($allocation['payable'] === 0 ? $method === 'khong_thu' : in_array($method, ['tien_mat', 'chuyen_khoan']), 'Phương thức không phù hợp tổng thanh toán.', 422);
            $now = Domain::now();
            Domain::insert('thanh_toan', ['ma_hoa_don' => $id, 'ma_nv_thu' => $actor->ma_nhan_vien, 'phuong_thuc' => $method, 'so_tien' => $allocation['payable'], 'idempotency_key' => $key, 'thu_at' => Domain::stamp($now)]);
            if ($i->ma_khuyen_mai) {
                $p = Domain::row('khuyen_mai', 'ma_khuyen_mai', $i->ma_khuyen_mai);
                $used = $p->so_luot_da_dung + 1;
                Domain::update('khuyen_mai', 'ma_khuyen_mai', $i->ma_khuyen_mai, ['so_luot_da_dung' => $used, 'dang_ap_dung' => $p->gioi_han_luot !== null && $used >= $p->gioi_han_luot ? 0 : $p->dang_ap_dung]);
            }
            $lines = DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don = ?', [$id]);
            foreach ($lines as $d) {
                if ($d->loai === 'san_pham') {
                    $this->inventory->record(Domain::row('san_pham', 'ma_san_pham', $d->ma_san_pham), -$d->so_luong, 'ban', 'sale:'.$d->ma_chi_tiet_hoa_don, 'Xuất bán '.$i->so_hoa_don, $actor, $d->ma_chi_tiet_hoa_don);
                }
                if ($d->loai === 'mua_the') {
                    $package = $this->package($d->ma_loai_the);
                    $expiry = $now->setTimezone('Asia/Ho_Chi_Minh')->addMonthsNoOverflow(6)->utc();
                    $card = Domain::insert('the_lieu_trinh', ['ma_the' => 'TL-'.strtoupper(Random::string(16)), 'ma_khach_hang' => $i->ma_khach_hang, 'ma_loai_the' => $d->ma_loai_the, 'ma_chi_tiet_hoa_don' => $d->ma_chi_tiet_hoa_don, 'ten_goi_snapshot' => $package->ten, 'hinh_thuc_snapshot' => $package->hinh_thuc, 'gia_ban_thuc_te' => $d->thanh_tien, 'thanh_toan_at' => Domain::stamp($now), 'het_han_ban_dau_at' => Domain::stamp($expiry), 'het_han_at' => Domain::stamp($expiry), 'so_lan_gia_han' => 0, 'trang_thai_quan_tri' => 'active']);
                    foreach (DB::all('SELECT * FROM chi_tiet_loai_the WHERE ma_loai_the = ?', [$package->ma_loai_the]) as $benefit) {
                        Domain::insert('chi_tiet_the', ['ma_the_lieu_trinh' => $card, 'ma_dich_vu' => $benefit->ma_dich_vu, 'ten_dich_vu_snapshot' => Domain::row('dich_vu', 'ma_dich_vu', $benefit->ma_dich_vu)->ten, 'so_luot_duoc_cap' => $benefit->so_buoi, 'so_luot_con_lai' => $benefit->so_buoi]);
                    }
                    Domain::audit($actor, 'card.issue', 'the_lieu_trinh', $card, null, ['ma_chi_tiet_hoa_don' => $d->ma_chi_tiet_hoa_don]);
                }
            }
            Domain::update('hoa_don', 'ma_hoa_don', $id, ['trang_thai' => 'paid', 'thanh_toan_at' => Domain::stamp($now)]);
            $this->cancelPendingVietQr($id, $key);
            Domain::audit($actor, 'invoice.pay', 'hoa_don', $id, $i, ['trang_thai' => 'paid', 'tong_thanh_toan' => $allocation['payable']]);
            return true;
        }, 3);
    }

    private function cancelPendingVietQr(int $invoiceId, ?string $exceptKey = null): void
    {
        $now = Domain::stamp(Domain::now());
        if ($exceptKey !== null) {
            DB::execute(
                "UPDATE yeu_cau_vietqr SET trang_thai = 'cancelled', updated_at = ? WHERE ma_hoa_don = ? AND trang_thai = 'pending' AND idempotency_key <> ?",
                [$now, $invoiceId, $exceptKey]
            );
            return;
        }
        DB::execute(
            "UPDATE yeu_cau_vietqr SET trang_thai = 'cancelled', updated_at = ? WHERE ma_hoa_don = ? AND trang_thai = 'pending'",
            [$now, $invoiceId]
        );
    }
}
