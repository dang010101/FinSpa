<?php

namespace Tests\Feature;

use App\Services\Spa\AvailabilityService;
use App\Services\Spa\BookingGuard;
use App\Services\Spa\BookingService;
use App\Services\Spa\CardService;
use App\Services\Spa\CheckoutService;
use App\Services\Spa\Domain;
use App\Services\Spa\InventoryService;
use App\Services\Spa\InvoiceVoidService;
use App\Services\Spa\ReceiptService;
use App\Support\Time;

use App\Support\Database as DB;
use Tests\TestServices;

use App\Support\HttpException;
use Tests\TestCase;

class AuditComplianceTest extends TestCase
{


    protected object $manager;

    protected object $tech;

    protected int $customer;

    protected int $service;

    protected int $shift;

    protected int $package;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow(Time::parse('2026-08-31 01:00:00', 'UTC')); // Monday 08:00 VN.
        $this->manager = $this->employee('quan_ly', '0900000001', 'manager');
        $this->tech = $this->employee('ky_thuat', '0900000002', 'tech');
        $this->customer = Domain::customer('Khách thử', '0900000010')->ma_khach_hang;
        $cat = Domain::insert('danh_muc_dich_vu', ['ten' => 'Da', 'dang_hoat_dong' => 1]);
        $this->service = Domain::insert('dich_vu', ['ma_danh_muc_dich_vu' => $cat, 'ma_hien_thi' => 'TEST01', 'ten' => 'Chăm sóc da', 'gia_ban' => 200000, 'thoi_luong_phut' => 45, 'khoang_cach_ngay' => 0, 'dang_hoat_dong' => 1]);
        Domain::insert('gio_hoat_dong', ['khoa_ngay' => 'MON', 'dong_cua' => 0, 'khung_gio' => json_encode([['tu' => '08:00', 'den' => '12:00'], ['tu' => '13:00', 'den' => '17:00'], ['tu' => '18:00', 'den' => '22:00']])]);
        $template = Domain::insert('ca_lam_viec', ['ten' => 'Sáng', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'dang_hoat_dong' => 1]);
        $this->shift = Domain::insert('lich_lam_viec', ['ma_nhan_vien' => $this->tech->ma_nhan_vien, 'ma_ca_lam_viec' => $template, 'ngay_lam_viec' => '2026-08-31', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'trang_thai' => 'working']);
        $this->package = Domain::insert('loai_the', ['ma_goi' => 'TEST-V1', 'ten' => 'Thẻ thử', 'hinh_thuc' => 'chuyen_biet', 'phien_ban' => 1, 'gia_ban' => 1600000, 'thoi_han_thang' => 6, 'dang_ban' => 1]);
        Domain::insert('chi_tiet_loai_the', ['ma_loai_the' => $this->package, 'ma_dich_vu' => $this->service, 'so_buoi' => 10, 'gia_le_tham_chieu' => 200000]);
    }

    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    protected function employee(string $role, string $phone, string $login): object
    {
        $id = Domain::insert('nhan_vien', ['ho_ten' => $login, 'so_dien_thoai' => $phone, 'ten_dang_nhap' => $login, 'mat_khau' => password_hash('TestPassword123!',PASSWORD_BCRYPT), 'vai_tro' => $role, 'trang_thai' => 'active', 'buoc_doi_mat_khau' => 0]);

        return Domain::row('nhan_vien', 'ma_nhan_vien', $id);
    }

    protected function booking(string $time = '09:00', ?int $detail = null, string $phone = '0900000010'): int
    {
        return TestServices::get(BookingService::class)->create(['ho_ten' => 'Khách thử', 'so_dien_thoai' => $phone, 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 '.$time, 'ma_lich_lam_viec' => $this->shift, 'ma_chi_tiet_the' => $detail], $this->manager);
    }

    protected function card(): object
    {
        $checkout = TestServices::get(CheckoutService::class);
        $id = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($id, 'mua_the', $this->package, 1, $this->manager);
        $checkout->pay($id, 'tien_mat', (string) uuid(), true, $this->manager);

        return DB::one('SELECT * FROM the_lieu_trinh WHERE ma_chi_tiet_hoa_don IN (SELECT ma_chi_tiet_hoa_don FROM chi_tiet_hoa_don WHERE ma_hoa_don=?)',[$id]);
    }

    protected function detail(object $card): int
    {
        return DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh=? LIMIT 1',[$card->ma_the_lieu_trinh]);
    }

    protected function conflict(callable $fn, int $status = 409): void
    {
        try {
            $fn();
            $this->fail('Expected a rejected operation.');
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatusCode(), $e->getMessage());
        }
    }

    protected function complete(int $id): void
    {
        Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
        $s = TestServices::get(BookingService::class);
        $s->transition($id, 'check-in', $this->manager);
        $s->transition($id, 'bat-dau', $this->tech);
        Time::setTestNow(Time::parse('2026-08-31 02:45:00', 'UTC'));
        $s->transition($id, 'hoan-thanh', $this->tech);
    }

    public function test_booking_cooldown_quota_and_next_day_lock_persist(): void
    {
        $guard = TestServices::get(BookingGuard::class);
        $guard->attempt('0900000010', '127.0.0.1');
        $this->conflict(fn () => $guard->attempt('0900000011', '127.0.0.1'), 429);
        $this->conflict(fn () => $guard->attempt('+84 900 000 010', '127.0.0.2'), 429);
        for ($i = 1; $i < 10; $i++) {
            Time::setTestNow(Time::now('UTC')->addMinute());
            $guard->attempt('0900000010', null);
        }
        Time::setTestNow(Time::now('UTC')->addMinute());
        $this->conflict(fn () => $guard->attempt('0900000010', null), 429);
        Time::setTestNow(Time::now('UTC')->addHours(23));
        $this->conflict(fn () => $guard->attempt('0900000010', null), 429);
        Time::setTestNow(Time::now('UTC')->addHour());
        $guard->attempt('0900000010', null);
    }

    private function online(): int
    {
        return TestServices::get(BookingService::class)->create(['ho_ten' => 'Khách', 'so_dien_thoai' => '0900000010', 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 10:15']);
    }

    public function test_online_confirmation_needs_no_phone_verification_and_legacy_contact_spacing_is_enforced(): void
    {
        $s = TestServices::get(BookingService::class);
        $id = $this->online();
        $s->confirm($id, $this->shift, null, $this->manager);
        $this->assertNull(Domain::row('lich_hen', 'ma_lich_hen', $id)->xac_minh_at);
        $this->assertSame(0, (int)DB::scalar('SELECT COUNT(*) FROM lich_su_lien_he WHERE ma_lich_hen=?',[$id]));
        $s->contact($id, 'khong_nghe_may', 'Lần một', $this->manager);
        $this->conflict(fn () => $s->contact($id, 'khach_xac_nhan', null, $this->manager));
        Time::setTestNow(Time::now('UTC')->addHours(2));
        $s->contact($id, 'khach_xac_nhan', 'Khách đồng ý', $this->manager);
        $s->confirm($id, $this->shift, null, $this->manager);
        $this->assertSame(2, (int)DB::scalar('SELECT COUNT(*) FROM lich_su_lien_he WHERE ma_lich_hen=?',[$id]));
        $this->assertSame('confirmed', Domain::row('lich_hen', 'ma_lich_hen', $id)->trang_thai);
    }

    public function test_legacy_confirmed_online_booking_can_record_genuine_verification(): void
    {
        $id = $this->booking('10:15');
        Domain::update('lich_hen', 'ma_lich_hen', $id, ['nguon' => 'online']);
        $s = TestServices::get(BookingService::class);
        $s->confirm($id, $this->shift, null, $this->manager);
        $this->assertNull(Domain::row('lich_hen', 'ma_lich_hen', $id)->xac_minh_at);
        $this->assertSame(0, (int)DB::scalar('SELECT COUNT(*) FROM lich_su_lien_he WHERE ma_lich_hen=?',[$id]));
        $s->contact($id, 'khach_xac_nhan', 'Xác minh lại lịch cũ', $this->manager);
        $s->confirm($id, $this->shift, null, $this->manager);
        $this->assertNotNull(Domain::row('lich_hen', 'ma_lich_hen', $id)->xac_minh_at);
        $this->assertSame(1, (int)DB::scalar('SELECT COUNT(*) FROM lich_su_lien_he WHERE ma_lich_hen=?',[$id]));
    }

    public function test_online_confirmation_without_phone_keeps_http_roles_csrf_and_shift_validation(): void
    {
        $id = $this->online();
        $url = '/admin/lich-hen/'.$id;
        $payload = ['ma_lich_lam_viec'=>$this->shift];
        $this->postJson($url.'/xac-nhan', $payload)->assertUnauthorized();
        $this->actingAs($this->tech);
        $this->postJson($url.'/xac-nhan', $payload)->assertForbidden();
        $this->actingAs($this->manager);
        $this->get($url)->assertOk()->assertSee('id="confirm-shift"')->assertSee('Xác nhận lịch')
            ->assertDontSee('Xác minh qua điện thoại')->assertDontSee('contact-result')->assertDontSee('Gọi khách và ghi nhận');
        $before = (array) Domain::row('lich_hen','ma_lich_hen',$id);
        Domain::update('lich_lam_viec','ma_lich_lam_viec',$this->shift,['trang_thai'=>'off']);
        $this->postJson($url.'/xac-nhan', $payload)->assertStatus(409);
        $this->assertSame($before, (array) Domain::row('lich_hen','ma_lich_hen',$id));
        Domain::update('lich_lam_viec','ma_lich_lam_viec',$this->shift,['trang_thai'=>'working']);
        $accountant = $this->employee('ke_toan','0900000003','accountant');
        $this->actingAs($accountant);
        $this->omitCsrf = true;
        $this->postJson($url.'/xac-nhan', $payload)->assertStatus(419);
        $this->omitCsrf = false;
        $this->post($url.'/xac-nhan', $payload)->assertRedirect($url);
        $appointment = Domain::row('lich_hen','ma_lich_hen',$id);
        $this->assertSame('confirmed',$appointment->trang_thai);
        $this->assertSame($accountant->ma_nhan_vien,$appointment->ma_nv_phan_cong);
        $this->assertNull($appointment->xac_minh_at);
        $this->assertNull($appointment->ma_nv_xac_minh);
        $this->assertSame(0,(int) DB::scalar('SELECT COUNT(*) FROM lich_su_lien_he WHERE ma_lich_hen=?',[$id]));
        $this->get($url)->assertOk()->assertSee('Lưu đổi lịch')->assertDontSee('Xác minh qua điện thoại');
        $this->postJson($url.'/doi-lich', $payload+['bat_dau_at'=>'2026-08-31 10:30'])->assertOk();
    }

    public function test_online_confirmation_without_phone_still_rejects_expired_pending(): void
    {
        $id = $this->online();
        $appointment = Domain::row('lich_hen','ma_lich_hen',$id);
        Time::setTestNow(Time::parse($appointment->cho_xac_nhan_den,'UTC'));
        $this->actingAs($this->manager);
        $this->get('/admin/lich-hen/'.$id)->assertOk()->assertSee('Hạn xác nhận đã qua')
            ->assertDontSee('id="confirm-shift"')->assertDontSee('Xác minh qua điện thoại');
        $this->postJson('/admin/lich-hen/'.$id.'/xac-nhan',['ma_lich_lam_viec'=>$this->shift])->assertStatus(409);
        $this->assertSame((array)$appointment,(array)Domain::row('lich_hen','ma_lich_hen',$id));
        $this->assertSame(0,(int) DB::scalar('SELECT COUNT(*) FROM lich_su_lien_he'));
    }

    public function test_denied_legacy_confirmed_booking_releases_card_hold(): void
    {
        $detail = $this->detail($this->card());
        $id = $this->booking('10:15', $detail);
        Domain::update('lich_hen', 'ma_lich_hen', $id, ['nguon' => 'online']);
        TestServices::get(BookingService::class)->contact($id, 'khach_phu_nhan', 'Khách phủ nhận lịch cũ', $this->manager);
        $this->assertSame('cancelled', Domain::row('lich_hen', 'ma_lich_hen', $id)->trang_thai);
        $this->assertSame('released', DB::scalar('SELECT trang_thai FROM lich_su_dung_the WHERE ma_lich_hen=? LIMIT 1',[$id]));
        $this->assertSame(10, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $detail)->so_luot_con_lai);
    }

    public function test_two_false_bookings_ban_online_but_allow_counter(): void
    {
        $s = TestServices::get(BookingService::class);
        $s->contact($this->online(), 'khach_phu_nhan', null, $this->manager);
        Time::setTestNow(Time::now('UTC')->addMinute());
        $s->contact($this->online(), 'so_sai', null, $this->manager);
        Time::setTestNow(Time::now('UTC')->addMinute());
        $this->conflict(fn () => $this->online(), 429);
        $this->assertSame(Domain::stamp(Time::now('UTC')->subMinute()->addDays(90)), Domain::row('khach_hang', 'ma_khach_hang', $this->customer)->chan_online_den_at);
        $this->assertGreaterThan(0, $this->booking('10:15'));
    }

    public function test_lookup_locks_after_six_wrong_codes_and_recovers(): void
    {
        $id = $this->online();
        $guard = TestServices::get(BookingGuard::class);
        for ($i = 0; $i < 5; $i++) {
            $this->conflict(fn () => $guard->lookup('0900000010', 'BADCODE1'), 404);
        }
        $this->conflict(fn () => $guard->lookup('0900000010', 'BADCODE1'), 429);
        $code = Domain::row('lich_hen', 'ma_lich_hen', $id)->ma_tra_cuu;
        $this->assertMatchesRegularExpression('/^[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{8}$/D', $code);
        $this->conflict(fn () => $guard->lookup('0900000010', $code), 429);
        Time::setTestNow(Time::now('UTC')->addMinutes(30));
        $this->assertSame($id, $guard->lookup('+84 900 000 010', $code));
    }

    public function test_completed_inactive_service_and_approved_stopped_fee_can_be_billed(): void
    {
        $id = $this->booking();
        $this->complete($id);
        Domain::update('dich_vu', 'ma_dich_vu', $this->service, ['dang_hoat_dong' => 0]);
        $s = TestServices::get(CheckoutService::class);
        $invoice = $s->draft($this->customer, $this->manager);
        $s->addLine($invoice, 'dich_vu', $id, 1, $this->manager);
        $s->pay($invoice, 'tien_mat', (string) uuid(), true, $this->manager);
        $this->assertSame('paid', Domain::row('hoa_don', 'ma_hoa_don', $invoice)->trang_thai);
        Domain::update('dich_vu', 'ma_dich_vu', $this->service, ['dang_hoat_dong' => 1]);
        $id2 = $this->booking('10:15');
        Time::setTestNow(Domain::local('2026-08-31 10:15'));
        $b = TestServices::get(BookingService::class);
        $b->transition($id2, 'check-in', $this->manager);
        $b->transition($id2, 'bat-dau', $this->tech);
        $b->transition($id2, 'huy', $this->manager, 'Khách yêu cầu dừng dịch vụ');
        $draft = $s->draft($this->customer, $this->manager);
        $this->conflict(fn () => $s->addLine($draft, 'dich_vu', $id2, 1, $this->manager));
        $b->approveStoppedFee($id2, 50000, 'Thống nhất phí phần đã làm', $this->manager);
        $s->addLine($draft, 'dich_vu', $id2, 1, $this->manager);
        $s->pay($draft, 'tien_mat', (string) uuid(), true, $this->manager);
        $this->assertSame(50000, (int) Domain::row('hoa_don', 'ma_hoa_don', $draft)->tong_thanh_toan);
    }

    public function test_promotion_scope_minimum_cap_quota_and_snapshots(): void
    {
        $id = $this->booking();
        $this->complete($id);
        $promo = Domain::insert('khuyen_mai', ['ma_ap_dung' => 'AUDIT50', 'ten' => 'Giảm thử', 'phan_tram_giam' => 50, 'bat_dau_at' => '2026-01-01', 'ket_thuc_at' => '2027-01-01', 'dang_ap_dung' => 1, 'don_toi_thieu' => 100000, 'giam_toi_da' => 30000, 'pham_vi' => 'dich_vu', 'gioi_han_luot' => 1]);
        $s = TestServices::get(CheckoutService::class);
        $invoice = $s->draft($this->customer, $this->manager, $promo);
        $s->addLine($invoice, 'dich_vu', $id, 1, $this->manager);
        $s->addLine($invoice, 'mua_the', $this->package, 1, $this->manager);
        $s->pay($invoice, 'tien_mat', (string) uuid(), true, $this->manager);
        $row = Domain::row('hoa_don', 'ma_hoa_don', $invoice);
        $this->assertSame(30000, (int) $row->tong_tien_giam);
        $this->assertSame('AUDIT50', $row->ma_khuyen_mai_snapshot);
        $this->assertSame(0, (int) DB::scalar("SELECT tien_giam FROM chi_tiet_hoa_don WHERE ma_hoa_don=? AND loai='mua_the'",[$invoice]));
        $this->assertSame(0, (int) Domain::row('khuyen_mai', 'ma_khuyen_mai', $promo)->dang_ap_dung);
        $this->assertSame(1, (int) Domain::row('khuyen_mai', 'ma_khuyen_mai', $promo)->so_luot_da_dung);
    }

    public function test_void_seven_day_boundary_and_draft_deletion(): void
    {
        $card = $this->card();
        $line = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $card->ma_chi_tiet_hoa_don);
        $key = (string) uuid();
        Time::setTestNow(Time::now('UTC')->addDays(7));
        TestServices::get(InvoiceVoidService::class)->void($line->ma_hoa_don, 'Sai chứng từ cần hủy', 'tien_mat', $key, true, true, $this->manager);
        Time::setTestNow(Time::now('UTC')->addDay());
        TestServices::get(InvoiceVoidService::class)->void($line->ma_hoa_don, 'Sai chứng từ cần hủy', 'tien_mat', $key, true, true, $this->manager);
        $s = TestServices::get(CheckoutService::class);
        $draft = $s->draft($this->customer, $this->manager);
        $s->addLine($draft, 'mua_the', $this->package, 1, $this->manager);
        $s->deleteDraft($draft, $this->manager);
        $this->assertFalse((bool)DB::scalar('SELECT 1 FROM hoa_don WHERE ma_hoa_don=? LIMIT 1',[$draft]));
        $this->assertFalse((bool)DB::scalar('SELECT 1 FROM chi_tiet_hoa_don WHERE ma_hoa_don=? LIMIT 1',[$draft]));
    }

    public function test_capacity_counts_peak_concurrency_and_half_open_boundary(): void
    {
        $start = Domain::local('2026-08-31 09:00');
        for ($i = 0; $i < 5; $i++) {
            Domain::insert('lich_hen', ['ma_tra_cuu' => Domain::bookingCode(), 'ma_khach_hang' => $this->customer, 'ma_dich_vu' => $this->service, 'ma_lich_lam_viec' => $this->shift, 'ma_nv_phan_cong' => $this->manager->ma_nhan_vien, 'nguon' => 'tai_quay', 'trang_thai' => 'confirmed', 'cach_thanh_toan' => 'tien', 'bat_dau_at' => Domain::stamp($start), 'ket_thuc_giu_cho_at' => Domain::stamp($start->addMinutes(65)), 'thoi_luong_phut' => 45]);
        }
        $s = TestServices::get(AvailabilityService::class);
        $this->assertFalse($s->capacity($start, $start->addMinutes(65)));
        $this->assertTrue($s->capacity($start->addMinutes(65), $start->addMinutes(130)));
    }

    public function test_receipt_confirmation_is_atomic_idempotent_and_immutable(): void
    {
        $category = Domain::insert('danh_muc_san_pham', ['ten' => 'Kho', 'dang_hoat_dong' => 1]);
        $product = Domain::insert('san_pham', ['ma_danh_muc_san_pham' => $category, 'ma_hien_thi' => 'RCPT01', 'ten' => 'Sữa rửa mặt', 'don_vi_tinh' => 'Chai', 'gia_ban' => 100000, 'ton_kho' => 0, 'dang_ban' => 1]);
        $s = TestServices::get(ReceiptService::class);
        $supplier = $s->supplier(['ten' => 'Nhà cung cấp thử'], $this->manager);
        $receipt = $s->draft($supplier, 'Nhập thử', $this->manager);
        $s->line($receipt, $product, 3, 50000, $this->manager);
        $this->assertSame(0, (int) Domain::row('san_pham', 'ma_san_pham', $product)->ton_kho);
        $s->confirm($receipt, $this->manager);
        $s->confirm($receipt, $this->manager);
        $this->assertSame(3, (int) Domain::row('san_pham', 'ma_san_pham', $product)->ton_kho);
        $this->assertSame(1, (int)DB::scalar('SELECT COUNT(*) FROM bien_dong_kho WHERE ma_san_pham=?',[$product]));
        $this->conflict(fn () => $s->line($receipt, $product, 4, 50000, $this->manager));
        $receipt2 = $s->draft($supplier, null, $this->manager);
        $s->line($receipt2, $product, 1, 50000, $this->manager);
        Domain::update('san_pham', 'ma_san_pham', $product, ['ton_kho' => 4294967295]);
        $this->conflict(fn () => $s->confirm($receipt2, $this->manager));
        $this->assertSame('draft', Domain::row('phieu_nhap', 'ma_phieu_nhap', $receipt2)->trang_thai);
        $this->assertSame(1, (int)DB::scalar('SELECT COUNT(*) FROM bien_dong_kho WHERE ma_san_pham=?',[$product]));
    }

    public function test_empty_email_is_filled_without_overwriting_customer_and_audit_has_one_request_id(): void
    {
        Domain::customer('Tên khác', '+84 900 000 010', 'filled@example.test');
        Domain::customer('Tên khác nữa', '0900000010', 'ignored@example.test');
        $c = Domain::row('khach_hang', 'ma_khach_hang', $this->customer);
        $this->assertSame('filled@example.test', $c->email);
        $this->assertSame('Khách thử', $c->ho_ten);
        $this->booking();
        $this->assertSame(1, (int)DB::scalar('SELECT COUNT(DISTINCT request_id) FROM nhat_ky_hoat_dong'));
    }

    public function test_refresh_updates_unit_snapshot_and_rejects_quantity_over_99(): void
    {
        $id = $this->booking();
        $this->complete($id);
        $category = Domain::insert('danh_muc_san_pham', ['ten' => 'Sản phẩm', 'dang_hoat_dong' => 1]);
        $product = Domain::insert('san_pham', ['ma_danh_muc_san_pham' => $category, 'ma_hien_thi' => 'UNIT01', 'ten' => 'Sữa rửa mặt', 'don_vi_tinh' => 'Chai', 'gia_ban' => 100000, 'ton_kho' => 100, 'dang_ban' => 1]);
        $s = TestServices::get(CheckoutService::class);
        $invoice = $s->draftWithUsedServices($this->customer, $this->manager);
        $this->conflict(fn () => $s->addLine($invoice, 'san_pham', $product, 100, $this->manager), 422);
        $line = $s->addLine($invoice, 'san_pham', $product, 1, $this->manager);
        Domain::update('san_pham', 'ma_san_pham', $product, ['don_vi_tinh' => 'Hộp', 'gia_ban' => 120000]);
        $s->refresh($invoice, $this->manager);
        $this->assertSame('Hộp', Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $line)->don_vi_snapshot);
        $s->pay($invoice, 'tien_mat', (string) uuid(), true, $this->manager);
        $s->requestVoid($invoice, 'Khách yêu cầu trả sản phẩm', $this->manager);
        $this->assertNotNull(Domain::row('hoa_don', 'ma_hoa_don', $invoice)->yeu_cau_huy_at);
        $this->conflict(fn () => $s->deleteDraft($invoice, $this->manager));
        Domain::update('san_pham', 'ma_san_pham', $product, ['don_vi_tinh' => 'Tuýp']);
        $this->assertSame('Hộp', Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $line)->don_vi_snapshot);
        TestServices::get(InventoryService::class)->loss($product, 2, 'hu_hong', 'Hư hỏng khi vận chuyển', $this->manager);
        $this->assertSame(97, (int) Domain::row('san_pham', 'ma_san_pham', $product)->ton_kho);
        $this->assertSame(1, (int)DB::scalar('SELECT COUNT(*) FROM bien_dong_kho WHERE loai=?',['hu_hong']));
    }

    public function test_seed_hours_end_at_twenty_two_and_keep_existing_configuration(): void
    {
        Domain::update('nhan_vien', 'ma_nhan_vien', $this->manager->ma_nhan_vien, ['so_dien_thoai' => '0900000101']);
        Domain::update('nhan_vien', 'ma_nhan_vien', $this->tech->ma_nhan_vien, ['so_dien_thoai' => '0900000102']);
        (new \App\Services\SeedService())->run('SeedPassword2026!');
        $hours = json_decode(DB::scalar('SELECT khung_gio FROM gio_hoat_dong WHERE khoa_ngay=? LIMIT 1',['TUE']), true);
        $this->assertSame([['tu' => '08:00', 'den' => '21:00']], $hours);
        $this->assertStringContainsString('22:00', DB::scalar('SELECT khung_gio FROM gio_hoat_dong WHERE khoa_ngay=? LIMIT 1',['MON']));
        $s = TestServices::get(AvailabilityService::class);
        $this->assertTrue($s->opening(Domain::local('2026-09-01 19:00'), Domain::local('2026-09-01 20:00')));
        $this->assertTrue($s->opening(Domain::local('2026-09-01 20:00'), Domain::local('2026-09-01 21:00')));
        $this->assertFalse($s->opening(Domain::local('2026-09-01 20:00'), Domain::local('2026-09-01 21:01')));
        $this->assertFalse($s->opening(Domain::local('2026-09-01 07:30'), Domain::local('2026-09-01 08:30')));
        $this->assertTrue($s->opening(Domain::local('2026-09-01 11:00'), Domain::local('2026-09-01 12:00')));
        $this->assertTrue($s->opening(Domain::local('2026-09-01 11:00'), Domain::local('2026-09-01 12:01')));
        $this->assertTrue($s->opening(Domain::local('2026-09-01 12:45'), Domain::local('2026-09-01 13:45')));
        Domain::insert('gio_hoat_dong', ['khoa_ngay' => '2026-09-01', 'dong_cua' => 1, 'khung_gio' => '[]']);
        $this->assertFalse($s->opening(Domain::local('2026-09-01 09:00'), Domain::local('2026-09-01 10:00')));
    }

    public function test_late_completion_keeps_five_minutes_before_next_slot(): void
    {
        $id = $this->booking();
        $s = TestServices::get(BookingService::class);
        Time::setTestNow(Domain::local('2026-08-31 09:00'));
        $s->transition($id, 'check-in', $this->manager);
        $s->transition($id, 'bat-dau', $this->tech);
        Time::setTestNow(Domain::local('2026-08-31 10:15'));
        $s->transition($id, 'hoan-thanh', $this->tech);
        $a = TestServices::get(AvailabilityService::class);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 10:15')), Domain::stamp($a->effectiveEnd(Domain::row('lich_hen', 'ma_lich_hen', $id))));
        $this->assertGreaterThan(0, $this->booking('10:15'));
    }

    public function test_extension_requested_just_before_expiry_cannot_be_approved_after_it(): void
    {
        $card = $this->card();
        Time::setTestNow(Time::parse($card->het_han_ban_dau_at, 'UTC')->subSecond());
        $s = TestServices::get(CardService::class);
        $id = $s->request($card->ma_the_lieu_trinh, 'gia_han', 'Khách đề nghị gia hạn', $this->manager);
        Time::setTestNow(Time::parse($card->het_han_ban_dau_at, 'UTC')->addSecond());
        $this->conflict(fn () => $s->decide($id, true, 'Xét duyệt sau hạn gốc', $this->manager));
        $this->assertSame($card->het_han_ban_dau_at, Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->het_han_at);
    }

    public function test_online_confirmation_deadline_is_two_hours_before_appointment_and_upgrades_legacy_rows(): void
    {
        $eveningTemplate = Domain::insert('ca_lam_viec', ['ten' => 'Tối', 'gio_bat_dau' => '18:00', 'gio_ket_thuc' => '22:00', 'dang_hoat_dong' => 1]);
        $eveningShift = Domain::insert('lich_lam_viec', ['ma_nhan_vien' => $this->tech->ma_nhan_vien, 'ma_ca_lam_viec' => $eveningTemplate, 'ngay_lam_viec' => '2026-08-31', 'gio_bat_dau' => '18:00', 'gio_ket_thuc' => '22:00', 'trang_thai' => 'working']);
        $s = TestServices::get(BookingService::class);

        // Booked the day before at 14:26 VN for 19:00 VN on 2026-08-31 => confirmation deadline is 17:00 VN (2 hours before 19:00).
        Time::setTestNow(Domain::local('2026-08-30 14:26'));
        $id = $s->create(['ho_ten' => 'Khách tối', 'so_dien_thoai' => '0900000015', 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 19:00']);
        $appointment = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 17:00')), $appointment->cho_xac_nhan_den);

        // Simulate a legacy row that stored an earlier deadline (e.g. 2026-08-30 18:26 VN or 2026-08-31 15:00 VN).
        DB::execute('UPDATE lich_hen SET cho_xac_nhan_den = ? WHERE ma_lich_hen = ?', [Domain::stamp(Domain::local('2026-08-30 18:26')), $id]);
        Time::setTestNow(Domain::local('2026-08-31 16:59'));
        $this->actingAs($this->manager);
        $this->get('/admin/lich-hen/'.$id)->assertOk()
            ->assertSee('31/08/2026 17:00')
            ->assertSee('id="confirm-shift"')
            ->assertDontSee('Hạn xác nhận đã qua');

        // At 17:00 VN (2 hours before 19:00), confirmation is expired.
        Time::setTestNow(Domain::local('2026-08-31 17:00'));
        $this->get('/admin/lich-hen/'.$id)->assertOk()
            ->assertSee('Hạn xác nhận đã qua')
            ->assertDontSee('id="confirm-shift"');
        $this->postJson('/admin/lich-hen/'.$id.'/xac-nhan', ['ma_lich_lam_viec' => $eveningShift])->assertStatus(409);

        // Before 17:00 VN, confirmation succeeds and normalizes cho_xac_nhan_den.
        Time::setTestNow(Domain::local('2026-08-31 16:30'));
        $this->post('/admin/lich-hen/'.$id.'/xac-nhan', ['ma_lich_lam_viec' => $eveningShift])->assertRedirect('/admin/lich-hen/'.$id);
        $confirmed = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame('confirmed', $confirmed->trang_thai);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 17:00')), $confirmed->cho_xac_nhan_den);

        // Same-day booking > 2 hours before start (16:00 VN for 20:15 VN) sets deadline to 18:15 VN.
        Time::setTestNow(Domain::local('2026-08-31 16:00'));
        $sameDayId = $s->create(['ho_ten' => 'Khách trong ngày', 'so_dien_thoai' => '0900000016', 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 20:15']);
        $sameDay = Domain::row('lich_hen', 'ma_lich_hen', $sameDayId);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 18:15')), $sameDay->cho_xac_nhan_den);

        // Booking at exact 2-hour boundary (18:15 VN for 20:15 VN) falls back to start (20:15 VN).
        Time::setTestNow(Domain::local('2026-08-31 18:15'));
        $closeId = $s->create(['ho_ten' => 'Khách sát 2h', 'so_dien_thoai' => '0900000017', 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 20:15']);
        $close = Domain::row('lich_hen', 'ma_lich_hen', $closeId);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 20:15')), $close->cho_xac_nhan_den);
    }

    public function test_checkin_allows_direct_completion_without_start_action(): void
    {
        $card = $this->card();
        $detail = $this->detail($card);
        $id = $this->booking('09:00', $detail);
        $this->actingAs($this->manager);

        // Before check-in: detail page no longer renders Check-in button; list page has inline Check-in button.
        $this->get('/admin/lich-hen/'.$id)->assertOk()
            ->assertDontSee('Check-in khách đến')
            ->assertDontSee('/admin/lich-hen/'.$id.'/check-in')
            ->assertDontSee('Bắt đầu phục vụ')
            ->assertDontSee('Hoàn thành dịch vụ');
        $this->get('/admin/lich-hen')->assertOk()
            ->assertSee('data-inline-checkin')
            ->assertSee('/admin/lich-hen/'.$id.'/check-in')
            ->assertSee('Chưa check-in');
        $this->postJson('/admin/lich-hen/'.$id.'/hoan-thanh')->assertStatus(409);

        // Check in at 08:55 (before 09:00 start): UI immediately shows Hoàn thành dịch vụ without Bắt đầu phục vụ.
        Time::setTestNow(Domain::local('2026-08-31 08:55'));
        $this->post('/admin/lich-hen/'.$id.'/check-in')->assertRedirect('/admin/lich-hen/'.$id);
        $this->get('/admin/lich-hen/'.$id)->assertOk()
            ->assertSee('Hoàn thành dịch vụ')
            ->assertDontSee('Bắt đầu phục vụ');

        // Technician completes directly without calling bat-dau.
        Time::setTestNow(Domain::local('2026-08-31 09:40'));
        $this->actingAs($this->tech);
        $this->post('/admin/lich-hen/'.$id.'/hoan-thanh')->assertRedirect('/admin/lich-hen/'.$id);
        $completed = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame('completed', $completed->trang_thai);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 09:00')), $completed->bat_dau_thuc_te_at);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 09:40')), $completed->hoan_thanh_at);
        $this->assertSame(9, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $detail)->so_luot_con_lai);
    }

    public function test_reception_can_complete_checked_in_booking_while_other_technician_cannot(): void
    {
        $reception = $this->employee('le_tan', '0900000003', 'reception');
        $otherTech = $this->employee('ky_thuat', '0900000004', 'other_tech');
        $id = $this->booking('09:00');

        $this->actingAs($reception);
        Time::setTestNow(Domain::local('2026-08-31 08:55'));
        $this->post('/admin/lich-hen/'.$id.'/check-in')->assertRedirect('/admin/lich-hen/'.$id);

        $this->get('/admin/lich-hen/'.$id)->assertOk()
            ->assertSee('Hoàn thành dịch vụ');

        // Unassigned technician is still forbidden from completing someone else's shift.
        $this->actingAs($otherTech);
        $this->postJson('/admin/lich-hen/'.$id.'/hoan-thanh')->assertForbidden();

        // Receptionist completes the checked-in service.
        $this->actingAs($reception);
        Time::setTestNow(Domain::local('2026-08-31 09:40'));
        $this->post('/admin/lich-hen/'.$id.'/hoan-thanh')->assertRedirect('/admin/lich-hen/'.$id);

        $completed = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame('completed', $completed->trang_thai);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 09:00')), $completed->bat_dau_thuc_te_at);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 09:40')), $completed->hoan_thanh_at);
    }
}
