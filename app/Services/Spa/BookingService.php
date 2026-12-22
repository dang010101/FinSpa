<?php

namespace App\Services\Spa;

use App\Support\RoleMatrix;
use App\Support\Time;
use App\Support\Database as DB;
use App\Support\Random;

/** Lịch hẹn: khóa khách trước, đọc lại sau khi chờ khóa rồi khóa phân ca/thẻ theo ID. */
class BookingService
{
    public function __construct(private AvailabilityService $availability, private CardService $cards) {}

    public static function confirmationDeadline(Time $start, Time $createdAt): Time
    {
        $beforeStart = $start->subHours(2);

        return $beforeStart > $createdAt ? $beforeStart : $start;
    }

    public static function deadlineFor(object $appointment): ?Time
    {
        if (! $appointment->cho_xac_nhan_den) {
            return null;
        }
        $stored = Time::parse($appointment->cho_xac_nhan_den, 'UTC');
        if (empty($appointment->bat_dau_at) || empty($appointment->created_at)) {
            return $stored;
        }
        $computed = self::confirmationDeadline(
            Time::parse($appointment->bat_dau_at, 'UTC'),
            Time::parse($appointment->created_at, 'UTC')
        );

        return $computed > $stored ? $computed : $stored;
    }

    public static function editable(object $appointment, ?Time $now = null): bool
    {
        $now ??= Domain::now();
        if (! in_array($appointment->trang_thai, ['pending', 'confirmed'], true)) {
            return false;
        }
        if (! empty($appointment->den_at)) {
            return false;
        }
        if ($appointment->trang_thai === 'pending') {
            $deadline = self::deadlineFor($appointment);
            if ($deadline && $now >= $deadline) {
                return false;
            }
        }

        return true;
    }

    public static function checkInStatus(object $appointment, ?Time $now = null): array
    {
        $now ??= Domain::now();
        if (! empty($appointment->den_at) || in_array($appointment->trang_thai, ['in_progress', 'completed'], true)) {
            return ['label' => 'Đã check-in', 'badge' => 'text-bg-success'];
        }
        if ($appointment->trang_thai === 'pending') {
            $overdue = ! empty($appointment->bat_dau_at) && $now->gt(Time::parse($appointment->bat_dau_at, 'UTC')->addMinutes(15));

            return $overdue
                ? ['label' => 'Quá giờ check-in', 'badge' => 'text-bg-danger']
                : ['label' => 'Chưa đến giờ', 'badge' => 'text-bg-light'];
        }
        if ($appointment->trang_thai === 'confirmed') {
            $overdue = $now->gt(Time::parse($appointment->bat_dau_at, 'UTC')->addMinutes(15));

            return $overdue
                ? ['label' => 'Quá giờ check-in', 'badge' => 'text-bg-danger']
                : ['label' => 'Chưa check-in', 'badge' => 'text-bg-warning'];
        }
        if ($appointment->trang_thai === 'no_show') {
            return ['label' => 'Không đến', 'badge' => 'text-bg-secondary'];
        }

        return ['label' => '—', 'badge' => null];
    }

    public function create(array $data, $actor = null): int
    {
        if ($actor) {
            Domain::role($actor, RoleMatrix::DESK);
        } else {
            (new BookingGuard())->attempt($data['so_dien_thoai'], PHP_SAPI==='cli'?null:request()->ip());
        }

        return $this->createOne($data,$actor);
    }

    public function createMany(array $data,array $ids,?object $actor=null): int
    {
        if ($actor) Domain::role($actor, RoleMatrix::DESK);
        $services=$this->availability->selectedServices($ids);
        Domain::require(count($services)===1 || empty($data['ma_chi_tiet_the']), 'Vui lòng chọn lượt thẻ riêng cho từng dịch vụ sau khi tạo lịch.', 422);
        if (!$actor) (new BookingGuard())->attempt($data['so_dien_thoai'],PHP_SAPI==='cli'?null:request()->ip());
        return DB::transaction(function()use($data,$services,$actor){
            Domain::scheduleLock();
            // Re-read inside the mutex in case catalog/hours changed while waiting.
            $services=$this->availability->selectedServices(array_column($services,'ma_dich_vu'));
            $start=Domain::local($data['bat_dau_at']);
            Domain::require($start->minute % 15 === 0 && $start->second === 0, 'Mốc giờ hẹn không hợp lệ.', 422);
            Domain::require(! $this->availability->isClosedOnDate($start->setTimezone('Asia/Ho_Chi_Minh')->toDateString()), AvailabilityService::CLOSED_DATE_MESSAGE);
            $segments=$this->availability->sequence($services,$start);
            Domain::require($this->availability->sequenceAvailable($segments),'Không đủ thời gian phục vụ tất cả dịch vụ trong giờ mở cửa và phân ca đã cấu hình, hoặc khung giờ không còn trống. Vui lòng giảm dịch vụ hoặc chọn giờ/ngày khác.');
            $group=count($segments)>1?uuid():null;$first=null;
            foreach($segments as $segment){
                $item=$data;$item['ma_dich_vu']=$segment['service']->ma_dich_vu;$item['bat_dau_at']=$segment['start']->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i');
                $id=$this->createOne($item,$actor,$group);$first??=$id;
            }
            return $first;
        },3);
    }

