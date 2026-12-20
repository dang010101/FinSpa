<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Services\SeedService;
use App\Services\Spa\{Domain,AvailabilityService,BookingService};
use App\Controllers\Services;
use App\Support\{Database as DB,HttpException,Time};
class MultiServiceBookingTest extends TestCase {
    private array $ids=[];private object $manager;private object $tech;private int $shift;
    protected function setUp(): void {
        parent::setUp();Time::setTestNow(Time::parse('2026-08-31 01:00:00','UTC'));(new SeedService())->run('TestPassword123!');DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='quan_ly' LIMIT 1");$this->tech=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='ky_thuat' LIMIT 1");
        DB::execute('UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay=?',[json_encode([['tu'=>'08:00','den'=>'23:00']]),'MON']);
        $template=Domain::insert('ca_lam_viec',['ten'=>'Ca kiểm thử nhiều dịch vụ','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'23:00','dang_hoat_dong'=>1]);$this->shift=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>$template,'ngay_lam_viec'=>'2026-08-31','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'23:00','trang_thai'=>'working']);
        for($i=0;$i<6;$i++){$id=Domain::insert('dich_vu',['ma_danh_muc_dich_vu'=>1,'ma_hien_thi'=>'MULTI'.$i,'ten'=>'Chăm sóc '.$i,'mo_ta'=>'Nội dung chăm sóc đã cấu hình '.$i,'gia_ban'=>100000,'thoi_luong_phut'=>40,'khoang_cach_ngay'=>7,'dang_hoat_dong'=>1]);$this->ids[]=$id;}
    }
    private function payload(string $phone='0981234567',string $time='17:30'): array {return ['ho_ten'=>'Khách nhiều dịch vụ','so_dien_thoai'=>$phone,'ma_dich_vu_ids'=>$this->ids,'bat_dau_at'=>'2026-08-31 '.$time];}
    public function test_counter_multi_confirms_sequence_with_staff_and_exact_buffers(): void {
        $this->actingAs($this->manager);
        $data=$this->payload('0981234567','08:15');
        $data['ma_dich_vu_ids']=array_slice($this->ids,0,2);$data['ma_lich_lam_viec']=$this->shift;
        $this->postJson('/admin/lich-hen',$data)->assertOk();
        $rows=DB::all('SELECT * FROM lich_hen ORDER BY bat_dau_at');
        $this->assertSame(2,count($rows));$this->assertNotNull($rows[0]->ma_nhom_dat);
        $this->assertSame($rows[0]->ma_nhom_dat,$rows[1]->ma_nhom_dat);
        $this->assertSame('2026-08-31 01:15:00.000000',$rows[0]->bat_dau_at);
        $this->assertSame('2026-08-31 01:55:00.000000',$rows[1]->bat_dau_at);
        $this->assertSame('2026-08-31 02:35:00.000000',$rows[1]->ket_thuc_giu_cho_at);
        foreach($rows as $row){
            $this->assertSame('confirmed',$row->trang_thai);$this->assertSame('tai_quay',$row->nguon);
            $this->assertSame($this->shift,$row->ma_lich_lam_viec);$this->assertSame($this->manager->ma_nhan_vien,$row->ma_nv_tiep_nhan);
        }
        $this->get('/admin/lich-hen/tao')->assertOk()->assertSee('name="ma_dich_vu_ids[]"')->assertSee('data-counter-services');
    }

    public function test_counter_multi_rolls_back_when_chosen_technician_unavailable_for_later_service(): void {
        $this->actingAs($this->manager);
        // A second technician is free for the full window, while the selected shift's technician has an overlapping booking during the second service.
        $other=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='ky_thuat' AND ma_nhan_vien<>? LIMIT 1",[$this->tech->ma_nhan_vien]);
        Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$other->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-31','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'23:00','trang_thai'=>'working']);
        $blocker=Domain::customer('Khách giữ ca','0981999888')->ma_khach_hang;
        $blockStart=Domain::local('2026-08-31 18:10');
        Domain::insert('lich_hen',['ma_tra_cuu'=>'BLOCKMLT','ma_khach_hang'=>$blocker,'ma_dich_vu'=>$this->ids[0],'ma_lich_lam_viec'=>$this->shift,'nguon'=>'tai_quay','trang_thai'=>'confirmed','cach_thanh_toan'=>'tien','bat_dau_at'=>Domain::stamp($blockStart),'ket_thuc_giu_cho_at'=>Domain::stamp($blockStart->addMinutes(40)),'thoi_luong_phut'=>40,'khoang_cach_ngay'=>0]);
        $data=$this->payload();$data['ma_dich_vu_ids']=array_slice($this->ids,0,2);$data['ma_lich_lam_viec']=$this->shift;
        $customers=(int)DB::scalar('SELECT COUNT(*) FROM khach_hang');$audit=(int)DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong');
        $this->postJson('/admin/lich-hen',$data)->assertStatus(409);
        $this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
        $this->assertSame($customers,(int)DB::scalar('SELECT COUNT(*) FROM khach_hang'));
        $this->assertSame($audit,(int)DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong'));
    }

    public function test_counter_multi_rejects_invalid_lists_and_preserves_legacy_single(): void {
        $this->actingAs($this->manager);$data=$this->payload();$data['ma_lich_lam_viec']=$this->shift;
        foreach([[],[$this->ids[0],$this->ids[0]],array_fill(0,11,$this->ids[0]),'1',[[1]],['99999999']] as $ids){
            $data['ma_dich_vu_ids']=$ids;$this->postJson('/admin/lich-hen',$data)->assertStatus(422);
        }
        $this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
        unset($data['ma_dich_vu_ids']);$data['ma_dich_vu']=$this->ids[0];
        $this->postJson('/admin/lich-hen',$data)->assertOk();
        $this->assertSame(1,(int)DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE trang_thai='confirmed' AND nguon='tai_quay'"));
    }

    public function test_counter_multi_rejects_sequence_outside_hours_and_later_conflict(): void {
        $this->actingAs($this->manager);
        $data=$this->payload('0981234567','22:00');$data['ma_dich_vu_ids']=array_slice($this->ids,0,2);$data['ma_lich_lam_viec']=$this->shift;
        $this->postJson('/admin/lich-hen',$data)->assertStatus(409);
        $this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
        $existing=$data;unset($existing['ma_dich_vu_ids']);$existing['ma_dich_vu']=$this->ids[2];$existing['so_dien_thoai']='0981234568';$existing['bat_dau_at']='2026-08-31 11:00';
        $this->postJson('/admin/lich-hen',$existing)->assertOk();
        $data['bat_dau_at']='2026-08-31 10:00';
        $this->postJson('/admin/lich-hen',$data)->assertStatus(409);
        $this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
    }
    public function test_multiservice_six_services_exact_closing_and_removed_public_lookup(): void {
        $created=$this->postJson('/dat-lich',$this->payload())->assertCreated();$code=$created->json('data.ma_tra_cuu');$rows=DB::all('SELECT * FROM lich_hen ORDER BY bat_dau_at');$this->assertSame(6,count($rows));$this->assertSame(1,count(array_unique(array_column($rows,'ma_nhom_dat'))));$this->assertNotNull($rows[0]->ma_nhom_dat);$this->assertSame('2026-08-31 14:30:00.000000',$rows[5]->ket_thuc_giu_cho_at);
        foreach($rows as $i=>$row){$this->assertSame($this->ids[$i],$row->ma_dich_vu);$this->assertSame('pending',$row->trang_thai);$this->assertNull($row->ma_lich_lam_viec);}
        $this->get('/dat-lich/thanh-cong/'.$code)->assertOk()->assertSee($code)->assertSee('Mã lịch hẹn của bạn')->assertDontSee('/tra-cuu-lich')->assertDontSee('Tra cứu hoặc hủy lịch');
        $pair=['so_dien_thoai'=>'0981234567','ma_tra_cuu'=>$code];
        $this->get('/tra-cuu-lich')->assertNotFound();
        $this->postJson('/tra-cuu-lich',$pair)->assertNotFound();
        $this->postJson('/tra-cuu-lich/huy',$pair)->assertNotFound();
        $this->assertSame(6,(int)DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE trang_thai='pending'"));
        $this->actingAs($this->manager);
        $this->get('/admin/lich-hen?q='.urlencode($code))->assertOk()->assertSee($code);
    }
    public function test_multiservice_slots_and_forged_late_request_are_rejected(): void {
        $url='/gio-trong?'.http_build_query(['dich_vu_ids'=>$this->ids,'ngay'=>'2026-08-31']);$slots=$this->getJson($url)->assertOk()->json('data');$times=array_column($slots,'gio');$this->assertContains('19:00',$times);$this->assertNotContains('19:15',$times);$this->assertSame('23:00',$slots[array_search('19:00',$times)]['ket_thuc']);
        $this->postJson('/dat-lich',$this->payload('0981234567','19:15'))->assertStatus(409)->assertSee('giờ mở cửa');$this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
        $availability=new AvailabilityService();$this->assertTrue($availability->opening(Domain::local('2026-08-31 20:30'),Domain::local('2026-08-31 21:30')));$this->assertTrue($availability->opening(Domain::local('2026-08-31 20:30'),Domain::local('2026-08-31 21:31')));$this->assertFalse($availability->opening(Domain::local('2026-08-31 22:30'),Domain::local('2026-08-31 23:01')));
        DB::execute('UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay=?',[json_encode([['tu'=>'08:00','den'=>'12:00'],['tu'=>'13:00','den'=>'20:00']]),'MON']);$this->assertFalse($availability->opening(Domain::local('2026-08-31 19:30'),Domain::local('2026-08-31 20:30')));$limited=array_column($this->getJson($url)->assertOk()->json('data'),'gio');$this->assertContains('16:00',$limited);$this->assertNotContains('16:15',$limited);$this->assertNotContains('10:00',$limited);
    }
    public function test_multiservice_cancel_rejects_changed_member_without_partial_updates(): void {
        $code=$this->postJson('/dat-lich',$this->payload())->assertCreated()->json('data.ma_tra_cuu');
        $rows=DB::all('SELECT * FROM lich_hen ORDER BY bat_dau_at');
        Domain::update('lich_hen','ma_lich_hen',$rows[5]->ma_lich_hen,['trang_thai'=>'cancelled']);
        $pair=['so_dien_thoai'=>'0981234567','ma_tra_cuu'=>$code];
        $this->postJson('/tra-cuu-lich/huy',$pair)->assertNotFound();
        try {
            Services::booking()->cancelPublic($rows[0]->ma_lich_hen);
            $this->fail('Expected conflict when member status changed.');
        } catch (HttpException $e) {
            $this->assertSame(409,$e->status);
        }
        $this->assertSame(5,(int)DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE trang_thai='pending'"));
        Domain::update('lich_hen','ma_lich_hen',$rows[5]->ma_lich_hen,['trang_thai'=>'pending']);
        Time::setTestNow(Time::parse('2026-08-31 08:30:01','UTC'));
        try {
            Services::booking()->cancelPublic($rows[0]->ma_lich_hen);
            $this->fail('Expected conflict inside two-hour boundary.');
        } catch (HttpException $e) {
            $this->assertSame(409,$e->status);
        }
        $this->assertSame(6,(int)DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE trang_thai='pending'"));
    }
    public function test_multiservice_exact_buffer_and_denied_visit_count_once(): void {
        DB::execute('UPDATE dich_vu SET thoi_luong_phut=45 WHERE ma_dich_vu=?',[$this->ids[0]]);
        $availability=new AvailabilityService();$segments=$availability->sequence($availability->selectedServices(array_slice($this->ids,0,2)),Domain::local('2026-08-31 10:00'));
        $this->assertSame('10:45',$segments[1]['start']->setTimezone('Asia/Ho_Chi_Minh')->format('H:i'));
        $data=$this->payload('0981234567','10:00');$data['ma_dich_vu_ids']=array_slice($this->ids,0,2);
        $this->postJson('/dat-lich',$data)->assertCreated();
        foreach(DB::all('SELECT * FROM lich_hen') as $row)Services::booking()->contact($row->ma_lich_hen,'khach_phu_nhan',null,$this->manager);
        $this->assertSame(1,(int)DB::scalar('SELECT so_lan_dat_lich_gia FROM khach_hang WHERE so_dien_thoai=?',['0981234567']));
        $this->assertSame(2,(int)DB::scalar('SELECT COUNT(*) FROM lich_su_lien_he'));
        $before=DB::all('SELECT * FROM lich_hen ORDER BY ma_lich_hen');
        \App\Support\SchemaUpgrade::run();\App\Support\SchemaUpgrade::run();
        $this->assertSame(json_encode($before),json_encode(DB::all('SELECT * FROM lich_hen ORDER BY ma_lich_hen')));
    }
    public function test_multiservice_validation_and_one_request_quota_per_group(): void {
        foreach([[],[$this->ids[0],$this->ids[0]],['bad'],range(1,11),['x'=>1],[999999]] as $ids)$this->postJson('/dat-lich',array_replace($this->payload(),['ma_dich_vu_ids'=>$ids]))->assertStatus(422);
        for($i=0;$i<3;$i++){$this->postJson('/dat-lich',$this->payload())->assertCreated();Time::setTestNow(Domain::now()->addMinutes(1));}
        $this->assertSame(18,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));$this->postJson('/dat-lich',$this->payload())->assertStatus(429);$this->assertSame(18,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
        $this->assertSame(4,(int)DB::scalar('SELECT so_lan FROM gioi_han_yeu_cau WHERE khoa=?',[hash('sha256','booking-phone:0981234567')]));
    }
    public function test_multiservice_failed_last_customer_conflict_rolls_back_all_segments(): void {
        $customer=Domain::customer('Khách có lịch','0981234567');$id=Services::booking()->create(['ho_ten'=>'Khách có lịch','so_dien_thoai'=>'0981234567','ma_dich_vu'=>$this->ids[5],'bat_dau_at'=>'2026-08-31 20:30'],$this->manager);
        // Another employee owns the existing visit; room/staff availability still permits the new sequence.
        $other=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='ky_thuat' AND ma_nhan_vien<>? LIMIT 1",[$this->tech->ma_nhan_vien]);$shift=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$other->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-31','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'23:00','trang_thai'=>'working']);Domain::update('lich_hen','ma_lich_hen',$id,['ma_lich_lam_viec'=>$shift,'trang_thai'=>'confirmed']);$before=(int)DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong');
        $this->postJson('/dat-lich',$this->payload())->assertStatus(409);$this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));$this->assertSame($before,(int)DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong'));
    }
    public function test_multiservice_public_form_combo_description_spacing_and_single_compatibility(): void {
        $this->get('/dat-lich?dich_vu='.$this->ids[0])->assertOk()->assertSee('name="ma_dich_vu_ids[]"')->assertSee('data-public-service')->assertSee('giờ mở cửa');
        $package=Domain::insert('loai_the',['ma_goi'=>'MULTI-COMBO','ten'=>'Combo chăm sóc mới','hinh_thuc'=>'combo','phien_ban'=>1,'gia_ban'=>100000,'dang_ban'=>1]);Domain::insert('chi_tiet_loai_the',['ma_loai_the'=>$package,'ma_dich_vu'=>$this->ids[0],'so_buoi'=>6,'gia_le_tham_chieu'=>100000]);Domain::insert('chi_tiet_loai_the',['ma_loai_the'=>$package,'ma_dich_vu'=>$this->ids[1],'so_buoi'=>6,'gia_le_tham_chieu'=>100000]);$this->get('/goi-the')->assertOk()->assertSee('Xem chi tiết liệu trình')->assertSee('Nội dung chăm sóc đã cấu hình 0')->assertSee('ít nhất 7 ngày');
        $p=$this->payload();unset($p['ma_dich_vu_ids']);$p['ma_dich_vu']=$this->ids[0];$this->postJson('/dat-lich',$p)->assertCreated();$this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));$this->assertNull(DB::scalar('SELECT ma_nhom_dat FROM lich_hen LIMIT 1'));
    }

    public function test_customer_two_service_timetable_has_exact_fifteen_minute_buffers(): void {
        foreach([60,45] as $i=>$duration)DB::execute('UPDATE dich_vu SET thoi_luong_phut=? WHERE ma_dich_vu=?',[$duration,$this->ids[$i]]);
        $availability=new AvailabilityService();
        $segments=$availability->sequence($availability->selectedServices(array_slice($this->ids,0,2)),Domain::local('2026-08-31 08:00'));
        $this->assertSame('09:00',$segments[0]['end']->setTimezone('Asia/Ho_Chi_Minh')->format('H:i'));
        $this->assertSame('09:00',$segments[1]['start']->setTimezone('Asia/Ho_Chi_Minh')->format('H:i'));
        $this->assertSame('09:45',$segments[1]['end']->setTimezone('Asia/Ho_Chi_Minh')->format('H:i'));
        $data=$this->payload('0981234567','10:00');$data['ma_dich_vu_ids']=array_slice($this->ids,0,2);
        $this->postJson('/dat-lich',$data)->assertCreated();
        $rows=DB::all('SELECT * FROM lich_hen ORDER BY bat_dau_at');
        $this->assertSame($rows[0]->ket_thuc_giu_cho_at,$rows[1]->bat_dau_at);
        $this->assertSame('2026-08-31 04:45:00.000000',$rows[1]->ket_thuc_giu_cho_at);
    }

    public function test_customer_evening_shift_still_respects_custom_twenty_closing(): void {
        Time::setTestNow(Time::parse('2026-08-30 23:00:00','UTC'));
        DB::execute('UPDATE gio_hoat_dong SET khung_gio=? WHERE khoa_ngay=?',[json_encode([['tu'=>'08:00','den'=>'12:00'],['tu'=>'13:00','den'=>'20:00']]),'MON']);
        Domain::update('lich_lam_viec','ma_lich_lam_viec',$this->shift,['gio_ket_thuc'=>'12:00']);
        $eveningTech=DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ktv3'");
        $evening=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$eveningTech->ma_nhan_vien,'ma_ca_lam_viec'=>3,'ngay_lam_viec'=>'2026-08-31','gio_bat_dau'=>'17:00','gio_ket_thuc'=>'22:00','trang_thai'=>'working']);
        $ids=array_map(fn($code)=>(int)DB::scalar('SELECT ma_dich_vu FROM dich_vu WHERE ma_hien_thi=?',[$code]),['DV02','DV01','DV07']);
        $url='/gio-trong?'.http_build_query(['dich_vu_ids'=>$ids,'ngay'=>'2026-08-31']);
        $slots=$this->getJson($url)->assertOk()->json('data');$times=array_column($slots,'gio');
        $this->assertContains('08:00',$times);$this->assertContains('17:45',$times);$this->assertNotContains('18:00',$times);
        $this->assertSame('20:00',$slots[array_search('17:45',$times)]['ket_thuc']);
        $data=$this->payload('0981234567','17:45');$data['ma_dich_vu_ids']=$ids;
        $this->postJson('/dat-lich',$data)->assertCreated();
        $this->actingAs($this->manager);
        foreach(DB::all('SELECT * FROM lich_hen ORDER BY bat_dau_at')as $row){
            $this->postJson('/admin/lich-hen/'.$row->ma_lich_hen.'/lien-he',['ket_qua'=>'khach_xac_nhan','ghi_chu'=>'Khách đồng ý lịch dịch vụ ca tối'])->assertOk();
            $this->postJson('/admin/lich-hen/'.$row->ma_lich_hen.'/xac-nhan',['ma_lich_lam_viec'=>$evening])->assertOk();
        }
        $this->assertSame(3,(int)DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE trang_thai='confirmed' AND ma_lich_lam_viec=?",[$evening]));
        // A date-specific closure takes precedence over the weekday hours and evening shift.
        Domain::insert('gio_hoat_dong',['khoa_ngay'=>'2026-08-31','dong_cua'=>1,'khung_gio'=>'[]']);
        $this->assertSame([],$this->getJson($url)->assertOk()->json('data'));
        $this->post('/dang-xuat')->assertStatus(302);Time::setTestNow(Domain::now()->addMinutes(1));
        $data['so_dien_thoai']='0981234568';$this->postJson('/dat-lich',$data)->assertStatus(409);
        $this->assertSame(3,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
    }

    public function test_customer_odd_duration_sequence_can_be_confirmed_without_rounding_or_grid_bypass(): void {
        Time::setTestNow(Time::parse('2026-08-31 00:00:00','UTC'));
        $data=$this->payload('0981234567','10:05');$data['ma_dich_vu_ids']=array_slice($this->ids,0,2);
        $this->postJson('/dat-lich',$data)->assertStatus(422);
        Time::setTestNow(Domain::now()->addMinutes(1));
        $data['bat_dau_at']='2026-08-31 10:00';$this->postJson('/dat-lich',$data)->assertCreated();
        $rows=DB::all('SELECT * FROM lich_hen ORDER BY bat_dau_at');
        $this->assertSame('2026-08-31 03:40:00.000000',$rows[1]->bat_dau_at);
        $this->assertSame('2026-08-31 04:20:00.000000',$rows[1]->ket_thuc_giu_cho_at);
        $this->actingAs($this->manager);
        foreach($rows as $row){
            $this->postJson('/admin/lich-hen/'.$row->ma_lich_hen.'/lien-he',['ket_qua'=>'khach_xac_nhan','ghi_chu'=>'Khách xác nhận các dịch vụ nối tiếp'])->assertOk();
            $this->postJson('/admin/lich-hen/'.$row->ma_lich_hen.'/xac-nhan',['ma_lich_lam_viec'=>$this->shift,'bat_dau_at'=>Time::parse($row->bat_dau_at,'UTC')->setTimezone('Asia/Ho_Chi_Minh')->format('Y-m-d H:i')])->assertOk();
        }
        $this->get('/admin/lich-hen/'.$rows[1]->ma_lich_hen)->assertOk()->assertSee('step="60"');
        $this->postJson('/admin/lich-hen/'.$rows[1]->ma_lich_hen.'/doi-lich',['ma_lich_lam_viec'=>$this->shift,'bat_dau_at'=>'2026-08-31 10:41'])->assertStatus(422);
        $this->post('/dang-xuat')->assertStatus(302);Time::setTestNow(Domain::now()->addMinutes(1));
        $single=$data;unset($single['ma_dich_vu_ids']);$single['ma_dich_vu']=$this->ids[0];$single['bat_dau_at']='2026-08-31 10:40';$single['so_dien_thoai']='0981234568';
        $this->postJson('/dat-lich',$single)->assertStatus(422);
    }

    public function test_customer_overlapping_shift_error_returns_to_shift_list_and_keeps_json_conflict(): void {
        $this->actingAs($this->manager);
        $data=['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-31','trang_thai'=>'working'];
        $before=(int)DB::scalar('SELECT COUNT(*) FROM lich_lam_viec');$audit=(int)DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong');
        $this->post('/admin/lich-lam-viec',$data)->assertStatus(409)->assertSee('Nhân viên có phân ca giao nhau.')->assertSee('href="/admin/lich-lam-viec"')->assertSee('Về trang phân ca')->assertDontSee('Về trang quản trị');
        $this->postJson('/admin/lich-lam-viec',$data)->assertStatus(409)->assertSee('Nhân viên có phân ca giao nhau.');
        Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-31','gio_bat_dau'=>'06:00','gio_ket_thuc'=>'08:00','trang_thai'=>'working']);$before++;
        $this->post('/admin/lich-lam-viec/'.$this->shift,$data+['gio_bat_dau'=>'07:00','gio_ket_thuc'=>'09:00'])->assertStatus(409)->assertSee('href="/admin/lich-lam-viec"')->assertSee('Về trang phân ca');
        $this->assertSame($before,(int)DB::scalar('SELECT COUNT(*) FROM lich_lam_viec'));
        $this->assertSame($audit,(int)DB::scalar('SELECT COUNT(*) FROM nhat_ky_hoat_dong'));
        $this->get('/admin/lich-lam-viec')->assertOk();
    }

    public function test_counter_customer_phone_lookup_lists_existing_profiles_and_reuses_without_duplicates(): void {
        $this->actingAs($this->manager);
        $unusedId=Domain::insert('khach_hang',['ho_ten'=>'Nguyễn Văn Chưa Dùng','so_dien_thoai'=>'0901234567','email'=>'chuadung@example.com','dang_hoat_dong'=>1]);
        $inactiveId=Domain::insert('khach_hang',['ho_ten'=>'Khách Ngừng','so_dien_thoai'=>'0901999999','email'=>'ngung@example.com','dang_hoat_dong'=>0]);
        $form=$this->get('/admin/lich-hen/tao')->assertOk()
            ->assertSee('data-customer-lookup')
            ->assertSee('data-customer-phone')
            ->assertSee('data-customer-suggestions')
            ->assertSee('data-phone="0901234567"')
            ->assertSee('Nguyễn Văn Chưa Dùng')
            ->assertSee('data-email="chuadung@example.com"')
            ->assertDontSee('data-phone="0901999999"');
        $this->assertNotNull($form);
        // Existing customer can be booked by phone even if ho_ten is omitted in POST, reusing the same profile without duplicates.
        $countBefore=(int)DB::scalar('SELECT COUNT(*) FROM khach_hang');
        $res=$this->postJson('/admin/lich-hen',[
            'ho_ten'=>'',
            'so_dien_thoai'=>'+84 901 234 567',
            'ma_dich_vu_ids'=>[$this->ids[0]],
            'bat_dau_at'=>'2026-08-31 09:00',
            'ma_lich_lam_viec'=>$this->shift,
        ])->assertOk();
        $this->assertSame($countBefore,(int)DB::scalar('SELECT COUNT(*) FROM khach_hang'));
        $booking=Domain::row('lich_hen','ma_lich_hen',(int)$res->json('data.id'));
        $this->assertSame($unusedId,(int)$booking->ma_khach_hang);
        // Unknown phone without ho_ten still fails validation.
        $this->postJson('/admin/lich-hen',[
            'ho_ten'=>'',
            'so_dien_thoai'=>'0901888777',
            'ma_dich_vu_ids'=>[$this->ids[0]],
            'bat_dau_at'=>'2026-08-31 10:15',
            'ma_lich_lam_viec'=>$this->shift,
        ])->assertStatus(422);
        $this->assertNotNull($inactiveId);
    }

    public function test_bookings_list_displays_checkin_column_states(): void {
        $this->actingAs($this->manager);
        $customerId=Domain::insert('khach_hang',['ho_ten'=>'Khách Checkin','so_dien_thoai'=>'0902333444','dang_hoat_dong'=>1]);
        $base=['ma_khach_hang'=>$customerId,'ma_dich_vu'=>$this->ids[0],'ma_lich_lam_viec'=>$this->shift,'nguon'=>'tai_quay','cach_thanh_toan'=>'tien','thoi_luong_phut'=>40,'khoang_cach_ngay'=>0];
        // Current test now is 2026-08-31 01:00 UTC (08:00 VN).
        $pending=(object)($base+['trang_thai'=>'pending','bat_dau_at'=>'2026-08-31 12:00:00','ket_thuc_giu_cho_at'=>'2026-08-31 12:55:00','den_at'=>null]);
        $pendingAtBoundary=(object)($base+['ma_lich_lam_viec'=>null,'nguon'=>'online','trang_thai'=>'pending','bat_dau_at'=>'2026-08-31 00:45:00','ket_thuc_giu_cho_at'=>'2026-08-31 01:40:00','den_at'=>null]);
        $pendingOverdue=(object)($base+['ma_lich_lam_viec'=>null,'nguon'=>'online','trang_thai'=>'pending','bat_dau_at'=>'2026-08-31 00:44:00','ket_thuc_giu_cho_at'=>'2026-08-31 01:39:00','den_at'=>null]);
        $confirmedNotYet=(object)($base+['trang_thai'=>'confirmed','bat_dau_at'=>'2026-08-31 00:50:00','ket_thuc_giu_cho_at'=>'2026-08-31 01:45:00','den_at'=>null]);
        $confirmedCheckedIn=(object)($base+['trang_thai'=>'confirmed','bat_dau_at'=>'2026-08-31 01:00:00','ket_thuc_giu_cho_at'=>'2026-08-31 01:55:00','den_at'=>'2026-08-31 01:02:00']);
        $confirmedOverdue=(object)($base+['trang_thai'=>'confirmed','bat_dau_at'=>'2026-08-31 00:44:00','ket_thuc_giu_cho_at'=>'2026-08-31 01:39:00','den_at'=>null]);
        $completed=(object)($base+['trang_thai'=>'completed','bat_dau_at'=>'2026-08-31 00:00:00','ket_thuc_giu_cho_at'=>'2026-08-31 00:55:00','den_at'=>'2026-08-31 00:02:00','bat_dau_thuc_te_at'=>'2026-08-31 00:02:00','hoan_thanh_at'=>'2026-08-31 00:42:00']);
        $noShow=(object)($base+['trang_thai'=>'no_show','bat_dau_at'=>'2026-08-31 00:00:00','ket_thuc_giu_cho_at'=>'2026-08-31 00:55:00','den_at'=>null,'ly_do_ket_thuc'=>'Quá giờ']);
        $cancelled=(object)($base+['trang_thai'=>'cancelled','bat_dau_at'=>'2026-08-31 02:00:00','ket_thuc_giu_cho_at'=>'2026-08-31 02:55:00','den_at'=>null,'ly_do_ket_thuc'=>'Khách đổi lịch']);

        $this->assertSame('Chưa đến giờ',BookingService::checkInStatus($pending)['label']);
        $this->assertSame('Chưa đến giờ',BookingService::checkInStatus($pendingAtBoundary)['label']);
        $this->assertSame(['label'=>'Quá giờ check-in','badge'=>'text-bg-danger'],BookingService::checkInStatus($pendingOverdue));
        $this->assertSame('Chưa check-in',BookingService::checkInStatus($confirmedNotYet)['label']);
        $this->assertSame('Đã check-in',BookingService::checkInStatus($confirmedCheckedIn)['label']);
        $this->assertSame('Quá giờ check-in',BookingService::checkInStatus($confirmedOverdue)['label']);
        $this->assertSame('Đã check-in',BookingService::checkInStatus($completed)['label']);
        $this->assertSame('Không đến',BookingService::checkInStatus($noShow)['label']);
        $this->assertSame('—',BookingService::checkInStatus($cancelled)['label']);

        Domain::insert('lich_hen',(array)$pending+['ma_tra_cuu'=>'CHK00001']);
        Domain::insert('lich_hen',(array)$pendingOverdue+['ma_tra_cuu'=>'CHK00006']);
        $confirmedNotYetId = Domain::insert('lich_hen',(array)$confirmedNotYet+['ma_tra_cuu'=>'CHK00002']);
        Domain::insert('lich_hen',(array)$confirmedCheckedIn+['ma_tra_cuu'=>'CHK00003']);
        Domain::insert('lich_hen',(array)$confirmedOverdue+['ma_tra_cuu'=>'CHK00004']);
        Domain::insert('lich_hen',(array)$completed+['ma_tra_cuu'=>'CHK00005']);

        $this->get('/admin/lich-hen?q=CHK00006')->assertOk()
            ->assertSee('Chờ xác nhận')
            ->assertSee('Quá giờ check-in')
            ->assertDontSee('Chưa đến giờ');

        $this->get('/admin/lich-hen?q=CHK00002&ngay=2026-08-31')->assertOk()
            ->assertSee('data-inline-checkin')
            ->assertSee('/admin/lich-hen/'.$confirmedNotYetId.'/check-in')
            ->assertSee('name="return_to" value="/admin/lich-hen?q=CHK00002&amp;ngay=2026-08-31"')
            ->assertSee('checkin-btn is-actionable')
            ->assertSee('Chưa check-in');

        // Technician cannot submit inline check-in form on the list.
        $this->actingAs($this->tech);
        $this->get('/admin/lich-hen?q=CHK00002')->assertOk()
            ->assertDontSee('data-inline-checkin')
            ->assertSee('Chưa check-in');

        // Manager checks in via JSON (AJAX stay-on-page) and non-JS return_to fallback preserves filters & blocks open redirects.
        $this->actingAs($this->manager);
        $json = $this->postJson('/admin/lich-hen/'.$confirmedNotYetId.'/check-in')->assertOk()->json();
        $this->assertSame('Đã check-in', $json['data']['check_in']['label'] ?? null);
        $this->assertNotNull(Domain::row('lich_hen', 'ma_lich_hen', $confirmedNotYetId)->den_at);

        // Create a second confirmed booking to test non-JS return_to redirect & open-redirect protection.
        $confirmedForRedirect = Domain::insert('lich_hen',(array)$confirmedNotYet+['ma_tra_cuu'=>'CHK00007']);
        $this->post('/admin/lich-hen/'.$confirmedForRedirect.'/check-in', ['return_to' => '/admin/lich-hen?q=CHK00007&ngay=2026-08-31'])
            ->assertRedirect('/admin/lich-hen?q=CHK00007&ngay=2026-08-31');

        $confirmedForEvil = Domain::insert('lich_hen',(array)$confirmedNotYet+['ma_tra_cuu'=>'CHK00008']);
        $this->post('/admin/lich-hen/'.$confirmedForEvil.'/check-in', ['return_to' => 'https://evil.example/steal'])
            ->assertRedirect('/admin/lich-hen/'.$confirmedForEvil);

        $this->get('/admin/lich-hen')->assertOk()
            ->assertSee('<th>Check-in</th>')
            ->assertSee('Chưa đến giờ')
            ->assertSee('checkin-btn is-checked')
            ->assertSee('Đã check-in')
            ->assertSee('Quá giờ check-in')
            ->assertDontSee('31/08/2026 08:02');
    }

    public function test_bookings_list_status_filter_supports_checkin_and_overdue_states(): void {
        $this->actingAs($this->manager);
        $customerId = Domain::insert('khach_hang', ['ho_ten' => 'Khách Bộ Lọc', 'so_dien_thoai' => '0902444555', 'dang_hoat_dong' => 1]);
        $base = ['ma_khach_hang' => $customerId, 'ma_dich_vu' => $this->ids[0], 'ma_lich_lam_viec' => $this->shift, 'nguon' => 'tai_quay', 'cach_thanh_toan' => 'tien', 'thoi_luong_phut' => 40, 'khoang_cach_ngay' => 0];
        // Current test now is 2026-08-31 01:00:00 UTC (08:00 VN); cutoff = 00:45:00 UTC.
        $rows = [
            'FLT00001' => array_merge($base, ['ma_lich_lam_viec' => null, 'nguon' => 'online', 'trang_thai' => 'pending', 'bat_dau_at' => '2026-08-31 12:00:00', 'ket_thuc_giu_cho_at' => '2026-08-31 12:55:00', 'den_at' => null]),
            'FLT00002' => array_merge($base, ['ma_lich_lam_viec' => null, 'nguon' => 'online', 'trang_thai' => 'pending', 'bat_dau_at' => '2026-08-31 00:45:00', 'ket_thuc_giu_cho_at' => '2026-08-31 01:40:00', 'den_at' => null]),
            'FLT00003' => array_merge($base, ['ma_lich_lam_viec' => null, 'nguon' => 'online', 'trang_thai' => 'pending', 'bat_dau_at' => '2026-08-31 00:44:00', 'ket_thuc_giu_cho_at' => '2026-08-31 01:39:00', 'den_at' => null]),
            'FLT00004' => array_merge($base, ['trang_thai' => 'confirmed', 'bat_dau_at' => '2026-08-31 00:50:00', 'ket_thuc_giu_cho_at' => '2026-08-31 01:45:00', 'den_at' => null]),
            'FLT00005' => array_merge($base, ['trang_thai' => 'confirmed', 'bat_dau_at' => '2026-08-31 00:45:00', 'ket_thuc_giu_cho_at' => '2026-08-31 01:40:00', 'den_at' => null]),
            'FLT00006' => array_merge($base, ['trang_thai' => 'confirmed', 'bat_dau_at' => '2026-08-31 00:44:00', 'ket_thuc_giu_cho_at' => '2026-08-31 01:39:00', 'den_at' => null]),
            'FLT00007' => array_merge($base, ['trang_thai' => 'confirmed', 'bat_dau_at' => '2026-08-31 01:00:00', 'ket_thuc_giu_cho_at' => '2026-08-31 01:55:00', 'den_at' => '2026-08-31 01:02:00']),
            'FLT00008' => array_merge($base, ['trang_thai' => 'in_progress', 'bat_dau_at' => '2026-08-31 00:30:00', 'ket_thuc_giu_cho_at' => '2026-08-31 01:25:00', 'den_at' => '2026-08-31 00:31:00', 'bat_dau_thuc_te_at' => '2026-08-31 00:31:00']),
            'FLT00009' => array_merge($base, ['trang_thai' => 'completed', 'bat_dau_at' => '2026-08-31 00:00:00', 'ket_thuc_giu_cho_at' => '2026-08-31 00:55:00', 'den_at' => '2026-08-31 00:02:00', 'bat_dau_thuc_te_at' => '2026-08-31 00:02:00', 'hoan_thanh_at' => '2026-08-31 00:42:00']),
            'FLT00010' => array_merge($base, ['trang_thai' => 'cancelled', 'bat_dau_at' => '2026-08-31 02:00:00', 'ket_thuc_giu_cho_at' => '2026-08-31 02:55:00', 'den_at' => null, 'ly_do_ket_thuc' => 'Khách đổi lịch']),
            'FLT00011' => array_merge($base, ['trang_thai' => 'no_show', 'bat_dau_at' => '2026-08-31 00:00:00', 'ket_thuc_giu_cho_at' => '2026-08-31 00:55:00', 'den_at' => null, 'ly_do_ket_thuc' => 'Quá giờ']),
        ];
        foreach ($rows as $code => $row) {
            Domain::insert('lich_hen', $row + ['ma_tra_cuu' => $code]);
        }

        $all = $this->get('/admin/lich-hen')->assertOk();
        $this->assertMatchesRegularExpression('/<select\b[^>]*id="booking-status"[^>]*>.*?<\/select>/s', $all->body);
        preg_match('/<select\b[^>]*id="booking-status"[^>]*>.*?<\/select>/s', $all->body, $selectMatch);
        $selectHtml = $selectMatch[0];

        foreach (['pending' => 'Chờ xác nhận', 'confirmed' => 'Đã xác nhận', 'chua_check_in' => 'Chưa check-in', 'qua_gio_check_in' => 'Quá giờ check-in', 'completed' => 'Hoàn thành', 'cancelled' => 'Đã hủy'] as $value => $label) {
            $this->assertStringContainsString('value="'.$value.'"', $selectHtml);
            $this->assertStringContainsString($label, $selectHtml);
        }
        foreach (['in_progress', 'no_show', 'Đang phục vụ', 'Không đến'] as $removed) {
            $this->assertStringNotContainsString($removed, $selectHtml);
        }
        // Existing rows still display Vietnamese badges in the table under "Tất cả trạng thái".
        $all->assertSee('Đang phục vụ')->assertSee('Không đến');

        $notCheckedIn = $this->get('/admin/lich-hen?trang_thai=chua_check_in')->assertOk()
            ->assertSee('value="chua_check_in" selected')
            ->assertSee('FLT00004')
            ->assertSee('FLT00005');
        foreach (['FLT00001', 'FLT00002', 'FLT00003', 'FLT00006', 'FLT00007', 'FLT00008', 'FLT00009', 'FLT00010', 'FLT00011'] as $excluded) {
            $notCheckedIn->assertDontSee($excluded);
        }

        $overdue = $this->get('/admin/lich-hen?trang_thai=qua_gio_check_in')->assertOk()
            ->assertSee('value="qua_gio_check_in" selected')
            ->assertSee('FLT00003')
            ->assertSee('FLT00006');
        foreach (['FLT00001', 'FLT00002', 'FLT00004', 'FLT00005', 'FLT00007', 'FLT00008', 'FLT00009', 'FLT00010', 'FLT00011'] as $excluded) {
            $overdue->assertDontSee($excluded);
        }

        // Technician scoping still applies on virtual check-in filters.
        $this->actingAs($this->tech);
        $this->get('/admin/lich-hen?trang_thai=chua_check_in')->assertOk()
            ->assertSee('FLT00004')
            ->assertSee('FLT00005');
        $this->get('/admin/lich-hen?trang_thai=qua_gio_check_in')->assertOk()
            ->assertSee('FLT00006')
            ->assertDontSee('FLT00003');
    }

    public function test_shift_catalog_filters_by_code_employee_name_template_and_date(): void {
        $this->actingAs($this->manager);
        $other=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='ky_thuat' AND ma_nhan_vien<>? LIMIT 1",[$this->tech->ma_nhan_vien]);
        $morning=(int)DB::scalar("SELECT ma_ca_lam_viec FROM ca_lam_viec WHERE ten='Ca sáng'");
        $evening=(int)DB::scalar("SELECT ma_ca_lam_viec FROM ca_lam_viec WHERE ten='Ca tối'");
        $sMorning=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$other->ma_nhan_vien,'ma_ca_lam_viec'=>$morning,'ngay_lam_viec'=>'2026-09-01','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'12:00','trang_thai'=>'working']);
        $sEvening=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>$evening,'ngay_lam_viec'=>'2026-09-02','gio_bat_dau'=>'17:00','gio_ket_thuc'=>'22:00','trang_thai'=>'working']);

        $this->get('/admin/lich-lam-viec')->assertOk()
            ->assertSee('Mã hoặc họ tên nhân viên')
            ->assertSee('name="ma_ca_lam_viec"')
            ->assertSee('Tất cả mẫu ca')
            ->assertSee('name="ngay"');

        // Search by code (with and without #)
        $this->get('/admin/lich-lam-viec?q='.$sMorning)->assertOk()->assertSee('#'.$sMorning)->assertDontSee('#'.$sEvening);
        $this->get('/admin/lich-lam-viec?q='.urlencode('#'.$sEvening))->assertOk()->assertSee('#'.$sEvening)->assertDontSee('#'.$sMorning);

        // Search by employee name
        $this->get('/admin/lich-lam-viec?q='.urlencode($other->ho_ten))->assertOk()->assertSee('#'.$sMorning)->assertDontSee('#'.$sEvening);

        // Filter by shift template
        $this->get('/admin/lich-lam-viec?ma_ca_lam_viec='.$evening)->assertOk()->assertSee('#'.$sEvening)->assertDontSee('#'.$sMorning);

        // Filter by date
        $this->get('/admin/lich-lam-viec?ngay=2026-09-01')->assertOk()->assertSee('#'.$sMorning)->assertDontSee('#'.$sEvening);

        // Combined filter
        $this->get('/admin/lich-lam-viec?q='.urlencode($this->tech->ho_ten).'&ma_ca_lam_viec='.$evening.'&ngay=2026-09-02')->assertOk()->assertSee('#'.$sEvening)->assertDontSee('#'.$sMorning);
    }

    public function test_bookings_list_displays_id_column_and_searches_by_booking_id(): void {
        $this->actingAs($this->manager);
        $firstCustomer = Domain::insert('khach_hang', ['ho_ten' => 'Khách Mã Đầu', 'so_dien_thoai' => '0902666771', 'dang_hoat_dong' => 1]);
        $secondCustomer = Domain::insert('khach_hang', ['ho_ten' => 'Khách Mã Hai', 'so_dien_thoai' => '0902666772', 'dang_hoat_dong' => 1]);

        $idA = Domain::insert('lich_hen', [
            'ma_tra_cuu' => 'CODEID01',
            'ma_khach_hang' => $firstCustomer,
            'ma_dich_vu' => $this->ids[0],
            'ma_lich_lam_viec' => $this->shift,
            'nguon' => 'tai_quay',
            'cach_thanh_toan' => 'tien',
            'trang_thai' => 'confirmed',
            'bat_dau_at' => '2026-08-31 01:00:00',
            'ket_thuc_giu_cho_at' => '2026-08-31 01:55:00',
            'thoi_luong_phut' => 40,
            'khoang_cach_ngay' => 0,
        ]);
        $idB = Domain::insert('lich_hen', [
            'ma_tra_cuu' => 'CODEID02',
            'ma_khach_hang' => $secondCustomer,
            'ma_dich_vu' => $this->ids[0],
            'ma_lich_lam_viec' => null,
            'nguon' => 'online',
            'cach_thanh_toan' => 'tien',
            'trang_thai' => 'pending',
            'bat_dau_at' => '2026-08-31 12:00:00',
            'ket_thuc_giu_cho_at' => '2026-08-31 12:55:00',
            'thoi_luong_phut' => 40,
            'khoang_cach_ngay' => 0,
        ]);

        $list = $this->get('/admin/lich-hen')->assertOk()
            ->assertSee('Mã lịch, họ tên, số điện thoại hoặc mã tra cứu')
            ->assertSee('#'.$idA)
            ->assertSee('CODEID01')
            ->assertSee('#'.$idB)
            ->assertSee('CODEID02');
        $this->assertMatchesRegularExpression('/<thead>\s*<tr>\s*<th>Mã<\/th>\s*<th>Thời gian<\/th>/s', $list->body);

        // Search by raw booking ID and with # prefix.
        $this->get('/admin/lich-hen?q='.$idA)->assertOk()
            ->assertSee('#'.$idA)->assertSee('CODEID01')
            ->assertDontSee('CODEID02');
        $this->get('/admin/lich-hen?q='.urlencode('#'.$idB))->assertOk()
            ->assertSee('#'.$idB)->assertSee('CODEID02')
            ->assertDontSee('CODEID01');

        // Empty search renders 10-column colspan.
        $this->get('/admin/lich-hen?q=999999999')->assertOk()
            ->assertSee('<td colspan="10">');

        // Technician scoping remains enforced when searching by booking ID.
        $this->actingAs($this->tech);
        $this->get('/admin/lich-hen?q='.urlencode('#'.$idA))->assertOk()
            ->assertSee('#'.$idA)->assertSee('CODEID01');
        $this->get('/admin/lich-hen?q='.urlencode('#'.$idB))->assertOk()
            ->assertDontSee('CODEID02')
            ->assertSee('<td colspan="10">');
    }

}
