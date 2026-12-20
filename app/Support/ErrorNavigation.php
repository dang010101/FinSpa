<?php
namespace App\Support;

use App\Services\Spa\CatalogService;

/** Error links always point to a known GET screen, never back to a POST action. */
final class ErrorNavigation
{
    public static function target(Request $r, int $status, ?object $user): array
    {
        $fallback = $user ? ['/admin', 'Về trang quản trị'] : ['/', 'Về trang chủ'];
        if (!$user && str_starts_with($r->path, '/admin')) return ['/dang-nhap', 'Đăng nhập lại'];
        if ($status === 403) return $fallback;
        $id = $r->route('id');
        $name = $r->name;
        $post = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
        $hasDetail = $id && $status !== 404;
        if ($id && $status === 404 && $post) {
            $parent = match (true) {
                in_array($name, ['ops.booking.action', 'ops.booking.update'], true) => ['lich_hen','ma_lich_hen'],
                str_starts_with($name, 'ops.invoice.') => ['hoa_don','ma_hoa_don'],
                $name === 'ops.receipt.action' => ['phieu_nhap','ma_phieu_nhap'],
                $name === 'ops.card.request' => ['the_lieu_trinh','ma_the_lieu_trinh'],
                default => null,
            };
            if ($parent) {
                try {
                    $hasDetail = Database::scalar('SELECT 1 FROM '.Database::identifier($parent[0]).' WHERE '.Database::identifier($parent[0],$parent[1]).'=?', [$id]) !== null;
                } catch (\Throwable) { $hasDetail = false; }
            }
        }
        $candidates = [];
        $add = static function (string $route, string $label, array $params = []) use (&$candidates): void {
            $candidates[] = [Router::url($route, $params), $label];
        };

        if ($name === 'ops.booking.action' && $hasDetail) {
            $add('ops.booking', 'Về lịch hẹn của khách', ['id'=>$id]);
        } elseif ($name === 'ops.booking.update' && $hasDetail) {
            try {
                $booking = Database::one('SELECT trang_thai,den_at,cho_xac_nhan_den,bat_dau_at,created_at FROM lich_hen WHERE ma_lich_hen=?', [$id]);
                if ($booking && \App\Services\Spa\BookingService::editable($booking)) {
                    $add('ops.booking.edit', 'Về form sửa lịch hẹn', ['id'=>$id]);
                }
            } catch (\Throwable) { /* Keep the detail fallback. */ }
            $add('ops.booking', 'Về lịch hẹn của khách', ['id'=>$id]);
        } elseif ($name === 'ops.booking.edit' && $hasDetail) {
            $add('ops.booking', 'Về lịch hẹn của khách', ['id'=>$id]);
        } elseif ($name === 'ops.booking.store') {
            $add('ops.booking.create', 'Về form tạo lịch hẹn');
        } elseif (str_starts_with($name, 'ops.booking')) {
            $add('ops.bookings', 'Về danh sách lịch hẹn');
        } elseif (str_starts_with($name, 'ops.invoice')) {
            if ($post && $hasDetail) {
                if (in_array($name, ['ops.invoice.void','ops.invoice.adjust.store'], true)) {
                    // These GET forms reject unpaid/cancelled invoices; return to details then.
                    try {
                        if (Database::scalar('SELECT trang_thai FROM hoa_don WHERE ma_hoa_don=?', [$id]) === 'paid') {
                            $add($name === 'ops.invoice.void' ? 'ops.invoice.void-form' : 'ops.invoice.adjust', 'Về màn hình đang thao tác', ['id'=>$id]);
                        }
                    } catch (\Throwable) { /* Keep the detail fallback. */ }
                }
                $add('ops.invoice', 'Về hóa đơn đang thao tác', ['id'=>$id]);
            } elseif (in_array($name, ['ops.invoice.store','ops.invoice.create'], true)) {
                $add('ops.invoice.create', 'Về form lập hóa đơn');
            }
            $add('ops.invoices', 'Về danh sách hóa đơn');
        } elseif (str_starts_with($name, 'ops.catalog')) {
            $kind = $r->route('kind');
            if (is_string($kind) && isset(CatalogService::TYPES[$kind])) {
                $label = $kind === 'lich-lam-viec' ? 'Về trang phân ca' : 'Về danh sách '.mb_strtolower(CatalogService::TYPES[$kind][2]);
                $shiftConflict = $kind === 'lich-lam-viec' && $status === 409;
                if ($name === 'ops.catalog.save' && $status !== 404 && !$shiftConflict) {
                    $add($id ? 'ops.catalog.edit' : 'ops.catalog.create', 'Về form đang thao tác', ['kind'=>$kind]+($id ? ['id'=>$id] : []));
                }
                $add('ops.catalog', $label, ['kind'=>$kind]);
            }
        } elseif (str_starts_with($name, 'ops.receipt.supplier')) {
            if ($id && $status !== 404) {
                $add('ops.receipt.supplier', 'Về chi tiết nhà cung cấp', ['id'=>$id]);
            }
            $add('ops.receipt.suppliers', 'Về danh sách nhà cung cấp');
            $add('ops.receipts', 'Về danh sách phiếu nhập');
        } elseif ($name === 'ops.receipt.edit' && $hasDetail) {
            $add('ops.receipt', 'Về phiếu nhập đang thao tác', ['id'=>$id]);
            $add('ops.receipts', 'Về danh sách phiếu nhập');
        } elseif (str_starts_with($name, 'ops.receipt')) {
            if ($post && $hasDetail) {
                $add('ops.receipt', 'Về phiếu nhập đang thao tác', ['id'=>$id]);
                if ($r->route('action') !== 'confirm') {
                    try {
                        if (Database::scalar('SELECT trang_thai FROM phieu_nhap WHERE ma_phieu_nhap=?', [$id]) === 'draft') {
                            $add('ops.receipt.edit', 'Về form sửa phiếu nhập', ['id'=>$id]);
                        }
                    } catch (\Throwable) { /* Keep the detail fallback. */ }
                }
            }
            $add('ops.receipts', 'Về danh sách phiếu nhập');
            if ($post && in_array($r->route('action'), ['draft', 'supplier'], true)) {
                $add('ops.receipt.create', 'Về form tạo phiếu nhập');
                if ($r->route('action') === 'supplier') {
                    $add('ops.receipt.suppliers', 'Về danh sách nhà cung cấp');
                }
            }
        } elseif ($name === 'ops.card.decide') {
            if ($status !== 404) {
                try {
                    $card = Database::scalar('SELECT ma_the_lieu_trinh FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?', [$id]);
                    if ($card) $add('ops.card', 'Về thẻ đang thao tác', ['id'=>$card]);
                } catch (\Throwable) { /* Navigation must remain available if storage is unavailable. */ }
            }
            $add('ops.card.adjustments', 'Về lịch sử điều chỉnh thẻ');
            $add('ops.card.requests', 'Về yêu cầu gia hạn thẻ');
            // Without a source header this action commonly comes from the request list.
            $candidates = array_reverse($candidates);
        } elseif (str_starts_with($name, 'ops.card')) {
            if ($post && $hasDetail) $add('ops.card', 'Về thẻ đang thao tác', ['id'=>$id]);
            $add('ops.cards', 'Về danh sách thẻ liệu trình');
        } elseif (str_starts_with($name, 'ops.inventory')) {
            $add('ops.inventory', 'Về trang kho');
        } elseif ($name === 'ops.customer') {
            $add('ops.catalog', 'Về danh sách khách hàng', ['kind'=>'khach-hang']);
        } elseif ($name === 'ops.report') {
            $add('ops.report', 'Về trang báo cáo');
        } elseif (str_starts_with($name, 'ops.sepay')) {
            $add('ops.sepay', 'Về trang cấu hình thanh toán VietQR');
        } elseif (str_starts_with($name, 'public.booking') || $name === 'public.availability') {
            $add('public.booking', 'Về form đặt lịch');
        } elseif (str_starts_with($name, 'password.')) {
            $add('password.edit', 'Về trang đổi mật khẩu');
        } elseif (str_starts_with($name, 'login')) {
            $add('login', 'Về trang đăng nhập');
        }

        if (!$candidates) return $fallback;
        // Missing objects and errors on GET must not link to the same failing detail/filter.
        if ($post && $status !== 404) {
            $source = self::source($candidates);
            if ($source) return $source;
        }
        return $candidates[0];
    }

