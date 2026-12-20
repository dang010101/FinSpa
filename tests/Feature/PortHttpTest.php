<?php

namespace Tests\Feature;

use App\Services\Spa\BookingService;
use App\Services\Spa\Domain;
use App\Support\Database as DB;
use App\Support\Time;
use Tests\TestCase;
use Tests\TestResponse;
use Tests\TestServices;

class PortHttpTest extends TestCase
{
    protected object $manager;

    protected object $legacyAccountant;

    protected object $tech;

    protected int $customer;

    protected int $service;

    protected int $shift;

    protected int $product;

    protected int $package;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow(Time::parse('2026-08-31 01:00:00', 'UTC')); // Monday 08:00 VN.
        $this->manager = $this->employee('port_manager', '0900000001', 'quan_ly');
        $this->legacyAccountant = $this->employee('port_accountant', '0900000002', 'ke_toan');
        $this->tech = $this->employee('port_tech', '0900000004', 'ky_thuat');
        $this->customer = Domain::customer('Khách HTTP', '0900000010')->ma_khach_hang;
        $category = Domain::insert('danh_muc_dich_vu', ['ten' => 'Da HTTP', 'dang_hoat_dong' => 1]);
        $this->service = Domain::insert('dich_vu', ['ma_danh_muc_dich_vu' => $category, 'ma_hien_thi' => 'PORT01', 'ten' => 'Chăm sóc da HTTP', 'gia_ban' => 200000, 'thoi_luong_phut' => 45, 'khoang_cach_ngay' => 0, 'dang_hoat_dong' => 1]);
        Domain::insert('gio_hoat_dong', ['khoa_ngay' => 'MON', 'dong_cua' => 0, 'khung_gio' => json_encode([['tu' => '08:00', 'den' => '12:00'], ['tu' => '13:00', 'den' => '17:00']])]);
        $template = Domain::insert('ca_lam_viec', ['ten' => 'Sáng HTTP', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'dang_hoat_dong' => 1]);
        $this->shift = Domain::insert('lich_lam_viec', ['ma_nhan_vien' => $this->tech->ma_nhan_vien, 'ma_ca_lam_viec' => $template, 'ngay_lam_viec' => '2026-08-31', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'trang_thai' => 'working']);
        $productCategory = Domain::insert('danh_muc_san_pham', ['ten' => 'Kho HTTP', 'dang_hoat_dong' => 1]);
        $this->product = Domain::insert('san_pham', ['ma_danh_muc_san_pham' => $productCategory, 'ma_hien_thi' => 'PORTP01', 'ten' => 'Sữa rửa mặt HTTP', 'don_vi_tinh' => 'Chai', 'gia_ban' => 100000, 'ton_kho' => 50, 'dang_ban' => 1]);
        $this->package = Domain::insert('loai_the', ['ma_goi' => 'PORT-V1', 'ten' => 'Thẻ HTTP', 'hinh_thuc' => 'chuyen_biet', 'phien_ban' => 1, 'gia_ban' => 1600000, 'thoi_han_thang' => 6, 'dang_ban' => 1]);
        Domain::insert('chi_tiet_loai_the', ['ma_loai_the' => $this->package, 'ma_dich_vu' => $this->service, 'so_buoi' => 10, 'gia_le_tham_chieu' => 200000]);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    private function employee(string $login, string $phone, string $role): object
    {
        $id = Domain::insert('nhan_vien', ['ho_ten' => $login, 'so_dien_thoai' => $phone, 'ten_dang_nhap' => $login, 'mat_khau' => password_hash('TestPassword123!', PASSWORD_BCRYPT), 'vai_tro' => $role, 'trang_thai' => 'active', 'buoc_doi_mat_khau' => 0]);

        return Domain::row('nhan_vien', 'ma_nhan_vien', $id);
    }

    private function rendered(TestResponse $response): void
    {
        $response->assertOk();
        $this->assertStringContainsString('text/html', $response->headers['content-type'] ?? '');
    }

    public function test_receptionist_login_succeeds_and_inactive_or_unknown_role_invalidates_session(): void
    {
        $receptionist = $this->employee('port_reception', '0900000003', 'le_tan');
        $this->post('/dang-nhap', ['ten_dang_nhap' => $receptionist->ten_dang_nhap, 'password' => 'TestPassword123!'])
            ->assertRedirect('/admin');
        $this->getJson('/admin')->assertOk();
        foreach (['/admin/lich-hen', '/admin/khach-hang', '/admin/hoa-don', '/admin/bao-cao', '/admin/phieu-nhap'] as $path) {
            $this->getJson($path)->assertOk();
        }

        Domain::update('nhan_vien', 'ma_nhan_vien', $receptionist->ma_nhan_vien, ['vai_tro' => 'ke_toan']);
        $this->getJson('/admin')->assertOk();
        $this->assertTrue(\App\Support\Auth::canAccessWeb(Domain::row('nhan_vien', 'ma_nhan_vien', $receptionist->ma_nhan_vien)));

        Domain::update('nhan_vien', 'ma_nhan_vien', $receptionist->ma_nhan_vien, ['trang_thai' => 'inactive']);
        $this->getJson('/admin')->assertUnauthorized();

        Domain::update('nhan_vien', 'ma_nhan_vien', $receptionist->ma_nhan_vien, ['trang_thai' => 'active']);
        $this->actingAs($receptionist);
        $this->getJson('/admin')->assertOk();
        $this->assertFalse(\App\Support\Auth::canAccessWeb((object) ['trang_thai' => 'active', 'vai_tro' => 'khong_ro']));
    }

