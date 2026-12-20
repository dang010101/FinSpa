<?php

namespace App\Services\Spa;

use App\Support\RoleMatrix;
use App\Support\Time;
use App\Support\Database as DB;

/** Giữ lượt không trừ ngay; chỉ completed tiêu lượt. Thu hồi chỉ xét liên kết held đang thật sự dùng thẻ. */
class CardService
{
    public function displayState(object $card): string
    {
        if ($card->trang_thai_quan_tri === 'revoked') {
            return 'revoked';
        }
        if (DB::scalar('SELECT COALESCE(SUM(so_luot_con_lai),0) FROM chi_tiet_the WHERE ma_the_lieu_trinh = ?', [$card->ma_the_lieu_trinh]) == 0) {
            return 'completed';
        }

        return Domain::now() >= Time::parse($card->het_han_at, 'UTC') ? 'expired' : 'active';
    }

    public function lock(int $detailId): array
    {
        $detail = Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $detailId);
        $card = Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $detail->ma_the_lieu_trinh, true);

        return [$card, Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $detailId, true)];
    }

    public function valid(object $card, Time $at): bool
    {
        return $card->trang_thai_quan_tri === 'active' && $at >= Time::parse($card->thanh_toan_at, 'UTC') && $at < Time::parse($card->het_han_at, 'UTC');
    }

    public function release(int $appointment, string $reason, $actor): void
    {
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1).' FOR UPDATE', [$appointment]);
        if (! $usage || $usage->trang_thai !== 'held') {
            return;
        }
        Domain::update('lich_su_dung_the', 'ma_su_dung_the', $usage->ma_su_dung_the, ['trang_thai' => 'released', 'giai_phong_at' => Domain::stamp(Domain::now()), 'ly_do' => $reason]);
        Domain::audit($actor, 'card.release', 'lich_su_dung_the', $usage->ma_su_dung_the, $usage, ['trang_thai' => 'released', 'ly_do' => $reason]);
    }

    public function hold(object $appointment, int $detailId, Time $start, $actor): void
    {
        [$card, $detail] = $this->lock($detailId);
        Domain::require($card->ma_khach_hang == $appointment->ma_khach_hang && $detail->ma_dich_vu == $appointment->ma_dich_vu, 'Thẻ không thuộc khách hoặc không có dịch vụ này.');
        Domain::require($this->valid($card, Domain::now()) && $this->valid($card, $start), 'Thẻ không có hiệu lực tại thời điểm phục vụ.');
        $held = (int) DB::scalar('SELECT COUNT(*) FROM lich_su_dung_the WHERE ma_chi_tiet_the = ? AND trang_thai = ? AND ma_lich_hen != ?', [$detailId, 'held', $appointment->ma_lich_hen]);
        Domain::require($detail->so_luot_con_lai > $held, 'Dịch vụ không còn lượt khả dụng.');
        $previous = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1).' FOR UPDATE', [$appointment->ma_lich_hen]);
        Domain::require(! $previous || $previous->trang_thai !== 'consumed', 'Lượt đã sử dụng không thể đổi.');
        Domain::require(! (DB::scalar('SELECT 1 FROM chi_tiet_hoa_don as d JOIN hoa_don as h ON h.ma_hoa_don = d.ma_hoa_don WHERE d.ma_lich_hen = ? AND h.trang_thai IN ('.(DB::placeholders(['draft', 'paid'])).') LIMIT '.(1), [$appointment->ma_lich_hen, ...array_values(['draft', 'paid'])]) !== null), 'Lịch đã có dòng thu tiền.');
        $data = ['ma_lich_hen' => $appointment->ma_lich_hen, 'ma_chi_tiet_the' => $detailId, 'ma_nv_ghi_nhan' => $actor->ma_nhan_vien, 'trang_thai' => 'held', 'giu_at' => Domain::stamp(Domain::now()), 'tru_at' => null, 'giai_phong_at' => null, 'ly_do' => null];
        if ($previous) {
            Domain::update('lich_su_dung_the', 'ma_su_dung_the', $previous->ma_su_dung_the, $data);
            $id = $previous->ma_su_dung_the;
        } else {
            $id = Domain::insert('lich_su_dung_the', $data);
        }
        Domain::audit($actor, 'card.hold', 'lich_su_dung_the', $id, $previous, $data);
    }

    public function consume(object $appointment, $actor): void
    {
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1).' FOR UPDATE', [$appointment->ma_lich_hen]);
        Domain::require($usage && $usage->trang_thai === 'held', 'Không có lượt đã giữ cho lịch này.');
        $detail = Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $usage->ma_chi_tiet_the, true);
        Domain::require($detail->so_luot_con_lai > 0, 'Không còn lượt để hoàn thành.');
        Domain::require(! (DB::scalar('SELECT 1 FROM chi_tiet_hoa_don as d JOIN hoa_don as h ON h.ma_hoa_don = d.ma_hoa_don WHERE d.ma_lich_hen = ? AND h.trang_thai IN ('.(DB::placeholders(['draft', 'paid'])).') LIMIT '.(1), [$appointment->ma_lich_hen, ...array_values(['draft', 'paid'])]) !== null), 'Lịch đã có dòng thu tiền.');
        Domain::update('chi_tiet_the', 'ma_chi_tiet_the', $detail->ma_chi_tiet_the, ['so_luot_con_lai' => $detail->so_luot_con_lai - 1]);
        Domain::update('lich_su_dung_the', 'ma_su_dung_the', $usage->ma_su_dung_the, ['trang_thai' => 'consumed', 'tru_at' => Domain::stamp(Domain::now())]);
        Domain::audit($actor, 'card.consume', 'lich_su_dung_the', $usage->ma_su_dung_the, $usage, ['trang_thai' => 'consumed']);
    }

    private function renewable(object $card): void
    {
        Domain::require($card->trang_thai_quan_tri === 'active' && ! $card->so_lan_gia_han && Domain::now() < Time::parse($card->het_han_ban_dau_at, 'UTC') && (DB::scalar('SELECT 1 FROM chi_tiet_the WHERE ma_the_lieu_trinh = ? AND so_luot_con_lai > ? LIMIT '.(1), [$card->ma_the_lieu_trinh, 0]) !== null), 'Chỉ gia hạn một lần khi còn lượt và chưa đến hạn gốc.');
    }

    /** Validate that a consumed card usage belongs to the card, is completed, and has no invoice line. */
    private function refundableUsage(int $cardId, int $usageId, bool $lock = false): array
    {
        $usage = Domain::row('lich_su_dung_the', 'ma_su_dung_the', $usageId, $lock);
        $detail = Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $usage->ma_chi_tiet_the);
        Domain::require($detail->ma_the_lieu_trinh == $cardId, 'Lần sử dụng không thuộc thẻ này.');
        $appointment = Domain::row('lich_hen', 'ma_lich_hen', $usage->ma_lich_hen, $lock);
        Domain::require($usage->trang_thai === 'consumed' && $appointment->trang_thai === 'completed', 'Lượt này không thể hoàn hoặc đã hoàn.');
        Domain::require(! (DB::scalar('SELECT 1 FROM chi_tiet_hoa_don WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment->ma_lich_hen]) !== null), 'Lịch đã có chứng từ thu tiền dịch vụ.');

        return [$usage, $appointment, $detail];
    }

    public function request(int $cardId, string $type, string $reason, $actor, ?int $usageId = null): int
    {
        Domain::role($actor, RoleMatrix::DESK);
        Domain::require(in_array($type, ['gia_han', 'hoan_luot', 'thu_hoi']) && trim($reason) !== '', 'Loại yêu cầu hoặc lý do không hợp lệ.', 422);
        Domain::require(mb_strlen($reason) <= 500, 'Lý do tối đa 500 ký tự.', 422);
        if (! in_array($type, ['gia_han', 'hoan_luot'], true)) {
            Domain::role($actor, ['quan_ly']);
        }
        $usageId = $type === 'hoan_luot' ? $usageId : null;
        if ($type === 'hoan_luot') {
            Domain::require($usageId !== null && $usageId > 0, 'Cần chọn lần sử dụng đã trừ lượt để hoàn.', 422);
        }

        return DB::transaction(function () use ($cardId, $type, $reason, $actor, $usageId) {
            $card = Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $cardId, true);
            Domain::require($card->trang_thai_quan_tri !== 'revoked', 'Thẻ đã thu hồi không thể gửi yêu cầu điều chỉnh.');
            if ($type === 'gia_han') {
                $this->renewable($card);
            }
            if ($type === 'hoan_luot') {
                $this->refundableUsage($cardId, (int) $usageId);
            }
            Domain::require(! (DB::scalar('SELECT 1 FROM dieu_chinh_the WHERE ma_the_lieu_trinh = ? AND loai = ? AND trang_thai = ? LIMIT '.(1), [$cardId, $type, 'pending']) !== null), 'Đã có yêu cầu cùng loại đang chờ.');
            $id = Domain::insert('dieu_chinh_the', ['ma_the_lieu_trinh' => $cardId, 'ma_su_dung_the' => $usageId, 'ma_nv_ghi_nhan' => $actor->ma_nhan_vien, 'ma_nv_duyet' => null, 'loai' => $type, 'trang_thai' => 'pending', 'ly_do' => $reason, 'yeu_cau_at' => Domain::stamp(Domain::now()), 'duyet_at' => null, 'het_han_truoc_at' => null, 'het_han_sau_at' => null]);
            Domain::audit($actor, 'card.request', 'dieu_chinh_the', $id, null, ['loai' => $type, 'ly_do' => $reason]);

            return $id;
        }, 3);
    }

    public function decide(int $requestId, bool $approve, ?string $reason, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        $reason = trim((string) $reason);
        Domain::require(($approve || $reason !== '') && mb_strlen($reason) <= 500, $approve ? 'Lý do quyết định tối đa 500 ký tự.' : 'Cần ghi lý do từ chối tối đa 500 ký tự.', 422);
        DB::transaction(function () use ($requestId, $approve, $reason, $actor) {
            Domain::scheduleLock();
            $request = Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $requestId);
            $unlocked = Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $request->ma_the_lieu_trinh);
            Domain::row('khach_hang', 'ma_khach_hang', $unlocked->ma_khach_hang, true);
            // Lock shifts before cards even for revoke / correction.
            $detailIds = array_column(DB::all('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh = ?', [$unlocked->ma_the_lieu_trinh]), 'ma_chi_tiet_the');
            $appointmentIds = array_column(DB::all('SELECT ma_lich_hen FROM lich_su_dung_the WHERE ma_chi_tiet_the IN ('.(DB::placeholders($detailIds)).')', [...array_values($detailIds)]), 'ma_lich_hen');
            $appointments = DB::all('SELECT * FROM lich_hen WHERE ma_lich_hen IN ('.(DB::placeholders($appointmentIds)).')', [...array_values($appointmentIds)]);
            DB::all('SELECT * FROM lich_lam_viec WHERE ma_lich_lam_viec IN ('.(DB::placeholders(array_values(array_filter(array_column($appointments, 'ma_lich_lam_viec'))))).') ORDER BY ma_lich_lam_viec ASC FOR UPDATE', [...array_values(array_values(array_filter(array_column($appointments, 'ma_lich_lam_viec'))))]);
            $card = Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $request->ma_the_lieu_trinh, true);
            DB::all('SELECT * FROM chi_tiet_the WHERE ma_chi_tiet_the IN ('.(DB::placeholders($detailIds)).') ORDER BY ma_chi_tiet_the ASC FOR UPDATE', [...array_values($detailIds)]);
            $request = Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $requestId, true);
            if ($request->trang_thai !== 'pending') {
                Domain::require($request->trang_thai === ($approve ? 'approved' : 'rejected'), 'Yêu cầu đã được quyết định khác.');

                return;
            }
            $changes = ['trang_thai' => $approve ? 'approved' : 'rejected', 'ma_nv_duyet' => $actor->ma_nhan_vien, 'duyet_at' => Domain::stamp(Domain::now()), 'ly_do' => $reason !== '' ? $request->ly_do."\nQuyết định: ".$reason : $request->ly_do];
            Domain::require(mb_strlen($changes['ly_do']) <= 1100, 'Tổng lý do yêu cầu và quyết định vượt dung lượng lưu trữ.', 422);
            $outcomeReason = $reason !== '' ? $reason : mb_substr($request->ly_do, 0, 500);
            if ($approve && $request->loai === 'gia_han') {
                $this->renewable($card);
                Domain::require(Time::parse($request->yeu_cau_at, 'UTC') < Time::parse($card->het_han_ban_dau_at, 'UTC'), 'Yêu cầu được tạo sau hạn gốc.');
                $expiry = Domain::stamp(Time::parse($card->het_han_ban_dau_at, 'UTC')->addDays(30));
                Domain::update('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh, ['so_lan_gia_han' => 1, 'het_han_at' => $expiry]);
                $changes += ['het_han_truoc_at' => $card->het_han_at, 'het_han_sau_at' => $expiry];
            } elseif ($approve && $request->loai === 'hoan_luot') {
                Domain::require($card->trang_thai_quan_tri !== 'revoked', 'Thẻ đã thu hồi không thể hoàn lượt.');
                [$usage, $appointment, $detail] = $this->refundableUsage($card->ma_the_lieu_trinh, (int) $request->ma_su_dung_the, true);
                Domain::update('chi_tiet_the', 'ma_chi_tiet_the', $detail->ma_chi_tiet_the, ['so_luot_con_lai' => $detail->so_luot_con_lai + 1]);
                Domain::update('lich_su_dung_the', 'ma_su_dung_the', $usage->ma_su_dung_the, ['trang_thai' => 'released', 'giai_phong_at' => Domain::stamp(Domain::now()), 'ly_do' => $outcomeReason]);
                Domain::update('lich_hen', 'ma_lich_hen', $appointment->ma_lich_hen, ['trang_thai' => 'cancelled', 'ly_do_ket_thuc' => $outcomeReason]);
                Domain::audit($actor, 'card.refund', 'lich_su_dung_the', $usage->ma_su_dung_the, $usage, ['trang_thai' => 'released']);
            } elseif ($approve && $request->loai === 'thu_hoi') {
                $this->revokeLocked($card, $outcomeReason, $actor);
            }
            Domain::update('dieu_chinh_the', 'ma_dieu_chinh_the', $requestId, $changes);
            Domain::audit($actor, 'card.decision', 'dieu_chinh_the', $requestId, $request, $changes);
        }, 3);
    }

    public function revokeLocked(object $card, string $reason, $actor): void
    {
        $ids = array_column(DB::all('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh = ?', [$card->ma_the_lieu_trinh]), 'ma_chi_tiet_the');
        // Released links are history, not a current claim on the appointment.
        $appointments = DB::all('SELECT a.* FROM lich_hen as a JOIN lich_su_dung_the as u ON u.ma_lich_hen = a.ma_lich_hen WHERE u.ma_chi_tiet_the IN ('.(DB::placeholders($ids)).') AND u.trang_thai = ? AND a.cach_thanh_toan = ? AND a.trang_thai IN ('.(DB::placeholders(['confirmed', 'in_progress'])).')', [...array_values($ids), 'held', 'the', ...array_values(['confirmed', 'in_progress'])]);
        Domain::require(! in_array('in_progress', array_column($appointments, 'trang_thai'), true), 'Thẻ đang phục vụ không thể thu hồi.');
        foreach ($appointments as $a) {
            if ($a->trang_thai === 'confirmed') {
                $this->release($a->ma_lich_hen, $reason, $actor);
                Domain::update('lich_hen', 'ma_lich_hen', $a->ma_lich_hen, ['trang_thai' => 'cancelled', 'ly_do_ket_thuc' => $reason]);
            }
        }
        Domain::update('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh, ['trang_thai_quan_tri' => 'revoked']);
        Domain::audit($actor, 'card.revoke', 'the_lieu_trinh', $card->ma_the_lieu_trinh, $card, ['trang_thai_quan_tri' => 'revoked']);
    }
}
