<?php
namespace Tests\Feature;

use App\Controllers\Services;
use App\Services\SeedService;
use App\Services\Spa\{AvailabilityService,Domain};
use App\Support\{Database as DB,Maintenance,Time};
use Tests\TestCase;

class EveningHoursTest extends TestCase
{
    private object $manager;
    private object $tech;
    private int $template;
    private array $services;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow(Domain::local('2026-08-31 07:00'));
        (new SeedService())->run('TestPassword123!');
        DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager=DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ql'");
        $this->tech=DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ktv3'");
        $this->template=(int)DB::scalar("SELECT ma_ca_lam_viec FROM ca_lam_viec WHERE ten='Ca tối'");
        $this->services=array_map(fn($code)=>(int)DB::scalar('SELECT ma_dich_vu FROM dich_vu WHERE ma_hien_thi=?',[$code]),['DV02','DV01','DV07']);
    }

    private function shift(string $end='22:00',string $date='2026-08-31'): int
    {
        return Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>$this->template,'ngay_lam_viec'=>$date,'gio_bat_dau'=>'17:00','gio_ket_thuc'=>$end,'trang_thai'=>'working']);
    }

    private function slots(array $ids): array
    {
        return $this->getJson('/gio-trong?'.http_build_query(['dich_vu_ids'=>$ids,'ngay'=>'2026-08-31']))->assertOk()->json('data');
    }

    public function test_evening_defaults_are_twenty_two_and_creation_exposes_custom_hours(): void
    {
        $this->assertSame('22:00:00',Domain::row('ca_lam_viec','ma_ca_lam_viec',$this->template)->gio_ket_thuc);
        $this->assertSame([['tu'=>'08:00','den'=>'21:00']],json_decode(DB::scalar("SELECT khung_gio FROM gio_hoat_dong WHERE khoa_ngay='MON'"),true));
        $this->actingAs($this->manager);
        $this->get('/admin/lich-lam-viec/tao')->assertOk()->assertSee('17:00–22:00')->assertSee('name="gio_bat_dau"')->assertSee('name="gio_ket_thuc"')->assertSee('/admin/gio-hoat-dong');
    }

    public function test_evening_multi_service_can_be_created_and_confirmed_until_twenty_two(): void
    {
        DB::execute("UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay='MON'",[json_encode([['tu'=>'08:00','den'=>'22:00']])]);
        $shift=$this->shift();
        $slots=$this->slots($this->services);$times=array_column($slots,'gio');
        $this->assertContains('19:45',$times);$this->assertNotContains('20:00',$times);
        $this->assertSame('22:00',$slots[array_search('19:45',$times)]['ket_thuc']);
        $data=['ho_ten'=>'Khách ca tối','so_dien_thoai'=>'0981234567','ma_dich_vu_ids'=>$this->services,'bat_dau_at'=>'2026-08-31 19:45'];
        $this->postJson('/dat-lich',$data)->assertCreated();
        $this->actingAs($this->manager);
        foreach(DB::all('SELECT * FROM lich_hen ORDER BY bat_dau_at')as $row){
            $this->postJson('/admin/lich-hen/'.$row->ma_lich_hen.'/lien-he',['ket_qua'=>'khach_xac_nhan','ghi_chu'=>'Khách xác nhận phục vụ đến cuối ca tối'])->assertOk();
            $this->postJson('/admin/lich-hen/'.$row->ma_lich_hen.'/xac-nhan',['ma_lich_lam_viec'=>$shift])->assertOk();
        }
        $this->assertSame(3,(int)DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE trang_thai='confirmed'"));
        $this->assertSame('2026-08-31 15:00:00.000000',DB::scalar('SELECT MAX(ket_thuc_giu_cho_at) FROM lich_hen'));
    }

    public function test_evening_single_service_after_twenty_and_closing_buffer_are_enforced(): void
    {
        DB::execute("UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay='MON'",[json_encode([['tu'=>'08:00','den'=>'22:00']])]);
        $shift=$this->shift();$id=$this->services[1]; //45 minutes exact duration (no buffer).
        $slots=$this->slots([$id]);$times=array_column($slots,'gio');
        $this->assertContains('21:15',$times);$this->assertNotContains('21:30',$times);
        $legacy=$this->getJson('/gio-trong?'.http_build_query(['dich_vu'=>$id,'ngay'=>'2026-08-31']))->assertOk()->json('data');
        $this->assertContains('21:15',array_column($legacy,'gio'));
        $data=['ho_ten'=>'Khách lịch đơn ca tối','so_dien_thoai'=>'0981234567','ma_dich_vu'=>$id,'bat_dau_at'=>'2026-08-31 21:30'];
        $this->postJson('/dat-lich',$data)->assertStatus(409);
        Time::setTestNow(Domain::now()->addMinutes(1));$data['bat_dau_at']='2026-08-31 21:15';
        $this->postJson('/dat-lich',$data)->assertCreated();
        $row=DB::one('SELECT * FROM lich_hen LIMIT 1');
        Services::booking()->contact($row->ma_lich_hen,'khach_xac_nhan','Khách đồng ý lịch tối',$this->manager);
        Services::booking()->confirm($row->ma_lich_hen,$shift,null,$this->manager);
        $this->assertSame('2026-08-31 15:00:00.000000',Domain::row('lich_hen','ma_lich_hen',$row->ma_lich_hen)->ket_thuc_giu_cho_at);
    }

    public function test_evening_custom_closing_date_override_and_late_night_slots_follow_configuration(): void
    {
        $shift=$this->shift('21:45');$id=$this->services[1];
        $times=array_column($this->slots([$id]),'gio');
        $this->assertContains('20:15',$times);$this->assertNotContains('20:30',$times);
        $override=Domain::insert('gio_hoat_dong',['khoa_ngay'=>'2026-08-31','dong_cua'=>0,'khung_gio'=>json_encode([['tu'=>'17:00','den'=>'21:30']])]);
        $times=array_column($this->slots([$id]),'gio');
        $this->assertContains('20:45',$times);$this->assertNotContains('21:00',$times);
        Domain::update('gio_hoat_dong','ma_gio_hoat_dong',$override,['dong_cua'=>1,'khung_gio'=>'[]']);
        $this->assertSame([],$this->slots([$id]));
        Domain::update('gio_hoat_dong','ma_gio_hoat_dong',$override,['dong_cua'=>0,'khung_gio'=>json_encode([['tu'=>'17:00','den'=>'23:45']])]);
        Domain::update('lich_lam_viec','ma_lich_lam_viec',$shift,['gio_ket_thuc'=>'23:45']);
        Domain::update('dich_vu','ma_dich_vu',$id,['thoi_luong_phut'=>15]);
        $slots=$this->slots([$id]);$times=array_column($slots,'gio');
        $this->assertContains('23:30',$times);$this->assertNotContains('23:45',$times);
        $this->assertSame('23:45',$slots[array_search('23:30',$times)]['ket_thuc']);
        $this->postJson('/dat-lich',['ho_ten'=>'Khách giờ cấu hình riêng','so_dien_thoai'=>'0981234567','ma_dich_vu_ids'=>[$id],'bat_dau_at'=>'2026-08-31 23:30'])->assertCreated();
        $availability=new AvailabilityService();
        $this->assertFalse($availability->opening(Domain::local('2026-08-31 23:45'),Domain::local('2026-09-01 00:00')));
    }

    public function test_evening_shift_creation_accepts_optional_times_and_preserves_overlap_guards(): void
    {
        $this->actingAs($this->manager);
        $data=['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>$this->template,'ngay_lam_viec'=>'2026-08-31','trang_thai'=>'working','gio_bat_dau'=>'','gio_ket_thuc'=>''];
        $id=$this->postJson('/admin/lich-lam-viec',$data)->assertOk()->json('data.id');
        $this->assertSame('22:00:00',Domain::row('lich_lam_viec','ma_lich_lam_viec',$id)->gio_ket_thuc);
        $data['ngay_lam_viec']='2026-09-01';$data['gio_ket_thuc']='21:45';
        $custom=$this->postJson('/admin/lich-lam-viec',$data)->assertOk()->json('data.id');
        $this->assertSame('21:45:00',Domain::row('lich_lam_viec','ma_lich_lam_viec',$custom)->gio_ket_thuc);
        $this->postJson('/admin/lich-lam-viec/'.$custom,array_replace($data,['gio_ket_thuc'=>'']))->assertOk();
        $this->assertSame('21:45:00',Domain::row('lich_lam_viec','ma_lich_lam_viec',$custom)->gio_ket_thuc);
        $this->postJson('/admin/lich-lam-viec',$data)->assertStatus(409);
        $this->postJson('/admin/lich-lam-viec',array_replace($data,['gio_ket_thuc'=>'24:99']))->assertStatus(422);
        $this->postJson('/admin/lich-lam-viec',array_replace($data,['gio_bat_dau'=>'22:00','gio_ket_thuc'=>'17:00']))->assertStatus(422);
        $this->postJson('/admin/lich-lam-viec',array_replace($data,['gio_bat_dau'=>'22:00','gio_ket_thuc'=>'']))->assertStatus(422);
        $this->assertSame(2,(int)DB::scalar('SELECT COUNT(*) FROM lich_lam_viec'));
    }

    public function test_evening_legacy_sql_upgrade_preserves_custom_settings_and_data_and_is_repeatable(): void
    {
        $legacy=json_encode([['tu'=>'08:00','den'=>'12:00'],['tu'=>'13:00','den'=>'20:00']]);
        DB::execute('UPDATE gio_hoat_dong SET khung_gio=?',[$legacy]);
        DB::execute("UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay='WED'",[json_encode([['tu'=>'08:00','den'=>'21:45']])]);
        DB::execute("UPDATE gio_hoat_dong SET dong_cua=1,khung_gio='[]' WHERE khoa_ngay='THU'");
        Domain::insert('gio_hoat_dong',['khoa_ngay'=>'2026-08-31','dong_cua'=>0,'khung_gio'=>$legacy]);
        Domain::update('ca_lam_viec','ma_ca_lam_viec',$this->template,['gio_ket_thuc'=>'20:00']);
        $shift=$this->shift('20:00');$row=Domain::row('lich_lam_viec','ma_lich_lam_viec',$shift);
        $before=Maintenance::dataChecksums(DB::pdo());
        $sql=file_get_contents(BASE_PATH.'/database/update-evening-hours.sql');
        DB::pdo()->exec($sql);
        $after=Maintenance::dataChecksums(DB::pdo());
        foreach($before as $table=>$checksum)if(!in_array($table,['ca_lam_viec','gio_hoat_dong','spa_mutex'],true))$this->assertSame($checksum,$after[$table],$table);
        $this->assertSame('22:00:00',Domain::row('ca_lam_viec','ma_ca_lam_viec',$this->template)->gio_ket_thuc);
        $this->assertSame('22:00',json_decode(DB::scalar("SELECT khung_gio FROM gio_hoat_dong WHERE khoa_ngay='MON'"),true)[1]['den']);
        $this->assertSame('21:45',json_decode(DB::scalar("SELECT khung_gio FROM gio_hoat_dong WHERE khoa_ngay='WED'"),true)[0]['den']);
        $this->assertSame(1,(int)DB::scalar("SELECT dong_cua FROM gio_hoat_dong WHERE khoa_ngay='THU'"));
        $this->assertSame('20:00',json_decode(DB::scalar("SELECT khung_gio FROM gio_hoat_dong WHERE khoa_ngay='2026-08-31'"),true)[1]['den']);
        $this->assertSame(json_encode($row),json_encode(Domain::row('lich_lam_viec','ma_lich_lam_viec',$shift)));
        DB::pdo()->exec($sql);
        $this->assertSame($after,Maintenance::dataChecksums(DB::pdo()));
        Domain::update('ca_lam_viec','ma_ca_lam_viec',$this->template,['gio_ket_thuc'=>'21:45']);
        (new SeedService())->run('TestPassword123!');
        $this->assertSame('21:45:00',Domain::row('ca_lam_viec','ma_ca_lam_viec',$this->template)->gio_ket_thuc);
        $this->assertSame('21:45',json_decode(DB::scalar("SELECT khung_gio FROM gio_hoat_dong WHERE khoa_ngay='WED'"),true)[0]['den']);
    }

    public function test_opening_hours_mode_radios_share_name_and_allow_closed_concrete_date(): void
    {
        $this->actingAs($this->manager);
        $create=$this->get('/admin/gio-hoat-dong/tao')->assertOk();
        $create->assertSee('Thêm ngày nghỉ')
            ->assertSee('id="holiday-mode-single" name="holiday_mode" type="radio" value="single"',false)
            ->assertSee('id="holiday-mode-range" name="holiday_mode" type="radio" value="range"',false);
        $res=$this->postJson('/admin/gio-hoat-dong',['holiday_mode'=>'single','khoa_ngay'=>'2026-09-07','dong_cua'=>'1','ly_do'=>'Bảo trì spa'])->assertOk();
        $id=(int)$res->json('data.id');
        $row=Domain::row('gio_hoat_dong','ma_gio_hoat_dong',$id);
        $this->assertSame('2026-09-07',$row->khoa_ngay);
        $this->assertNull($row->ngay_ket_thuc);
        $this->assertSame('Bảo trì spa',$row->ly_do);
        $this->assertSame(1,(int)$row->dong_cua);
        $this->assertSame('[]',$row->khung_gio);
        $this->assertFalse((new AvailabilityService())->opening(Domain::local('2026-09-07 09:00'),Domain::local('2026-09-07 10:00')));
        $edit=$this->get('/admin/gio-hoat-dong/'.$id.'/sua')->assertOk();
        $edit->assertSee('Cập nhật ngày nghỉ')
            ->assertSee('id="holiday-mode-single" name="holiday_mode" type="radio" value="single" data-holiday-mode checked',false)
            ->assertSee('id="holiday-start" name="khoa_ngay" type="date" value="2026-09-07"',false)
            ->assertSee('Bảo trì spa');
        $sun=(int)DB::scalar("SELECT ma_gio_hoat_dong FROM gio_hoat_dong WHERE khoa_ngay='SUN'");
        $this->get('/admin/gio-hoat-dong/'.$sun.'/sua')->assertOk()
            ->assertSee('Cập nhật giờ hoạt động')
            ->assertSee('Thứ áp dụng')
            ->assertSee('Mở cửa từ')
            ->assertSee('Đóng cửa lúc')
            ->assertSee('name="gio_bat_dau"',false)
            ->assertSee('name="gio_ket_thuc"',false)
            ->assertSee('value="08:00"',false)
            ->assertSee('value="21:00"',false)
            ->assertDontSee('+ Thêm khung giờ')
            ->assertDontSee('data-repeater',false)
            ->assertSee('<div data-opening-form>',false);
    }

    public function test_holiday_range_management_and_customer_booking_block(): void
    {
        $this->actingAs($this->manager);
        $rangeRes=$this->postJson('/admin/gio-hoat-dong',['holiday_mode'=>'range','khoa_ngay'=>'2026-09-05','ngay_ket_thuc'=>'2026-09-07','dong_cua'=>'1','ly_do'=>'Nghỉ lễ'])->assertOk();
        $rangeId=(int)$rangeRes->json('data.id');
        $rangeRow=Domain::row('gio_hoat_dong','ma_gio_hoat_dong',$rangeId);
        $this->assertSame('2026-09-05',$rangeRow->khoa_ngay);
        $this->assertSame('2026-09-07',$rangeRow->ngay_ket_thuc);
        $this->assertSame('Nghỉ lễ',$rangeRow->ly_do);

        $this->postJson('/admin/gio-hoat-dong',['holiday_mode'=>'single','khoa_ngay'=>'2026-09-10','dong_cua'=>'1','ly_do'=>'Bảo trì spa'])->assertOk();
        // Overlapping holiday range must be rejected.
        $this->postJson('/admin/gio-hoat-dong',['holiday_mode'=>'range','khoa_ngay'=>'2026-09-06','ngay_ket_thuc'=>'2026-09-08','dong_cua'=>'1','ly_do'=>'Trùng'])->assertStatus(409);

        Domain::insert('gio_hoat_dong',['khoa_ngay'=>'2026-09-12','dong_cua'=>0,'khung_gio'=>json_encode([['tu'=>'09:00','den'=>'18:00']])]);

        $index=$this->get('/admin/gio-hoat-dong')->assertOk();
        $index->assertSee('Giờ hoạt động định kỳ')
            ->assertSee('7 ngày/tuần')
            ->assertSee('Ngày nghỉ')
            ->assertSee('+ Thêm ngày nghỉ')
            ->assertSee('05/09–07/09/2026')
            ->assertSee('Nghỉ lễ')
            ->assertSee('10/09/2026')
            ->assertSee('Bảo trì spa')
            ->assertDontSee('Ngày áp dụng khung giờ riêng')
            ->assertDontSee('12/09/2026');

        // Customer booking page and API enforce the configured holiday range.
        $this->shift('22:00','2026-09-06');
        $serviceId=$this->services[0];
        $this->get('/dat-lich')->assertOk()
            ->assertSee('Spa không hoạt động vào ngày này.')
            ->assertSee('Vui lòng chọn ngày khác.')
            ->assertSee('2026-09-05');

        $avail=$this->getJson('/gio-trong?'.http_build_query(['dich_vu_ids'=>[$serviceId],'ngay'=>'2026-09-06']))->assertOk();
        $this->assertSame([],$avail->json('data'));
        $this->assertSame(AvailabilityService::CLOSED_DATE_MESSAGE,$avail->json('message'));

        $bookMulti=$this->postJson('/dat-lich',['ho_ten'=>'Khách ngày nghỉ','so_dien_thoai'=>'0981234568','ma_dich_vu_ids'=>[$serviceId],'bat_dau_at'=>'2026-09-06 17:00'])->assertStatus(409);
        $this->assertSame(AvailabilityService::CLOSED_DATE_MESSAGE,$bookMulti->json('message'));

        Time::setTestNow(Domain::now()->addMinutes(1));
        $bookSingle=$this->postJson('/dat-lich',['ho_ten'=>'Khách ngày nghỉ đơn','so_dien_thoai'=>'0981234569','ma_dich_vu'=>$serviceId,'bat_dau_at'=>'2026-09-06 17:00'])->assertStatus(409);
        $this->assertSame(AvailabilityService::CLOSED_DATE_MESSAGE,$bookSingle->json('message'));
    }

    public function test_opening_hours_guard_lists_conflicting_appointment_codes_on_html_and_json(): void
    {
        $this->actingAs($this->manager);
        $shiftId=$this->shift('22:00','2026-08-31');
        $serviceId=$this->services[0];
        $customer=Domain::customer('Khách vướng lịch','0912345670');
        $ids=[];
        for($i=0;$i<6;$i++){
            $start=Domain::local('2026-08-31 17:00')->addMinutes($i*15);
            $ids[]=Domain::insert('lich_hen',[
                'ma_tra_cuu'=>'BLKMON0'.($i+1),
                'ma_khach_hang'=>$customer->ma_khach_hang,
                'ma_dich_vu'=>$serviceId,
                'ma_lich_lam_viec'=>$shiftId,
                'nguon'=>'tai_quay',
                'trang_thai'=>$i===0?'in_progress':'confirmed',
                'cach_thanh_toan'=>'tien',
                'bat_dau_at'=>Domain::stamp($start),
                'den_at'=>$i===0?Domain::stamp($start):null,
                'bat_dau_thuc_te_at'=>$i===0?Domain::stamp($start):null,
                'ket_thuc_giu_cho_at'=>Domain::stamp($start->addMinutes(75)),
                'thoi_luong_phut'=>60,
                'khoang_cach_ngay'=>0,
            ]);
        }
        $mon=(int)DB::scalar("SELECT ma_gio_hoat_dong FROM gio_hoat_dong WHERE khoa_ngay='MON'");
        $html=$this->post('/admin/gio-hoat-dong/'.$mon,['opening_mode'=>'day','khoa_ngay'=>'MON','dong_cua'=>'1'])->assertStatus(409);
        $html->assertSee('BLKMON01 (#'.$ids[0].', 31/08/2026 17:00 - Đang phục vụ)')
            ->assertSee('BLKMON05 (#'.$ids[4].', 31/08/2026 18:00 - Đã xác nhận)')
            ->assertDontSee('BLKMON06')
            ->assertSee('(và 1 lịch khác)');
        $json=$this->postJson('/admin/gio-hoat-dong/'.$mon.'/xoa')->assertStatus(409);
        $this->assertStringContainsString('BLKMON01 (#'.$ids[0].', 31/08/2026 17:00 - Đang phục vụ)',(string)$json->json('message'));
        $this->assertStringContainsString('(và 1 lịch khác)',(string)$json->json('message'));
    }

    public function test_opening_hours_single_start_end_form_and_validation(): void
    {
        $this->actingAs($this->manager);
        $mon=(int)DB::scalar("SELECT ma_gio_hoat_dong FROM gio_hoat_dong WHERE khoa_ngay='MON'");

        // 1. Save via gio_bat_dau + gio_ket_thuc and verify index display has single range without separator.
        $this->postJson('/admin/gio-hoat-dong/'.$mon,[
            'khoa_ngay'=>'MON',
            'dong_cua'=>'0',
            'gio_bat_dau'=>'08:30',
            'gio_ket_thuc'=>'21:30',
        ])->assertOk();
        $this->assertSame(
            [['tu'=>'08:30','den'=>'21:30']],
            json_decode(Domain::row('gio_hoat_dong','ma_gio_hoat_dong',$mon)->khung_gio,true)
        );
        $this->get('/admin/gio-hoat-dong')->assertOk()
            ->assertSee('<td>08:30–21:30</td>',false)
            ->assertDontSee('08:30–21:30 ·');

        // 2. Legacy multi-window DB row pre-fills first start and last end in the edit form.
        DB::execute('UPDATE gio_hoat_dong SET khung_gio=? WHERE ma_gio_hoat_dong=?',[
            json_encode([['tu'=>'08:00','den'=>'12:00'],['tu'=>'13:00','den'=>'21:00']]),
            $mon,
        ]);
        $this->get('/admin/gio-hoat-dong/'.$mon.'/sua')->assertOk()
            ->assertSee('id="opening-start" name="gio_bat_dau" type="time" step="900" value="08:00"',false)
            ->assertSee('id="opening-end" name="gio_ket_thuc" type="time" step="900" value="21:00"',false);

        // 3. Invalid inputs return 422.
        $this->postJson('/admin/gio-hoat-dong/'.$mon,[
            'khoa_ngay'=>'MON',
            'dong_cua'=>'0',
            'gio_bat_dau'=>'18:00',
            'gio_ket_thuc'=>'18:00',
        ])->assertStatus(422);
        $this->postJson('/admin/gio-hoat-dong/'.$mon,[
            'khoa_ngay'=>'MON',
            'dong_cua'=>'0',
            'gio_bat_dau'=>'21:00',
            'gio_ket_thuc'=>'09:00',
        ])->assertStatus(422);
        $this->postJson('/admin/gio-hoat-dong/'.$mon,[
            'khoa_ngay'=>'MON',
            'dong_cua'=>'0',
            'gio_bat_dau'=>'',
            'gio_ket_thuc'=>'',
        ])->assertStatus(422);
        $this->postJson('/admin/gio-hoat-dong/'.$mon,[
            'khoa_ngay'=>'MON',
            'dong_cua'=>'0',
            'khung_gio'=>[['tu'=>'08:00','den'=>'12:00'],['tu'=>'13:00','den'=>'21:00']],
        ])->assertStatus(422);

        // 4. Closed weekday edit form still pre-fills default 08:00–21:00 with disabled inputs.
        $this->postJson('/admin/gio-hoat-dong/'.$mon,[
            'khoa_ngay'=>'MON',
            'dong_cua'=>'1',
        ])->assertOk();
        $this->get('/admin/gio-hoat-dong/'.$mon.'/sua')->assertOk()
            ->assertSee('id="opening-start" name="gio_bat_dau" type="time" step="900" value="08:00" data-opening-window required disabled',false)
            ->assertSee('id="opening-end" name="gio_ket_thuc" type="time" step="900" value="21:00" data-opening-window required disabled',false);
        $this->postJson('/admin/gio-hoat-dong/'.$mon,[
            'khoa_ngay'=>'MON',
            'dong_cua'=>'0',
            'gio_bat_dau'=>'08:00',
            'gio_ket_thuc'=>'21:00',
        ])->assertOk();

        // 5. Narrowing hours over a confirmed appointment still returns 409.
        $shiftId=$this->shift('22:00','2026-08-31');
        $customer=Domain::customer('Khách kiểm tra giờ','0912345679');
        $start=Domain::local('2026-08-31 19:00');
        Domain::insert('lich_hen',[
            'ma_tra_cuu'=>'MONCONF1',
            'ma_khach_hang'=>$customer->ma_khach_hang,
            'ma_dich_vu'=>$this->services[0],
            'ma_lich_lam_viec'=>$shiftId,
            'nguon'=>'tai_quay',
            'trang_thai'=>'confirmed',
            'cach_thanh_toan'=>'tien',
            'bat_dau_at'=>Domain::stamp($start),
            'ket_thuc_giu_cho_at'=>Domain::stamp($start->addMinutes(60)),
            'thoi_luong_phut'=>60,
            'khoang_cach_ngay'=>0,
        ]);
        $this->postJson('/admin/gio-hoat-dong/'.$mon,[
            'khoa_ngay'=>'MON',
            'dong_cua'=>'0',
            'gio_bat_dau'=>'08:00',
            'gio_ket_thuc'=>'19:30',
        ])->assertStatus(409);
    }

    public function test_shift_creation_supports_multiple_dates_and_atomic_overlap_guard(): void
    {
        $this->actingAs($this->manager);

        $create=$this->get('/admin/lich-lam-viec/tao')->assertOk();
        $create->assertSee('data-multi-date-picker')
            ->assertSee('name="ngay_lam_viec"');

        $base=[
            'ma_nhan_vien'=>$this->tech->ma_nhan_vien,
            'ma_ca_lam_viec'=>$this->template,
            'trang_thai'=>'working',
            'gio_bat_dau'=>'',
            'gio_ket_thuc'=>'',
        ];

        $batchRes=$this->postJson('/admin/lich-lam-viec',$base+['ngay_lam_viec'=>'2026-09-05,2026-09-01,2026-09-03'])->assertOk();
        $this->assertSame('Đã tạo 3 phân ca.',$batchRes->json('message'));
        $this->assertSame(3,$batchRes->json('data.count'));
        $ids=$batchRes->json('data.ids');
        $this->assertSame(3,count($ids));
        $createdDates=array_map(fn($id)=>Domain::row('lich_lam_viec','ma_lich_lam_viec',(int)$id)->ngay_lam_viec,$ids);
        $this->assertSame(['2026-09-01','2026-09-03','2026-09-05'],$createdDates);
        $this->assertSame(3,(int)DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='catalog.save' AND doi_tuong='lich_lam_viec'"));

        // Edit form keeps single date picker.
        $edit=$this->get('/admin/lich-lam-viec/'.$ids[0].'/sua')->assertOk();
        $edit->assertSee('type="date"',false)
            ->assertDontSee('data-multi-date-picker');

        // Duplicate dates in one submission collapse to a single shift.
        $dupRes=$this->postJson('/admin/lich-lam-viec',$base+['ngay_lam_viec'=>'2026-09-02,2026-09-02'])->assertOk();
        $this->assertSame(1,(int)DB::scalar("SELECT COUNT(*) FROM lich_lam_viec WHERE ngay_lam_viec='2026-09-02'"));
        $this->assertNotNull($dupRes->json('data.id'));

        // Array input of dates is also supported.
        $arrRes=$this->postJson('/admin/lich-lam-viec',$base+['ngay_lam_viec'=>['2026-09-06','2026-09-07']])->assertOk();
        $this->assertSame(2,$arrRes->json('data.count'));

        // Atomic overlap guard: if any date conflicts, zero shifts and zero audits are added.
        $shiftCountBefore=(int)DB::scalar('SELECT COUNT(*) FROM lich_lam_viec');
        $auditCountBefore=(int)DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong');

        $this->post('/admin/lich-lam-viec',$base+['ngay_lam_viec'=>'2026-09-03,2026-09-08'])
            ->assertStatus(409)
            ->assertSee('03/09/2026')
            ->assertSee('Về trang phân ca');

        $conflictJson=$this->postJson('/admin/lich-lam-viec',$base+['ngay_lam_viec'=>'2026-09-03,2026-09-08'])->assertStatus(409);
        $this->assertStringContainsString('03/09/2026',(string)$conflictJson->json('message'));
        $this->assertSame($shiftCountBefore,(int)DB::scalar('SELECT COUNT(*) FROM lich_lam_viec'));
        $this->assertSame($auditCountBefore,(int)DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong'));

        // Invalid date inputs return 422 and do not insert rows.
        $this->postJson('/admin/lich-lam-viec',$base+['ngay_lam_viec'=>''])->assertStatus(422);
        $this->postJson('/admin/lich-lam-viec',$base+['ngay_lam_viec'=>'2026-09-09,2026-02-30'])->assertStatus(422);
        $tooMany=array_map(fn($i)=>Domain::local('2026-10-01')->addDays($i)->format('Y-m-d'),range(0,90));
        $this->postJson('/admin/lich-lam-viec',$base+['ngay_lam_viec'=>implode(',',$tooMany)])->assertStatus(422);
        $this->assertSame($shiftCountBefore,(int)DB::scalar('SELECT COUNT(*) FROM lich_lam_viec'));
    }

    public function test_new_technician_with_working_shift_serves_all_active_services_without_capabilities(): void
    {
        $this->actingAs($this->manager);

        $dv01 = (int) DB::scalar("SELECT ma_dich_vu FROM dich_vu WHERE ma_hien_thi='DV01'");
        $dv03 = (int) DB::scalar("SELECT ma_dich_vu FROM dich_vu WHERE ma_hien_thi='DV03'");
        $dv08 = (int) DB::scalar("SELECT ma_dich_vu FROM dich_vu WHERE ma_hien_thi='DV08'");

        $this->get('/admin/nang-luc')->assertStatus(404);
        $this->get('/admin/nang-luc/tao')->assertStatus(404);

        $this->get('/admin/nhan-vien/tao')->assertOk()
            ->assertDontSee('cap_nhat_nang_luc', false)
            ->assertDontSee('data-staff-capabilities', false);

        $newTechId = (int) $this->postJson('/admin/nhan-vien', [
            'ho_ten' => 'Kỹ thuật viên mới',
            'so_dien_thoai' => '0988001122',
            'ten_dang_nhap' => 'ktv_moi',
            'mat_khau' => 'TechPassword2026!',
            'vai_tro' => 'ky_thuat',
            'trang_thai' => 'active',
        ])->assertOk()->json('data.id');

        $this->get('/admin/nhan-vien')->assertOk()->assertDontSee('Chưa gán dịch vụ');
        $this->get('/admin/lich-lam-viec/tao')->assertOk()
            ->assertDontSee('data-shift-capability-warning', false)
            ->assertDontSee('chưa có năng lực dịch vụ');

        Domain::insert('lich_lam_viec', [
            'ma_nhan_vien' => $newTechId,
            'ma_ca_lam_viec' => $this->template,
            'ngay_lam_viec' => '2026-08-31',
            'gio_bat_dau' => '17:00',
            'gio_ket_thuc' => '21:00',
            'trang_thai' => 'working',
        ]);
        $this->get('/admin/lich-lam-viec')->assertOk()->assertDontSee('Chưa có năng lực dịch vụ');

        // Any active service (DV01, DV03, DV08) is immediately bookable on this new technician's shift.
        $eveningTimes = array_column($this->slots([$dv03]), 'gio');
        $this->assertContains('17:00', $eveningTimes);
        $this->assertContains('19:45', $eveningTimes);
        $this->assertNotContains('20:00', $eveningTimes);

        $this->assertContains('17:00', array_column($this->slots([$dv01]), 'gio'));
        $this->assertGreaterThan(0, count($this->slots([$dv08])));

        $this->postJson('/dat-lich', [
            'ho_ten' => 'Khách đặt DV03 KTV mới',
            'so_dien_thoai' => '0988112233',
            'ma_dich_vu_ids' => [$dv03],
            'bat_dau_at' => '2026-08-31 18:00',
        ])->assertCreated();

        // Late-evening clock (20:30 when closing is 22:00) triggers 2-hour lead-time diagnostic message.
        Time::setTestNow(Domain::local('2026-09-02 20:30'));
        $lateRes = $this->getJson('/gio-trong?'.http_build_query(['dich_vu_ids' => [$dv03], 'ngay' => '2026-09-02']))->assertOk();
        $this->assertSame([], $lateRes->json('data'));
        $this->assertStringContainsString('tối thiểu 2 giờ', (string) $lateRes->json('message'));

        $this->get('/dat-lich')->assertOk()->assertSee('tối thiểu 2 giờ')->assertDontSee('15 phút đệm');
    }

    public function test_back_to_back_same_technician_with_zero_buffer_and_start_only_flow(): void
    {
        $this->actingAs($this->manager);
        DB::execute('UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay=?', [json_encode([['tu' => '07:00', 'den' => '12:00'], ['tu' => '13:00', 'den' => '22:00']]), 'MON']);
        $morningShift = Domain::insert('lich_lam_viec', [
            'ma_nhan_vien' => $this->tech->ma_nhan_vien,
            'ma_ca_lam_viec' => 1,
            'ngay_lam_viec' => '2026-08-31',
            'gio_bat_dau' => '07:00',
            'gio_ket_thuc' => '12:00',
            'trang_thai' => 'working',
        ]);
        $dv01 = (int) DB::scalar("SELECT ma_dich_vu FROM dich_vu WHERE ma_hien_thi='DV01'"); // 45 phút

        Time::setTestNow(Domain::local('2026-08-30 20:00'));
        $idA = Services::booking()->create([
            'ho_ten' => 'Khách A',
            'so_dien_thoai' => '0987000001',
            'ma_dich_vu' => $dv01,
            'bat_dau_at' => '2026-08-31 07:00',
            'ma_lich_lam_viec' => $morningShift,
        ], $this->manager);

        $rowA = Domain::row('lich_hen', 'ma_lich_hen', $idA);
        $this->assertSame(Domain::stamp(Domain::local('2026-08-31 07:45')), $rowA->ket_thuc_giu_cho_at);

        // Customer B can immediately see and book 07:45 on the same technician.
        $slots = $this->getJson('/gio-trong?'.http_build_query(['dich_vu_ids' => [$dv01], 'ngay' => '2026-08-31']))->assertOk()->json('data');
        $times = array_column($slots, 'gio');
        $this->assertNotContains('07:00', $times);
        $this->assertNotContains('07:15', $times);
        $this->assertNotContains('07:30', $times);
        $this->assertContains('07:45', $times);

        $this->postJson('/dat-lich', [
            'ho_ten' => 'Khách B',
            'so_dien_thoai' => '0987000002',
            'ma_dich_vu_ids' => [$dv01],
            'bat_dau_at' => '2026-08-31 07:45',
        ])->assertCreated();
        $rowB = DB::one("SELECT * FROM lich_hen WHERE ma_lich_hen <> ? LIMIT 1", [$idA]);
        Services::booking()->confirm((int) $rowB->ma_lich_hen, $morningShift, null, $this->manager);

        // Operating A at 07:00..07:45 must NOT conflict with B at 07:45.
        Time::setTestNow(Domain::local('2026-08-31 07:00'));
        Services::booking()->transition($idA, 'check-in', $this->manager);
        Services::booking()->transition($idA, 'bat-dau', $this->tech);
        Time::setTestNow(Domain::local('2026-08-31 07:45'));
        Services::booking()->transition($idA, 'hoan-thanh', $this->tech);

        Services::booking()->transition((int) $rowB->ma_lich_hen, 'check-in', $this->manager);
        Services::booking()->transition((int) $rowB->ma_lich_hen, 'bat-dau', $this->tech);
        Time::setTestNow(Domain::local('2026-08-31 08:30'));
        Services::booking()->transition((int) $rowB->ma_lich_hen, 'hoan-thanh', $this->tech);

        $this->assertSame('completed', Domain::row('lich_hen', 'ma_lich_hen', $idA)->trang_thai);
        $this->assertSame('completed', Domain::row('lich_hen', 'ma_lich_hen', (int) $rowB->ma_lich_hen)->trang_thai);
    }
}
