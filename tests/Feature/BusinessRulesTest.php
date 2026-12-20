<?php

namespace Tests\Feature;


use App\Services\Spa\AvailabilityService;
use App\Services\Spa\BookingService;
use App\Services\Spa\CardService;
use App\Services\Spa\CatalogService;
use App\Services\Spa\CheckoutService;
use App\Services\Spa\Domain;
use App\Services\Spa\InventoryService;
use App\Services\Spa\InvoiceVoidService;
use App\Services\Spa\Money;
use App\Services\Spa\ReportService;
use App\Support\Time;

use Tests\UploadedFile;
use App\Support\Database as DB;
use Tests\TestStorage as Storage;
use Tests\TestServices;
use App\Support\HttpException;
use Tests\TestCase;

class BusinessRulesTest extends TestCase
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
        $id = Domain::insert('nhan_vien', ['ho_ten' => $login, 'so_dien_thoai' => $phone, 'ten_dang_nhap' => $login, 'mat_khau' => password_hash('TestPassword123!', PASSWORD_BCRYPT), 'vai_tro' => $role, 'trang_thai' => 'active', 'buoc_doi_mat_khau' => 0]);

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

        return DB::one('SELECT * FROM the_lieu_trinh WHERE ma_chi_tiet_hoa_don IN (SELECT ma_chi_tiet_hoa_don FROM chi_tiet_hoa_don WHERE ma_hoa_don = ?) LIMIT '.(1), [$id]);
    }

    protected function detail(object $card): int
    {
        return DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh = ? LIMIT '.(1), [$card->ma_the_lieu_trinh]);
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

    public function test_tc01_phone_normalization(): void
    {
        $same = Domain::customer('Tên khác', '+84 900 000 010');
        $this->assertSame($this->customer, $same->ma_khach_hang);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM khach_hang', []));
    }

    public function test_tc03_technician_cannot_collect_money_or_start_another_technician_schedule(): void
    {
        $this->conflict(fn () => TestServices::get(CheckoutService::class)->draft($this->customer, $this->tech), 403);
        $id = $this->booking();
        $other = $this->employee('ky_thuat', '0900000003', 'other');
        $this->conflict(fn () => TestServices::get(BookingService::class)->transition($id, 'bat-dau', $other), 403);
    }

    public function test_tc02_public_product_privacy_and_protected_customer_reports(): void
    {
        $this->product();
        $response = $this->getJson('/my-pham')->assertOk();
        $response->assertDontSee('ton_kho')->assertDontSee('gia_ban')->assertDontSee('100000');
        $this->getJson('/admin/khach-hang')->assertUnauthorized();
        $this->getJson('/admin/bao-cao')->assertUnauthorized();
        $this->get('/khach-hang?so_dien_thoai=0900000010')->assertNotFound();
    }

    public function test_sec03_catalog_upload_checks_extension_mime_size_and_randomizes_filename(): void
    {
        Storage::fake('public');
        $this->actingAs(Domain::row('nhan_vien', 'ma_nhan_vien', $this->manager->ma_nhan_vien));
        $service = Domain::row('dich_vu', 'ma_dich_vu', $this->service);
        $data = ['ma_danh_muc_dich_vu' => $service->ma_danh_muc_dich_vu, 'ma_hien_thi' => 'TEST01', 'ten' => 'Chăm sóc da', 'gia_ban' => 200000, 'thoi_luong_phut' => 45, 'khoang_cach_ngay' => 0, 'dang_hoat_dong' => 1];
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jC1sAAAAASUVORK5CYII=');
        $upload = function (string $name, string $contents) {
            $path = tempnam(sys_get_temp_dir(), 'stu-image-');
            file_put_contents($path, $contents);
            $this->beforeApplicationDestroyed(static function () use ($path) {
                if (is_file($path)) {
                    unlink($path);
                }
            });

            return new UploadedFile($path, $name, null, UPLOAD_ERR_OK, true);
        };
        $this->postJson('/admin/dich-vu/'.$this->service, $data + ['hinh_anh' => $upload('payload.php', $png)])->assertUnprocessable()->assertJsonValidationErrors('hinh_anh');
        $this->postJson('/admin/dich-vu/'.$this->service, $data + ['hinh_anh' => $upload('fake.png', 'not an image')])->assertUnprocessable()->assertJsonValidationErrors('hinh_anh');
        $this->postJson('/admin/dich-vu/'.$this->service, $data + ['hinh_anh' => $upload('large.png', $png.str_repeat('x', 5 * 1024 * 1024))])->assertUnprocessable()->assertJsonValidationErrors('hinh_anh');
        $this->postJson('/admin/dich-vu/'.$this->service, $data + ['hinh_anh' => $upload('original.png', $png)])->assertOk();
        $path = Domain::row('dich_vu', 'ma_dich_vu', $this->service)->hinh_anh;
        $this->assertStringStartsWith('catalog/', $path);
        $this->assertNotSame('original.png', basename($path));
        Storage::disk('public')->assertExists($path);
    }

    public function test_public_booking_stays_pending_and_limits_phone_and_ip_requests(): void
    {
        $data = ['ho_ten' => 'Khách online', 'so_dien_thoai' => '+84 900 000 010', 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 10:15', 'trang_thai' => 'completed', 'ma_lich_lam_viec' => $this->shift, 'tong_thanh_toan' => 1];
        for ($i = 0; $i < 3; $i++) {
            Time::setTestNow(Time::now()->addSeconds(61));
            $this->postJson('/dat-lich', $data)->assertCreated()->assertJsonPath('data.trang_thai', 'pending');
        }
        $this->postJson('/dat-lich', $data)->assertStatus(429);
        $data['so_dien_thoai'] = '0900000011';
        Time::setTestNow(Time::now()->addSeconds(61));
        $this->postJson('/dat-lich', $data)->assertCreated();
        $data['so_dien_thoai'] = '0900000012';
        $this->postJson('/dat-lich', $data)->assertStatus(429);
        $this->assertSame(4, (int) DB::scalar('SELECT COUNT(*) FROM lich_hen WHERE trang_thai = ?', ['pending']));
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM lich_hen WHERE ma_lich_lam_viec IS NOT NULL', []));
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM lich_su_dung_the', []));
    }

    public function test_authenticated_templates_render_real_data_and_catalog_forms(): void
    {
        $this->actingAs(Domain::row('nhan_vien', 'ma_nhan_vien', $this->manager->ma_nhan_vien));
        $card = $this->card();
        $appointment = $this->booking('09:00', $this->detail($card));
        $this->complete($appointment);
        $this->product();
        $invoice = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $card->ma_chi_tiet_hoa_don)->ma_hoa_don;
        $draft = TestServices::get(CheckoutService::class)->draft($this->customer, $this->manager);
        TestServices::get(CardService::class)->request($card->ma_the_lieu_trinh, 'gia_han', 'Khách bận', $this->manager);
        foreach (['/admin', '/admin/lich-hen', '/admin/lich-hen/tao', '/admin/lich-hen/'.$appointment, '/admin/khach-hang/'.$this->customer, '/admin/hoa-don', '/admin/hoa-don/'.$invoice, '/admin/hoa-don/'.$draft, '/admin/the-lieu-trinh', '/admin/the-lieu-trinh/'.$card->ma_the_lieu_trinh, '/admin/kho', '/admin/bao-cao'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin')->assertOk()->assertDontSee('Nhật ký hoạt động')->assertDontSee('/admin/nhat-ky');
        $this->get('/admin/nhat-ky')->assertStatus(404);
        foreach (array_keys(CatalogService::TYPES) as $kind) {
            $this->get('/admin/'.$kind)->assertOk();
            $this->get('/admin/'.$kind.'/tao')->assertOk();
        }
        $this->get('/admin/loai-the/'.$this->package.'/sua')->assertOk();
        $hours = DB::scalar('SELECT ma_gio_hoat_dong FROM gio_hoat_dong LIMIT '.(1), []);
        $this->get('/admin/gio-hoat-dong/'.$hours.'/sua')->assertOk();
        $this->get('/admin/nhan-vien/'.$this->manager->ma_nhan_vien.'/sua')->assertOk()->assertDontSee($this->manager->mat_khau);
    }

    public function test_public_booking_pages_and_available_slots_keep_private_staff_hidden(): void
    {
        $this->get('/dat-lich')->assertOk()->assertSee('Chăm sóc da');
        $this->get('/dat-lich/thanh-cong/ABCDEFGHIJKL')->assertOk()->assertSee('ABCDEFGHIJKL');
        $this->getJson('/gio-trong?dich_vu='.$this->service.'&ngay=2026-08-31')->assertOk()->assertJsonStructure(['data', 'message', 'errors'])->assertDontSee('ma_nhan_vien')->assertDontSee('tech');
    }

    public function test_tc03_http_role_and_row_permissions_are_enforced(): void
    {
        $this->actingAs(Domain::row('nhan_vien', 'ma_nhan_vien', $this->tech->ma_nhan_vien));
        $this->get('/admin/hoa-don')->assertForbidden();
        $this->postJson('/admin/hoa-don', ['ma_khach_hang' => $this->customer])->assertForbidden();
        $this->postJson('/admin/dich-vu/'.$this->service, [])->assertForbidden();
        $this->get('/admin/khach-hang/'.$this->customer)->assertForbidden();
        $this->getJson('/admin/khach-hang')->assertOk()->assertJsonCount(0, 'data.data');
    }

    public function test_tc04_60_minutes_hold_and_next_quarter_hour(): void
    {
        $this->booking();
        Time::setTestNow(Time::parse('2026-08-31 00:00:00', 'UTC'));
        $slots = array_column(TestServices::get(AvailabilityService::class)->slots($this->service, '2026-08-31'), 'gio');
        $this->assertNotContains('09:30', $slots);
        $this->assertContains('09:45', $slots);
        $this->assertContains('10:00', $slots);
    }

    public function test_tc05_half_open_intervals(): void
    {
        $this->booking();
        $s = TestServices::get(AvailabilityService::class);
        $shift = Domain::row('lich_lam_viec', 'ma_lich_lam_viec', $this->shift);
        $service = Domain::row('dich_vu', 'ma_dich_vu', $this->service);
        $this->assertTrue($s->available($shift, $service, Domain::local('2026-08-31 09:45'), Domain::local('2026-08-31 10:30')));
        $this->assertFalse($s->available($shift, $service, Domain::local('2026-08-31 09:44:59'), Domain::local('2026-08-31 10:30')));
    }

    public function test_tc06_shift_and_lunch_boundaries(): void
    {
        $this->conflict(fn () => $this->booking('11:30'));
        $id=$this->booking('11:15');
        $this->assertSame('12:00',Time::parse(Domain::row('lich_hen','ma_lich_hen',$id)->ket_thuc_giu_cho_at,'UTC')->setTimezone('Asia/Ho_Chi_Minh')->format('H:i'));
    }

    public function test_tc07_active_technician_serves_all_active_services_and_inactive_staff_rejected(): void
    {
        $brandNewService = $this->extraService('TEST02');
        $newTech = $this->employee('ky_thuat', '0900000099', 'tech_new');
        $template = (int) Domain::row('lich_lam_viec', 'ma_lich_lam_viec', $this->shift)->ma_ca_lam_viec;
        $newShift = Domain::insert('lich_lam_viec', ['ma_nhan_vien' => $newTech->ma_nhan_vien, 'ma_ca_lam_viec' => $template, 'ngay_lam_viec' => '2026-08-31', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'trang_thai' => 'working']);
        $bookedId = TestServices::get(BookingService::class)->create(['ho_ten' => 'Khách DV mới', 'so_dien_thoai' => '0900000018', 'ma_dich_vu' => $brandNewService, 'bat_dau_at' => '2026-08-31 09:00', 'ma_lich_lam_viec' => $newShift], $this->manager);
        $this->assertSame('confirmed', Domain::row('lich_hen', 'ma_lich_hen', $bookedId)->trang_thai);

        Domain::update('nhan_vien', 'ma_nhan_vien', $this->tech->ma_nhan_vien, ['trang_thai' => 'inactive']);
        $this->conflict(fn () => $this->booking());

        $this->actingAs(Domain::row('nhan_vien', 'ma_nhan_vien', $this->manager->ma_nhan_vien));
        $this->get('/admin/nang-luc')->assertStatus(404);
        $this->postJson('/admin/nang-luc', [])->assertStatus(404);
        try {
            TestServices::get(CatalogService::class)->save('nang-luc', null, [], $this->manager);
            $this->fail('Danh mục nang-luc phải không còn tồn tại.');
        } catch (HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }
    }

    public function test_tc08_same_slot_rejected_after_first_confirmation(): void
    {
        $this->booking();
        $this->conflict(fn () => $this->booking('09:00', null, '0900000011'));
    }

    public function test_tc09_spacing_checks_future_appointments_across_cards(): void
    {
        DB::execute('UPDATE dich_vu SET khoang_cach_ngay=? WHERE ma_dich_vu = ?', [14, $this->service]);
        $card1 = $this->card();
        $card2 = $this->card();
        $this->booking('10:15', $this->detail($card1));
        $this->conflict(fn () => $this->booking('09:00', $this->detail($card2)));
    }

    public function test_tc10_customer_cannot_overlap_on_different_technician(): void
    {
        $this->booking();
        $service = Domain::row('dich_vu', 'ma_dich_vu', $this->service);
        $this->assertFalse(TestServices::get(AvailabilityService::class)->customerAvailable($this->customer, $service, Domain::local('2026-08-31 09:15'), Domain::local('2026-08-31 10:20'), false));
    }

    public function test_tc10_three_group_members_need_three_distinct_staff_slots(): void
    {
        $this->booking();
        $original = Domain::row('lich_lam_viec', 'ma_lich_lam_viec', $this->shift);
        foreach ([2, 3] as $i) {
            $tech = $this->employee('ky_thuat', '090000010'.$i, 'group'.$i);
            $shift = Domain::insert('lich_lam_viec', ['ma_nhan_vien' => $tech->ma_nhan_vien, 'ma_ca_lam_viec' => $original->ma_ca_lam_viec, 'ngay_lam_viec' => '2026-08-31', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'trang_thai' => 'working']);
            TestServices::get(BookingService::class)->create(['ho_ten' => 'Nhóm '.$i, 'so_dien_thoai' => '090000011'.$i, 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 09:00', 'ma_lich_lam_viec' => $shift], $this->manager);
        }
        $this->assertSame(3, (int) DB::scalar('SELECT COUNT(*) FROM lich_hen WHERE trang_thai = ?', ['confirmed']));
        $this->conflict(fn () => $this->booking('09:00', null, '0900000114'));
    }

    public function test_tc11_checkin_at_exactly_15_minutes_and_waiting_is_not_no_show(): void
    {
        $id = $this->booking();
        Time::setTestNow(Time::parse('2026-08-31 02:15:00', 'UTC'));
        TestServices::get(BookingService::class)->transition($id, 'check-in', $this->manager);
        Time::setTestNow(Time::parse('2026-08-31 02:20:00', 'UTC'));
        TestServices::get(BookingService::class)->expire();
        $this->assertSame('confirmed', Domain::row('lich_hen', 'ma_lich_hen', $id)->trang_thai);
    }

    public function test_tc12_early_completion_retains_reserved_time(): void
    {
        $id = $this->booking();
        $this->complete($id);
        $s = TestServices::get(AvailabilityService::class);
        $a = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame('09:45', $s->effectiveEnd($a)->setTimezone('Asia/Ho_Chi_Minh')->format('H:i'));
    }

    public function test_tc13_pending_expiry_rechecked_without_scheduler(): void
    {
        Time::setTestNow(Time::parse('2026-08-30 23:00:00', 'UTC')); // 06:00, booking 09:00.
        $id = TestServices::get(BookingService::class)->create(['ho_ten' => 'Khách', 'so_dien_thoai' => '0900000010', 'ma_dich_vu' => $this->service, 'bat_dau_at' => '2026-08-31 09:00']);
        $this->assertNull(Domain::row('lich_hen', 'ma_lich_hen', $id)->ma_lich_lam_viec);
        Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
        $this->conflict(fn () => TestServices::get(BookingService::class)->confirm($id, $this->shift, null, $this->manager));
    }

    public function test_tc14_no_cross_service_card_benefits(): void
    {
        $source = Domain::row('dich_vu', 'ma_dich_vu', $this->service);
        $other = Domain::insert('dich_vu', ['ma_danh_muc_dich_vu' => $source->ma_danh_muc_dich_vu, 'ma_hien_thi' => 'TEST02', 'ten' => 'Massage', 'gia_ban' => 150000, 'thoi_luong_phut' => 30, 'khoang_cach_ngay' => 0, 'dang_hoat_dong' => 1]);
        Domain::update('loai_the', 'ma_loai_the', $this->package, ['hinh_thuc' => 'combo']);
        Domain::insert('chi_tiet_loai_the', ['ma_loai_the' => $this->package, 'ma_dich_vu' => $other, 'so_buoi' => 5, 'gia_le_tham_chieu' => 150000]);
        $card = $this->card();
        $d = $this->detail($card);
        $d = DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh = ? AND ma_dich_vu = ? LIMIT '.(1), [$card->ma_the_lieu_trinh, $this->service]);
        DB::execute('UPDATE chi_tiet_the SET so_luot_con_lai=? WHERE ma_chi_tiet_the = ?', [0, $d]);
        $this->conflict(fn () => $this->booking('09:00', $d));
        $this->assertSame(5, (int) DB::scalar('SELECT so_luot_con_lai FROM chi_tiet_the WHERE ma_the_lieu_trinh = ? AND ma_dich_vu = ? LIMIT '.(1), [$card->ma_the_lieu_trinh, $other]));
    }

    public function test_tc15_last_benefit_cannot_be_held_twice(): void
    {
        $card = $this->card();
        $d = $this->detail($card);
        DB::execute('UPDATE chi_tiet_the SET so_luot_con_lai=? WHERE ma_chi_tiet_the = ?', [1, $d]);
        $this->booking('09:00', $d);
        $this->conflict(fn () => $this->booking('10:15', $d));
        $this->assertSame(1, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $d)->so_luot_con_lai);
    }

    public function test_tc16_cancel_and_no_show_release_without_deduction(): void
    {
        $card = $this->card();
        $d = $this->detail($card);
        $id = $this->booking('09:00', $d);
        TestServices::get(BookingService::class)->transition($id, 'huy', $this->manager, 'Khách yêu cầu');
        $this->assertSame('released', DB::scalar('SELECT trang_thai FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$id]));
        $this->assertSame(10, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $d)->so_luot_con_lai);
        $next = $this->booking('10:15', $d);
        Time::setTestNow(Time::parse('2026-08-31 03:46:00', 'UTC'));
        TestServices::get(BookingService::class)->expire();
        $this->assertSame('no_show', Domain::row('lich_hen', 'ma_lich_hen', $next)->trang_thai);
    }

    public function test_tc17_duplicate_completion_only_consumes_once(): void
    {
        $card = $this->card();
        $d = $this->detail($card);
        $id = $this->booking('09:00', $d);
        $this->complete($id);
        TestServices::get(BookingService::class)->transition($id, 'hoan-thanh', $this->tech);
        $this->assertSame(9, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $d)->so_luot_con_lai);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong = ?', ['card.consume']));
    }

    public function test_br13_valid_start_can_finish_after_expiry(): void
    {
        $card = $this->card();
        $expiry = Domain::stamp(Domain::local('2026-08-31 09:01'));
        Domain::update('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh, ['het_han_ban_dau_at' => $expiry, 'het_han_at' => $expiry]);
        $detail = $this->detail($card);
        $id = $this->booking('09:00', $detail);
        $this->complete($id);
        $this->assertSame('completed', Domain::row('lich_hen', 'ma_lich_hen', $id)->trang_thai);
        $this->assertSame(9, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $detail)->so_luot_con_lai);
    }

    public function test_tc19_month_end_expiry(): void
    {
        $card = $this->card();
        $this->assertSame('2027-02-28 01:00:00.000000', $card->het_han_ban_dau_at);
    }

    public function test_tc18_sold_package_requires_new_version_and_preserves_benefits(): void
    {
        $card = $this->card();
        $this->conflict(fn () => TestServices::get(CatalogService::class)->save('loai-the', $this->package, ['ma_goi' => 'TEST-V1', 'ten' => 'Thẻ thử', 'hinh_thuc' => 'chuyen_biet', 'phien_ban' => 1, 'dang_ban' => 1, 'thanh_phan' => [['ma_dich_vu' => $this->service, 'so_buoi' => 12]]], $this->manager));
        $this->assertSame(10, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $this->detail($card))->so_luot_duoc_cap);
        $this->assertSame($card->het_han_at, Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->het_han_at);
    }

    public function test_tc20_extension_is_original_expiry_plus_30_days_once(): void
    {
        $card = $this->card();
        $s = TestServices::get(CardService::class);
        $id = $s->request($card->ma_the_lieu_trinh, 'gia_han', 'Khách bận', $this->manager);
        $s->decide($id, true, 'Đồng ý', $this->manager);
        $new = Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh);
        $this->assertSame(Domain::stamp(Time::parse($card->het_han_ban_dau_at, 'UTC')->addDays(30)), $new->het_han_at);
        $this->assertSame(1, (int) $new->so_lan_gia_han);
        $this->conflict(fn () => $s->request($card->ma_the_lieu_trinh, 'gia_han', 'Lần hai', $this->manager));
    }

    public function test_tc21_approval_at_original_expiry_is_rejected(): void
    {
        $card = $this->card();
        $s = TestServices::get(CardService::class);
        $id = $s->request($card->ma_the_lieu_trinh, 'gia_han', 'Bận', $this->manager);
        Time::setTestNow(Time::parse($card->het_han_ban_dau_at, 'UTC'));
        $this->conflict(fn () => $s->decide($id, true, 'Duyệt muộn', $this->manager));
        $this->assertSame('pending', Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $id)->trang_thai);
    }

    public function test_tc22_http_extension_request_and_approval_preserve_original_expiry(): void
    {
        $card = $this->card();
        $original = $card->het_han_ban_dau_at;
        $this->actingAs(Domain::row('nhan_vien', 'ma_nhan_vien', $this->manager->ma_nhan_vien));
        $response = $this->postJson('/admin/the-lieu-trinh/'.$card->ma_the_lieu_trinh.'/yeu-cau-gia-han', ['loai' => 'gia_han', 'ly_do' => 'Khách đề nghị gia hạn']);
        $response->assertSuccessful();
        $requestId = DB::scalar('SELECT ma_dieu_chinh_the FROM dieu_chinh_the WHERE ma_the_lieu_trinh = ? LIMIT '.(1), [$card->ma_the_lieu_trinh]);
        $this->postJson('/admin/dieu-chinh-the/'.$requestId.'/duyet', ['ly_do' => 'Duyệt đúng chính sách'])->assertSuccessful();
        $this->postJson('/admin/dieu-chinh-the/'.$requestId.'/duyet', ['ly_do' => 'Gửi lại'])->assertSuccessful();
        $updated = Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh);
        $this->assertSame($original, $updated->het_han_ban_dau_at);
        $this->assertSame(1, $updated->so_lan_gia_han);
        $this->assertSame(Domain::stamp(Time::parse($original, 'UTC')->addDays(30)), $updated->het_han_at);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM dieu_chinh_the WHERE ma_the_lieu_trinh = ? AND trang_thai = ?', [$card->ma_the_lieu_trinh, 'approved']));
    }

    public function test_tc22_repeated_approval_does_not_extend_again(): void
    {
        $card = $this->card();
        $s = TestServices::get(CardService::class);
        $id = $s->request($card->ma_the_lieu_trinh, 'gia_han', 'Bận', $this->manager);
        $s->decide($id, true, 'Duyệt', $this->manager);
        $s->decide($id, true, 'Duyệt', $this->manager);
        $this->assertSame(1, (int) Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->so_lan_gia_han);
    }

    public function test_tc23_retry_payment_has_one_payment_and_one_card(): void
    {
        $s = TestServices::get(CheckoutService::class);
        $id = $s->draft($this->customer, $this->manager);
        $s->addLine($id, 'mua_the', $this->package, 1, $this->manager);
        $key = (string) uuid();
        $s->pay($id, 'tien_mat', $key, true, $this->manager);
        $s->pay($id, 'tien_mat', $key, true, $this->manager);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan', []));
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM the_lieu_trinh', []));
    }

    protected function product(): int
    {
        $cat = Domain::insert('danh_muc_san_pham', ['ten' => 'Dưỡng da', 'dang_hoat_dong' => 1]);
        $id = Domain::insert('san_pham', ['ma_danh_muc_san_pham' => $cat, 'ma_hien_thi' => 'SPTEST', 'ten' => 'Kem', 'gia_ban' => 100000, 'don_vi_tinh' => 'Hộp', 'ton_kho' => 0, 'dang_ban' => 1]);
        TestServices::get(InventoryService::class)->adjust($id, 1, false, 'Nhập thử', $this->manager);

        return $id;
    }

    public function test_tc24_insufficient_stock_rolls_back_payment(): void
    {
        $id = $this->booking();
        $this->complete($id);
        $p = $this->product();
        $s = TestServices::get(CheckoutService::class);
        $invoice = $s->draftWithUsedServices($this->customer, $this->manager);
        TestServices::get(InventoryService::class)->adjust($p, 2, true, 'Chuẩn bị tồn cho nháp', $this->manager);
        $s->addLine($invoice, 'san_pham', $p, 2, $this->manager);
        TestServices::get(InventoryService::class)->adjust($p, 1, true, 'Tồn giảm trước thanh toán', $this->manager);
        $this->conflict(fn () => $s->pay($invoice, 'tien_mat', (string) uuid(), true, $this->manager));
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan', []));
        $this->assertSame(1, (int) Domain::row('san_pham', 'ma_san_pham', $p)->ton_kho);
    }

    public function test_tc25_failure_after_card_issue_rolls_back_everything(): void
    {
        $id = $this->booking();
        $this->complete($id);
        $p = $this->product();
        $s = TestServices::get(CheckoutService::class);
        $invoice = $s->draftWithUsedServices($this->customer, $this->manager);
        $s->addLine($invoice, 'mua_the', $this->package, 1, $this->manager);
        TestServices::get(InventoryService::class)->adjust($p, 2, true, 'Chuẩn bị tồn cho nháp', $this->manager);
        $s->addLine($invoice, 'san_pham', $p, 2, $this->manager);
        TestServices::get(InventoryService::class)->adjust($p, 1, true, 'Tồn giảm trước thanh toán', $this->manager);
        $this->conflict(fn () => $s->pay($invoice, 'tien_mat', (string) uuid(), true, $this->manager));
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM the_lieu_trinh', []));
        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $invoice)->trang_thai);
    }

    public function test_tc26_consumed_appointment_cannot_be_invoiced(): void
    {
        $card = $this->card();
        $id = $this->booking('09:00', $this->detail($card));
        $this->complete($id);
        $s = TestServices::get(CheckoutService::class);
        $i = $s->draft($this->customer, $this->manager);
        $this->conflict(fn () => $s->addLine($i, 'dich_vu', $id, 1, $this->manager));
    }

    public function test_tc27_integer_allocation_ties_and_large_money(): void
    {
        $a = Money::allocate([3 => 1, 1 => 1, 2 => 1], 50);
        $this->assertSame(2, $a['discount']);
        $this->assertSame([3 => 0, 1 => 1, 2 => 1], $a['lines']);
        $b = Money::allocate([1 => '499999999999999', 2 => '500000000000000'], 99);
        $this->assertSame($b['discount'], array_sum($b['lines']));
        $this->assertSame($b['total'], $b['payable'] + $b['discount']);
        $this->conflict(fn () => Money::multiply('999999999999999', 2), 422);
    }

    public function test_tc28_duplicate_void_has_one_refund_and_revocation(): void
    {
        $card = $this->card();
        $line = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $card->ma_chi_tiet_hoa_don);
        $s = TestServices::get(InvoiceVoidService::class);
        $key = (string) uuid();
        $s->void($line->ma_hoa_don, 'Sai chứng từ', 'tien_mat', $key, true, true, $this->manager);
        $s->void($line->ma_hoa_don, 'Sai chứng từ', 'tien_mat', $key, true, true, $this->manager);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM dieu_chinh_hoa_don', []));
        $this->assertSame('revoked', Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->trang_thai_quan_tri);
    }

    public function test_tc29_ever_consumed_card_cannot_void_even_after_correction(): void
    {
        $card = $this->card();
        $id = $this->booking('09:00', $this->detail($card));
        $this->complete($id);
        $s = TestServices::get(CardService::class);
        $usage = DB::scalar('SELECT ma_su_dung_the FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$id]);
        $r = $s->request($card->ma_the_lieu_trinh, 'hoan_luot', 'Ghi sai', $this->manager, $usage);
        $s->decide($r, true, 'Sửa sai', $this->manager);
        $line = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $card->ma_chi_tiet_hoa_don);
        $this->conflict(fn () => TestServices::get(InvoiceVoidService::class)->void($line->ma_hoa_don, 'Sai chứng từ kiểm thử', 'tien_mat', (string) uuid(), true, true, $this->manager));
    }

    public function test_tc28_product_refund_once_preserves_completed_service_and_allows_replacement(): void
    {
        $id = $this->booking();
        $this->complete($id);
        $product = $this->product();
        $s = TestServices::get(CheckoutService::class);
        $invoice = $s->draft($this->customer, $this->manager);
        $s->addLine($invoice, 'dich_vu', $id, 1, $this->manager);
        $s->addLine($invoice, 'san_pham', $product, 1, $this->manager);
        $s->pay($invoice, 'tien_mat', (string) uuid(), true, $this->manager);
        $void = TestServices::get(InvoiceVoidService::class);
        $key = (string) uuid();
        $this->conflict(fn () => $void->void($invoice, 'Trả hàng kiểm thử', 'tien_mat', $key, false, true, $this->manager));
        $void->void($invoice, 'Trả hàng kiểm thử', 'tien_mat', $key, true, true, $this->manager);
        $void->void($invoice, 'Trả hàng kiểm thử', 'tien_mat', $key, true, true, $this->manager);
        $this->assertSame(1, (int) Domain::row('san_pham', 'ma_san_pham', $product)->ton_kho);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM bien_dong_kho WHERE loai = ?', ['hoan_ban']));
        $this->assertSame('completed', Domain::row('lich_hen', 'ma_lich_hen', $id)->trang_thai);
        $replacement = $s->draft($this->customer, $this->manager, null, $invoice);
        $s->addLine($replacement, 'dich_vu', $id, 1, $this->manager);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don = ?', [$replacement]));
    }

    public function test_tc30_cash_and_refund_are_reported_in_their_own_period(): void
    {
        Time::setTestNow(Time::parse('2026-10-31 02:00:00', 'UTC'));
        $card = $this->card();
        $line = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $card->ma_chi_tiet_hoa_don);
        Time::setTestNow(Time::parse('2026-11-02 02:00:00', 'UTC'));
        TestServices::get(InvoiceVoidService::class)->void($line->ma_hoa_don, 'Hủy giao dịch kiểm thử', 'tien_mat', (string) uuid(), true, true, $this->manager);
        $s = TestServices::get(ReportService::class);
        $oct = $s->period('2026-10-01', '2026-10-31', $this->manager);
        $nov = $s->period('2026-11-01', '2026-11-30', $this->manager);
        $this->assertSame('1600000', $oct['thuc_thu']);
        $this->assertSame('-1600000', $nov['thuc_thu']);
        $this->assertSame('-1600000', $nov['phan_loai']['mua_the']);
    }

    public function test_tc31_correction_is_manager_only_and_cannot_refund_twice(): void
    {
        $card = $this->card();
        $d = $this->detail($card);
        $id = $this->booking('09:00', $d);
        $id2 = $this->booking('10:30', $d);
        $this->complete($id);
        $s = TestServices::get(CardService::class);
        $usage = (int) DB::scalar('SELECT ma_su_dung_the FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$id]);
        $this->conflict(fn () => $s->request($card->ma_the_lieu_trinh, 'hoan_luot', 'Thiếu lần dùng', $this->manager), 422);
        $r = $s->request($card->ma_the_lieu_trinh, 'hoan_luot', 'Ghi sai', $this->manager, $usage);
        $this->conflict(fn () => $s->decide($r, true, 'Duyệt', $this->tech), 403);
        $s->decide($r, true, 'Duyệt', $this->manager);
        $s->decide($r, true, 'Duyệt', $this->manager);
        $this->assertSame(10, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $d)->so_luot_con_lai);
        $this->assertSame('cancelled', Domain::row('lich_hen', 'ma_lich_hen', $id)->trang_thai);
        $this->conflict(fn () => $s->request($card->ma_the_lieu_trinh, 'hoan_luot', 'Hoàn lại lần nữa', $this->manager, $usage));

        $bookings = TestServices::get(BookingService::class);
        Time::setTestNow(Time::parse('2026-08-31 03:30:00', 'UTC'));
        $bookings->transition($id2, 'check-in', $this->manager);
        $bookings->transition($id2, 'bat-dau', $this->tech);
        Time::setTestNow(Time::parse('2026-08-31 04:15:00', 'UTC'));
        $bookings->transition($id2, 'hoan-thanh', $this->tech);
        $usage2 = (int) DB::scalar('SELECT ma_su_dung_the FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$id2]);
        $revoke = $s->request($card->ma_the_lieu_trinh, 'thu_hoi', 'Thu hồi thẻ', $this->manager);
        $s->decide($revoke, true, 'Xác nhận thu hồi', $this->manager);
        $this->conflict(fn () => $s->request($card->ma_the_lieu_trinh, 'hoan_luot', 'Thẻ đã thu hồi', $this->manager, $usage2));
    }

    protected function startedAppointment(): int
    {
        $id = $this->booking();
        Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
        $bookings = TestServices::get(BookingService::class);
        $bookings->transition($id, 'check-in', $this->manager);
        $bookings->transition($id, 'bat-dau', $this->tech);

        return $id;
    }

    protected function extraService(string $code): int
    {
        return Domain::insert('dich_vu', [
            'ma_danh_muc_dich_vu' => DB::scalar('SELECT ma_danh_muc_dich_vu FROM danh_muc_dich_vu LIMIT '.(1), []),
            'ma_hien_thi' => $code,
            'ten' => 'Dịch vụ '.$code,
            'gia_ban' => 150000,
            'thoi_luong_phut' => 30,
            'khoang_cach_ngay' => 0,
            'dang_hoat_dong' => 1,
        ]);
    }

    public function test_regression_revoke_preserves_appointment_switched_to_money(): void
    {
        $card = $this->card();
        $appointment = $this->booking('09:00', $this->detail($card));
        TestServices::get(BookingService::class)->confirm($appointment, $this->shift, null, $this->manager);
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]);
        $usageRow = (array) $usage;
        $appointmentRow = (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment);
        $this->assertSame('released', $usage->trang_thai);
        $this->assertSame('confirmed', $appointmentRow['trang_thai']);
        $this->assertSame('tien', $appointmentRow['cach_thanh_toan']);

        $cards = TestServices::get(CardService::class);
        $request = $cards->request($card->ma_the_lieu_trinh, 'thu_hoi', 'Thu hồi thẻ', $this->manager);
        $cards->decide($request, true, 'Đồng ý thu hồi', $this->manager);

        $this->assertSame($appointmentRow, (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment));
        $this->assertSame($usageRow, (array) DB::one('SELECT * FROM lich_su_dung_the WHERE ma_su_dung_the = ? LIMIT '.(1), [$usage->ma_su_dung_the]));
        $this->assertSame('revoked', Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->trang_thai_quan_tri);
        $this->assertSame('approved', Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $request)->trang_thai);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong = ? AND ma_doi_tuong = ?', ['card.release', $usage->ma_su_dung_the]));
        foreach (['booking.confirm', 'card.request', 'card.revoke', 'card.decision'] as $action) {
            $this->assertGreaterThan(0, (int) DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong = ?', [$action]), $action);
        }
    }

    public function test_regression_revoke_preserves_in_progress_appointment_switched_to_money(): void
    {
        $card = $this->card();
        $appointment = $this->booking('09:00', $this->detail($card));
        TestServices::get(BookingService::class)->confirm($appointment, $this->shift, null, $this->manager);
        Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
        $bookings = TestServices::get(BookingService::class);
        $bookings->transition($appointment, 'check-in', $this->manager);
        $bookings->transition($appointment, 'bat-dau', $this->tech);
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]);
        $usageRow = (array) $usage;
        $appointmentRow = (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment);
        $this->assertSame('in_progress', $appointmentRow['trang_thai']);
        $this->assertSame('tien', $appointmentRow['cach_thanh_toan']);
        $this->assertSame('released', $usageRow['trang_thai']);

        $cards = TestServices::get(CardService::class);
        $request = $cards->request($card->ma_the_lieu_trinh, 'thu_hoi', 'Thu hồi thẻ', $this->manager);
        $cards->decide($request, true, 'Đồng ý thu hồi', $this->manager);

        $this->assertSame($appointmentRow, (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment));
        $this->assertSame($usageRow, (array) DB::one('SELECT * FROM lich_su_dung_the WHERE ma_su_dung_the = ? LIMIT '.(1), [$usage->ma_su_dung_the]));
        $this->assertSame('revoked', Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->trang_thai_quan_tri);
        $this->assertSame('approved', Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $request)->trang_thai);
    }

    public function test_regression_revoke_active_held_confirmation_cancels_and_releases(): void
    {
        $card = $this->card();
        $detail = $this->detail($card);
        $appointment = $this->booking('09:00', $detail);
        $cards = TestServices::get(CardService::class);
        $request = $cards->request($card->ma_the_lieu_trinh, 'thu_hoi', 'Thu hồi thẻ', $this->manager);
        $cards->decide($request, true, 'Đồng ý thu hồi', $this->manager);

        $appointmentRow = Domain::row('lich_hen', 'ma_lich_hen', $appointment);
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]);
        $this->assertSame('cancelled', $appointmentRow->trang_thai);
        $this->assertSame('Đồng ý thu hồi', $appointmentRow->ly_do_ket_thuc);
        $this->assertSame('released', $usage->trang_thai);
        $this->assertNotNull($usage->giai_phong_at);
        $this->assertSame('Đồng ý thu hồi', $usage->ly_do);
        $this->assertSame(10, (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $detail)->so_luot_con_lai);
        $this->assertSame('revoked', Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->trang_thai_quan_tri);
        $this->assertSame('approved', Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $request)->trang_thai);
    }

    public function test_regression_revoke_rejects_active_held_in_progress_without_changes(): void
    {
        $card = $this->card();
        $appointment = $this->booking('09:00', $this->detail($card));
        Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
        $bookings = TestServices::get(BookingService::class);
        $bookings->transition($appointment, 'check-in', $this->manager);
        $bookings->transition($appointment, 'bat-dau', $this->tech);
        $cards = TestServices::get(CardService::class);
        $request = $cards->request($card->ma_the_lieu_trinh, 'thu_hoi', 'Thu hồi thẻ', $this->manager);

        $cardRow = (array) Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh);
        $appointmentRow = (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment);
        $usageRow = (array) DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]);
        $requestRow = (array) Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $request);
        $audits = (int) DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong', []);

        $this->conflict(fn () => $cards->decide($request, true, 'Đồng ý thu hồi', $this->manager));

        $this->assertSame($cardRow, (array) Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh));
        $this->assertSame($appointmentRow, (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment));
        $this->assertSame($usageRow, (array) DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]));
        $this->assertSame($requestRow, (array) Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $request));
        $this->assertSame($audits, (int) DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong', []));
        $this->assertSame('in_progress', $appointmentRow['trang_thai']);
        $this->assertSame('held', $usageRow['trang_thai']);
        $this->assertSame('pending', $requestRow['trang_thai']);
        $this->assertSame('active', $cardRow['trang_thai_quan_tri']);
    }

    public function test_regression_void_card_sale_preserves_confirmed_money_appointment(): void
    {
        $card = $this->card();
        $appointment = $this->booking('09:00', $this->detail($card));
        TestServices::get(BookingService::class)->confirm($appointment, $this->shift, null, $this->manager);
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]);
        $usageRow = (array) $usage;
        $appointmentRow = (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment);
        $invoice = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $card->ma_chi_tiet_hoa_don)->ma_hoa_don;

        TestServices::get(InvoiceVoidService::class)->void($invoice, 'Hủy giao dịch', 'tien_mat', (string) uuid(), true, true, $this->manager);

        $this->assertSame('cancelled', Domain::row('hoa_don', 'ma_hoa_don', $invoice)->trang_thai);
        $this->assertSame($appointmentRow, (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment));
        $this->assertSame($usageRow, (array) DB::one('SELECT * FROM lich_su_dung_the WHERE ma_su_dung_the = ? LIMIT '.(1), [$usage->ma_su_dung_the]));
        $this->assertSame('confirmed', $appointmentRow['trang_thai']);
        $this->assertSame('tien', $appointmentRow['cach_thanh_toan']);
        $this->assertSame('released', $usageRow['trang_thai']);
        $this->assertSame('revoked', Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->trang_thai_quan_tri);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM dieu_chinh_hoa_don WHERE ma_hoa_don = ?', [$invoice]));
    }

    public function test_regression_void_card_sale_allows_in_progress_money_appointment(): void
    {
        $card = $this->card();
        $appointment = $this->booking('09:00', $this->detail($card));
        TestServices::get(BookingService::class)->confirm($appointment, $this->shift, null, $this->manager);
        Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
        $bookings = TestServices::get(BookingService::class);
        $bookings->transition($appointment, 'check-in', $this->manager);
        $bookings->transition($appointment, 'bat-dau', $this->tech);
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]);
        $usageRow = (array) $usage;
        $appointmentRow = (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment);
        $invoice = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $card->ma_chi_tiet_hoa_don)->ma_hoa_don;

        TestServices::get(InvoiceVoidService::class)->void($invoice, 'Hủy giao dịch', 'tien_mat', (string) uuid(), true, true, $this->manager);

        $this->assertSame('cancelled', Domain::row('hoa_don', 'ma_hoa_don', $invoice)->trang_thai);
        $this->assertSame($appointmentRow, (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment));
        $this->assertSame($usageRow, (array) DB::one('SELECT * FROM lich_su_dung_the WHERE ma_su_dung_the = ? LIMIT '.(1), [$usage->ma_su_dung_the]));
        $this->assertSame('in_progress', $appointmentRow['trang_thai']);
        $this->assertSame('tien', $appointmentRow['cach_thanh_toan']);
        $this->assertSame('revoked', Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh)->trang_thai_quan_tri);
    }

    public function test_regression_void_rejects_real_in_progress_card_without_changes(): void
    {
        $card = $this->card();
        $appointment = $this->booking('09:00', $this->detail($card));
        Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
        $bookings = TestServices::get(BookingService::class);
        $bookings->transition($appointment, 'check-in', $this->manager);
        $bookings->transition($appointment, 'bat-dau', $this->tech);
        $invoice = Domain::row('chi_tiet_hoa_don', 'ma_chi_tiet_hoa_don', $card->ma_chi_tiet_hoa_don)->ma_hoa_don;

        $invoiceRow = (array) Domain::row('hoa_don', 'ma_hoa_don', $invoice);
        $cardRow = (array) Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh);
        $paymentRow = (array) DB::one('SELECT * FROM thanh_toan WHERE ma_hoa_don = ? LIMIT '.(1), [$invoice]);
        $appointmentRow = (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment);
        $usageRow = (array) DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]);
        $refunds = (int) DB::scalar('SELECT COUNT(*) FROM dieu_chinh_hoa_don', []);
        $audits = (int) DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong', []);

        $this->conflict(fn () => TestServices::get(InvoiceVoidService::class)->void($invoice, 'Hủy giao dịch', 'tien_mat', (string) uuid(), true, true, $this->manager));

        $this->assertSame($invoiceRow, (array) Domain::row('hoa_don', 'ma_hoa_don', $invoice));
        $this->assertSame($cardRow, (array) Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh));
        $this->assertSame($paymentRow, (array) DB::one('SELECT * FROM thanh_toan WHERE ma_hoa_don = ? LIMIT '.(1), [$invoice]));
        $this->assertSame($appointmentRow, (array) Domain::row('lich_hen', 'ma_lich_hen', $appointment));
        $this->assertSame($usageRow, (array) DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$appointment]));
        $this->assertSame($refunds, (int) DB::scalar('SELECT COUNT(*) FROM dieu_chinh_hoa_don', []));
        $this->assertSame($audits, (int) DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong', []));
        $this->assertSame('paid', $invoiceRow['trang_thai']);
        $this->assertSame('active', $cardRow['trang_thai_quan_tri']);
        $this->assertSame('in_progress', $appointmentRow['trang_thai']);
        $this->assertSame('held', $usageRow['trang_thai']);
    }
}
