<?php

namespace App\Support;

use App\Support\Time as CarbonImmutable;

final class SpaFormat
{
    public static function money(int|string|null $value): string
    {
        $raw = (string) ($value ?? 0);
        $negative = str_starts_with($raw, '-');
        $digits = ltrim($raw, '-0') ?: '0';

        return ($negative && $digits !== '0' ? '-' : '').preg_replace('/\B(?=(\d{3})+(?!\d))/', '.', $digits).' ₫';
    }

    public static function time(mixed $value): string
    {
        return $value ? CarbonImmutable::parse($value, 'UTC')->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i') : '—';
    }

    public static function status(string $value): string
    {
        return [
            'group'=>'Theo từng dịch vụ','thu_them'=>'Thu thêm','hoan_tien'=>'Hoàn tiền','dieu_chinh_tien'=>'Điều chỉnh tiền',
            'pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'in_progress' => 'Đang phục vụ', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy', 'no_show' => 'Không đến',
            'draft' => 'Nháp', 'paid' => 'Đã thanh toán', 'held' => 'Đang giữ', 'consumed' => 'Đã sử dụng', 'released' => 'Đã giải phóng', 'approved' => 'Đã duyệt', 'rejected' => 'Từ chối',
            'active' => 'Đang hoạt động', 'inactive' => 'Ngừng hoạt động', 'expired' => 'Hết hạn', 'revoked' => 'Đã thu hồi', 'working' => 'Làm việc', 'off' => 'Nghỉ',
            'online' => 'Trực tuyến', 'tai_quay' => 'Tại quầy', 'tien' => 'Trả tiền', 'the' => 'Dùng thẻ', 'tien_mat' => 'Tiền mặt', 'chuyen_khoan' => 'Chuyển khoản', 'khong_thu' => 'Không thu tiền',
            'quan_ly' => 'Quản lý', 'ky_thuat' => 'Kỹ thuật viên', 'le_tan' => 'Lễ tân', 'ke_toan' => 'Lễ tân', 'chuyen_biet' => 'Chuyên biệt', 'combo' => 'Combo',
            'dich_vu' => 'Dịch vụ', 'san_pham' => 'Mỹ phẩm', 'mua_the' => 'Mua thẻ', 'gia_han' => 'Gia hạn', 'hoan_luot' => 'Hoàn lượt', 'thu_hoi' => 'Thu hồi', 'hu_hong' => 'Hư hỏng', 'het_han' => 'Hết hạn', 'nhap' => 'Nhập kho', 'ban' => 'Xuất bán', 'hoan_ban' => 'Hoàn bán', 'dieu_chinh' => 'Kiểm kê',
        ][$value] ?? $value;
    }
}