    public function test_manager_receipt_flow_and_legacy_accountant_forbidden_confirm(): void
    {
        $this->actingAs($this->manager);
        $this->postJson('/admin/phieu-nhap/supplier', ['ten' => 'Nhà cung cấp HTTP', 'so_dien_thoai' => '0900000100'])->assertOk();
        $supplier = (int) DB::scalar('SELECT MAX(ma_nha_cung_cap) FROM nha_cung_cap');
        $draft = $this->postJson('/admin/phieu-nhap/draft', ['ma_nha_cung_cap' => $supplier, 'ghi_chu' => 'Nhập HTTP'])->assertOk()->json('data.id');
        $this->postJson('/admin/phieu-nhap/line/'.$draft, ['ma_san_pham' => $this->product, 'so_luong' => 5, 'gia_nhap' => 40000])->assertOk();
        $this->assertSame(50, (int) Domain::row('san_pham', 'ma_san_pham', $this->product)->ton_kho);
        $this->rendered($this->get('/admin/phieu-nhap'));

        $this->postJson('/admin/phieu-nhap/confirm/'.$draft)->assertOk();
        $this->postJson('/admin/phieu-nhap/confirm/'.$draft)->assertOk();
        $this->assertSame('confirmed', Domain::row('phieu_nhap', 'ma_phieu_nhap', $draft)->trang_thai);
        $this->assertSame(55, (int) Domain::row('san_pham', 'ma_san_pham', $this->product)->ton_kho);
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM bien_dong_kho WHERE ma_san_pham=? AND loai='nhap'", [$this->product]));
        $this->rendered($this->get('/admin/phieu-nhap/'.$draft));

        $second = $this->postJson('/admin/phieu-nhap/draft', ['ma_nha_cung_cap' => $supplier])->assertOk()->json('data.id');
        $this->actingAs($this->legacyAccountant);
        $this->getJson('/admin')->assertOk();
        $this->getJson('/admin/phieu-nhap')->assertOk();
        $this->postJson('/admin/phieu-nhap/confirm/'.$second)->assertForbidden();
        $this->assertSame('draft', Domain::row('phieu_nhap', 'ma_phieu_nhap', $second)->trang_thai);
        $this->assertSame(55, (int) Domain::row('san_pham', 'ma_san_pham', $this->product)->ton_kho);
    }

