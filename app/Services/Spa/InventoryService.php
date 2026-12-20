<?php

namespace App\Services\Spa;

use App\Support\Database as DB;
use App\Support\Random;

/** Mọi thay đổi tồn phải kèm ledger; gọi record khi sản phẩm đã được khóa trong transaction. */
class InventoryService
{
    public function record(object $product, int $delta, string $kind, string $key, string $reason, $actor, ?int $line = null): void
    {
        Domain::require($delta >= -2147483648 && $delta <= 2147483647, 'Số lượng biến động vượt giới hạn lưu trữ.', 422);
        Domain::require($delta !== 0 && $product->ton_kho + $delta >= 0 && $product->ton_kho + $delta <= 4294967295, 'Tồn kho không đủ hoặc số lượng vượt giới hạn.');
        Domain::require(! (DB::scalar('SELECT 1 FROM bien_dong_kho WHERE khoa_phat_sinh = ? LIMIT '.(1), [$key]) !== null), 'Biến động này đã được ghi.');
        Domain::insert('bien_dong_kho', ['ma_san_pham' => $product->ma_san_pham, 'ma_nv_ghi_nhan' => $actor->ma_nhan_vien, 'ma_chi_tiet_hoa_don' => $line, 'loai' => $kind, 'so_luong_truoc' => $product->ton_kho, 'thay_doi' => $delta, 'so_luong_sau' => $product->ton_kho + $delta, 'khoa_phat_sinh' => $key, 'ly_do' => $reason]);
        Domain::update('san_pham', 'ma_san_pham', $product->ma_san_pham, ['ton_kho' => $product->ton_kho + $delta]);
        Domain::audit($actor, 'inventory.'.$kind, 'san_pham', $product->ma_san_pham, ['ton_kho' => $product->ton_kho], ['ton_kho' => $product->ton_kho + $delta, 'ly_do' => $reason]);
    }

    public function adjust(int $id, int $quantity, bool $count, string $reason, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        Domain::require(trim($reason) !== '' && $quantity >= ($count ? 0 : 1), 'Cần số lượng hợp lệ và lý do.', 422);
        DB::transaction(function () use ($id, $quantity, $count, $reason, $actor) {
            $product = Domain::row('san_pham', 'ma_san_pham', $id, true);
            $delta = $count ? $quantity - $product->ton_kho : $quantity;
            Domain::require($delta !== 0, 'Kết quả kiểm kê không thay đổi tồn.', 422);
            $this->record($product, $delta, $count ? 'dieu_chinh' : 'nhap', 'manual:'.uuid(), $reason, $actor);
        }, 3);
    }

    public function loss(int $id, int $quantity, string $kind, string $reason, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        Domain::require(in_array($kind, ['hu_hong', 'het_han'], true) && $quantity > 0 && $quantity <= 2147483647 && trim($reason) !== '' && mb_strlen($reason) <= 500, 'Cần loại hao hụt, số lượng và lý do hợp lệ.', 422);
        DB::transaction(function () use ($id, $quantity, $kind, $reason, $actor) {
            $product = Domain::row('san_pham', 'ma_san_pham', $id, true);
            $this->record($product, -$quantity, $kind, 'loss:'.uuid(), $reason, $actor);
        }, 3);
    }
}
