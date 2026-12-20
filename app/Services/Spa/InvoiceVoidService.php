<?php

namespace App\Services\Spa;

use App\Support\Time;
use App\Support\Database as DB;
use App\Support\Random;

/** Hủy toàn bộ hợp lệ: một khoản hoàn, hoàn kho một lần, giữ lịch sử thẻ đã từng sử dụng. */
class InvoiceVoidService
{
    public function __construct(private CardService $cards, private InventoryService $inventory) {}

    public function void(int $id, string $reason, string $method, string $key, bool $returned, bool $refunded, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        Domain::require(mb_strlen(trim($reason)) >= 10 && mb_strlen($reason) <= 500 && Random::isUuid($key) && $refunded, 'Cần lý do từ 10 đến 500 ký tự, UUID và xác nhận hoàn tiền thực tế.', 422);
        DB::transaction(function () use ($id, $reason, $method, $key, $returned, $actor) {
            Domain::scheduleLock();
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id);
            Domain::row('khach_hang', 'ma_khach_hang', $i->ma_khach_hang, true);
            $cardIds = array_column(DB::all('SELECT ma_the_lieu_trinh FROM the_lieu_trinh WHERE ma_chi_tiet_hoa_don IN (SELECT ma_chi_tiet_hoa_don FROM chi_tiet_hoa_don WHERE ma_hoa_don = ?)', [$id]), 'ma_the_lieu_trinh');
            $details = array_column(DB::all('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh IN ('.(DB::placeholders($cardIds)).')', [...array_values($cardIds)]), 'ma_chi_tiet_the');
            $usage = DB::all('SELECT * FROM lich_su_dung_the WHERE ma_chi_tiet_the IN ('.(DB::placeholders($details)).')', [...array_values($details)]);
            $shifts = array_values(array_filter(array_column(DB::all('SELECT ma_lich_lam_viec FROM lich_hen WHERE ma_lich_hen IN ('.(DB::placeholders(array_column($usage, 'ma_lich_hen'))).')', [...array_values(array_column($usage, 'ma_lich_hen'))]), 'ma_lich_lam_viec')));
            DB::all('SELECT * FROM lich_lam_viec WHERE ma_lich_lam_viec IN ('.(DB::placeholders($shifts)).') ORDER BY ma_lich_lam_viec ASC FOR UPDATE', [...array_values($shifts)]);
            $cards = DB::all('SELECT * FROM the_lieu_trinh WHERE ma_the_lieu_trinh IN ('.(DB::placeholders($cardIds)).') ORDER BY ma_the_lieu_trinh ASC FOR UPDATE', [...array_values($cardIds)]);
            DB::all('SELECT * FROM chi_tiet_the WHERE ma_chi_tiet_the IN ('.(DB::placeholders($details)).') ORDER BY ma_chi_tiet_the ASC FOR UPDATE', [...array_values($details)]);
            $i = Domain::row('hoa_don', 'ma_hoa_don', $id, true);
            $existing = DB::one('SELECT * FROM dieu_chinh_hoa_don WHERE idempotency_key = ? LIMIT '.(1), [$key]);
            if ($existing) {
                Domain::require($existing->ma_hoa_don == $id && $existing->phuong_thuc_hoan === $method && $existing->ly_do === $reason, 'Khóa thao tác đã dùng cho ý định khác.');

                return;
            }
            Domain::require($i->trang_thai === 'paid', 'Chỉ hủy hóa đơn đã thanh toán.');
            Domain::require(Domain::now() <= Time::parse($i->thanh_toan_at, 'UTC')->addDays(7), 'Chỉ hủy hóa đơn trong bảy ngày kể từ thanh toán.');
            $lines = DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don = ?', [$id]);
            $productIds = array_values(array_filter(array_column($lines, 'ma_san_pham')));
            DB::all('SELECT * FROM san_pham WHERE ma_san_pham IN ('.(DB::placeholders($productIds)).') ORDER BY ma_san_pham ASC FOR UPDATE', [...array_values($productIds)]);
            Domain::require(! in_array('san_pham', array_column($lines, 'loai'), true) || $returned, 'Phải nhận lại đầy đủ sản phẩm đủ điều kiện nhập kho.');
            // tru_at is retained after correcting consumption; audit is an additional immutable witness.
            Domain::require(! (DB::scalar('SELECT 1 FROM lich_su_dung_the WHERE ma_chi_tiet_the IN ('.(DB::placeholders($details)).') AND (trang_thai = ? OR tru_at IS NOT NULL) LIMIT '.(1), [...array_values($details), 'consumed']) !== null), 'Có thẻ đã từng sử dụng; không thể hủy giao dịch bán thẻ.');
            $usageIds = array_column($usage, 'ma_su_dung_the');
            Domain::require(! (DB::scalar('SELECT 1 FROM nhat_ky_hoat_dong WHERE hanh_dong = ? AND doi_tuong = ? AND ma_doi_tuong IN ('.(DB::placeholders($usageIds)).') LIMIT '.(1), ['card.consume', 'lich_su_dung_the', ...array_values($usageIds)]) !== null), 'Nhật ký ghi nhận thẻ đã từng sử dụng.');
            $payment = DB::one('SELECT * FROM thanh_toan WHERE ma_hoa_don = ? LIMIT '.(1), [$id]);
            $remaining=(new InvoiceAdjustmentService())->balance($id)['remaining'];
            Domain::require($payment && ($remaining == 0 ? $method === 'khong_thu' : in_array($method, ['tien_mat', 'chuyen_khoan'])), 'Phương thức hoàn không hợp lệ.', 422);
            foreach ($cards as $card) {
                $this->cards->revokeLocked($card, $reason, $actor);
            }
            foreach ($lines as $d) {
                if ($d->loai === 'san_pham') {
                    $this->inventory->record(Domain::row('san_pham', 'ma_san_pham', $d->ma_san_pham), $d->so_luong, 'hoan_ban', 'void:'.$d->ma_chi_tiet_hoa_don, $reason, $actor, $d->ma_chi_tiet_hoa_don);
                }
            }
            Domain::insert('dieu_chinh_hoa_don', ['ma_hoa_don' => $id, 'ma_nv_xu_ly' => $actor->ma_nhan_vien, 'ly_do' => $reason, 'so_tien_hoan' => $remaining, 'phuong_thuc_hoan' => $method, 'idempotency_key' => $key, 'hoan_at' => Domain::stamp(Domain::now())]);
            Domain::update('hoa_don', 'ma_hoa_don', $id, ['trang_thai' => 'cancelled']);
            Domain::audit($actor, 'invoice.void', 'hoa_don', $id, $i, ['trang_thai' => 'cancelled', 'so_tien_hoan' => $remaining, 'ly_do' => $reason]);
        }, 3);
    }
}
