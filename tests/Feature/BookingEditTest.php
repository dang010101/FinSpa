<?php
namespace Tests\Feature;

use App\Controllers\Services;
use App\Services\SeedService;
use App\Services\Spa\{BookingService, CheckoutService, Domain};
use App\Support\{Database as DB, Time};
use Tests\TestCase;

class BookingEditTest extends TestCase
{
    private object $manager;
    private object $receptionist;
    private object $tech;
    private object $tech2;
    private int $serviceA;
    private int $serviceB;
    private int $shift1;
    private int $shift2;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow(Domain::local('2026-08-31 08:00'));
        (new SeedService())->run('TestPassword123!');
        DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager = DB::one("SELECT * FROM nhan_vien WHERE vai_tro='quan_ly' LIMIT 1");
        $this->receptionist = DB::one("SELECT * FROM nhan_vien WHERE vai_tro='le_tan' LIMIT 1");
        $techs = DB::all("SELECT * FROM nhan_vien WHERE vai_tro='ky_thuat' ORDER BY ma_nhan_vien ASC LIMIT 2");
        $this->tech = $techs[0];
        $this->tech2 = $techs[1];

        DB::execute('UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay=?', [
            json_encode([['tu' => '08:00', 'den' => '12:00'], ['tu' => '13:00', 'den' => '20:00']]),
            'MON',
        ]);

