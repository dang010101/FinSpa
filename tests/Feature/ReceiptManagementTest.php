<?php
namespace Tests\Feature;

use App\Services\SeedService;
use App\Services\Spa\{Domain, ReceiptService};
use App\Support\{Database as DB, ErrorNavigation, Request, Time};
use Tests\TestCase;

class ReceiptManagementTest extends TestCase
{
    private object $manager;
    private object $receptionist;
    private object $tech;
    private int $product;
    private int $product2;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow(Time::parse('2026-08-31 01:00:00', 'UTC'));
        (new SeedService())->run('TestPassword123!');
        DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager = DB::one("SELECT * FROM nhan_vien WHERE vai_tro='quan_ly' LIMIT 1");
        $this->receptionist = DB::one("SELECT * FROM nhan_vien WHERE vai_tro='le_tan' LIMIT 1");
        $this->tech = DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ktv1'");
        $products = DB::all('SELECT ma_san_pham FROM san_pham ORDER BY ma_san_pham ASC LIMIT 2');
        $this->product = (int) $products[0]->ma_san_pham;
        $this->product2 = (int) $products[1]->ma_san_pham;
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    public function test_receipt_inventory_menu_collapses_into_two_items_and_separates_pages(): void
    {
        $this->actingAs($this->manager);
        $inventoryPage = $this->get('/admin/kho')->assertOk()
            ->assertSee('id="adminInventoryMenu" class="collapse show"')
            ->assertSee('Tồn kho')
            ->assertSee('Phiếu nhập hàng')
            ->assertSee('Tồn kho và biến động')
            ->assertDontSee('href="/admin/phieu-nhap">Phiếu nhập hàng</a>');
        $this->assertStringContainsString('href="/admin/kho"', $inventoryPage->body);
        $this->assertStringContainsString('href="/admin/phieu-nhap"', $inventoryPage->body);

        $this->get('/admin/phieu-nhap')->assertOk()
            ->assertSee('id="adminInventoryMenu" class="collapse show"')
            ->assertSee('Quản lý phiếu nhập')
            ->assertSee('Theo dõi phiếu nhập hàng từ nhà cung cấp')
            ->assertSee('Tạo phiếu nhập')
            ->assertSee('Tổng phiếu nhập')
            ->assertSee('Đã xác nhận')
            ->assertSee('Nháp')
            ->assertSee('Tất cả');

        $this->post('/dang-xuat');
        $this->actingAs($this->tech);
        $this->get('/admin')->assertOk()->assertDontSee('id="adminInventoryMenu"');
        foreach (['/admin/kho', '/admin/phieu-nhap', '/admin/phieu-nhap/tao', '/admin/phieu-nhap/1', '/admin/phieu-nhap/1/sua'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
    }

    public function test_receipt_management_stats_search_filters_and_row_actions(): void
    {
        $service = new ReceiptService();
        $uniId = $service->supplier(['ten' => 'Nhà máy Uni', 'so_dien_thoai' => '0901111111'], $this->manager);
        $otherId = $service->supplier(['ten' => 'Công ty Hoa Sen', 'so_dien_thoai' => '0902222222'], $this->manager);

        $confirmedId = $service->draft($uniId, 'Đợt 1', $this->manager);
        $service->line($confirmedId, $this->product, 4, 50000, $this->manager);
        $service->confirm($confirmedId, $this->manager);

        $draftUni = $service->draft($uniId, 'Đợt 2 nháp', $this->manager);
        $service->line($draftUni, $this->product2, 2, 70000, $this->manager);

        $draftOther = $service->draft($otherId, 'Đợt Hoa Sen', $this->manager);

        $this->actingAs($this->manager);
        $all = $this->get('/admin/phieu-nhap')->assertOk()
            ->assertSee('Nhà máy Uni')
            ->assertSee('Công ty Hoa Sen')
            ->assertSee('#' . $confirmedId)
            ->assertSee('#' . $draftUni)
            ->assertSee('#' . $draftOther);

        // Confirmed row only shows Xem; draft rows show Xem, Sửa, Hủy.
        $this->assertMatchesRegularExpression('~href="/admin/phieu-nhap/' . $confirmedId . '"[^>]*>Xem</a>\s*</div>~', $all->body);
        $this->assertStringNotContainsString('/admin/phieu-nhap/' . $confirmedId . '/sua', $all->body);
        $this->assertStringNotContainsString('/admin/phieu-nhap/cancel/' . $confirmedId, $all->body);
        $this->assertStringContainsString('/admin/phieu-nhap/' . $draftUni . '/sua', $all->body);
        $this->assertStringContainsString('/admin/phieu-nhap/cancel/' . $draftUni, $all->body);

        $this->get('/admin/phieu-nhap?trang_thai=confirmed')->assertOk()
            ->assertSee('href="/admin/phieu-nhap/' . $confirmedId . '"')
            ->assertDontSee('href="/admin/phieu-nhap/' . $draftUni . '"')
            ->assertDontSee('href="/admin/phieu-nhap/' . $draftOther . '"');

        $this->get('/admin/phieu-nhap?trang_thai=draft')->assertOk()
            ->assertSee('href="/admin/phieu-nhap/' . $draftUni . '"')
            ->assertSee('href="/admin/phieu-nhap/' . $draftOther . '"')
            ->assertDontSee('href="/admin/phieu-nhap/' . $confirmedId . '"');

        $this->get('/admin/phieu-nhap?q=%23' . $draftUni)->assertOk()
            ->assertSee('href="/admin/phieu-nhap/' . $draftUni . '"')
            ->assertDontSee('href="/admin/phieu-nhap/' . $confirmedId . '"')
            ->assertDontSee('href="/admin/phieu-nhap/' . $draftOther . '"');

        $this->get('/admin/phieu-nhap?q=' . urlencode('Hoa Sen'))->assertOk()
            ->assertSee('Công ty Hoa Sen')
            ->assertDontSee('Nhà máy Uni');

        $this->get('/admin/phieu-nhap?q=NO-MATCH')->assertOk()
            ->assertSee('Chưa có phiếu nhập phù hợp.');

        $this->getJson('/admin/phieu-nhap?trang_thai=invalid')->assertStatus(422);
    }

    public function test_receipt_create_edit_cancel_permissions_and_confirmed_immutability(): void
    {
        $service = new ReceiptService();
        $sup1 = $service->supplier(['ten' => 'NCC Ban Đầu'], $this->manager);
        $sup2 = $service->supplier(['ten' => 'NCC Cập Nhật'], $this->manager);

        $this->actingAs($this->manager);
        $this->get('/admin/phieu-nhap/tao')->assertOk()
            ->assertSee('Lập phiếu nhập')
            ->assertSee('Thêm nhà cung cấp mới')
            ->assertSee('Danh sách nhà cung cấp đã lưu');

        $draftId = (int) $this->postJson('/admin/phieu-nhap/draft', [
            'ma_nha_cung_cap' => $sup1,
            'ghi_chu' => 'Ghi chú ban đầu',
        ])->assertOk()->json('data.id');

        $this->get('/admin/phieu-nhap/' . $draftId . '/sua')->assertOk()
            ->assertSee('Sửa phiếu nhập #' . $draftId)
            ->assertSee('Ghi chú ban đầu');

        $this->postJson('/admin/phieu-nhap/update/' . $draftId, [
            'ma_nha_cung_cap' => $sup2,
            'ghi_chu' => 'Ghi chú đã sửa',
        ])->assertOk();
        $updated = Domain::row('phieu_nhap', 'ma_phieu_nhap', $draftId);
        $this->assertSame($sup2, (int) $updated->ma_nha_cung_cap);
        $this->assertSame('Ghi chú đã sửa', $updated->ghi_chu);

        $this->postJson('/admin/phieu-nhap/line/' . $draftId, [
            'ma_san_pham' => $this->product,
            'so_luong' => 3,
            'gia_nhap' => 60000,
        ])->assertOk();
        $this->get('/admin/phieu-nhap/' . $draftId)->assertOk()
            ->assertSee('NCC Cập Nhật')
            ->assertSee('Ghi chú đã sửa')
            ->assertSee('180.000 ₫');

        // Receptionist can only view receipts/suppliers; cannot create, edit, cancel, or confirm receipts or suppliers.
        $this->post('/dang-xuat');
        $this->actingAs($this->receptionist);
        $this->get('/admin/phieu-nhap')->assertOk()
            ->assertDontSee('Tạo phiếu nhập')
            ->assertDontSee('/admin/phieu-nhap/' . $draftId . '/sua')
            ->assertDontSee('/admin/phieu-nhap/cancel/' . $draftId);
        $this->get('/admin/phieu-nhap/' . $draftId)->assertOk()
            ->assertSee('NCC Cập Nhật')
            ->assertDontSee('/admin/phieu-nhap/' . $draftId . '/sua')
            ->assertDontSee('/admin/phieu-nhap/cancel/' . $draftId)
            ->assertDontSee('/admin/phieu-nhap/confirm/' . $draftId);

        $this->get('/admin/phieu-nhap/tao')->assertForbidden();
        $this->get('/admin/phieu-nhap/' . $draftId . '/sua')->assertForbidden();
        $this->postJson('/admin/phieu-nhap/supplier', ['ten' => 'NCC trái quyền'])->assertForbidden();
        $this->postJson('/admin/phieu-nhap/draft', ['ma_nha_cung_cap' => $sup1])->assertForbidden();
        $this->postJson('/admin/phieu-nhap/update/' . $draftId, ['ma_nha_cung_cap' => $sup1, 'ghi_chu' => 'Lễ tân sửa'])->assertForbidden();
        $this->postJson('/admin/phieu-nhap/line/' . $draftId, ['ma_san_pham' => $this->product, 'so_luong' => 1, 'gia_nhap' => 1000])->assertForbidden();
        $this->postJson('/admin/phieu-nhap/cancel/' . $draftId)->assertForbidden();
        $this->postJson('/admin/phieu-nhap/confirm/' . $draftId)->assertForbidden();
        $this->postJson('/admin/phieu-nhap/nha-cung-cap/' . $sup1, ['ten' => 'NCC sửa trái quyền'])->assertForbidden();

        $stockBefore = (int) Domain::row('san_pham', 'ma_san_pham', $this->product)->ton_kho;
        $this->assertNotNull(DB::one('SELECT ma_phieu_nhap FROM phieu_nhap WHERE ma_phieu_nhap = ?', [$draftId]));
        $this->assertSame($sup2, (int) Domain::row('phieu_nhap', 'ma_phieu_nhap', $draftId)->ma_nha_cung_cap);

        // Manager cancels draft successfully.
        $this->post('/dang-xuat');
        $this->actingAs($this->manager);
        $this->postJson('/admin/phieu-nhap/cancel/' . $draftId)->assertOk();
        $this->assertNull(DB::one('SELECT ma_phieu_nhap FROM phieu_nhap WHERE ma_phieu_nhap = ?', [$draftId]));
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_phieu_nhap WHERE ma_phieu_nhap = ?', [$draftId]));
        $this->assertSame($stockBefore, (int) Domain::row('san_pham', 'ma_san_pham', $this->product)->ton_kho);
        $this->get('/admin/phieu-nhap/' . $draftId)->assertStatus(404);

        // Confirmed receipt cannot be edited, updated, lined, or cancelled.
        $confirmedId = $service->draft($sup1, 'Chốt nhập', $this->manager);
        $service->line($confirmedId, $this->product, 2, 45000, $this->manager);
        $service->confirm($confirmedId, $this->manager);

        $this->get('/admin/phieu-nhap/' . $confirmedId . '/sua')->assertStatus(409);
        $this->postJson('/admin/phieu-nhap/update/' . $confirmedId, ['ma_nha_cung_cap' => $sup2, 'ghi_chu' => 'Sửa sau chốt'])->assertStatus(409);
        $this->postJson('/admin/phieu-nhap/cancel/' . $confirmedId)->assertStatus(409);
        $this->postJson('/admin/phieu-nhap/line/' . $confirmedId, ['ma_san_pham' => $this->product, 'so_luong' => 1, 'gia_nhap' => 1000])->assertStatus(409);
        $this->postJson('/admin/phieu-nhap/huy/' . $confirmedId)->assertStatus(404);
        $this->assertSame('confirmed', Domain::row('phieu_nhap', 'ma_phieu_nhap', $confirmedId)->trang_thai);

        $draft2 = $service->draft($sup1, 'Kiểm tra quay lại form sửa', $this->manager);

        // Verify ErrorNavigation preserves /sua referer on draft line error and links back to detail on edit 409.
        $saved = $_SERVER;
        try {
            $_SERVER['REQUEST_URI'] = '/admin/test';
            $_SERVER['REQUEST_METHOD'] = 'POST';
            $_SERVER['HTTP_HOST'] = '127.0.0.1:8087';
            unset($_SERVER['HTTPS']);
            $_SERVER['HTTP_REFERER'] = '/admin/phieu-nhap/' . $confirmedId . '/sua';
            $r = new Request();
            $r->name = 'ops.receipt.edit';
            $r->parameters = ['id' => $confirmedId];
            $this->assertSame('/admin/phieu-nhap/' . $confirmedId, ErrorNavigation::target($r, 409, $this->manager)[0]);

            $_SERVER['HTTP_REFERER'] = '/admin/phieu-nhap/' . $draft2 . '/sua';
            $r2 = new Request();
            $r2->name = 'ops.receipt.action';
            $r2->parameters = ['action' => 'line', 'id' => $draft2];
            $this->assertSame('/admin/phieu-nhap/' . $draft2 . '/sua', ErrorNavigation::target($r2, 422, $this->manager)[0]);

            $_SERVER['HTTP_REFERER'] = '/admin/phieu-nhap/nha-cung-cap/' . $sup1;
            $r3 = new Request();
            $r3->name = 'ops.receipt.supplier.update';
            $r3->parameters = ['id' => $sup1];
            $this->assertSame('/admin/phieu-nhap/nha-cung-cap/' . $sup1, ErrorNavigation::target($r3, 422, $this->manager)[0]);
            $this->assertSame('/admin/phieu-nhap/nha-cung-cap', ErrorNavigation::target($r3, 404, $this->manager)[0]);
        } finally {
            $_SERVER = $saved;
        }
    }

    public function test_supplier_directory_detail_and_update_workflow(): void
    {
        $service = new ReceiptService();
        $supId = $service->supplier([
            'ten' => 'Nhà máy Uni',
            'so_dien_thoai' => '0901234567',
            'dia_chi' => '180 Cao Lỗ, Quận 8',
        ], $this->manager);
        $receiptId = $service->draft($supId, 'Đợt kiểm tra NCC', $this->manager);

        $this->actingAs($this->manager);
        $this->get('/admin/phieu-nhap/tao')->assertOk()
            ->assertSee('Nhà máy Uni')
            ->assertSee('0901234567')
            ->assertSee('180 Cao Lỗ, Quận 8');

        $this->get('/admin/phieu-nhap/' . $receiptId)->assertOk()
            ->assertSee('0901234567')
            ->assertSee('180 Cao Lỗ, Quận 8')
            ->assertSee('/admin/phieu-nhap/nha-cung-cap/' . $supId);

        $this->get('/admin/phieu-nhap/nha-cung-cap?q=' . urlencode('Cao Lỗ'))->assertOk()
            ->assertSee('Nhà máy Uni')
            ->assertSee('0901234567');

        $this->get('/admin/phieu-nhap/nha-cung-cap/' . $supId)->assertOk()
            ->assertSee('Nhà máy Uni')
            ->assertSee('0901234567')
            ->assertSee('180 Cao Lỗ, Quận 8')
            ->assertSee('#' . $receiptId)
            ->assertSee('Cập nhật thông tin nhà cung cấp');

        $this->postJson('/admin/phieu-nhap/nha-cung-cap/' . $supId, [
            'ten' => 'Nhà máy Uni VN',
            'so_dien_thoai' => '0909888777',
            'dia_chi' => '200 Nguyễn Trãi, Quận 5',
            'dang_hoat_dong' => '1',
        ])->assertOk();

        $updated = Domain::row('nha_cung_cap', 'ma_nha_cung_cap', $supId);
        $this->assertSame('Nhà máy Uni VN', $updated->ten);
        $this->assertSame('0909888777', $updated->so_dien_thoai);
        $this->assertSame('200 Nguyễn Trãi, Quận 5', $updated->dia_chi);

        $this->post('/dang-xuat');
        $this->actingAs($this->receptionist);
        $this->get('/admin/phieu-nhap/nha-cung-cap')->assertOk()
            ->assertSee('Nhà máy Uni VN')
            ->assertSee('0909888777')
            ->assertDontSee('Thêm nhà cung cấp mới')
            ->assertDontSee('Tạo phiếu nhập');
        $this->get('/admin/phieu-nhap/nha-cung-cap/' . $supId)->assertOk()
            ->assertSee('200 Nguyễn Trãi, Quận 5')
            ->assertDontSee('Cập nhật thông tin nhà cung cấp');
    }
}
