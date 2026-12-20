<?php

namespace App\Services\Spa;

use App\Support\Database as DB;

class ReceiptService
{
    public function supplier(array $data, $actor): int
    {
        Domain::role($actor, ['quan_ly']);
        $ten = $data['ten'] ?? null;
        $phone = $data['so_dien_thoai'] ?? null;
        $address = $data['dia_chi'] ?? null;
        Domain::require(is_string($ten) && $ten !== '' && mb_strlen($ten) <= 150 && ($phone === null || (is_string($phone) && mb_strlen($phone) <= 25)) && ($address === null || (is_string($address) && mb_strlen($address) <= 500)), 'Dữ liệu nhà cung cấp không hợp lệ.', 422);
        $fields = ['ten' => $ten];
        foreach (['so_dien_thoai', 'dia_chi'] as $key) {
            if (array_key_exists($key, $data)) {
                $fields[$key] = $data[$key];
            }
        }

        return DB::transaction(function () use ($fields, $actor) {
            $id = Domain::insert('nha_cung_cap', $fields + ['dang_hoat_dong' => 1]);
            Domain::audit($actor, 'supplier.create', 'nha_cung_cap', $id, null, $fields);

            return $id;
        }, 3);
    }

    public function updateSupplier(int $id, array $data, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        $ten = trim((string) ($data['ten'] ?? ''));
        $phone = isset($data['so_dien_thoai']) && trim((string) $data['so_dien_thoai']) !== '' ? trim((string) $data['so_dien_thoai']) : null;
        $address = isset($data['dia_chi']) && trim((string) $data['dia_chi']) !== '' ? trim((string) $data['dia_chi']) : null;
        Domain::require($ten !== '' && mb_strlen($ten) <= 150 && ($phone === null || mb_strlen($phone) <= 25) && ($address === null || mb_strlen($address) <= 500), 'Dữ liệu nhà cung cấp không hợp lệ.', 422);

        DB::transaction(function () use ($id, $ten, $phone, $address, $data, $actor) {
            $before = Domain::row('nha_cung_cap', 'ma_nha_cung_cap', $id, true);
            $fields = ['ten' => $ten, 'so_dien_thoai' => $phone, 'dia_chi' => $address];
            if (array_key_exists('dang_hoat_dong', $data) && $data['dang_hoat_dong'] !== null && $data['dang_hoat_dong'] !== '') {
                $fields['dang_hoat_dong'] = (int) $data['dang_hoat_dong'] === 1 ? 1 : 0;
            }
            Domain::update('nha_cung_cap', 'ma_nha_cung_cap', $id, $fields);
            Domain::audit($actor, 'supplier.update', 'nha_cung_cap', $id, $before, $fields);
        }, 3);
    }

    public function draft(int $supplier, ?string $note, $actor): int
    {
        Domain::role($actor, ['quan_ly']);
        Domain::require(mb_strlen($note ?? '') <= 500, 'Ghi chú tối đa 500 ký tự.', 422);

        return DB::transaction(function () use ($supplier, $note, $actor) {
            Domain::require((bool) Domain::row('nha_cung_cap', 'ma_nha_cung_cap', $supplier, true)->dang_hoat_dong, 'Nhà cung cấp đã ngừng hoạt động.');
            $id = Domain::insert('phieu_nhap', ['ma_nha_cung_cap' => $supplier, 'ma_nv_lap' => $actor->ma_nhan_vien, 'ghi_chu' => $note, 'trang_thai' => 'draft']);
            Domain::audit($actor, 'receipt.draft', 'phieu_nhap', $id, null, ['ma_nha_cung_cap' => $supplier]);

            return $id;
        }, 3);
    }

    public function update(int $id, int $supplier, ?string $note, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        Domain::require(mb_strlen($note ?? '') <= 500, 'Ghi chú tối đa 500 ký tự.', 422);

        DB::transaction(function () use ($id, $supplier, $note, $actor) {
            $receipt = Domain::row('phieu_nhap', 'ma_phieu_nhap', $id, true);
            Domain::require($receipt->trang_thai === 'draft', 'Phiếu đã xác nhận không được sửa.');
            $supplierRow = Domain::row('nha_cung_cap', 'ma_nha_cung_cap', $supplier, true);
            if ($supplier !== (int) $receipt->ma_nha_cung_cap) {
                Domain::require((bool) $supplierRow->dang_hoat_dong, 'Nhà cung cấp đã ngừng hoạt động.');
            }
            Domain::update('phieu_nhap', 'ma_phieu_nhap', $id, ['ma_nha_cung_cap' => $supplier, 'ghi_chu' => $note]);
            Domain::audit($actor, 'receipt.update', 'phieu_nhap', $id, $receipt, ['ma_nha_cung_cap' => $supplier, 'ghi_chu' => $note]);
        }, 3);
    }

