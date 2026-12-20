<?php

namespace App\Services\Spa;

use App\Support\Time;
use App\Support\Database as DB;

/** Tính khả dụng theo giờ Việt Nam; khoảng giữ chỗ [bắt đầu, kết thúc) theo đúng thời lượng dịch vụ. */
class AvailabilityService
{
    public const BUFFER_MINUTES = 0;
    public const CLOSED_DATE_MESSAGE = 'Spa không hoạt động vào ngày này. Vui lòng chọn ngày khác.';

    public function concreteRuleForDate(string $date): ?object
    {
        return DB::one(
            'SELECT * FROM gio_hoat_dong WHERE khoa_ngay = ? OR (dong_cua = 1 AND ngay_ket_thuc IS NOT NULL AND khoa_ngay <= ? AND ngay_ket_thuc >= ?) ORDER BY (khoa_ngay = ?) DESC, ma_gio_hoat_dong ASC LIMIT 1',
            [$date, $date, $date, $date]
        );
    }

    public function hasConcreteDateRule(string $date): bool
    {
        return $this->concreteRuleForDate($date) !== null;
    }

    public function hoursForDate(string $date): ?object
    {
        $rule = $this->concreteRuleForDate($date);
        if ($rule !== null) {
            return $rule;
        }
        $dayKey = strtoupper(Time::parse($date, 'Asia/Ho_Chi_Minh')->format('D'));

        return DB::one('SELECT * FROM gio_hoat_dong WHERE khoa_ngay = ? LIMIT 1', [$dayKey]);
    }

    public function isClosedOnDate(string $date): bool
    {
        $hours = $this->hoursForDate($date);
        if (! $hours || $hours->dong_cua) {
            return true;
        }
        $windows = json_decode($hours->khung_gio, true, 512, JSON_THROW_ON_ERROR);

        return ! is_array($windows) || count($windows) === 0;
    }

    public function closedSchedule(): array
    {
        $closedWeekdays = [];
        $holidays = [];
        $openOverrides = [];
        foreach (DB::all('SELECT khoa_ngay, ngay_ket_thuc, dong_cua, khung_gio, ly_do FROM gio_hoat_dong ORDER BY khoa_ngay ASC') as $row) {
            $windows = $row->dong_cua ? [] : (json_decode($row->khung_gio, true) ?: []);
            $isDate = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $row->khoa_ngay);
            if ($isDate) {
                if ($row->dong_cua || count($windows) === 0) {
                    $holidays[] = [
                        'from' => (string) $row->khoa_ngay,
                        'to' => (string) ($row->ngay_ket_thuc ?: $row->khoa_ngay),
                        'reason' => (string) ($row->ly_do ?? ''),
                    ];
                } else {
                    $openOverrides[] = (string) $row->khoa_ngay;
                }
            } elseif ($row->dong_cua || count($windows) === 0) {
                $closedWeekdays[] = (string) $row->khoa_ngay;
            }
        }