        $cat = (int) DB::scalar('SELECT ma_danh_muc_dich_vu FROM danh_muc_dich_vu WHERE dang_hoat_dong=1 LIMIT 1');
        $this->serviceA = Domain::insert('dich_vu', [
            'ma_danh_muc_dich_vu' => $cat,
            'ma_hien_thi' => 'EDITA',
            'ten' => 'Chăm sóc cơ bản A',
            'gia_ban' => 250000,
            'thoi_luong_phut' => 45,
            'khoang_cach_ngay' => 0,
            'dang_hoat_dong' => 1,
        ]);
        $this->serviceB = Domain::insert('dich_vu', [
            'ma_danh_muc_dich_vu' => $cat,
            'ma_hien_thi' => 'EDITB',
            'ten' => 'Trị liệu chuyên sâu B',
            'gia_ban' => 450000,
            'thoi_luong_phut' => 60,
            'khoang_cach_ngay' => 3,
            'dang_hoat_dong' => 1,
        ]);
        $tpl = Domain::insert('ca_lam_viec', ['ten' => 'Ca thử sửa lịch', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '20:00', 'dang_hoat_dong' => 1]);
        $this->shift1 = Domain::insert('lich_lam_viec', [
            'ma_nhan_vien' => $this->tech->ma_nhan_vien,
            'ma_ca_lam_viec' => $tpl,
            'ngay_lam_viec' => '2026-08-31',
            'gio_bat_dau' => '08:00',
            'gio_ket_thuc' => '20:00',
            'trang_thai' => 'working',
        ]);
        $this->shift2 = Domain::insert('lich_lam_viec', [
            'ma_nhan_vien' => $this->tech2->ma_nhan_vien,
            'ma_ca_lam_viec' => $tpl,
            'ngay_lam_viec' => '2026-08-31',
            'gio_bat_dau' => '08:00',
            'gio_ket_thuc' => '20:00',
            'trang_thai' => 'working',
        ]);
    }

    private function createOnlinePending(string $phone = '0981112233', string $time = '11:00'): int
    {
        return Services::booking()->create([
            'ho_ten' => 'Khách cần sửa lịch',
            'so_dien_thoai' => $phone,
            'ma_dich_vu' => $this->serviceA,
            'bat_dau_at' => '2026-08-31 ' . $time,
            'ghi_chu' => 'Ghi chú ban đầu',
        ]);
    }

    private function issueCardFor(int $customerId, int $serviceId): int
    {
        $pkg = Domain::insert('loai_the', [
            'ma_goi' => 'EDIT-PKG-' . $serviceId . '-' . random_int(100, 999),
            'ten' => 'Thẻ dịch vụ ' . $serviceId,
            'hinh_thuc' => 'chuyen_biet',
            'phien_ban' => 1,
            'gia_ban' => 1500000,
            'thoi_han_thang' => 6,
            'dang_ban' => 1,
        ]);
        Domain::insert('chi_tiet_loai_the', [
            'ma_loai_the' => $pkg,
            'ma_dich_vu' => $serviceId,
            'so_buoi' => 5,
            'gia_le_tham_chieu' => 300000,
        ]);
        $checkout = Services::checkout();
        $inv = $checkout->draft($customerId, $this->manager);
        $checkout->addLine($inv, 'mua_the', $pkg, 1, $this->manager);
        $checkout->pay($inv, 'tien_mat', uuid(), true, $this->manager);
        $cardId = (int) DB::scalar('SELECT t.ma_the_lieu_trinh FROM the_lieu_trinh t JOIN chi_tiet_hoa_don d ON d.ma_chi_tiet_hoa_don=t.ma_chi_tiet_hoa_don WHERE d.ma_hoa_don=? LIMIT 1', [$inv]);
        return (int) DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh=? AND ma_dich_vu=? LIMIT 1', [$cardId, $serviceId]);
    }

    public function test_booking_edit_pending_updates_service_time_note_and_deadline_without_forcing_confirm(): void
    {
        $id = $this->createOnlinePending('0981112233', '11:00');
        $this->actingAs($this->manager);

        $this->get('/admin/lich-hen')->assertOk()
            ->assertSee('/admin/lich-hen/' . $id . '/sua')
            ->assertSee('Sửa');
        $this->get('/admin/lich-hen/' . $id)->assertOk()
            ->assertSee('/admin/lich-hen/' . $id . '/sua')
            ->assertSee('Sửa lịch hẹn');
        $this->get('/admin/lich-hen/' . $id . '/sua')->assertOk()
            ->assertSee('Sửa lịch hẹn')
            ->assertSee('name="ma_dich_vu"')
            ->assertSee('name="bat_dau_at"')
            ->assertSee('name="ma_lich_lam_viec"')
            ->assertSee('name="ghi_chu"')
            ->assertSee('Trị liệu chuyên sâu B');

        // Move from 11:00 (45m) to 15:00 (60m), staying pending (no shift chosen).
        $this->post('/admin/lich-hen/' . $id . '/sua', [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31T15:00',
            'ma_lich_lam_viec' => '',
            'ghi_chu' => 'Khách gọi đổi sang 15h và dịch vụ B',
        ])->assertRedirect('/admin/lich-hen/' . $id);

        $updated = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame('pending', $updated->trang_thai);
        $this->assertNull($updated->ma_lich_lam_viec);
        $this->assertSame($this->serviceB, (int) $updated->ma_dich_vu);
        $this->assertSame(60, (int) $updated->thoi_luong_phut);
        $this->assertSame(3, (int) $updated->khoang_cach_ngay);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 15:00')), $updated->bat_dau_at);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 16:00')), $updated->ket_thuc_giu_cho_at);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 13:00')), $updated->cho_xac_nhan_den);
        $this->assertSame('Khách gọi đổi sang 15h và dịch vụ B', $updated->ghi_chu);
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='booking.update' AND ma_doi_tuong=?", [$id]));

        // Move to 09:30 when now is 08:30 (less than 2h ahead): deadline falls back to start (09:30), not already expired.
        Time::setTestNow(Domain::local('2026-08-31 08:30'));
        $this->postJson('/admin/lich-hen/' . $id . '/sua', [
            'ma_dich_vu' => $this->serviceA,
            'bat_dau_at' => '2026-08-31 09:30',
            'ghi_chu' => 'Khách đổi sớm hơn',
        ])->assertOk();
        $earlier = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 09:30')), $earlier->cho_xac_nhan_den);
        $this->assertTrue(BookingService::editable($earlier));
    }

    public function test_booking_edit_pending_with_shift_confirms_and_enforces_roles_and_csrf(): void
    {
        $customer = Domain::customer('Khách cần sửa lịch', '0981112234');
        $detailB = $this->issueCardFor($customer->ma_khach_hang, $this->serviceB);
        $id = $this->createOnlinePending('0981112234', '11:00');
        $url = '/admin/lich-hen/' . $id . '/sua';
        $payload = [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 14:00',
            'ma_lich_lam_viec' => $this->shift1,
            'ghi_chu' => 'Xác nhận sau khi gọi khách',
        ];

        $this->postJson($url, $payload)->assertUnauthorized();

        $this->actingAs($this->tech);
        $this->get($url)->assertForbidden();
        $this->postJson($url, $payload)->assertForbidden();

        $this->actingAs($this->receptionist);
        $this->omitCsrf = true;
        $this->postJson($url, $payload)->assertStatus(419);
        $this->omitCsrf = false;

        // Pending without shift cannot attach a card benefit.
        $this->postJson($url, [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 14:00',
            'ma_chi_tiet_the' => $detailB,
        ])->assertStatus(422);

        // Selecting a shift on a pending edit confirms immediately and can hold a matching card turn.
        $this->post($url, $payload + ['ma_chi_tiet_the' => $detailB])->assertRedirect('/admin/lich-hen/' . $id);
        $confirmed = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame('confirmed', $confirmed->trang_thai);
        $this->assertSame($this->serviceB, (int) $confirmed->ma_dich_vu);
        $this->assertSame($this->shift1, (int) $confirmed->ma_lich_lam_viec);
        $this->assertSame($this->receptionist->ma_nhan_vien, $confirmed->ma_nv_phan_cong);
        $this->assertSame('the', $confirmed->cach_thanh_toan);
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen=?', [$id]);
        $this->assertSame('held', $usage->trang_thai);
        $this->assertSame($detailB, (int) $usage->ma_chi_tiet_the);
    }

    public function test_booking_edit_confirmed_handles_card_release_and_swap_on_service_change(): void
    {
        $customer = Domain::customer('Khách có hai thẻ', '0981112235');
        $detailA = $this->issueCardFor($customer->ma_khach_hang, $this->serviceA);
        $detailB = $this->issueCardFor($customer->ma_khach_hang, $this->serviceB);

        $id = Services::booking()->create([
            'ho_ten' => $customer->ho_ten,
            'so_dien_thoai' => $customer->so_dien_thoai,
            'ma_dich_vu' => $this->serviceA,
            'bat_dau_at' => '2026-08-31 09:00',
            'ma_lich_lam_viec' => $this->shift1,
            'ma_chi_tiet_the' => $detailA,
        ], $this->manager);

        $this->actingAs($this->manager);
        $url = '/admin/lich-hen/' . $id . '/sua';

        // Confirmed booking must keep a shift.
        $this->postJson($url, [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 10:00',
            'ma_lich_lam_viec' => '',
        ])->assertStatus(422);

        // Passing old Service A card while switching to Service B must be rejected cleanly.
        $this->postJson($url, [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 10:00',
            'ma_lich_lam_viec' => $this->shift2,
            'ma_chi_tiet_the' => $detailA,
        ])->assertStatus(409);
        $this->assertSame($this->serviceA, (int) Domain::row('lich_hen', 'ma_lich_hen', $id)->ma_dich_vu);

        // Switching to Service B without a card releases Service A's hold and switches payment to cash.
        $this->postJson($url, [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 14:00',
            'ma_lich_lam_viec' => $this->shift2,
            'ma_chi_tiet_the' => '',
            'ghi_chu' => 'Đổi sang dịch vụ B trả tiền',
        ])->assertOk();

        $afterCash = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame($this->serviceB, (int) $afterCash->ma_dich_vu);
        $this->assertSame($this->shift2, (int) $afterCash->ma_lich_lam_viec);
        $this->assertSame('tien', $afterCash->cach_thanh_toan);
        $this->assertSame(60, (int) $afterCash->thoi_luong_phut);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 15:00')), $afterCash->ket_thuc_giu_cho_at);
        $usage = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen=?', [$id]);
        $this->assertSame('released', $usage->trang_thai);
        $this->assertSame('Đổi dịch vụ lịch hẹn', $usage->ly_do);

        // Now attach Service B's card benefit and move to 16:00.
        $this->postJson($url, [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 16:00',
            'ma_lich_lam_viec' => $this->shift1,
            'ma_chi_tiet_the' => $detailB,
        ])->assertOk();
        $afterCard = Domain::row('lich_hen', 'ma_lich_hen', $id);
        $this->assertSame('the', $afterCard->cach_thanh_toan);
        $usage2 = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen=?', [$id]);
        $this->assertSame('held', $usage2->trang_thai);
        $this->assertSame($detailB, (int) $usage2->ma_chi_tiet_the);
    }

    public function test_booking_edit_rejects_disallowed_states_conflicts_and_invalid_inputs(): void
    {
        $this->actingAs($this->manager);

        // 1) Checked-in booking cannot be edited.
        $checkedInId = Services::booking()->create([
            'ho_ten' => 'Khách đã check-in',
            'so_dien_thoai' => '0981112236',
            'ma_dich_vu' => $this->serviceA,
            'bat_dau_at' => '2026-08-31 09:00',
            'ma_lich_lam_viec' => $this->shift1,
        ], $this->manager);
        Time::setTestNow(Domain::local('2026-08-31 09:00'));
        Services::booking()->transition($checkedInId, 'check-in', $this->manager);
        $this->get('/admin/lich-hen/' . $checkedInId)->assertOk()->assertDontSee('/sua');
        $this->get('/admin/lich-hen/' . $checkedInId . '/sua')->assertStatus(409)
            ->assertSee('href="/admin/lich-hen/' . $checkedInId . '"');
        $this->postJson('/admin/lich-hen/' . $checkedInId . '/sua', [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 15:00',
            'ma_lich_lam_viec' => $this->shift1,
        ])->assertStatus(409);

        // 2) Completed and cancelled bookings cannot be edited.
        Services::booking()->transition($checkedInId, 'hoan-thanh', $this->tech);
        $this->get('/admin/lich-hen/' . $checkedInId . '/sua')->assertStatus(409);
        $this->postJson('/admin/lich-hen/' . $checkedInId . '/sua', [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 15:00',
            'ma_lich_lam_viec' => $this->shift1,
        ])->assertStatus(409);

        // 3) Expired pending booking cannot be edited.
        Time::setTestNow(Domain::local('2026-08-31 08:00'));
        $expiredId = $this->createOnlinePending('0981112237', '11:00');
        Time::setTestNow(Domain::local('2026-08-31 09:00')); // exact 2h deadline
        $this->get('/admin/lich-hen/' . $expiredId . '/sua')->assertStatus(409);
        $this->postJson('/admin/lich-hen/' . $expiredId . '/sua', [
            'ma_dich_vu' => $this->serviceB,
            'bat_dau_at' => '2026-08-31 16:00',
        ])->assertStatus(409);

        // 4) Conflict, off-grid time, inactive service, and outside opening hours.
        Time::setTestNow(Domain::local('2026-08-31 08:00'));
        $editableId = Services::booking()->create([
            'ho_ten' => 'Khách đổi lịch',
            'so_dien_thoai' => '0981112238',
            'ma_dich_vu' => $this->serviceA,
            'bat_dau_at' => '2026-08-31 10:00',
            'ma_lich_lam_viec' => $this->shift1,
        ], $this->manager);
        // Another booking on shift1 at 14:00-15:00 (45+15m).
        Services::booking()->create([
            'ho_ten' => 'Khách giữ chỗ',
            'so_dien_thoai' => '0981112239',
            'ma_dich_vu' => $this->serviceA,
            'bat_dau_at' => '2026-08-31 14:00',
            'ma_lich_lam_viec' => $this->shift1,
        ], $this->manager);

        $before = json_encode(Domain::row('lich_hen', 'ma_lich_hen', $editableId));
        $url = '/admin/lich-hen/' . $editableId . '/sua';

        // Off-grid minute (10:05).
        $this->postJson($url, ['ma_dich_vu' => $this->serviceA, 'bat_dau_at' => '2026-08-31 10:05', 'ma_lich_lam_viec' => $this->shift1])->assertStatus(422);
        // Past time.
        $this->postJson($url, ['ma_dich_vu' => $this->serviceA, 'bat_dau_at' => '2026-08-31 07:30', 'ma_lich_lam_viec' => $this->shift1])->assertStatus(422);
        // Outside opening hours (lunch break 12:00-13:00).
        $this->postJson($url, ['ma_dich_vu' => $this->serviceA, 'bat_dau_at' => '2026-08-31 12:00', 'ma_lich_lam_viec' => $this->shift1])->assertStatus(409);
        // Overlapping shift1 at 14:15.
        $this->postJson($url, ['ma_dich_vu' => $this->serviceA, 'bat_dau_at' => '2026-08-31 14:15', 'ma_lich_lam_viec' => $this->shift1])->assertStatus(409);
        // Inactive service.
        Domain::update('dich_vu', 'ma_dich_vu', $this->serviceB, ['dang_hoat_dong' => 0]);
        $this->postJson($url, ['ma_dich_vu' => $this->serviceB, 'bat_dau_at' => '2026-08-31 16:00', 'ma_lich_lam_viec' => $this->shift2])->assertStatus(422);

        $this->assertSame($before, json_encode(Domain::row('lich_hen', 'ma_lich_hen', $editableId)));

        // Error navigation checks for HTML edit POSTs.
        $this->post($url, ['ma_dich_vu' => $this->serviceA, 'bat_dau_at' => '2026-08-31 14:15', 'ma_lich_lam_viec' => $this->shift1])
            ->assertStatus(409)
            ->assertSee('href="' . $url . '"');
        $this->post($url, ['ma_dich_vu' => '', 'bat_dau_at' => ''])
            ->assertRedirect($url);
        $this->post('/admin/lich-hen/999999/sua', ['ma_dich_vu' => $this->serviceA, 'bat_dau_at' => '2026-08-31 16:00'])
            ->assertStatus(404)
            ->assertSee('href="/admin/lich-hen"');
        $this->post($url, ['ma_dich_vu' => 999999, 'bat_dau_at' => '2026-08-31 16:00', 'ma_lich_lam_viec' => $this->shift1])
            ->assertStatus(404)
            ->assertSee('href="' . $url . '"');

        // 5) Once an appointment is on an active invoice, changing its service is blocked while rescheduling time still works.
        Domain::update('dich_vu', 'ma_dich_vu', $this->serviceB, ['dang_hoat_dong' => 1]);
        $custId = (int) Domain::row('lich_hen', 'ma_lich_hen', $editableId)->ma_khach_hang;
        $draftId = Services::checkout()->draft($custId, $this->manager);
        $serviceRowA = Domain::row('dich_vu', 'ma_dich_vu', $this->serviceA);
        Domain::insert('chi_tiet_hoa_don', [
            'ma_hoa_don' => $draftId,
            'loai' => 'dich_vu',
            'ma_dich_vu' => $this->serviceA,
            'ma_lich_hen' => $editableId,
            'ten_snapshot' => $serviceRowA->ten,
            'don_vi_snapshot' => 'Lượt',
            'so_luong' => 1,
            'don_gia' => $serviceRowA->gia_ban,
            'tien_hang' => $serviceRowA->gia_ban,
            'tien_giam' => 0,
            'thanh_tien' => $serviceRowA->gia_ban,
        ]);
        $this->postJson($url, ['ma_dich_vu' => $this->serviceB, 'bat_dau_at' => '2026-08-31 16:00', 'ma_lich_lam_viec' => $this->shift2])
            ->assertStatus(409);
        $this->postJson($url, ['ma_dich_vu' => $this->serviceA, 'bat_dau_at' => '2026-08-31 16:00', 'ma_lich_lam_viec' => $this->shift2])
            ->assertOk();
    }
}