    private static function source(array $candidates): ?array
    {
        $raw = $_SERVER['HTTP_REFERER'] ?? '';
        if (!is_string($raw) || strlen($raw) > 4096 || preg_match('/[\x00-\x1f\x7f\\\\]/', rawurldecode($raw))) return null;
        $parts = parse_url($raw);
        if (!$parts || isset($parts['user']) || isset($parts['pass'])) return null;
        if (isset($parts['host']) || isset($parts['scheme'])) {
            $scheme = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
            $current = parse_url($scheme.'://'.($_SERVER['HTTP_HOST'] ?? ''));
            if (!in_array($parts['scheme'] ?? '', ['http','https'], true) || !$current
                || strtolower($parts['host'] ?? '') !== strtolower($current['host'] ?? '')
                || $parts['scheme'] !== $scheme
                || ($parts['port'] ?? ($parts['scheme'] === 'https' ? 443 : 80)) !== ($current['port'] ?? ($scheme === 'https' ? 443 : 80))) return null;
        } elseif (!str_starts_with($raw, '/') || str_starts_with($raw, '//')) return null;
        foreach ($candidates as [$url, $label]) {
            if (($parts['path'] ?? '') !== $url) continue;
            parse_str($parts['query'] ?? '', $query);
            $safe = [];
            foreach (['q','page','ngay','loai','trang_thai'] as $key) {
                $value = $query[$key] ?? null;
                if (!is_string($value) || strlen($value) > 400) continue;
                if ($key === 'page' && (!ctype_digit($value) || (int)$value < 1)) continue;
                if ($key === 'ngay' && !Validator::format($value, 'Y-m-d')) continue;
                if ($key === 'loai' && ($url !== '/admin/the-lieu-trinh/lich-su-dieu-chinh' || !in_array($value, ['gia_han','hoan_luot','thu_hoi'], true))) continue;
                if ($key === 'trang_thai' && !in_array($value, ['pending','confirmed','checked_in','in_progress','completed','cancelled','no_show','paid','draft','working','off','active','inactive','approved','rejected'], true)) continue;
                if ($key === 'trang_thai' && $url === '/admin/hoa-don' && !in_array($value, ['paid','cancelled'], true)) continue;
                if ($key === 'trang_thai' && $url === '/admin/phieu-nhap' && !in_array($value, ['confirmed','draft'], true)) continue;
                if ($key === 'trang_thai' && $url === '/admin/the-lieu-trinh/lich-su-dieu-chinh' && !in_array($value, ['pending','approved','rejected'], true)) continue;
                $safe[$key] = $value;
            }
            return [$url.($safe ? '?'.http_build_query($safe) : ''), $label];
        }
        return null;
    }
}