        return [
            'closed_weekdays' => $closedWeekdays,
            'holidays' => $holidays,
            'open_overrides' => $openOverrides,
        ];
    }

    public function opening(Time $start, Time $end): bool
    {
        $a = $start->setTimezone('Asia/Ho_Chi_Minh');
        $b = $end->setTimezone('Asia/Ho_Chi_Minh');
        if ($a->toDateString() !== $b->toDateString() || $b <= $a) {
            return false;
        }
        $hours = $this->hoursForDate($a->toDateString());
        if (! $hours || $hours->dong_cua) {
            return false;
        }
        foreach (json_decode($hours->khung_gio, true, 512, JSON_THROW_ON_ERROR) as $window) {
            if ($a >= Time::parse($a->toDateString().' '.$window['tu'], 'Asia/Ho_Chi_Minh') && $b <= Time::parse($a->toDateString().' '.$window['den'], 'Asia/Ho_Chi_Minh')) {
                return true;
            }
        }

        return false;
    }

    public function effectiveEnd(object $appointment): Time
    {
        $end = Time::parse($appointment->ket_thuc_giu_cho_at, 'UTC');
        if ($appointment->hoan_thanh_at) {
            $end = $end->max(Time::parse($appointment->hoan_thanh_at, 'UTC'));
        }

        return $end;
    }

    public function available(object $shift, object $service, Time $start, Time $end, ?int $ignore = null, bool $existing = false): bool
    {
        if(!$this->capacity($start,$end,$ignore))return false;
        $employee = Domain::row('nhan_vien', 'ma_nhan_vien', $shift->ma_nhan_vien);
        if ($shift->trang_thai !== 'working' || $employee->vai_tro !== 'ky_thuat' || $employee->trang_thai !== 'active') {
            return false;
        }
        if (! $existing && (! $service->dang_hoat_dong || ! (DB::scalar('SELECT 1 FROM danh_muc_dich_vu WHERE ma_danh_muc_dich_vu = ? AND dang_hoat_dong = ? LIMIT '.(1), [$service->ma_danh_muc_dich_vu, 1]) !== null))) {
            return false;
        }
        $from = Domain::local($shift->ngay_lam_viec.' '.$shift->gio_bat_dau);
        $until = Domain::local($shift->ngay_lam_viec.' '.$shift->gio_ket_thuc);
        if ($start < $from || $end > $until || ! $this->opening($start, $end)) {
            return false;
        }
        // Check every shift of the employee, across dates, including completed/stopped appointments.
        $shiftIds = array_column(DB::all('SELECT ma_lich_lam_viec FROM lich_lam_viec WHERE ma_nhan_vien = ?', [$employee->ma_nhan_vien]), 'ma_lich_lam_viec');
        foreach (DB::all('SELECT * FROM lich_hen WHERE ma_lich_lam_viec IN ('.(DB::placeholders($shiftIds)).')'.(($ignore) ? ' AND '.'ma_lich_hen != ?' : ''), [...array_values($shiftIds), ...(($ignore) ? [$ignore] : [])]) as $a) {
            if (in_array($a->trang_thai, ['pending', 'no_show']) || ($a->trang_thai === 'cancelled' && ! $a->bat_dau_thuc_te_at)) {
                continue;
            }
            if ($a->trang_thai === 'in_progress' && $end > Time::parse($a->bat_dau_at, 'UTC')) {
                return false;
            }
            if ($start < $this->effectiveEnd($a) && $end > Time::parse($a->bat_dau_at, 'UTC')) {
                return false;
            }
        }

        return true;
    }

    public function capacity(Time $start, Time $end, ?int $ignore = null): bool
    {
        $events = [];
        $appointments=DB::all("SELECT * FROM lich_hen WHERE bat_dau_at<? AND (trang_thai IN ('confirmed','in_progress','completed') OR (trang_thai='cancelled' AND bat_dau_thuc_te_at IS NOT NULL))".($ignore?' AND ma_lich_hen<>?':''),[Domain::stamp($end),...($ignore?[$ignore]:[])]);
        foreach ($appointments as $a) {
            $until = $this->effectiveEnd($a);
            if ($a->trang_thai === 'in_progress') {
                $until = $until->max($end);
            }
            if ($until <= $start) {
                continue;
            }
            $events[] = [Time::parse($a->bat_dau_at, 'UTC')->max($start)->format('U.u'), 1];
            $events[] = [$until->min($end)->format('U.u'), -1];
        }
        usort($events, fn ($a, $b) => bccomp($a[0], $b[0], 6) ?: ($a[1] <=> $b[1]));
        $count = 1;
        foreach ($events as [, $delta]) {
            $count += $delta;
            if ($count > 5) {
                return false;
            }
        }

        return true;
    }

    public function customerAvailable(int $customer, object $service, Time $start, Time $end, bool $card, ?int $ignore = null): bool
    {
        foreach (DB::all('SELECT * FROM lich_hen WHERE ma_khach_hang = ?'.(($ignore) ? ' AND '.'ma_lich_hen != ?' : ''), [$customer, ...(($ignore) ? [$ignore] : [])]) as $a) {
            if (! in_array($a->trang_thai, ['confirmed', 'in_progress', 'completed']) && ! ($a->trang_thai === 'cancelled' && $a->bat_dau_thuc_te_at)) {
                continue;
            }
            if ($a->trang_thai === 'in_progress' && $end > Time::parse($a->bat_dau_at, 'UTC')) {
                return false;
            }
            if ($start < $this->effectiveEnd($a) && $end > Time::parse($a->bat_dau_at, 'UTC')) {
                return false;
            }
            if ($card && $a->ma_dich_vu == $service->ma_dich_vu && $a->trang_thai !== 'cancelled') {
                $anchor = Time::parse($a->trang_thai === 'completed' ? $a->bat_dau_thuc_te_at : $a->bat_dau_at, 'UTC');
                if (abs($start->getTimestamp() - $anchor->getTimestamp()) < max($a->khoang_cach_ngay, $service->khoang_cach_ngay) * 86400) {
                    return false;
                }
            }
        }

        return true;
    }

    /** Validate a bounded, distinct list without accepting client supplied durations or grouping keys. */
    public function selectedServices(mixed $ids): array
    {
        Domain::require(is_array($ids)&&array_is_list($ids)&&count($ids)>=1&&count($ids)<=10,'Chọn từ 1 đến 10 dịch vụ khác nhau.',422);
        $services=[];$seen=[];
        foreach($ids as $id){
            Domain::require((is_int($id)||is_string($id))&&filter_var($id,FILTER_VALIDATE_INT)!==false&&(int)$id>0&&!isset($seen[(int)$id]),'Danh sách dịch vụ không hợp lệ hoặc bị trùng.',422);
            $service=DB::one('SELECT s.* FROM dich_vu s JOIN danh_muc_dich_vu c ON c.ma_danh_muc_dich_vu=s.ma_danh_muc_dich_vu WHERE s.ma_dich_vu=? AND s.dang_hoat_dong=1 AND c.dang_hoat_dong=1',[(int)$id]);
            Domain::require($service!==null,'Dịch vụ đã chọn hiện không còn phục vụ.',422);
            $seen[(int)$id]=true;$services[]=$service;
        }
        return $services;
    }

    public function sequence(array $services, Time $start): array
    {
        $segments=[];$cursor=$start;
        foreach($services as $service){
            $end=$cursor->addMinutes($service->thoi_luong_phut+self::BUFFER_MINUTES);
            $segments[]=['service'=>$service,'start'=>$cursor,'end'=>$end];
            $cursor=$end;
        }
        return $segments;
    }

    public function sequenceAvailable(array $segments): bool
    {
        if(!$segments||!$this->opening($segments[0]['start'],$segments[array_key_last($segments)]['end']))return false;
        $date=$segments[0]['start']->setTimezone('Asia/Ho_Chi_Minh')->toDateString();
        $shifts=DB::all("SELECT * FROM lich_lam_viec WHERE ngay_lam_viec=? AND trang_thai='working'",[$date]);
        foreach($segments as $segment){
            $found=false;
            foreach($shifts as $shift)if($this->available($shift,$segment['service'],$segment['start'],$segment['end'])){$found=true;break;}
            if(!$found)return false;
        }
        return true;
    }

    public function slotsMany(array $ids,string $date): array
    {
        $services=$this->selectedServices($ids);$day=Time::parse($date,'Asia/Ho_Chi_Minh')->startOfDay();$slots=[];
        for($i=0;$i<96;$i++){
            $start=$day->addMinutes($i*15)->utc();
            if($start<Domain::now()->addHours(2)||$start>Domain::now()->addDays(30))continue;
            $segments=$this->sequence($services,$start);
            if($segments[array_key_last($segments)]['start']>Domain::now()->addDays(30))continue;
            if($this->sequenceAvailable($segments))$slots[]=['gio'=>$start->setTimezone('Asia/Ho_Chi_Minh')->format('H:i'),'bat_dau'=>$start->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i'),'ket_thuc'=>$segments[array_key_last($segments)]['end']->setTimezone('Asia/Ho_Chi_Minh')->format('H:i')];
        }
        return $slots;
    }

    public function slots(int $serviceId, string $date): array
    {
        $service = Domain::row('dich_vu', 'ma_dich_vu', $serviceId);
        $shifts = DB::all('SELECT * FROM lich_lam_viec WHERE ngay_lam_viec = ? AND trang_thai = ?', [$date, 'working']);
        $slots = [];
        $now = Domain::now();
        $day = Time::parse($date, 'Asia/Ho_Chi_Minh')->startOfDay();
        for ($i = 0; $i < 96; $i++) {
            $start = $day->addMinutes($i * 15)->utc();
            if ($start < $now->addHours(2) || $start > $now->addDays(30)) {
                continue;
            }
            $end = $start->addMinutes($service->thoi_luong_phut + self::BUFFER_MINUTES);
            foreach ($shifts as $shift) {
                if ($this->available($shift, $service, $start, $end)) {
                    $slots[] = ['gio' => $start->setTimezone('Asia/Ho_Chi_Minh')->format('H:i'), 'bat_dau' => $start->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i')];
                    break;
                }
            }
        }

        return $slots;
    }

    public function emptyReason(array $services, string $date): string
    {
        $totalMinutes = array_sum(array_map(static fn ($s) => (int) $s->thoi_luong_phut + self::BUFFER_MINUTES, $services));
        $earliest = Domain::now()->addHours(2);
        $hours = $this->hoursForDate($date);
        $windows = ($hours && ! $hours->dong_cua) ? (json_decode($hours->khung_gio, true, 512, JSON_THROW_ON_ERROR) ?: []) : [];

        $day = Time::parse($date, 'Asia/Ho_Chi_Minh')->startOfDay();
        $hasOpeningSlot = false;
        for ($i = 0; $i < 96; $i++) {
            $start = $day->addMinutes($i * 15)->utc();
            if ($start < $earliest) {
                continue;
            }
            if ($this->opening($start, $start->addMinutes($totalMinutes))) {
                $hasOpeningSlot = true;
                break;
            }
        }
        if (! $hasOpeningSlot && $date <= $earliest->setTimezone('Asia/Ho_Chi_Minh')->toDateString()) {
            return 'Hôm nay đã quá thời điểm đặt lịch online (cần đặt trước tối thiểu 2 giờ) hoặc không còn đủ thời gian trước giờ đóng cửa cho các dịch vụ đã chọn. Vui lòng chọn ngày khác hoặc dịch vụ ngắn hơn.';
        }

        $shifts = DB::all(
            "SELECT s.ma_nhan_vien, s.gio_bat_dau, s.gio_ket_thuc
             FROM lich_lam_viec s
             JOIN nhan_vien n ON n.ma_nhan_vien = s.ma_nhan_vien
             WHERE s.ngay_lam_viec = ? AND s.trang_thai = 'working' AND n.vai_tro = 'ky_thuat' AND n.trang_thai = 'active'",
            [$date]
        );
        $remainingShifts = [];
        foreach ($shifts as $s) {
            $shiftStart = Domain::local($date.' '.$s->gio_bat_dau);
            $shiftEnd = Domain::local($date.' '.$s->gio_ket_thuc);
            if ($shiftEnd <= $earliest) {
                continue;
            }
            $effectiveStart = $shiftStart->max($earliest);
            $overlapsWindow = false;
            foreach ($windows as $window) {
                $wStart = Domain::local($date.' '.$window['tu']);
                $wEnd = Domain::local($date.' '.$window['den']);
                if ($effectiveStart < $wEnd && $shiftEnd > $wStart) {
                    $overlapsWindow = true;
                    break;
                }
            }
            if ($overlapsWindow) {
                $remainingShifts[] = $s;
            }
        }
        if ($remainingShifts === []) {
            return 'Ngày đã chọn hiện chưa có ca làm việc còn phục vụ được (đặt lịch online cần trước tối thiểu 2 giờ). Vui lòng chọn ngày khác.';
        }

        return 'Không đủ khung giờ phục vụ toàn bộ dịch vụ trong khung giờ mở cửa và ca làm việc đã cấu hình (đặt lịch online cần trước tối thiểu 2 giờ). Vui lòng giảm dịch vụ hoặc chọn giờ/ngày khác.';
    }
}