    public function cancel(int $id, $actor): void
    {
        Domain::role($actor, ['quan_ly']);

        DB::transaction(function () use ($id, $actor) {
            $receipt = Domain::row('phieu_nhap', 'ma_phieu_nhap', $id, true);
            Domain::require($receipt->trang_thai === 'draft', 'Phiếu đã xác nhận không được hủy.');
            $lines = DB::all('SELECT ma_chi_tiet_phieu_nhap, ma_san_pham, so_luong, gia_nhap FROM chi_tiet_phieu_nhap WHERE ma_phieu_nhap = ? ORDER BY ma_chi_tiet_phieu_nhap ASC', [$id]);
            DB::execute('DELETE FROM chi_tiet_phieu_nhap WHERE ma_phieu_nhap = ?', [$id]);
            DB::execute('DELETE FROM phieu_nhap WHERE ma_phieu_nhap = ?', [$id]);
            Domain::audit($actor, 'receipt.cancel', 'phieu_nhap', $id, ['receipt' => $receipt, 'lines' => $lines], null);
        }, 3);
    }

    public function line(int $id, int $product, int $quantity, int $cost, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        Domain::require($quantity >= 0 && $quantity <= 2147483647, 'Số lượng không hợp lệ.', 422);
        Money::amount($cost);
        Domain::require(bccomp(bcmul((string) $quantity, (string) $cost, 0), '999999999999999', 0) <= 0, 'Giá trị dòng vượt giới hạn.', 422);
        DB::transaction(function () use ($id, $product, $quantity, $cost, $actor) {
            $receipt = Domain::row('phieu_nhap', 'ma_phieu_nhap', $id, true);
            Domain::require($receipt->trang_thai === 'draft', 'Phiếu đã xác nhận không được sửa.');
            Domain::row('san_pham', 'ma_san_pham', $product);
            $before = DB::one('SELECT * FROM chi_tiet_phieu_nhap WHERE ma_phieu_nhap = ? AND ma_san_pham = ? LIMIT '.(1), [$id, $product]);
            if ($quantity === 0) {
                DB::execute('DELETE FROM chi_tiet_phieu_nhap WHERE ma_phieu_nhap = ? AND ma_san_pham = ?', [$id, $product]);
            } elseif ($before) {
                Domain::update('chi_tiet_phieu_nhap', 'ma_chi_tiet_phieu_nhap', $before->ma_chi_tiet_phieu_nhap, ['so_luong' => $quantity, 'gia_nhap' => $cost]);
            } else {
                Domain::insert('chi_tiet_phieu_nhap', ['ma_phieu_nhap' => $id, 'ma_san_pham' => $product, 'so_luong' => $quantity, 'gia_nhap' => $cost]);
            }
            Domain::audit($actor, 'receipt.line', 'phieu_nhap', $id, $before, ['ma_san_pham' => $product, 'so_luong' => $quantity, 'gia_nhap' => $cost]);
        }, 3);
    }

    public function confirm(int $id, $actor): void
    {
        Domain::role($actor, ['quan_ly']);
        DB::transaction(function () use ($id, $actor) {
            $receipt = Domain::row('phieu_nhap', 'ma_phieu_nhap', $id, true);
            if ($receipt->trang_thai === 'confirmed') {
                return;
            }
            Domain::require($receipt->trang_thai === 'draft', 'Trạng thái phiếu không hợp lệ.');
            $lines = DB::all('SELECT * FROM chi_tiet_phieu_nhap WHERE ma_phieu_nhap = ? ORDER BY ma_san_pham ASC', [$id]);
            Domain::require((bool) $lines, 'Phiếu nhập cần ít nhất một sản phẩm.');
            $total = '0';
            foreach ($lines as $line) {
                $total = bcadd($total, bcmul((string) $line->so_luong, (string) $line->gia_nhap, 0), 0);
            }
            Domain::require(bccomp($total, '999999999999999', 0) <= 0, 'Tổng phiếu vượt giới hạn.', 422);
            $inventory = new InventoryService();
            foreach ($lines as $line) {
                $product = Domain::row('san_pham', 'ma_san_pham', $line->ma_san_pham, true);
                $inventory->record($product, $line->so_luong, 'nhap', 'receipt:'.$line->ma_chi_tiet_phieu_nhap, 'Phiếu nhập #'.$id, $actor);
            }
            Domain::update('phieu_nhap', 'ma_phieu_nhap', $id, ['trang_thai' => 'confirmed', 'ma_nv_xac_nhan' => $actor->ma_nhan_vien, 'xac_nhan_at' => Domain::stamp(Domain::now())]);
            Domain::audit($actor, 'receipt.confirm', 'phieu_nhap', $id, $receipt, ['trang_thai' => 'confirmed', 'tong_tien' => $total]);
        }, 3);
    }
}
