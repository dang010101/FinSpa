<?php

namespace App\Services\Spa;

use App\Support\Database as DB;
use App\Support\HttpException;
use App\Support\RoleMatrix;
use App\Support\SpaFormat;
use App\Support\Time;
use App\Support\Validator;

/** Quản lý 11 danh mục vận hành; giữ khóa giao dịch khi cập nhật nhân sự, phân ca, gói thẻ và giờ hoạt động. */
class CatalogService
{
    public const TYPES = [
        'khach-hang' => ['khach_hang', 'ma_khach_hang', 'Khách hàng'],
        'nhan-vien' => ['nhan_vien', 'ma_nhan_vien', 'Nhân sự'],
        'dich-vu' => ['dich_vu', 'ma_dich_vu', 'Dịch vụ'],
        'san-pham' => ['san_pham', 'ma_san_pham', 'Mỹ phẩm'],
        'loai-the' => ['loai_the', 'ma_loai_the', 'Gói thẻ'],
        'khuyen-mai' => ['khuyen_mai', 'ma_khuyen_mai', 'Khuyến mãi'],
        'gio-hoat-dong' => ['gio_hoat_dong', 'ma_gio_hoat_dong', 'Giờ hoạt động'],
        'ca-lam-viec' => ['ca_lam_viec', 'ma_ca_lam_viec', 'Mẫu ca'],
        'lich-lam-viec' => ['lich_lam_viec', 'ma_lich_lam_viec', 'Phân ca'],
        'danh-muc-dich-vu' => ['danh_muc_dich_vu', 'ma_danh_muc_dich_vu', 'Nhóm dịch vụ'],
        'danh-muc-san-pham' => ['danh_muc_san_pham', 'ma_danh_muc_san_pham', 'Nhóm mỹ phẩm'],
    ];

    private const AUTO_CODE_PREFIXES = [
        'dich-vu' => ['dich_vu', 'ma_hien_thi', 'DV'],
        'san-pham' => ['san_pham', 'ma_hien_thi', 'SP'],
        'khuyen-mai' => ['khuyen_mai', 'ma_ap_dung', 'KM'],
    ];

    public const DELETABLE = ['khach-hang','dich-vu','loai-the','san-pham','khuyen-mai','ca-lam-viec','nhan-vien','gio-hoat-dong','lich-lam-viec','danh-muc-dich-vu','danh-muc-san-pham'];

    public function delete(string $kind, int $id, object $actor): void
    {
        Domain::require(in_array($kind,self::DELETABLE,true),'Danh mục này không hỗ trợ xóa.',404);
        Domain::role($actor,$kind==='khach-hang'?RoleMatrix::DESK:['quan_ly']);
        [$table,$pk]=self::TYPES[$kind];
        try {
            DB::transaction(function()use($kind,$id,$actor,$table,$pk){
                Domain::scheduleLock();
                $before=Domain::row($table,$pk,$id,true);
                if($kind==='san-pham')Domain::require($before->ton_kho===0,'Mỹ phẩm còn tồn kho. Hãy ghi nhận xuất hư hỏng/hết hạn hoặc kiểm kê đúng thực tế trước khi xóa.');
                if($kind==='nhan-vien'){
                    Domain::require($id!==(int)$actor->ma_nhan_vien,'Không thể xóa tài khoản đang đăng nhập.');
                    if($before->vai_tro==='quan_ly'&&$before->trang_thai==='active')Domain::require(DB::scalar('SELECT 1 FROM '.DB::identifier('nhan_vien').' WHERE vai_tro=? AND trang_thai=? AND ma_nhan_vien<>? LIMIT 1',['quan_ly','active',$id])!==null,'Không được xóa quản lý hoạt động cuối cùng.');
                }
                // Inspect every FK, including optional links, so no history is silently detached.
                $references=DB::all('SELECT TABLE_NAME AS child_table,COLUMN_NAME AS child_column FROM information_schema.KEY_COLUMN_USAGE WHERE REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=? AND REFERENCED_COLUMN_NAME=? ORDER BY TABLE_NAME,COLUMN_NAME',[$table,$pk]);
                foreach($references as $reference){
                    if($kind==='loai-the'&&$reference->child_table==='chi_tiet_loai_the')continue;
                    $used=DB::scalar('SELECT 1 FROM '.DB::identifier($reference->child_table).' WHERE '.DB::identifier($reference->child_table,$reference->child_column).'=? LIMIT 1',[$id]);
                    Domain::require($used===null,'Không thể xóa: bản ghi đã được liên kết với dữ liệu khác. Hãy giữ lịch sử và chuyển sang trạng thái ngừng sử dụng nếu có.');
                }
                if($kind==='loai-the')DB::execute('DELETE FROM chi_tiet_loai_the WHERE ma_loai_the=?',[$id]);
                DB::execute('DELETE FROM '.DB::identifier($table).' WHERE '.DB::identifier($table,$pk).'=?',[$id]);
                if($kind==='gio-hoat-dong')$this->guardOpeningHours([$this->openingScope($before->khoa_ngay, $before->ngay_ket_thuc ?? null)]);
                Domain::audit($actor,'catalog.delete',$table,$id,$before,null);
            },3);
        } catch(\PDOException $e) {
            if(($e->errorInfo[1]??null)===1451)Domain::require(false,'Không thể xóa: bản ghi vừa được liên kết với dữ liệu khác. Vui lòng tải lại.');
            throw $e;
        }
    }