    public function test_public_lookup_routes_return_not_found_and_admin_search_keeps_code(): void
    {
        $booking = TestServices::get(BookingService::class);
        $first = $booking->create(['ho_ten' => 'Khách giữ mã', 'so_dien_thoai' => '0900000020', 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 10:15']);
        $code = Domain::row('lich_hen', 'ma_lich_hen', $first)->ma_tra_cuu;
        $pair = ['so_dien_thoai' => '0900000020', 'ma_tra_cuu' => $code];

        $this->get('/tra-cuu-lich')->assertNotFound();
        $this->getJson('/tra-cuu-lich')->assertNotFound();
        $this->post('/tra-cuu-lich', $pair)->assertNotFound();
        $this->postJson('/tra-cuu-lich', $pair)->assertNotFound();
        $this->post('/tra-cuu-lich/huy', $pair)->assertNotFound();
        $this->postJson('/tra-cuu-lich/huy', $pair)->assertNotFound();
        $this->assertSame('pending', Domain::row('lich_hen', 'ma_lich_hen', $first)->trang_thai);

        $this->actingAs($this->manager);
        $this->get('/admin/lich-hen?q='.urlencode($code))
            ->assertOk()
            ->assertSee($code)
            ->assertSee('Khách giữ mã');
    }

    public function test_package_consultation_prefix_and_invalid_package(): void
    {
        $created = $this->postJson('/dat-lich', [
            'ho_ten' => 'Khách gói',
            'so_dien_thoai' => '0900000030',
            'ma_dich_vu' => $this->service,
            'bat_dau_at' => '2026-08-31 10:15',
            'ghi_chu' => 'Khách hỏi thêm',
            'ma_goi_tu_van' => $this->package,
        ])->assertCreated();
        $booking = DB::one('SELECT * FROM lich_hen WHERE ma_tra_cuu=?', [$created->json('data.ma_tra_cuu')]);
        $this->assertSame("Yêu cầu tư vấn gói Thẻ HTTP (PORT-V1).\nKhách hỏi thêm", $booking->ghi_chu);

        $this->postJson('/dat-lich', [
            'ho_ten' => 'Khách gói lỗi',
            'so_dien_thoai' => '0900000031',
            'ma_dich_vu' => $this->service,
            'bat_dau_at' => '2026-08-31 10:15',
            'ma_goi_tu_van' => 999999,
        ])->assertUnprocessable()->assertJsonValidationErrors('ma_goi_tu_van');
        $this->assertSame(0, (int) DB::scalar("SELECT COUNT(*) FROM khach_hang WHERE so_dien_thoai='0900000031'"));
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM lich_hen'));
    }

    public function test_invoice_draft_delete_and_request_void_routes(): void
    {
        $this->actingAs($this->manager);
        $draft = $this->postJson('/admin/hoa-don', ['ma_khach_hang' => $this->customer])->assertOk()->json('data.id');
        $this->postJson('/admin/hoa-don/'.$draft.'/xoa-nhap')->assertOk();
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM hoa_don WHERE ma_hoa_don=?', [$draft]));

        $invoice = $this->postJson('/admin/hoa-don', ['ma_khach_hang' => $this->customer])->assertOk()->json('data.id');
        $this->postJson('/admin/hoa-don/'.$invoice.'/dong', ['loai' => 'mua_the', 'tham_chieu' => $this->package, 'so_luong' => 1])->assertOk();
        $this->postJson('/admin/hoa-don/'.$invoice.'/thanh-toan', ['revision'=>\App\Controllers\Services::checkout()->revision($invoice),'phuong_thuc' => 'tien_mat', 'idempotency_key' => uuid(), 'xac_nhan' => 1])->assertOk();
        $this->assertSame('paid', Domain::row('hoa_don', 'ma_hoa_don', $invoice)->trang_thai);

        $this->postJson('/admin/hoa-don/'.$invoice.'/yeu-cau-huy', ['ly_do' => 'Khách đổi ý không mua nữa'])->assertOk();
        $row = Domain::row('hoa_don', 'ma_hoa_don', $invoice);
        $this->assertNotNull($row->yeu_cau_huy_at);
        $this->assertSame('Khách đổi ý không mua nữa', $row->ly_do_yeu_cau_huy);

        $this->postJson('/admin/hoa-don/'.$invoice.'/xoa-nhap')->assertStatus(409);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM hoa_don WHERE ma_hoa_don=?', [$invoice]));
    }

    public function test_booking_invoice_report_and_catalog_forms_render(): void
    {
        $this->actingAs($this->manager);
        $this->rendered($this->get('/admin/lich-hen/tao'));
        $this->rendered($this->get('/admin/hoa-don'));
        $invoice = $this->postJson('/admin/hoa-don', ['ma_khach_hang' => $this->customer])->assertOk()->json('data.id');
        $this->rendered($this->get('/admin/hoa-don/'.$invoice));
        $this->rendered($this->get('/admin/bao-cao'));
        $this->rendered($this->get('/admin/dich-vu/tao'));
        $this->rendered($this->get('/admin/dich-vu/'.$this->service.'/sua'));
    }

    public function test_public_navbar_and_booking_pages_do_not_expose_lookup_links(): void
    {
        $home = $this->get('/')->assertOk();
        $this->assertMatchesRegularExpression(
            '/<div class="collapse navbar-collapse" id="publicNav">.*?<a class="nav-link\s*" href="[^"]*\/dat-lich">Đặt lịch<\/a>\s*<\/li>\s*<li class="nav-item[^"]*">\s*<a class="btn btn-primary[^"]*" href="[^"]*\/dat-lich">Đặt lịch ngay<\/a>/s',
            $home->body
        );
        $home->assertDontSee('/tra-cuu-lich')->assertDontSee('>Tra cứu<');

        $this->get('/dat-lich')
            ->assertOk()
            ->assertDontSee('/tra-cuu-lich')
            ->assertDontSee('Đã đặt lịch trước đó?')
            ->assertDontSee('tra cứu hoặc hủy lịch hẹn');

        $this->get('/dat-lich/thanh-cong/ABCD2345')
            ->assertOk()
            ->assertSee('Mã lịch hẹn của bạn')
            ->assertSee('ABCD2345')
            ->assertSee('mang theo mã lịch hẹn')
            ->assertDontSee('/tra-cuu-lich')
            ->assertDontSee('Mã tra cứu của bạn')
            ->assertDontSee('Tra cứu hoặc hủy lịch')
            ->assertDontSee('dùng tra cứu và hủy toàn bộ lượt đặt');
    }
}