    private function createOne(array $data,?object $actor,?string $group=null): int
    {
        return DB::transaction(function () use ($data, $actor,$group) {
            Domain::scheduleLock();
            $customer = Domain::customer($data['ho_ten'], $data['so_dien_thoai'], $data['email'] ?? null);
            Domain::require((bool)$customer->dang_hoat_dong,'Hồ sơ khách đã ngừng hoạt động. Vui lòng liên hệ spa.');
            $service = Domain::row('dich_vu', 'ma_dich_vu', (int) $data['ma_dich_vu']);
            $start = Domain::local($data['bat_dau_at']);
            Domain::require($service->dang_hoat_dong && ($group !== null || $start->minute % 15 === 0) && $start->second === 0, 'Dịch vụ hoặc mốc giờ không hợp lệ.', 422);
            Domain::require($start >= Domain::now()->addHours($actor ? 0 : 2) && $start <= Domain::now()->addDays(30), 'Giờ hẹn nằm ngoài khoảng cho phép.', 422);
            $end = $start->addMinutes($service->thoi_luong_phut + AvailabilityService::BUFFER_MINUTES);
            Domain::require(! $this->availability->isClosedOnDate($start->setTimezone('Asia/Ho_Chi_Minh')->toDateString()), AvailabilityService::CLOSED_DATE_MESSAGE);
            Domain::require($this->availability->opening($start, $end), 'Giờ hẹn nằm ngoài giờ hoạt động.');
            $shifts = DB::all('SELECT * FROM lich_lam_viec WHERE ngay_lam_viec = ?', [$start->setTimezone('Asia/Ho_Chi_Minh')->toDateString()]);
            Domain::require((bool) array_filter($shifts, fn ($s) => $this->availability->available($s, $service, $start, $end)), 'Giờ này không còn khả năng phục vụ.');
            if (!$actor) {
                Domain::require(!$customer->chan_online_den_at || Domain::now()>=Time::parse($customer->chan_online_den_at,'UTC'),'Khách đang bị chặn đặt online. Vui lòng liên hệ trực tiếp spa.',429);
                Domain::require((int)DB::scalar("SELECT COUNT(DISTINCT COALESCE(ma_nhom_dat,CONCAT('single:',ma_lich_hen))) FROM lich_hen WHERE ma_khach_hang=? AND (? IS NULL OR ma_nhom_dat IS NULL OR ma_nhom_dat<>?) AND (trang_thai='confirmed' OR (trang_thai='pending' AND GREATEST(cho_xac_nhan_den,IF(DATE_SUB(bat_dau_at,INTERVAL 2 HOUR)>created_at,DATE_SUB(bat_dau_at,INTERVAL 2 HOUR),bat_dau_at))>?))",[$customer->ma_khach_hang,$group,$group,Domain::stamp(Domain::now())])<3,'Số điện thoại đã có 3 lịch chờ hoặc đã xác nhận.',429);
            }
            Domain::require($this->availability->customerAvailable($customer->ma_khach_hang,$service,$start,$end,false),'Khách trùng lịch đã xác nhận.');
            $code=null;
            for($attempt=0;$attempt<5;$attempt++){$candidate=Domain::bookingCode();if(!DB::scalar('SELECT 1 FROM lich_hen WHERE ma_tra_cuu=?',[$candidate])){$code=$candidate;break;}}
            Domain::require($code!==null,'Chưa cấp được mã tra cứu, vui lòng thử lại.',503);
            $promotion = empty($data['ma_ap_dung']) ? null : DB::scalar('SELECT ma_khuyen_mai FROM khuyen_mai WHERE ma_ap_dung = ? LIMIT '.(1), [$data['ma_ap_dung']]);
            $now = Domain::now();
            $id = Domain::insert('lich_hen', ['ma_nhom_dat'=>$group,'ma_tra_cuu' => $code, 'ma_khach_hang' => $customer->ma_khach_hang, 'ma_dich_vu' => $service->ma_dich_vu, 'ma_lich_lam_viec' => null, 'ma_nv_tiep_nhan' => $actor?->ma_nhan_vien, 'ma_nv_phan_cong' => null, 'ma_khuyen_mai_de_xuat' => $promotion, 'nguon' => $actor ? 'tai_quay' : 'online', 'trang_thai' => 'pending', 'cach_thanh_toan' => 'tien', 'bat_dau_at' => Domain::stamp($start), 'ket_thuc_giu_cho_at' => Domain::stamp($end), 'thoi_luong_phut' => $service->thoi_luong_phut, 'khoang_cach_ngay' => $service->khoang_cach_ngay, 'den_at' => null, 'bat_dau_thuc_te_at' => null, 'hoan_thanh_at' => null, 'cho_xac_nhan_den' => $actor ? null : Domain::stamp(self::confirmationDeadline($start, $now)), 'ghi_chu' => $data['ghi_chu'] ?? null, 'ly_do_ket_thuc' => null]);
            Domain::audit($actor, 'booking.create', 'lich_hen', $id, null, ['trang_thai' => 'pending', 'nguon' => $actor ? 'tai_quay' : 'online']);
            if ($actor && ! empty($data['ma_lich_lam_viec'])) {
                $this->confirm($id, (int) $data['ma_lich_lam_viec'], $data['ma_chi_tiet_the'] ?? null, $actor);
            }

            return $id;
        }, 3);
    }

