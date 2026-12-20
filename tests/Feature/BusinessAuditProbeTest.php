<?php
namespace Tests\Feature;

use App\Services\Spa\{AvailabilityService,BookingService,CardService,CatalogService,Domain};
use App\Support\{Database as DB,Time};
use Tests\TestServices;

/** Confirmed audit defects and regression coverage; included in the standard suite. */
class BusinessAuditProbeTest extends BusinessRulesTest
{
    private function afternoonShift(object $employee): int
    {
        $template=Domain::insert('ca_lam_viec',['ten'=>'Chiều audit','gio_bat_dau'=>'13:00','gio_ket_thuc'=>'17:00','dang_hoat_dong'=>1]);
        return Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$employee->ma_nhan_vien,'ma_ca_lam_viec'=>$template,'ngay_lam_viec'=>'2026-08-31','gio_bat_dau'=>'13:00','gio_ket_thuc'=>'17:00','trang_thai'=>'working']);
    }

    private function startMorning(): int
    {
        $id=$this->booking('10:00');
        Time::setTestNow(Domain::local('2026-08-31 10:00'));
        $service=TestServices::get(BookingService::class);
        $service->transition($id,'check-in',$this->manager);
        $service->transition($id,'bat-dau',$this->manager);
        return $id;
    }

    public function test_audit_overdue_staff_cannot_start_another_shift(): void
    {
        $shift=$this->afternoonShift($this->tech);
        $id=TestServices::get(BookingService::class)->create(['ho_ten'=>'Khách chiều','so_dien_thoai'=>'0900000020','ma_dich_vu'=>$this->service,'bat_dau_at'=>'2026-08-31 13:00','ma_lich_lam_viec'=>$shift],$this->manager);
        $this->startMorning();
        Time::setTestNow(Domain::local('2026-08-31 13:00'));
        TestServices::get(BookingService::class)->transition($id,'check-in',$this->manager);
        $this->conflict(fn()=>TestServices::get(BookingService::class)->transition($id,'bat-dau',$this->manager));
    }

    public function test_audit_overdue_customer_cannot_start_with_another_employee(): void
    {
        $employee=$this->employee('ky_thuat','0900000003','tech_afternoon');
        $shift=$this->afternoonShift($employee);
        $id=TestServices::get(BookingService::class)->create(['ho_ten'=>'Khách thử','so_dien_thoai'=>'0900000010','ma_dich_vu'=>$this->service,'bat_dau_at'=>'2026-08-31 13:00','ma_lich_lam_viec'=>$shift],$this->manager);
        $this->startMorning();
        Time::setTestNow(Domain::local('2026-08-31 13:00'));
        TestServices::get(BookingService::class)->transition($id,'check-in',$this->manager);
        $this->conflict(fn()=>TestServices::get(BookingService::class)->transition($id,'bat-dau',$this->manager));
    }

    public function test_audit_valid_long_card_reason_can_be_rejected(): void
    {
        $card=$this->card();$service=new CardService();
        $reason=str_repeat('ệ',500);
        $id=$service->request($card->ma_the_lieu_trinh,'gia_han',$reason,$this->manager);
        $service->decide($id,false,'Không đồng ý',$this->manager);
        $row=Domain::row('dieu_chinh_the','ma_dieu_chinh_the',$id);
        $this->assertSame('rejected',$row->trang_thai);
        $this->assertSame($reason."\nQuyết định: Không đồng ý",$row->ly_do);
    }

    public function test_audit_changing_hours_key_cannot_invalidate_running_appointment(): void
    {
        DB::execute('UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay=?',[json_encode([['tu'=>'13:00','den'=>'17:00']]),'MON']);
        $catalog=new CatalogService();
        $id=$catalog->save('gio-hoat-dong',null,['khoa_ngay'=>'2026-08-31','dong_cua'=>0,'khung_gio'=>[['tu'=>'08:00','den'=>'12:00']]],$this->manager);
        $this->startMorning();Time::setTestNow(Domain::local('2026-08-31 10:01'));
        $this->conflict(fn()=>$catalog->save('gio-hoat-dong',$id,['khoa_ngay'=>'2026-09-01','dong_cua'=>1,'khung_gio'=>[]],$this->manager));
        $this->assertSame('2026-08-31',Domain::row('gio_hoat_dong','ma_gio_hoat_dong',$id)->khoa_ngay);
    }

    public function test_audit_public_package_hides_inactive_service_category(): void
    {
        DB::execute('UPDATE danh_muc_dich_vu SET dang_hoat_dong=0');
        $this->get('/goi-the')->assertOk()->assertDontSee('TEST-V1');
    }

    public function test_audit_cross_day_staff_and_customer_remain_busy(): void
    {
        Domain::insert('gio_hoat_dong',['khoa_ngay'=>'TUE','dong_cua'=>0,'khung_gio'=>json_encode([['tu'=>'08:00','den'=>'17:00']])]);
        $next=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>Domain::row('lich_lam_viec','ma_lich_lam_viec',$this->shift)->ma_ca_lam_viec,'ngay_lam_viec'=>'2026-09-01','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'12:00','trang_thai'=>'working']);
        $booking=TestServices::get(BookingService::class);
        $id=$booking->create(['ho_ten'=>'Ngày sau','so_dien_thoai'=>'0900000020','ma_dich_vu'=>$this->service,'bat_dau_at'=>'2026-09-01 10:00','ma_lich_lam_viec'=>$next],$this->manager);
        $this->startMorning();
        Time::setTestNow(Domain::local('2026-09-01 10:00'));
        $availability=new AvailabilityService();$service=Domain::row('dich_vu','ma_dich_vu',$this->service);
        $this->assertFalse($availability->available(Domain::row('lich_lam_viec','ma_lich_lam_viec',$next),$service,Domain::now(),Domain::now()->addMinutes(65),$id));
        $this->assertFalse($availability->customerAvailable($this->customer,$service,Domain::now(),Domain::now()->addMinutes(65),false));
        $booking->transition($id,'check-in',$this->manager);
        $this->conflict(fn()=>$booking->transition($id,'bat-dau',$this->manager));
    }

    public function test_audit_completion_releases_staff_and_customer_after_buffer(): void
    {
        $shift=$this->afternoonShift($this->tech);
        $id=$this->startMorning();
        Time::setTestNow(Domain::local('2026-08-31 12:00'));
        TestServices::get(BookingService::class)->transition($id,'hoan-thanh',$this->manager);
        $availability=new AvailabilityService();$service=Domain::row('dich_vu','ma_dich_vu',$this->service);
        $start=Domain::local('2026-08-31 13:00');$end=$start->addMinutes(65);
        $this->assertTrue($availability->available(Domain::row('lich_lam_viec','ma_lich_lam_viec',$shift),$service,$start,$end));
        $this->assertTrue($availability->customerAvailable($this->customer,$service,$start,$end,false));
    }

    public function test_audit_legacy_long_reason_upgrade_and_approval_preserve_data(): void
    {
        $card=$this->card();$service=new CardService();$reason=str_repeat('ệ',500);$decision=str_repeat('đ',500);
        // Simulate a pending request created under the previous 500-character schema.
        DB::execute('ALTER TABLE dieu_chinh_the MODIFY ly_do VARCHAR(500) COLLATE utf8mb4_unicode_ci NOT NULL');
        try {
            $id=$service->request($card->ma_the_lieu_trinh,'gia_han',$reason,$this->manager);
            $before=\App\Support\Maintenance::dataChecksums(DB::pdo());
            \App\Support\SchemaUpgrade::run();
            $this->assertSame($before,\App\Support\Maintenance::dataChecksums(DB::pdo()));
            \App\Support\SchemaUpgrade::run();
            $this->assertSame($before,\App\Support\Maintenance::dataChecksums(DB::pdo()));
            $service->decide($id,true,$decision,$this->manager);
            $row=Domain::row('dieu_chinh_the','ma_dieu_chinh_the',$id);
            $this->assertSame('approved',$row->trang_thai);
            $this->assertSame($reason."\nQuyết định: ".$decision,$row->ly_do);
            $this->assertSame(1,Domain::row('the_lieu_trinh','ma_the_lieu_trinh',$card->ma_the_lieu_trinh)->so_lan_gia_han);
        } finally { \App\Support\SchemaUpgrade::run(); }
    }

    public function test_audit_hours_protect_past_confirmed_and_new_key(): void
    {
        $this->booking('10:00');Time::setTestNow(Domain::local('2026-08-31 10:01'));
        $catalog=new CatalogService();$hours=DB::one('SELECT * FROM gio_hoat_dong WHERE khoa_ngay=?',['MON']);
        $this->conflict(fn()=>$catalog->save('gio-hoat-dong',$hours->ma_gio_hoat_dong,['khoa_ngay'=>'MON','dong_cua'=>1,'khung_gio'=>[]],$this->manager));
        $other=$catalog->save('gio-hoat-dong',null,['khoa_ngay'=>'2026-09-01','dong_cua'=>1,'khung_gio'=>[]],$this->manager);
        $this->conflict(fn()=>$catalog->save('gio-hoat-dong',$other,['khoa_ngay'=>'2026-08-31','dong_cua'=>1,'khung_gio'=>[]],$this->manager));
        $this->assertSame('2026-09-01',Domain::row('gio_hoat_dong','ma_gio_hoat_dong',$other)->khoa_ngay);
    }

    public function test_audit_package_eligibility_matches_home_consultation_and_checkout(): void
    {
        $this->get('/')->assertOk()->assertSee('Thẻ thử');
        $this->get('/goi-the')->assertOk()->assertSee('Thẻ thử');
        foreach(['category','service','sale','shape','empty'] as $inactive){
            DB::execute('UPDATE danh_muc_dich_vu SET dang_hoat_dong=?',[$inactive==='category'?0:1]);
            DB::execute('UPDATE dich_vu SET dang_hoat_dong=?',[$inactive==='service'?0:1]);
            DB::execute('UPDATE loai_the SET dang_ban=?',[$inactive==='sale'?0:1]);
            DB::execute('UPDATE loai_the SET hinh_thuc=?',[$inactive==='shape'?'combo':'chuyen_biet']);
            if($inactive==='empty')DB::execute('DELETE FROM chi_tiet_loai_the');
            $this->get('/')->assertOk()->assertDontSee('Thẻ thử');
            $this->get('/goi-the')->assertOk()->assertDontSee('Thẻ thử');
            $this->get('/dat-lich?goi_the='.$this->package)->assertOk()->assertDontSee('Thẻ thử');
            $this->conflict(fn()=>TestServices::get(\App\Services\Spa\CheckoutService::class)->package($this->package));
            $before=(int)DB::scalar('SELECT COUNT(*) FROM lich_hen');
            $this->postJson('/dat-lich',['ho_ten'=>'Khách thử','so_dien_thoai'=>'0900000010','ma_dich_vu'=>$this->service,'bat_dau_at'=>'2026-08-31 10:00','ma_goi_tu_van'=>$this->package])->assertStatus(422);
            $this->assertSame($before,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
        }
    }

    public function test_audit_hours_preserve_actual_overrun_and_allow_unrelated_day(): void
    {
        $this->startMorning();Time::setTestNow(Domain::local('2026-08-31 11:30'));
        $catalog=new CatalogService();$hours=DB::one('SELECT * FROM gio_hoat_dong WHERE khoa_ngay=?',['MON']);
        $this->conflict(fn()=>$catalog->save('gio-hoat-dong',$hours->ma_gio_hoat_dong,['khoa_ngay'=>'MON','dong_cua'=>0,'khung_gio'=>[['tu'=>'08:00','den'=>'11:15']]],$this->manager));
        $id=$catalog->save('gio-hoat-dong',null,['khoa_ngay'=>'TUE','dong_cua'=>1,'khung_gio'=>[]],$this->manager);
        $this->assertSame('TUE',Domain::row('gio_hoat_dong','ma_gio_hoat_dong',$id)->khoa_ngay);
    }
}