    public function save(string $kind, ?int $id, array $input, $actor): int
    {
        Domain::require(isset(self::TYPES[$kind]), 'Không tìm thấy danh mục.', 404);
        Domain::role($actor, $kind === 'khach-hang' ? RoleMatrix::DESK : ['quan_ly']);
        if ($kind === 'lich-lam-viec' && $id === null) {
            return $this->saveShiftBatch($input, $actor)[0];
        }
        [$table, $pk] = self::TYPES[$kind];

        return DB::transaction(function () use ($kind, $id, $input, $actor, $table, $pk) {
            Domain::scheduleLock();
            if ($kind === 'nhan-vien') {
                DB::all('SELECT '.DB::identifier('nhan_vien', 'ma_nhan_vien').' FROM '.DB::identifier('nhan_vien').' ORDER BY '.DB::identifier('nhan_vien', 'ma_nhan_vien').' FOR UPDATE');
            }

            if ($kind === 'lich-lam-viec') {
                Domain::row('nhan_vien', 'ma_nhan_vien', (int) ($input['ma_nhan_vien'] ?? 0), true);
            }

            $old = $id ? Domain::row($table, $pk, $id, true) : null;

            $data = Validator::validate($input, $this->rules($kind));
            if (isset(self::AUTO_CODE_PREFIXES[$kind])) {
                $codeColumn = self::AUTO_CODE_PREFIXES[$kind][1];
                if ($old) {
                    if (! isset($data[$codeColumn]) || $data[$codeColumn] === '') {
                        unset($data[$codeColumn]);
                    }
                } else {
                    $data[$codeColumn] = $this->nextDisplayCode($kind, true);
                }
            }
            if($old)foreach(['ma_hien_thi','ma_ap_dung','ma_goi'] as $code)if(isset($data[$code],$old->$code))Domain::require($data[$code]===$old->$code,'Mã định danh đã cấp không được thay đổi.');
            if($kind==='khuyen-mai'&&$old&&!empty($data['gioi_han_luot']))Domain::require($data['gioi_han_luot']>=$old->so_luot_da_dung,'Giới hạn không được nhỏ hơn số lượt đã dùng.',422);

            if (isset($data['so_dien_thoai'])) {
                $data['so_dien_thoai'] = preg_replace('/[\s().-]+/', '', $data['so_dien_thoai']);
                if (str_starts_with($data['so_dien_thoai'], '+84')) {
                    $data['so_dien_thoai'] = '0'.substr($data['so_dien_thoai'], 3);
                }
                Domain::require((bool) preg_match('/^0[0-9]{9}$/D', $data['so_dien_thoai']), 'Số điện thoại phải có 10 chữ số.', 422);
            }

            if ($kind === 'nhan-vien') {
                $data['ten_dang_nhap'] = strtolower($data['ten_dang_nhap']);
                if (! $id || ! empty($data['mat_khau'])) {
                    Domain::require(strlen($data['mat_khau'] ?? '') >= 10, 'Mật khẩu tạm phải có ít nhất 10 ký tự.', 422);
                    $data['mat_khau'] = password_hash($data['mat_khau'], PASSWORD_BCRYPT);
                    $data['buoc_doi_mat_khau'] = 1;
                } else {
                    unset($data['mat_khau']);
                }
                if ($old && ($data['trang_thai'] !== 'active' || $data['vai_tro'] !== $old->vai_tro)) {
                    $otherManager = DB::scalar(
                        'SELECT 1 FROM '.DB::identifier('nhan_vien')
                        .' WHERE '.DB::identifier('nhan_vien', 'vai_tro').' = ?'
                        .' AND '.DB::identifier('nhan_vien', 'trang_thai').' = ?'
                        .' AND '.DB::identifier('nhan_vien', $pk).' != ? LIMIT 1',
                        ['quan_ly', 'active', $id]
                    );
                    Domain::require(! ($old->vai_tro === 'quan_ly' && $old->trang_thai === 'active') || $otherManager !== null, 'Không được vô hiệu hóa quản lý cuối cùng.');
                    $openAppointments = DB::scalar(
                        'SELECT 1 FROM '.DB::identifier('lich_hen')
                        .' WHERE '.DB::identifier('lich_hen', 'trang_thai').' IN (?, ?)'
                        .' AND '.DB::identifier('lich_hen', 'ma_lich_lam_viec').' IN ('
                        .'SELECT '.DB::identifier('lich_lam_viec', 'ma_lich_lam_viec').' FROM '.DB::identifier('lich_lam_viec')
                        .' WHERE '.DB::identifier('lich_lam_viec', 'ma_nhan_vien').' = ?) LIMIT 1',
                        ['confirmed', 'in_progress', $id]
                    );
                    Domain::require($openAppointments === null, 'Cần xử lý các lịch chưa phục vụ trước khi đổi nhân sự.');
                }
            }

            if (in_array($kind, ['dich-vu', 'san-pham'], true)) {
                Money::amount((string) $data['gia_ban']);
            }

            $sold = false;
            $components = [];
            if ($kind === 'loai-the') {
                $sold = $old && DB::scalar(
                    'SELECT 1 FROM '.DB::identifier('chi_tiet_hoa_don').' d'
                    .' INNER JOIN '.DB::identifier('hoa_don').' h ON h.ma_hoa_don = d.ma_hoa_don'
                    .' WHERE d.ma_loai_the = ? AND h.trang_thai IN (?, ?) LIMIT 1',
                    [$id, 'paid', 'cancelled']
                ) !== null;
                if ($sold) {
                    foreach (['ma_goi', 'ten', 'hinh_thuc', 'phien_ban'] as $field) {
                        Domain::require((string) $data[$field] === (string) $old->$field, 'Gói đã bán bất biến; hãy tạo phiên bản mới.');
                    }
                    $existing = DB::all(
                        'SELECT ma_dich_vu, so_buoi FROM '.DB::identifier('chi_tiet_loai_the')
                        .' WHERE ma_loai_the = ? ORDER BY ma_dich_vu',
                        [$id]
                    );
                    $requested = $this->components($input, 1);
                    Domain::require(
                        array_map(fn ($d) => [$d->ma_dich_vu, (int) $d->so_buoi], $existing) === $requested,
                        'Gói đã bán không được đổi thành phần.'
                    );
                    $data = ['dang_ban' => $data['dang_ban']];
                } else {
                    $components = $this->components($input);
                    Domain::require($data['hinh_thuc'] === 'chuyen_biet' ? count($components) === 1 : count($components) >= 2, 'Thành phần không phù hợp hình thức gói.', 422);
                    $amounts = [];
                    foreach ($components as [$serviceId, $count]) {
                        $service = Domain::row('dich_vu', 'ma_dich_vu', $serviceId);
                        Domain::require((bool) $service->dang_hoat_dong, 'Không dùng dịch vụ đã ngừng trong gói mới.', 422);
                        $amounts[] = Money::multiply($service->gia_ban, $count);
                    }
                    $data['gia_ban'] = Money::allocate($amounts, 20)['payable'];
                    $data['thoi_han_thang'] = 6;
                }
            }

            if ($kind === 'khuyen-mai') {
                $data['bat_dau_at'] = Domain::stamp(Domain::local($data['bat_dau_at']));
                $data['ket_thuc_at'] = Domain::stamp(Domain::local($data['ket_thuc_at']));
                Domain::require($data['ket_thuc_at'] > $data['bat_dau_at'], 'Kết thúc phải sau bắt đầu.', 422);
            }

            if ($kind === 'gio-hoat-dong') {
                Domain::require((bool) preg_match('/^(MON|TUE|WED|THU|FRI|SAT|SUN|\d{4}-\d{2}-\d{2})$/D', $data['khoa_ngay']), 'Khóa ngày không hợp lệ.', 422);
                $isDate = (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/D', $data['khoa_ngay']);
                $holidayMode = (string) ($input['holiday_mode'] ?? '');
                if ($isDate) {
                    [$y, $m, $d] = array_map('intval', explode('-', $data['khoa_ngay']));
                    Domain::require(checkdate($m, $d, $y), 'Ngày bắt đầu không hợp lệ.', 422);
                    $reason = trim((string) ($data['ly_do'] ?? ''));
                    $data['ly_do'] = $reason !== '' ? $reason : null;
                    $endDate = trim((string) ($data['ngay_ket_thuc'] ?? ''));
                    if ($holidayMode === 'range') {
                        Domain::require($endDate !== '', 'Vui lòng chọn ngày kết thúc.', 422);
                    }
                    if (! $data['dong_cua'] || $holidayMode === 'single' || $endDate === '') {
                        $data['ngay_ket_thuc'] = null;
                    } else {
                        [$ey, $em, $ed] = array_map('intval', explode('-', $endDate));
                        Domain::require(checkdate($em, $ed, $ey), 'Ngày kết thúc không hợp lệ.', 422);
                        Domain::require($endDate >= $data['khoa_ngay'], 'Ngày kết thúc phải từ ngày bắt đầu trở đi.', 422);
                        $spanDays = (int) Time::parse($data['khoa_ngay'], 'Asia/Ho_Chi_Minh')->diff(Time::parse($endDate, 'Asia/Ho_Chi_Minh'))->days;
                        Domain::require($spanDays <= 365, 'Khoảng thời gian nghỉ không được vượt quá 365 ngày.', 422);
                        $data['ngay_ket_thuc'] = $endDate === $data['khoa_ngay'] ? null : $endDate;
                    }
                    $rangeStart = $data['khoa_ngay'];
                    $rangeEnd = $data['ngay_ket_thuc'] ?? $data['khoa_ngay'];
                    $overlapSql = "SELECT 1 FROM gio_hoat_dong WHERE khoa_ngay REGEXP '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' AND khoa_ngay <= ? AND COALESCE(ngay_ket_thuc, khoa_ngay) >= ?";
                    $overlapParams = [$rangeEnd, $rangeStart];
                    if ($id) {
                        $overlapSql .= ' AND ma_gio_hoat_dong != ?';
                        $overlapParams[] = $id;
                    }
                    Domain::require(DB::scalar($overlapSql.' LIMIT 1', $overlapParams) === null, 'Khoảng thời gian nghỉ bị trùng với ngày nghỉ đã cấu hình.');
                } else {
                    $data['ngay_ket_thuc'] = null;
                    $data['ly_do'] = null;
                }
                if ($data['dong_cua']) {
                    $windows = [];
                } else {
                    if (array_key_exists('gio_bat_dau', $input) || array_key_exists('gio_ket_thuc', $input)) {
                        $start = is_string($input['gio_bat_dau'] ?? null) ? trim($input['gio_bat_dau']) : '';
                        $end = is_string($input['gio_ket_thuc'] ?? null) ? trim($input['gio_ket_thuc']) : '';
                        $windows = [['tu' => $start, 'den' => $end]];
                    } else {
                        $windows = is_string($input['khung_gio'] ?? null) ? json_decode($input['khung_gio'], true) : ($input['khung_gio'] ?? []);
                        Domain::require(is_array($windows), 'Khung giờ phải là mảng JSON.', 422);
                        $windows = array_values($windows);
                    }
                    Domain::require(count($windows) > 0, 'Vui lòng nhập giờ mở cửa và giờ đóng cửa.', 422);
                    Domain::require(count($windows) === 1, 'Mỗi ngày chỉ cấu hình một khung giờ hoạt động (giờ bắt đầu và giờ kết thúc).', 422);
                    $window = $windows[0];
                    Domain::require(
                        is_array($window)
                        && isset($window['tu'], $window['den'])
                        && is_string($window['tu'])
                        && is_string($window['den'])
                        && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $window['tu'])
                        && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $window['den'])
                        && $window['tu'] < $window['den'],
                        'Giờ hoạt động không hợp lệ. Giờ đóng cửa phải sau giờ mở cửa và không qua nửa đêm.',
                        422
                    );
                    $windows = [['tu' => $window['tu'], 'den' => $window['den']]];
                }
                $data['khung_gio'] = json_encode($windows, JSON_THROW_ON_ERROR);
            }

            if ($kind === 'ca-lam-viec') {
                Domain::require($data['gio_bat_dau'] < $data['gio_ket_thuc'], 'Ca không được qua nửa đêm.', 422);
            }

            if ($kind === 'lich-lam-viec') {
                $employee = Domain::row('nhan_vien', 'ma_nhan_vien', $data['ma_nhan_vien']);
                Domain::require($employee->vai_tro === 'ky_thuat' && $employee->trang_thai === 'active', 'Chỉ phân ca cho kỹ thuật viên đang hoạt động.', 422);
                $template = Domain::row('ca_lam_viec', 'ma_ca_lam_viec', $data['ma_ca_lam_viec']);
                $hours = Validator::validate($input, ['gio_bat_dau' => 'nullable|date_format:H:i', 'gio_ket_thuc' => 'nullable|date_format:H:i']);
                if (! $old) {
                    Domain::require((bool) $template->dang_hoat_dong, 'Mẫu ca đã ngừng.', 422);
                    $data['gio_bat_dau'] = $hours['gio_bat_dau'] ?? $template->gio_bat_dau;
                    $data['gio_ket_thuc'] = $hours['gio_ket_thuc'] ?? $template->gio_ket_thuc;
                } else {
                    $data['gio_bat_dau'] = $hours['gio_bat_dau'] ?? $old->gio_bat_dau;
                    $data['gio_ket_thuc'] = $hours['gio_ket_thuc'] ?? $old->gio_ket_thuc;
                }
                $data['gio_bat_dau'] = substr($data['gio_bat_dau'], 0, 5);
                $data['gio_ket_thuc'] = substr($data['gio_ket_thuc'], 0, 5);
                Domain::require($data['gio_bat_dau'] < $data['gio_ket_thuc'], 'Giờ ca không hợp lệ.', 422);
                if ($old) {
                    $openAppointments = DB::scalar(
                        'SELECT 1 FROM '.DB::identifier('lich_hen')
                        .' WHERE '.DB::identifier('lich_hen', 'ma_lich_lam_viec').' = ?'
                        .' AND '.DB::identifier('lich_hen', 'trang_thai').' IN (?, ?) LIMIT 1',
                        [$id, 'confirmed', 'in_progress']
                    );
                    Domain::require($openAppointments === null, 'Cần xử lý lịch bị ảnh hưởng trước khi sửa phân ca.');
                    if(DB::scalar('SELECT 1 FROM lich_hen WHERE ma_lich_lam_viec=? LIMIT 1',[$id])){
                        $time=fn($v)=>substr((string)$v,0,5);
                        Domain::require((int)$data['ma_nhan_vien']===(int)$old->ma_nhan_vien&&(string)$data['ngay_lam_viec']===(string)$old->ngay_lam_viec&&$time($data['gio_bat_dau'])===$time($old->gio_bat_dau)&&$time($data['gio_ket_thuc'])===$time($old->gio_ket_thuc)&&(int)$data['ma_ca_lam_viec']===(int)$old->ma_ca_lam_viec,'Phân ca đã được lịch hẹn tham chiếu; không thể đổi nhân viên, ngày, giờ hoặc mẫu ca.');
                    }
                }
                $overlapSql = 'SELECT 1 FROM '.DB::identifier('lich_lam_viec')
                    .' WHERE '.DB::identifier('lich_lam_viec', 'ma_nhan_vien').' = ?'
                    .' AND '.DB::identifier('lich_lam_viec', 'ngay_lam_viec').' = ?'
                    .' AND '.DB::identifier('lich_lam_viec', 'gio_bat_dau').' < ?'
                    .' AND '.DB::identifier('lich_lam_viec', 'gio_ket_thuc').' > ?';
                $overlapParams = [$data['ma_nhan_vien'], $data['ngay_lam_viec'], $data['gio_ket_thuc'], $data['gio_bat_dau']];
                if ($id) {
                    $overlapSql .= ' AND '.DB::identifier('lich_lam_viec', $pk).' != ?';
                    $overlapParams[] = $id;
                }
                Domain::require(DB::scalar($overlapSql.' LIMIT 1', $overlapParams) === null, 'Nhân viên có phân ca giao nhau.');
            }

            if ($old) {
                Domain::update($table, $pk, $id, $data);
            } else {
                $id = Domain::insert($table, $data);
            }

            if ($kind === 'loai-the' && ! $sold) {
                DB::execute('DELETE FROM '.DB::identifier('chi_tiet_loai_the').' WHERE '.DB::identifier('chi_tiet_loai_the', 'ma_loai_the').' = ?', [$id]);
                foreach ($components as [$serviceId, $count]) {
                    Domain::insert('chi_tiet_loai_the', [
                        'ma_loai_the' => $id,
                        'ma_dich_vu' => $serviceId,
                        'so_buoi' => $count,
                        'gia_le_tham_chieu' => Domain::row('dich_vu', 'ma_dich_vu', $serviceId)->gia_ban,
                    ]);
                }
            }

            if ($kind === 'gio-hoat-dong') {
                $scopes = [$this->openingScope($data['khoa_ngay'], $data['ngay_ket_thuc'] ?? null)];
                if ($old) {
                    $scopes[] = $this->openingScope($old->khoa_ngay, $old->ngay_ket_thuc ?? null);
                }
                $this->guardOpeningHours($scopes);
            }

            Domain::audit($actor, 'catalog.save', $table, $id, $old, $data);

            return (int) $id;
        }, 3);
    }

    /** Create one or more non-overlapping shifts atomically for a technician. */
    public function saveShiftBatch(array $input, object $actor): array
    {
        Domain::role($actor, ['quan_ly']);

        return DB::transaction(function () use ($input, $actor) {
            Domain::scheduleLock();
            $employee = Domain::row('nhan_vien', 'ma_nhan_vien', (int) ($input['ma_nhan_vien'] ?? 0), true);

            $rules = $this->rules('lich-lam-viec');
            unset($rules['ngay_lam_viec']);
            $data = Validator::validate($input, $rules);
            $dates = $this->parseShiftDates($input['ngay_lam_viec'] ?? null);

            Domain::require($employee->vai_tro === 'ky_thuat' && $employee->trang_thai === 'active', 'Chỉ phân ca cho kỹ thuật viên đang hoạt động.', 422);
            $template = Domain::row('ca_lam_viec', 'ma_ca_lam_viec', $data['ma_ca_lam_viec']);
            $hours = Validator::validate($input, ['gio_bat_dau' => 'nullable|date_format:H:i', 'gio_ket_thuc' => 'nullable|date_format:H:i']);
            Domain::require((bool) $template->dang_hoat_dong, 'Mẫu ca đã ngừng.', 422);
            $data['gio_bat_dau'] = substr($hours['gio_bat_dau'] ?? $template->gio_bat_dau, 0, 5);
            $data['gio_ket_thuc'] = substr($hours['gio_ket_thuc'] ?? $template->gio_ket_thuc, 0, 5);
            Domain::require($data['gio_bat_dau'] < $data['gio_ket_thuc'], 'Giờ ca không hợp lệ.', 422);

            $conflicts = DB::all(
                'SELECT DISTINCT '.DB::identifier('lich_lam_viec', 'ngay_lam_viec').' AS ngay_lam_viec'
                .' FROM '.DB::identifier('lich_lam_viec')
                .' WHERE '.DB::identifier('lich_lam_viec', 'ma_nhan_vien').' = ?'
                .' AND '.DB::identifier('lich_lam_viec', 'ngay_lam_viec').' IN ('.DB::placeholders($dates).')'
                .' AND '.DB::identifier('lich_lam_viec', 'gio_bat_dau').' < ?'
                .' AND '.DB::identifier('lich_lam_viec', 'gio_ket_thuc').' > ?'
                .' ORDER BY '.DB::identifier('lich_lam_viec', 'ngay_lam_viec').' ASC',
                array_merge([$data['ma_nhan_vien']], $dates, [$data['gio_ket_thuc'], $data['gio_bat_dau']])
            );
            if ($conflicts !== []) {
                if (count($dates) === 1) {
                    Domain::require(false, 'Nhân viên có phân ca giao nhau.');
                }
                $formatted = array_map(
                    static fn ($row) => \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $row->ngay_lam_viec)->format('d/m/Y'),
                    $conflicts
                );
                Domain::require(false, 'Nhân viên có phân ca giao nhau vào ngày: '.implode(', ', $formatted).'.');
            }

            $ids = [];
            foreach ($dates as $date) {
                $rowData = $data + ['ngay_lam_viec' => $date];
                $newId = Domain::insert('lich_lam_viec', $rowData);
                Domain::audit($actor, 'catalog.save', 'lich_lam_viec', $newId, null, $rowData);
                $ids[] = (int) $newId;
            }

            return $ids;
        }, 3);
    }

    private function parseShiftDates(mixed $raw): array
    {
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if ($trimmed === '') {
                throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', ['ngay_lam_viec' => ['Vui lòng chọn ít nhất một ngày làm việc.']]);
            }
            $items = explode(',', $trimmed);
        } elseif (is_array($raw)) {
            if ($raw === []) {
                throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', ['ngay_lam_viec' => ['Vui lòng chọn ít nhất một ngày làm việc.']]);
            }
            $items = array_values($raw);
        } else {
            throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', ['ngay_lam_viec' => ['Ngày làm việc không hợp lệ.']]);
        }

        $dates = [];
        foreach ($items as $item) {
            if (! is_string($item) && ! is_int($item)) {
                throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', ['ngay_lam_viec' => ['Ngày làm việc không hợp lệ.']]);
            }
            $token = trim((string) $item);
            if ($token === '' || ! Validator::format($token, 'Y-m-d')) {
                throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', ['ngay_lam_viec' => ['Ngày làm việc không hợp lệ.']]);
            }
            $dates[] = $token;
        }

        $dates = array_values(array_unique($dates));
        sort($dates, SORT_STRING);

        if (count($dates) > 90) {
            throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', ['ngay_lam_viec' => ['Chỉ được chọn tối đa 90 ngày mỗi lần phân ca.']]);
        }

        return $dates;
    }

    private function openingScope(string $key, ?string $endDate = null): array|string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $key)) {
            return ['from' => $key, 'to' => $endDate ?: $key];
        }

        return $key;
    }

    /** Validate the persisted opening configuration, so both removed and added keys/ranges are covered. */
    private function guardOpeningHours(array $scopes): void
    {
        $availability = new AvailabilityService();
        $weekdayScopes = [];
        $rangeScopes = [];
        foreach ($scopes as $scope) {
            if (is_array($scope)) {
                $rangeScopes[] = $scope;
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/D', (string) $scope)) {
                $rangeScopes[] = ['from' => (string) $scope, 'to' => (string) $scope];
            } else {
                $weekdayScopes[] = (string) $scope;
            }
        }
        $conflicts = [];
        foreach (DB::all("SELECT * FROM lich_hen WHERE trang_thai IN ('confirmed','in_progress') ORDER BY bat_dau_at ASC, ma_lich_hen ASC") as $appointment) {
            $localStart = Time::parse($appointment->bat_dau_at, 'UTC')->setTimezone('Asia/Ho_Chi_Minh');
            $date = $localStart->toDateString();
            $affected = false;
            foreach ($rangeScopes as $range) {
                if ($date >= $range['from'] && $date <= $range['to']) {
                    $affected = true;
                    break;
                }
            }
            if (! $affected && in_array(strtoupper($localStart->format('D')), $weekdayScopes, true) && ! $availability->hasConcreteDateRule($date)) {
                $affected = true;
            }
            if (! $affected) {
                continue;
            }
            $end = $availability->effectiveEnd($appointment)->max(
                $appointment->trang_thai === 'in_progress'
                    ? Domain::now()
                    : Time::parse($appointment->ket_thuc_giu_cho_at, 'UTC')
            );
            if (! $availability->opening(Time::parse($appointment->bat_dau_at, 'UTC'), $end)) {
                $conflicts[] = sprintf(
                    '%s (#%d, %s - %s)',
                    $appointment->ma_tra_cuu,
                    $appointment->ma_lich_hen,
                    SpaFormat::time($appointment->bat_dau_at),
                    SpaFormat::status($appointment->trang_thai)
                );
            }
        }
        if ($conflicts === []) {
            return;
        }
        $shown = array_slice($conflicts, 0, 5);
        $extra = count($conflicts) - count($shown);
        $suffix = $extra > 0 ? sprintf(' (và %d lịch khác)', $extra) : '';
        Domain::require(false, 'Thay đổi giờ hoạt động ảnh hưởng lịch đã xác nhận: '.implode('; ', $shown).$suffix.'.');
    }

    private function components(array $input, int $minSessions = 6): array
    {
        $rows = is_string($input['thanh_phan'] ?? null) ? json_decode($input['thanh_phan'], true) : ($input['thanh_phan'] ?? []);
        Domain::require(is_array($rows) && count($rows) > 0, 'Cần thành phần gói thẻ.', 422);
        $components = [];
        foreach ($rows as $row) {
            Domain::require(
                isset($row['ma_dich_vu'], $row['so_buoi'])
                && filter_var($row['ma_dich_vu'], FILTER_VALIDATE_INT)
                && (int) $row['ma_dich_vu'] > 0
                && filter_var($row['so_buoi'], FILTER_VALIDATE_INT) !== false
                && (int) $row['so_buoi'] >= $minSessions
                && (int) $row['so_buoi'] <= 65535,
                $minSessions > 5
                    ? 'Thành phần cần mã dịch vụ và số buổi nguyên lớn hơn 5 (từ 6 buổi trở lên).'
                    : 'Thành phần cần mã dịch vụ và số buổi nguyên dương.',
                422
            );
            $serviceId = (int) $row['ma_dich_vu'];
            Domain::require(! isset($components[$serviceId]), 'Dịch vụ bị trùng trong gói.', 422);
            $components[$serviceId] = [$serviceId, (int) $row['so_buoi']];
        }
        ksort($components);

        return array_values($components);
    }

    /** Return the next sequential display code (DV01.., SP01.., KM01..) for supported catalog kinds. */
    public function nextDisplayCode(string $kind, bool $lock = false): ?string
    {
        if (! isset(self::AUTO_CODE_PREFIXES[$kind])) {
            return null;
        }
        [$table, $column, $prefix] = self::AUTO_CODE_PREFIXES[$kind];
        $rows = DB::all(
            'SELECT '.DB::identifier($table, $column).' AS code_value FROM '.DB::identifier($table)
            .' WHERE '.DB::identifier($table, $column).' REGEXP ?'
            .($lock ? ' FOR UPDATE' : ''),
            ['^'.$prefix.'[0-9]+$']
        );
        $max = 0;
        foreach ($rows as $row) {
            if (preg_match('/^'.$prefix.'([0-9]+)$/i', (string) $row->code_value, $matches)) {
                $num = (int) $matches[1];
                if ($num > $max) {
                    $max = $num;
                }
            }
        }

        return $prefix.str_pad((string) ($max + 1), 2, '0', STR_PAD_LEFT);
    }

    public function rules(string $kind): array
    {
        $active = ['required', 'boolean'];
        $name = ['required', 'string', 'max:150'];
        $fk = fn ($table, $column) => ['required', 'integer', "exists:$table,$column"];

        return match ($kind) {
            'khach-hang' => ['ho_ten' => 'required|string|max:100', 'so_dien_thoai' => 'required|string|max:25', 'email' => 'nullable|email|max:254', 'ghi_chu' => 'nullable|string|max:5000', 'di_ung'=>'nullable|string|max:5000','tinh_trang_da'=>'nullable|string|max:5000','dang_hoat_dong'=>'sometimes|boolean'],
            'nhan-vien' => ['ho_ten' => 'required|string|max:100', 'so_dien_thoai' => 'required|string|max:25', 'email' => 'nullable|email|max:254', 'ten_dang_nhap' => 'required|regex:/^[a-zA-Z0-9_.-]{3,50}$/', 'mat_khau' => ['nullable', 'string', 'min:10', 'max:200', 'password_size','letters_digits'], 'vai_tro' => 'required|in:quan_ly,le_tan,ky_thuat', 'trang_thai' => 'required|in:active,inactive'],
            'dich-vu' => ['ma_danh_muc_dich_vu' => $fk('danh_muc_dich_vu', 'ma_danh_muc_dich_vu'), 'ma_hien_thi' => 'nullable|string|max:20', 'ten' => $name, 'mo_ta' => 'nullable|string|max:10000', 'gia_ban' => 'required|integer|min:1|max:999999999999999', 'thoi_luong_phut' => 'required|integer|min:1|max:65535', 'khoang_cach_ngay' => 'required|integer|min:0|max:65535', 'dang_hoat_dong' => $active],
            'san-pham' => ['ma_danh_muc_san_pham' => $fk('danh_muc_san_pham', 'ma_danh_muc_san_pham'), 'ma_hien_thi' => 'nullable|string|max:30', 'ten' => $name, 'mo_ta' => 'nullable|string|max:10000', 'gia_ban' => 'required|integer|min:1|max:999999999999999', 'don_vi_tinh' => 'required|string|max:30','ton_toi_thieu'=>'sometimes|integer|min:0|max:4294967295', 'dang_ban' => $active],
            'loai-the' => ['ma_goi' => 'required|string|max:30', 'ten' => $name, 'hinh_thuc' => 'required|in:chuyen_biet,combo', 'phien_ban' => 'required|integer|min:1|max:65535', 'dang_ban' => $active],
            'khuyen-mai' => ['ma_ap_dung' => 'nullable|string|max:30', 'ten' => $name, 'phan_tram_giam' => 'required|integer|min:1|max:100', 'bat_dau_at' => 'required|date', 'ket_thuc_at' => 'required|date', 'dang_ap_dung' => $active,'don_toi_thieu'=>'sometimes|integer|min:0|max:999999999999999','giam_toi_da'=>'nullable|integer|min:0|max:999999999999999','pham_vi'=>'sometimes|in:tat_ca,dich_vu,san_pham','gioi_han_luot'=>'nullable|integer|min:1|max:4294967295'],
            'gio-hoat-dong' => ['khoa_ngay' => 'required|string|max:10', 'ngay_ket_thuc' => 'nullable|date_format:Y-m-d', 'dong_cua' => $active, 'ly_do' => 'nullable|string|max:255'],
            'ca-lam-viec' => ['ten' => 'required|string|max:50', 'gio_bat_dau' => 'required|date_format:H:i', 'gio_ket_thuc' => 'required|date_format:H:i', 'dang_hoat_dong' => $active],
            'lich-lam-viec' => ['ma_nhan_vien' => $fk('nhan_vien', 'ma_nhan_vien'), 'ma_ca_lam_viec' => $fk('ca_lam_viec', 'ma_ca_lam_viec'), 'ngay_lam_viec' => 'required|date_format:Y-m-d', 'trang_thai' => 'required|in:working,off'],
            default => ['ten' => 'required|string|max:100', 'dang_hoat_dong' => $active],
        };
    }
}