    private function locked(int $id, ?int $newShift = null, ?int $newDetail = null): object
    {
        Domain::scheduleLock();
        $a = Domain::row('lich_hen', 'ma_lich_hen', $id);
        Domain::row('khach_hang', 'ma_khach_hang', $a->ma_khach_hang, true);
        // Re-read after waiting: a prior booking transaction may have reassigned it.
        $a = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $shiftIds = array_filter([$a->ma_lich_lam_viec, $newShift]);
        DB::all('SELECT * FROM lich_lam_viec WHERE ma_lich_lam_viec IN ('.(DB::placeholders($shiftIds)).') ORDER BY ma_lich_lam_viec ASC FOR UPDATE', [...array_values($shiftIds)]);
        $oldDetail = DB::scalar('SELECT ma_chi_tiet_the FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$id]);
        $details = DB::all('SELECT * FROM chi_tiet_the WHERE ma_chi_tiet_the IN ('.(DB::placeholders(array_filter([$oldDetail, $newDetail]))).')', [...array_values(array_filter([$oldDetail, $newDetail]))]);
        DB::all('SELECT * FROM the_lieu_trinh WHERE ma_the_lieu_trinh IN ('.(DB::placeholders(array_column($details, 'ma_the_lieu_trinh'))).') ORDER BY ma_the_lieu_trinh ASC FOR UPDATE', [...array_values(array_column($details, 'ma_the_lieu_trinh'))]);
        DB::all('SELECT * FROM chi_tiet_the WHERE ma_chi_tiet_the IN ('.(DB::placeholders(array_column($details, 'ma_chi_tiet_the'))).') ORDER BY ma_chi_tiet_the ASC FOR UPDATE', [...array_values(array_column($details, 'ma_chi_tiet_the'))]);

        return Domain::row('lich_hen', 'ma_lich_hen', $id, true);
    }

    public function confirm(int $id, int $shiftId, ?int $detail, $actor, ?string $newTime = null): void
    {
        Domain::role($actor, RoleMatrix::DESK);
        DB::transaction(function () use ($id, $shiftId, $detail, $actor, $newTime) {
            $a = $this->locked($id, $shiftId, $detail);
            Domain::require(in_array($a->trang_thai, ['pending', 'confirmed']), 'Chỉ xác nhận hoặc đổi lịch chưa phục vụ.');
            $deadline = self::deadlineFor($a);
            if ($a->trang_thai === 'pending' && $deadline) {
                Domain::require(Domain::now() < $deadline, 'Lịch chờ đã hết thời hạn xác nhận.');
            }
            $service = Domain::row('dich_vu', 'ma_dich_vu', $a->ma_dich_vu);
            $shift = Domain::row('lich_lam_viec', 'ma_lich_lam_viec', $shiftId);
            $start = $newTime ? Domain::local($newTime) : Time::parse($a->bat_dau_at, 'UTC');
            $end = $start->addMinutes($service->thoi_luong_phut + AvailabilityService::BUFFER_MINUTES);
            Domain::require(($start->minute % 15 === 0 || ($a->ma_nhom_dat !== null && $start == Time::parse($a->bat_dau_at, 'UTC'))) && $start->second === 0 && $start >= Domain::now() && $start <= Domain::now()->addDays(30), 'Mốc giờ hẹn không hợp lệ.', 422);
            Domain::require($this->availability->available($shift, $service, $start, $end, $id), 'Phân ca hoặc giờ hẹn không còn phù hợp.');
            Domain::require($this->availability->customerAvailable($a->ma_khach_hang, $service, $start, $end, (bool) $detail, $id), 'Khách trùng lịch hoặc chưa đủ giãn buổi.');
            if ($detail) {
                $this->cards->hold($a, $detail, $start, $actor);
            } else {
                $this->cards->release($id, 'Chuyển sang trả tiền', $actor);
            }
            $changes = ['ma_lich_lam_viec' => $shiftId, 'ma_nv_phan_cong' => $actor->ma_nhan_vien, 'trang_thai' => 'confirmed', 'cach_thanh_toan' => $detail ? 'the' : 'tien', 'bat_dau_at' => Domain::stamp($start), 'ket_thuc_giu_cho_at' => Domain::stamp($end), 'thoi_luong_phut' => $service->thoi_luong_phut, 'khoang_cach_ngay' => $service->khoang_cach_ngay];
            if ($deadline) {
                $changes['cho_xac_nhan_den'] = Domain::stamp($deadline);
            }
            Domain::update('lich_hen', 'ma_lich_hen', $id, $changes);
            if(($changes['trang_thai']??null)==='no_show')$this->recordNoShow($a->ma_khach_hang);
            Domain::audit($actor, 'booking.confirm', 'lich_hen', $id, $a, $changes);
        }, 3);
    }

    public function update(int $id, array $data, $actor): void
    {
        Domain::role($actor, RoleMatrix::DESK);
        $serviceId = (int) ($data['ma_dich_vu'] ?? 0);
        $newTime = (string) ($data['bat_dau_at'] ?? '');
        $shiftId = ! empty($data['ma_lich_lam_viec']) ? (int) $data['ma_lich_lam_viec'] : null;
        $detailId = ! empty($data['ma_chi_tiet_the']) ? (int) $data['ma_chi_tiet_the'] : null;
        $hasNote = array_key_exists('ghi_chu', $data);
        $note = $hasNote ? (($data['ghi_chu'] === '' || $data['ghi_chu'] === null) ? null : (string) $data['ghi_chu']) : null;
        Domain::require($serviceId > 0 && $newTime !== '', 'Dịch vụ và giờ hẹn không hợp lệ.', 422);

        DB::transaction(function () use ($id, $serviceId, $newTime, $shiftId, $detailId, $hasNote, $note, $actor) {
            $a = $this->locked($id, $shiftId, $detailId);
            Domain::require(in_array($a->trang_thai, ['pending', 'confirmed'], true), 'Chỉ sửa lịch đang chờ xác nhận hoặc đã xác nhận.');
            Domain::require(empty($a->den_at), 'Lịch đã check-in, không thể sửa.');
            $deadline = self::deadlineFor($a);
            if ($a->trang_thai === 'pending' && $deadline) {
                Domain::require(Domain::now() < $deadline, 'Lịch chờ đã hết thời hạn xác nhận.');
            }

            $service = Domain::row('dich_vu', 'ma_dich_vu', $serviceId);
            Domain::require(
                (bool) $service->dang_hoat_dong
                && DB::scalar('SELECT 1 FROM danh_muc_dich_vu WHERE ma_danh_muc_dich_vu = ? AND dang_hoat_dong = 1 LIMIT 1', [$service->ma_danh_muc_dich_vu]) !== null,
                'Dịch vụ đã chọn hiện không còn phục vụ.',
                422
            );

            $start = Domain::local($newTime);
            $originalStart = Time::parse($a->bat_dau_at, 'UTC');
            $end = $start->addMinutes($service->thoi_luong_phut + AvailabilityService::BUFFER_MINUTES);
            Domain::require(
                ($start->minute % 15 === 0 || ($a->ma_nhom_dat !== null && $start == $originalStart))
                && $start->second === 0
                && $start >= Domain::now()
                && $start <= Domain::now()->addDays(30),
                'Mốc giờ hẹn không hợp lệ.',
                422
            );
            Domain::require($this->availability->opening($start, $end), 'Giờ hẹn nằm ngoài giờ hoạt động.');

            if ($a->trang_thai === 'confirmed') {
                Domain::require($shiftId !== null, 'Lịch đã xác nhận phải có phân ca kỹ thuật viên.', 422);
                $targetStatus = 'confirmed';
            } elseif ($shiftId !== null) {
                $targetStatus = 'confirmed';
            } else {
                $targetStatus = 'pending';
                Domain::require($detailId === null, 'Chỉ chọn lượt thẻ khi xác nhận và phân ca lịch hẹn.', 422);
            }

            if ($targetStatus === 'confirmed') {
                $shift = Domain::row('lich_lam_viec', 'ma_lich_lam_viec', $shiftId);
                Domain::require($this->availability->available($shift, $service, $start, $end, $id), 'Phân ca hoặc giờ hẹn không còn phù hợp với dịch vụ đã chọn.');
                Domain::require($this->availability->customerAvailable($a->ma_khach_hang, $service, $start, $end, (bool) $detailId, $id), 'Khách trùng lịch hoặc chưa đủ giãn buổi.');
            } else {
                $shifts = DB::all('SELECT * FROM lich_lam_viec WHERE ngay_lam_viec = ?', [$start->setTimezone('Asia/Ho_Chi_Minh')->toDateString()]);
                Domain::require((bool) array_filter($shifts, fn ($s) => $this->availability->available($s, $service, $start, $end, $id)), 'Giờ này không còn khả năng phục vụ dịch vụ đã chọn.');
                Domain::require($this->availability->customerAvailable($a->ma_khach_hang, $service, $start, $end, false, $id), 'Khách trùng lịch đã xác nhận.');
            }

            $serviceChanged = (int) $a->ma_dich_vu !== (int) $service->ma_dich_vu;
            if ($serviceChanged) {
                Domain::require(
                    DB::scalar("SELECT 1 FROM chi_tiet_hoa_don d JOIN hoa_don h ON h.ma_hoa_don=d.ma_hoa_don WHERE d.ma_lich_hen=? AND h.trang_thai IN ('draft','paid') LIMIT 1", [$id]) === null,
                    'Lịch đã có dòng hóa đơn; không thể đổi dịch vụ.'
                );
            }
            if ($detailId !== null) {
                $target = clone $a;
                $target->ma_dich_vu = $service->ma_dich_vu;
                $this->cards->hold($target, $detailId, $start, $actor);
            } else {
                $this->cards->release($id, $serviceChanged ? 'Đổi dịch vụ lịch hẹn' : 'Chuyển sang trả tiền', $actor);
            }

            $changes = [
                'ma_dich_vu' => $service->ma_dich_vu,
                'bat_dau_at' => Domain::stamp($start),
                'ket_thuc_giu_cho_at' => Domain::stamp($end),
                'thoi_luong_phut' => $service->thoi_luong_phut,
                'khoang_cach_ngay' => $service->khoang_cach_ngay,
                'cach_thanh_toan' => $detailId ? 'the' : 'tien',
            ];
            if ($hasNote) {
                $changes['ghi_chu'] = $note;
            }
            if ($targetStatus === 'confirmed') {
                $changes['ma_lich_lam_viec'] = $shiftId;
                $changes['ma_nv_phan_cong'] = $actor->ma_nhan_vien;
                $changes['trang_thai'] = 'confirmed';
                if ($deadline) {
                    $changes['cho_xac_nhan_den'] = Domain::stamp($deadline);
                }
            } elseif ($a->cho_xac_nhan_den) {
                $newDeadline = $start == $originalStart ? $deadline : self::confirmationDeadline($start, Domain::now());
                $changes['cho_xac_nhan_den'] = Domain::stamp($newDeadline);
            }

            Domain::update('lich_hen', 'ma_lich_hen', $id, $changes);
            Domain::audit($actor, 'booking.update', 'lich_hen', $id, $a, $changes);
        }, 3);
    }

    public function transition(int $id, string $action, $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($id, $action, $actor, $reason) {
            $a = $this->locked($id);
            $now = Domain::now();
            $manager = $actor?->vai_tro === 'quan_ly';
            if ($action === 'bat-dau') {
                Domain::role($actor, ['quan_ly', 'ky_thuat']);
                $shift = Domain::row('lich_lam_viec', 'ma_lich_lam_viec', (int) $a->ma_lich_lam_viec);
                Domain::require($manager || $shift->ma_nhan_vien == $actor->ma_nhan_vien, 'Chỉ được phục vụ lịch của mình.', 403);
            } elseif ($action === 'hoan-thanh') {
                Domain::role($actor, RoleMatrix::ALL);
                $isDesk = in_array($actor->vai_tro, RoleMatrix::DESK, true);
                if (! $isDesk) {
                    $shift = Domain::row('lich_lam_viec', 'ma_lich_lam_viec', (int) $a->ma_lich_lam_viec);
                    Domain::require($shift->ma_nhan_vien == $actor->ma_nhan_vien, 'Chỉ được phục vụ lịch của mình.', 403);
                }
            } else {
                Domain::role($actor, RoleMatrix::DESK);
            }
            $changes = [];
            if ($action === 'check-in') {
                Domain::require($a->trang_thai === 'confirmed', 'Chỉ check-in lịch đã xác nhận.');
                if ($a->den_at) {
                    return;
                }
                Domain::require($now <= Time::parse($a->bat_dau_at, 'UTC')->addMinutes(15), 'Khách đến quá 15 phút; cần tiếp nhận lịch mới.');
                $changes = ['den_at' => Domain::stamp($now)];
            } elseif ($action === 'bat-dau') {
                if ($a->trang_thai === 'in_progress') {
                    return;
                }
                Domain::require($a->trang_thai === 'confirmed' && $a->den_at, 'Cần check-in trước khi bắt đầu.');
                Domain::require($now >= Time::parse($a->bat_dau_at, 'UTC'), 'Chưa đến giờ hẹn.');
                $service = Domain::row('dich_vu', 'ma_dich_vu', $a->ma_dich_vu);
                // Deactivating the catalog prevents new confirmations; existing confirmed work keeps its snapshot.
                $end = $now->addMinutes($a->thoi_luong_phut)->max(Time::parse($a->ket_thuc_giu_cho_at, 'UTC'));
                Domain::require($this->availability->available($shift, $service, $now, $end, $id, true), 'Không đủ thời gian thực tế hoặc chồng lịch tiếp theo.');
                Domain::require($this->availability->customerAvailable($a->ma_khach_hang, $service, $now, $end, false, $id), 'Thời gian thực tế chồng lịch tiếp theo của khách.');
                if ($a->cach_thanh_toan === 'the') {
                    $u = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$id]);
                    Domain::require($u && $u->trang_thai === 'held', 'Lịch không có lượt giữ.');
                    [$card] = $this->cards->lock($u->ma_chi_tiet_the);
                    Domain::require($this->cards->valid($card, $now), 'Thẻ đã hết hiệu lực lúc bắt đầu.');
                }
                $changes = ['trang_thai' => 'in_progress', 'bat_dau_thuc_te_at' => Domain::stamp($now), 'ket_thuc_giu_cho_at' => Domain::stamp($end)];
            } elseif ($action === 'hoan-thanh') {
                if ($a->trang_thai === 'completed') {
                    return;
                }
                Domain::require($a->trang_thai === 'in_progress' || ($a->trang_thai === 'confirmed' && $a->den_at), 'Lịch chưa bắt đầu phục vụ.');
                $actualStart = $a->bat_dau_thuc_te_at
                    ? Time::parse($a->bat_dau_thuc_te_at, 'UTC')
                    : Time::parse($a->den_at, 'UTC')->max(Time::parse($a->bat_dau_at, 'UTC'))->min($now);
                if ($a->trang_thai !== 'in_progress' && $a->cach_thanh_toan === 'the') {
                    $u = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$id]);
                    Domain::require($u && $u->trang_thai === 'held', 'Lịch không có lượt giữ.');
                    [$card] = $this->cards->lock($u->ma_chi_tiet_the);
                    Domain::require($this->cards->valid($card, $actualStart), 'Thẻ đã hết hiệu lực lúc bắt đầu.');
                }
                if ($a->cach_thanh_toan === 'the') {
                    $this->cards->consume($a, $actor);
                }
                $changes = ['trang_thai' => 'completed', 'bat_dau_thuc_te_at' => Domain::stamp($actualStart), 'hoan_thanh_at' => Domain::stamp($now)];
            } elseif (in_array($action, ['huy', 'khong-den'])) {
                Domain::require(trim($reason ?? '') !== '', 'Cần lý do kết thúc lịch.', 422);
                if ($a->trang_thai === ($action === 'huy' ? 'cancelled' : 'no_show')) {
                    return;
                }
                Domain::require(in_array($a->trang_thai, ['pending', 'confirmed', 'in_progress']), 'Trạng thái lịch không cho phép kết thúc.');
                if ($a->trang_thai === 'in_progress') {
                    Domain::require($manager && $action === 'huy', 'Chỉ quản lý được dừng phục vụ.', 403);
                }
                if ($action === 'khong-den') {
                    Domain::require($a->trang_thai === 'confirmed' && ! $a->den_at && $now > Time::parse($a->bat_dau_at, 'UTC')->addMinutes(15), 'Chưa đủ điều kiện không đến.');
                }
                $this->cards->release($id, $reason, $actor);
                $changes = ['trang_thai' => $action === 'huy' ? 'cancelled' : 'no_show', 'ly_do_ket_thuc' => $reason];
                if ($a->trang_thai === 'in_progress') {
                    $changes['hoan_thanh_at'] = Domain::stamp($now);
                }
            } else {
                abort(404);
            }
            Domain::update('lich_hen', 'ma_lich_hen', $id, $changes);
            if(($changes['trang_thai']??null)==='no_show')$this->recordNoShow($a->ma_khach_hang);
            Domain::audit($actor, 'booking.'.$action, 'lich_hen', $id, $a, $changes);
        }, 3);
    }

    private function recordNoShow(int $customer): void
    {
        $count = (int)DB::scalar("SELECT COUNT(DISTINCT COALESCE(ma_nhom_dat,CONCAT('single:',ma_lich_hen))) FROM lich_hen WHERE ma_khach_hang=? AND trang_thai='no_show' AND bat_dau_at>=? AND bat_dau_at<=?",[$customer,Domain::stamp(Domain::now()->subDays(30)),Domain::stamp(Domain::now())]);
        if ($count >= 3) {
            $c = Domain::row('khach_hang', 'ma_khach_hang', $customer);
            $until = Domain::now()->addDays(30);
            if ($c->chan_online_den_at) {
                $until = $until->max(Time::parse($c->chan_online_den_at, 'UTC'));
            }
            Domain::update('khach_hang', 'ma_khach_hang', $customer, ['chan_online_den_at' => Domain::stamp($until)]);
        }
    }

    public function contact(int $id, string $result, ?string $note, $actor): void
    {
        Domain::role($actor, RoleMatrix::DESK);
        Domain::require(in_array($result, ['khach_xac_nhan', 'khong_nghe_may', 'khach_phu_nhan', 'so_sai'], true) && mb_strlen($note ?? '') <= 500, 'Kết quả liên hệ không hợp lệ.', 422);
        DB::transaction(function () use ($id, $result, $note, $actor) {
            $a = $this->locked($id);
            Domain::require($a->nguon === 'online' && in_array($a->trang_thai, ['pending', 'confirmed']) && ! $a->xac_minh_at, 'Chỉ liên hệ lịch online chờ/đã xác nhận chưa có bằng chứng xác minh.');
            $deadline = $a->trang_thai === 'pending' ? self::deadlineFor($a) : ($a->bat_dau_at ? Time::parse($a->bat_dau_at, 'UTC') : null);
            Domain::require($deadline && Domain::now() < $deadline, 'Đã hết thời hạn xác minh.');
            $calls = DB::all('SELECT * FROM lich_su_lien_he WHERE ma_lich_hen=? ORDER BY created_at DESC,ma_lien_he DESC',[$id]);
            Domain::require(count($calls) < 2 && (!$calls || Domain::now() >= Time::parse($calls[0]->created_at, 'UTC')->addHours(2)), 'Tối đa hai cuộc gọi, cách nhau ít nhất hai giờ.');
            $callId = Domain::insert('lich_su_lien_he', ['ma_lich_hen' => $id, 'ma_nhan_vien' => $actor->ma_nhan_vien, 'ket_qua' => $result, 'ghi_chu' => $note]);
            if ($result === 'khach_xac_nhan') {
                Domain::update('lich_hen', 'ma_lich_hen', $id, ['ma_nv_xac_minh' => $actor->ma_nhan_vien, 'xac_minh_at' => Domain::stamp(Domain::now())]);
            } elseif (in_array($result, ['khach_phu_nhan', 'so_sai'])) {
                $c = Domain::row('khach_hang', 'ma_khach_hang', $a->ma_khach_hang);
                // A denied multi-service visit counts once, while each real call retains its own log.
                $alreadyDenied=$a->ma_nhom_dat&&DB::scalar("SELECT 1 FROM lich_su_lien_he l JOIN lich_hen h ON h.ma_lich_hen=l.ma_lich_hen WHERE h.ma_nhom_dat=? AND h.ma_khach_hang=? AND h.ma_lich_hen<>? AND l.ket_qua IN ('khach_phu_nhan','so_sai') LIMIT 1",[$a->ma_nhom_dat,$a->ma_khach_hang,$id]);
                $changes = ['so_lan_dat_lich_gia' => $c->so_lan_dat_lich_gia + ($alreadyDenied?0:1)];
                if ($changes['so_lan_dat_lich_gia'] >= 2) {
                    $changes['chan_online_den_at'] = Domain::stamp(Domain::now()->addDays(90)->max($c->chan_online_den_at ? Time::parse($c->chan_online_den_at, 'UTC') : Domain::now()));
                }
                Domain::update('khach_hang', 'ma_khach_hang', $c->ma_khach_hang, $changes);
                $this->cards->release($id, 'Khách phủ nhận hoặc số điện thoại sai', $actor);
                Domain::update('lich_hen', 'ma_lich_hen', $id, ['trang_thai' => 'cancelled', 'ly_do_ket_thuc' => $result === 'so_sai' ? 'Số điện thoại sai' : 'Khách phủ nhận đặt lịch']);
            }
            Domain::audit($actor, 'booking.contact', 'lich_su_lien_he', $callId, null, ['ket_qua' => $result, 'ghi_chu' => $note]);
        }, 3);
    }

    public function cancelPublic(int $id): void
    {
        DB::transaction(function()use($id){
            Domain::scheduleLock();$first=Domain::row('lich_hen','ma_lich_hen',$id);
            $ids=$first->ma_nhom_dat?array_column(DB::all('SELECT ma_lich_hen FROM lich_hen WHERE ma_nhom_dat=? AND ma_khach_hang=? ORDER BY ma_lich_hen',[$first->ma_nhom_dat,$first->ma_khach_hang]),'ma_lich_hen'):[$id];
            $appointments=[];
            foreach($ids as $item){$a=$this->locked($item);Domain::require(in_array($a->trang_thai,['pending','confirmed'])&&Domain::now()<=Time::parse($a->bat_dau_at,'UTC')->subHours(2),'Chỉ tự hủy khi tất cả dịch vụ còn chờ/đã xác nhận và cách giờ hẹn ít nhất hai giờ.');$appointments[]=$a;}
            foreach($appointments as $a){$item=$a->ma_lich_hen;$this->cards->release($item,'Khách tự hủy bằng mã tra cứu',null);Domain::update('lich_hen','ma_lich_hen',$item,['trang_thai'=>'cancelled','ly_do_ket_thuc'=>'Khách tự hủy bằng mã tra cứu']);Domain::audit(null,'booking.public_cancel','lich_hen',$item,['trang_thai'=>$a->trang_thai],['trang_thai'=>'cancelled']);}
        },3);
    }

    public function approveStoppedFee(int $id, int $amount, string $reason, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        Money::amount($amount);
        Domain::require(mb_strlen(trim($reason)) >= 10 && mb_strlen($reason) <= 500, 'Lý do cần từ 10 đến 500 ký tự.', 422);
        DB::transaction(function () use ($id, $amount, $reason, $actor) {
            $a = $this->locked($id);
            Domain::require($a->trang_thai === 'cancelled' && $a->bat_dau_thuc_te_at && $a->cach_thanh_toan === 'tien', 'Chỉ duyệt phí lịch trả tiền đã thực hiện rồi dừng.');
            Domain::require(! (bool)DB::scalar('SELECT 1 FROM chi_tiet_hoa_don WHERE ma_lich_hen=? LIMIT 1',[$id]), 'Lịch đã có chứng từ, không được đổi phí.');
            $service = Domain::row('dich_vu', 'ma_dich_vu', $a->ma_dich_vu);
            Domain::require($amount <= $service->gia_ban, 'Phí phần đã làm không được vượt giá dịch vụ.', 422);
            Domain::update('lich_hen', 'ma_lich_hen', $id, ['phi_dung_dich_vu' => $amount, 'ma_nv_duyet_phi' => $actor->ma_nhan_vien]);
            Domain::audit($actor, 'booking.stopped_fee', 'lich_hen', $id, $a, ['so_tien' => $amount, 'ly_do' => $reason]);
        }, 3);
    }

    public function expire(): int
    {
        $count = 0;
        foreach (DB::all('SELECT * FROM lich_hen WHERE trang_thai IN ('.(DB::placeholders(['pending', 'confirmed'])).') ORDER BY ma_lich_hen ASC', [...array_values(['pending', 'confirmed'])]) as $candidate) {
            DB::transaction(function () use ($candidate, &$count) {
                $a = $this->locked($candidate->ma_lich_hen);
                $now = Domain::now();
                $reason = null;
                $state = 'cancelled';
                $deadline = self::deadlineFor($a);
                if ($a->trang_thai === 'pending' && $deadline && $now >= $deadline) {
                    $reason = 'Hết thời hạn chờ xác nhận';
                }
                if ($a->trang_thai === 'confirmed' && ! $a->den_at && $now > Time::parse($a->bat_dau_at, 'UTC')->addMinutes(30)) {
                    $reason = 'Khách không đến quá 30 phút';
                    $state = 'no_show';
                }
                if ($a->trang_thai === 'confirmed' && $a->cach_thanh_toan === 'the') {
                    $u = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$a->ma_lich_hen]);
                    if ($u) {
                        [$card] = $this->cards->lock($u->ma_chi_tiet_the);
                        if (! $this->cards->valid($card, $now)) {
                            $reason = 'Thẻ không còn hiệu lực';
                            $state = 'cancelled';
                        }
                    }
                }
                if (! $reason) {
                    return;
                }
                $this->cards->release($a->ma_lich_hen, $reason, null);
                Domain::update('lich_hen', 'ma_lich_hen', $a->ma_lich_hen, ['trang_thai' => $state, 'ly_do_ket_thuc' => $reason]);
                if($state==='no_show')$this->recordNoShow($a->ma_khach_hang);
                Domain::audit(null, 'booking.expire', 'lich_hen', $a->ma_lich_hen, $a, ['trang_thai' => $state, 'ly_do' => $reason]);
                $count++;
            }, 3);
        }

        return $count;
    }
}
