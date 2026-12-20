<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Support\{Database as DB,Time};
use App\Services\Spa\{Domain,CatalogService};
use App\Services\SeedService;
class HttpParityTest extends TestCase
{
    public function test_http_malformed_json_is_safe_validation_error(): void
    {
        $ch=curl_init('http://127.0.0.1:8087/dat-lich');curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>'{broken',CURLOPT_HTTPHEADER=>['Accept: application/json','Content-Type: application/json'],CURLOPT_TIMEOUT=>10]);$body=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);$this->assertSame(422,$status);$json=json_decode($body,true,512,JSON_THROW_ON_ERROR);$this->assertSame(null,$json['data']);$this->assertSame('JSON không hợp lệ.',$json['message']);$this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM lich_hen'));
    }
    private function manager(): object
    {
        (new SeedService())->run('TestPassword123!');$u=DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ql'");Domain::update('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien,['buoc_doi_mat_khau'=>0]);return Domain::row('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien);
    }
    public function test_http_three_roles_and_legacy_accountant_enforce_catalog_money_report_and_audit(): void
    {
        $u=$this->manager();foreach(['quan_ly','le_tan','ke_toan','ky_thuat']as $role){Domain::update('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien,['vai_tro'=>$role]);$this->actingAs($u);$desk=in_array($role,['quan_ly','le_tan','ke_toan'],true);foreach(['/admin/dich-vu'=>true,'/admin/hoa-don'=>$desk,'/admin/bao-cao'=>$desk,'/admin/nhan-vien'=>$role==='quan_ly','/admin/khach-hang'=>true]as $path=>$allowed)$this->getJson($path)->assertStatus($allowed?200:403);$this->getJson('/admin/nang-luc')->assertStatus(404);$this->getJson('/admin/nhat-ky')->assertStatus(404);$this->post('/dang-xuat')->assertRedirect('/dang-nhap');}
    }
    public function test_http_staff_form_keeps_three_roles_and_migrates_legacy_ke_toan_on_edit(): void
    {
        $u=$this->manager();$this->actingAs($u);
        $this->get('/admin/nhan-vien/tao')->assertOk()
            ->assertSee('value="quan_ly"')->assertSee('Quản lý')
            ->assertSee('value="le_tan"')->assertSee('Lễ tân')
            ->assertSee('value="ky_thuat"')->assertSee('Kỹ thuật viên')
            ->assertDontSee('value="ke_toan"')
            ->assertDontSee('không truy cập web')
            ->assertDontSee('Kế toán');
        $this->postJson('/admin/nhan-vien',['ho_ten'=>'Thử kế toán','so_dien_thoai'=>'0981234569','ten_dang_nhap'=>'legacy_rejected','mat_khau'=>'CrudPassword2026!','vai_tro'=>'ke_toan','trang_thai'=>'active'])
            ->assertUnprocessable()->assertJsonValidationErrors('vai_tro');
        $legacyId=Domain::insert('nhan_vien',['ho_ten'=>'Nhân sự cũ','so_dien_thoai'=>'0981234569','ten_dang_nhap'=>'legacy_kto','mat_khau'=>password_hash('CrudPassword2026!',PASSWORD_BCRYPT),'vai_tro'=>'ke_toan','trang_thai'=>'active','buoc_doi_mat_khau'=>0]);
        $this->get('/admin/nhan-vien')->assertOk()->assertSee('Nhân sự cũ')->assertSee('Lễ tân')->assertDontSee('Kế toán');
        $edit=$this->get('/admin/nhan-vien/'.$legacyId.'/sua')->assertOk()->assertDontSee('value="ke_toan"');
        $this->assertMatchesRegularExpression('/<option value="le_tan"[^>]*selected/',$edit->body);
        $this->postJson('/admin/nhan-vien/'.$legacyId,['ho_ten'=>'Nhân sự cũ','so_dien_thoai'=>'0981234569','ten_dang_nhap'=>'legacy_kto','mat_khau'=>'','vai_tro'=>'le_tan','trang_thai'=>'active'])->assertOk();
        $this->assertSame('le_tan',Domain::row('nhan_vien','ma_nhan_vien',$legacyId)->vai_tro);
    }
    public function test_http_create_and_update_all_eleven_real_catalogs(): void
    {
        $u=$this->manager();$this->actingAs($u);$service=(int)DB::scalar('SELECT MIN(ma_dich_vu) FROM dich_vu');$tech=(int)DB::scalar("SELECT ma_nhan_vien FROM nhan_vien WHERE ten_dang_nhap='ktv1'");$template=(int)DB::scalar('SELECT MIN(ma_ca_lam_viec) FROM ca_lam_viec');
        $forms=[
            'khach-hang'=>['ho_ten'=>'CRUD khách','so_dien_thoai'=>'0981234567','email'=>'crud@example.test','ghi_chu'=>'Tạo'],
            'nhan-vien'=>['ho_ten'=>'CRUD nhân sự','so_dien_thoai'=>'0981234568','ten_dang_nhap'=>'crud_user','mat_khau'=>'CrudPassword2026!','vai_tro'=>'le_tan','trang_thai'=>'active'],
            'dich-vu'=>['ma_danh_muc_dich_vu'=>1,'ten'=>'CRUD dịch vụ','gia_ban'=>200000,'thoi_luong_phut'=>45,'khoang_cach_ngay'=>7,'dang_hoat_dong'=>1],
            'san-pham'=>['ma_danh_muc_san_pham'=>1,'ten'=>'CRUD mỹ phẩm','gia_ban'=>100000,'don_vi_tinh'=>'Hộp','dang_ban'=>1],
            'loai-the'=>['ma_goi'=>'CRUD-V1','ten'=>'CRUD gói','hinh_thuc'=>'chuyen_biet','phien_ban'=>1,'dang_ban'=>1,'thanh_phan'=>[['ma_dich_vu'=>$service,'so_buoi'=>6]]],
            'khuyen-mai'=>['ten'=>'CRUD ưu đãi','phan_tram_giam'=>15,'bat_dau_at'=>'2026-10-01 00:00','ket_thuc_at'=>'2026-12-31 23:59','dang_ap_dung'=>1],
            'gio-hoat-dong'=>['khoa_ngay'=>'2026-12-31','dong_cua'=>0,'khung_gio'=>[['tu'=>'08:00','den'=>'12:00']]],
            'ca-lam-viec'=>['ten'=>'CRUD ca','gio_bat_dau'=>'06:00','gio_ket_thuc'=>'07:00','dang_hoat_dong'=>1],
            'lich-lam-viec'=>['ma_nhan_vien'=>$tech,'ma_ca_lam_viec'=>$template,'ngay_lam_viec'=>'2026-12-31','trang_thai'=>'working'],
            'danh-muc-dich-vu'=>['ten'=>'CRUD nhóm dịch vụ','dang_hoat_dong'=>1],
            'danh-muc-san-pham'=>['ten'=>'CRUD nhóm mỹ phẩm','dang_hoat_dong'=>1],
        ];
        foreach($forms as $kind=>$data){$response=$this->postJson('/admin/'.$kind,$data)->assertOk();$id=$response->json('data.id');[$table,$pk]=CatalogService::TYPES[$kind];$row=Domain::row($table,$pk,$id);$this->assertSame($id,$row->$pk);if($kind==='dich-vu')$this->assertSame('DV09',$row->ma_hien_thi);if($kind==='san-pham')$this->assertSame('SP07',$row->ma_hien_thi);if($kind==='khuyen-mai')$this->assertSame('KM01',$row->ma_ap_dung);$this->get('/admin/'.$kind.'/'.$id.'/sua')->assertOk();if(isset($data['ten']))$data['ten'].=' sửa';elseif($kind==='khach-hang')$data['ghi_chu']='Sửa';elseif($kind==='nhan-vien')$data['mat_khau']='';elseif($kind==='gio-hoat-dong')$data['dong_cua']=1;elseif($kind==='lich-lam-viec')$data['trang_thai']='off';$this->postJson('/admin/'.$kind.'/'.$id,$data)->assertOk();if(isset($data['ten']))$this->assertSame($data['ten'],Domain::row($table,$pk,$id)->ten);}
        $this->get('/admin/nang-luc/tao')->assertStatus(404);
        $this->postJson('/admin/nang-luc',[])->assertStatus(404);
    }

    public function test_http_auto_display_codes_for_services_and_products(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);

        // Seeded state: DV01..DV08 and SP01..SP06 -> next preview is DV09 and SP07.
        $this->get('/admin/dich-vu/tao')->assertOk()->assertSee('value="DV09"')->assertSee('readonly');
        $this->get('/admin/san-pham/tao')->assertOk()->assertSee('value="SP07"')->assertSee('readonly');

        $dv9 = $this->postJson('/admin/dich-vu', [
            'ma_danh_muc_dich_vu' => 1,
            'ma_hien_thi' => 'DV01', // Even duplicate/stale client value never collides
            'ten' => 'Dịch vụ tự động 9',
            'gia_ban' => 250000,
            'thoi_luong_phut' => 45,
            'khoang_cach_ngay' => 0,
            'dang_hoat_dong' => 1,
        ])->assertOk()->json('data.id');
        $dv10 = $this->postJson('/admin/dich-vu', [
            'ma_danh_muc_dich_vu' => 1,
            'ten' => 'Dịch vụ tự động 10',
            'gia_ban' => 300000,
            'thoi_luong_phut' => 60,
            'khoang_cach_ngay' => 7,
            'dang_hoat_dong' => 1,
        ])->assertOk()->json('data.id');
        $this->assertSame('DV09', Domain::row('dich_vu', 'ma_dich_vu', $dv9)->ma_hien_thi);
        $this->assertSame('DV10', Domain::row('dich_vu', 'ma_dich_vu', $dv10)->ma_hien_thi);

        // Deleting DV09 while DV10 exists still advances to DV11 cleanly.
        $this->postJson('/admin/dich-vu/'.$dv9.'/xoa')->assertOk();
        $dv11 = $this->postJson('/admin/dich-vu', [
            'ma_danh_muc_dich_vu' => 1,
            'ten' => 'Dịch vụ tự động 11',
            'gia_ban' => 320000,
            'thoi_luong_phut' => 60,
            'khoang_cach_ngay' => 0,
            'dang_hoat_dong' => 1,
        ])->assertOk()->json('data.id');
        $this->assertSame('DV11', Domain::row('dich_vu', 'ma_dich_vu', $dv11)->ma_hien_thi);

        $this->get('/admin/dich-vu/'.$dv11.'/sua')->assertOk()->assertSee('name="ma_hien_thi"')->assertSee('value="DV11"')->assertSee('readonly');
        $this->postJson('/admin/dich-vu/'.$dv11, [
            'ma_danh_muc_dich_vu' => 1,
            'ma_hien_thi' => 'CUSTOM',
            'ten' => 'Dịch vụ tự động 11',
            'gia_ban' => 320000,
            'thoi_luong_phut' => 60,
            'khoang_cach_ngay' => 0,
            'dang_hoat_dong' => 1,
        ])->assertStatus(409);

        $sp7 = $this->postJson('/admin/san-pham', [
            'ma_danh_muc_san_pham' => 1,
            'ma_hien_thi' => 'SP01',
            'ten' => 'Mỹ phẩm tự động 7',
            'gia_ban' => 150000,
            'don_vi_tinh' => 'Chai',
            'dang_ban' => 1,
        ])->assertOk()->json('data.id');
        $sp8 = $this->postJson('/admin/san-pham', [
            'ma_danh_muc_san_pham' => 1,
            'ten' => 'Mỹ phẩm tự động 8',
            'gia_ban' => 180000,
            'don_vi_tinh' => 'Hộp',
            'dang_ban' => 1,
        ])->assertOk()->json('data.id');
        $this->assertSame('SP07', Domain::row('san_pham', 'ma_san_pham', $sp7)->ma_hien_thi);
        $this->assertSame('SP08', Domain::row('san_pham', 'ma_san_pham', $sp8)->ma_hien_thi);

        // Fresh empty tables start from DV01 -> DV02 -> DV03 and SP01 -> SP02.
        DB::execute('DELETE FROM chi_tiet_loai_the');
        DB::execute('DELETE FROM dich_vu');
        DB::execute('DELETE FROM bien_dong_kho');
        DB::execute('DELETE FROM san_pham');

        $this->get('/admin/dich-vu/tao')->assertOk()->assertSee('value="DV01"');
        $this->get('/admin/san-pham/tao')->assertOk()->assertSee('value="SP01"');

        foreach (['DV01', 'DV02', 'DV03'] as $expectedServiceCode) {
            $id = $this->postJson('/admin/dich-vu', [
                'ma_danh_muc_dich_vu' => 1,
                'ten' => 'Dịch vụ '.$expectedServiceCode,
                'gia_ban' => 200000,
                'thoi_luong_phut' => 30,
                'khoang_cach_ngay' => 0,
                'dang_hoat_dong' => 1,
            ])->assertOk()->json('data.id');
            $this->assertSame($expectedServiceCode, Domain::row('dich_vu', 'ma_dich_vu', $id)->ma_hien_thi);
        }
        foreach (['SP01', 'SP02'] as $expectedProductCode) {
            $id = $this->postJson('/admin/san-pham', [
                'ma_danh_muc_san_pham' => 1,
                'ten' => 'Mỹ phẩm '.$expectedProductCode,
                'gia_ban' => 120000,
                'don_vi_tinh' => 'Chai',
                'dang_ban' => 1,
            ])->assertOk()->json('data.id');
            $this->assertSame($expectedProductCode, Domain::row('san_pham', 'ma_san_pham', $id)->ma_hien_thi);
        }
    }
    public function test_http_package_session_count_must_exceed_five(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);
        $service = (int) DB::scalar('SELECT MIN(ma_dich_vu) FROM dich_vu');

        $this->get('/admin/loai-the/tao')
            ->assertOk()
            ->assertSee('min="6"')
            ->assertSee('value="6"')
            ->assertSee('Số buổi mỗi thành phần phải lớn hơn 5 (từ 6 buổi trở lên)');

        foreach ([0, 1, 5] as $invalidSessions) {
            $this->postJson('/admin/loai-the', [
                'ma_goi' => 'MIN5-V'.$invalidSessions,
                'ten' => 'Gói không hợp lệ '.$invalidSessions,
                'hinh_thuc' => 'chuyen_biet',
                'phien_ban' => 1,
                'dang_ban' => 1,
                'thanh_phan' => [['ma_dich_vu' => $service, 'so_buoi' => $invalidSessions]],
            ])->assertStatus(422);
        }

        $id = $this->postJson('/admin/loai-the', [
            'ma_goi' => 'MIN6-V1',
            'ten' => 'Gói từ 6 buổi',
            'hinh_thuc' => 'chuyen_biet',
            'phien_ban' => 1,
            'dang_ban' => 1,
            'thanh_phan' => [['ma_dich_vu' => $service, 'so_buoi' => 6]],
        ])->assertOk()->json('data.id');

        $this->postJson('/admin/loai-the/'.$id, [
            'ma_goi' => 'MIN6-V1',
            'ten' => 'Gói từ 6 buổi',
            'hinh_thuc' => 'chuyen_biet',
            'phien_ban' => 1,
            'dang_ban' => 1,
            'thanh_phan' => [['ma_dich_vu' => $service, 'so_buoi' => 5]],
        ])->assertStatus(422);
    }

    public function test_http_last_manager_reset_password_and_idle_session_guards(): void
    {
        $u=$this->manager();$this->actingAs($u);$form=['ho_ten'=>$u->ho_ten,'so_dien_thoai'=>$u->so_dien_thoai,'ten_dang_nhap'=>'ql_manager','mat_khau'=>'','vai_tro'=>'le_tan','trang_thai'=>'active'];$this->postJson('/admin/nhan-vien/'.$u->ma_nhan_vien,$form)->assertStatus(409);$this->assertSame('quan_ly',Domain::row('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien)->vai_tro);
        $cookies=file($this->cookie);$id='';foreach($cookies as $line){$cols=explode("\t",trim($line));if(count($cols)>=7&&$cols[5]==='FINSPA_PHPTHUAN')$id=$cols[6];}if(!preg_match('/^[a-z0-9,-]+$/D',$id))$this->fail('Missing test session cookie');$file=BASE_PATH.'/storage/test-sessions/sess_'.$id;$session=file_get_contents($file);$updated=preg_replace('/last_active\|i:\d+;/','last_active|i:'.(time()-1801).';',$session);file_put_contents($file,$updated,LOCK_EX);$this->getJson('/admin')->assertUnauthorized();
        $this->actingAs($u);Domain::update('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien,['mat_khau'=>password_hash('ResetPassword2026!',PASSWORD_BCRYPT),'buoc_doi_mat_khau'=>1]);$this->getJson('/admin')->assertUnauthorized();
    }
    public function test_http_method_private_files_and_public_confirmation_contracts(): void
    {
        foreach(['/config/local.php','/.env','/storage/.htaccess','/../config/local.php']as $url){$response=$this->get($url);$this->assertTrue(in_array($response->status,[400,403,404],true));$response->assertDontSee('password')->assertDontSee('finspa_phpthuan_test');}
        $this->get('/dang-xuat')->assertStatus(405);$this->get('/dat-lich/thanh-cong/ABCDEFGHIJKL')->assertOk()->assertDontSee('so_dien_thoai')->assertDontSee('ma_khach_hang');$this->get('/dat-lich/thanh-cong/short')->assertNotFound();
    }
    public function test_http_online_service_invoice_payment_card_stock_and_void_are_integrated(): void
    {
        Time::setTestNow(Time::parse('2026-08-31 01:00:00','UTC'));$manager=$this->manager();$tech=DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ktv1'");Domain::update('nhan_vien','ma_nhan_vien',$tech->ma_nhan_vien,['buoc_doi_mat_khau'=>0]);$shift=(new CatalogService())->save('lich-lam-viec',null,['ma_nhan_vien'=>$tech->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-31','trang_thai'=>'working'],$manager);
        $created=$this->postJson('/dat-lich',['ho_ten'=>'HTTP giả lập','so_dien_thoai'=>'+84 981 234 569','ma_dich_vu'=>1,'bat_dau_at'=>'2026-08-31 10:00'])->assertCreated();$a=DB::one('SELECT * FROM lich_hen WHERE ma_tra_cuu=?',[$created->json('data.ma_tra_cuu')]);$this->assertNull($a->ma_lich_lam_viec);$this->actingAs($manager);$this->postJson('/admin/lich-hen/'.$a->ma_lich_hen.'/xac-nhan',['ma_lich_lam_viec'=>$shift])->assertOk();
        Time::setTestNow(Time::parse('2026-08-31 03:00:00','UTC'));$this->postJson('/admin/lich-hen/'.$a->ma_lich_hen.'/check-in')->assertOk();$this->post('/dang-xuat');$this->actingAs($tech);$this->postJson('/admin/lich-hen/'.$a->ma_lich_hen.'/bat-dau')->assertOk();Time::setTestNow(Time::parse('2026-08-31 03:45:00','UTC'));$this->postJson('/admin/lich-hen/'.$a->ma_lich_hen.'/hoan-thanh')->assertOk();$this->post('/dang-xuat');$this->actingAs($manager);
        $stock=Domain::row('san_pham','ma_san_pham',1)->ton_kho;$invoice=$this->postJson('/admin/hoa-don',['ma_khach_hang'=>$a->ma_khach_hang])->assertOk()->json('data.id');
        $this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=? AND ma_lich_hen=?',[$invoice,$a->ma_lich_hen]));
        foreach([['san_pham',1],['mua_the',1]]as [$type,$reference])$this->postJson('/admin/hoa-don/'.$invoice.'/dong',['loai'=>$type,'tham_chieu'=>$reference,'so_luong'=>1])->assertOk();
        $this->postJson('/admin/hoa-don/'.$invoice.'/dong',['loai'=>'san_pham','tham_chieu'=>1,'so_luong'=>1])->assertOk();$extra=(int)DB::scalar('SELECT MAX(ma_chi_tiet_hoa_don) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$invoice]);$this->postJson('/admin/hoa-don/'.$invoice.'/dong/'.$extra.'/xoa')->assertOk();$this->postJson('/admin/hoa-don/'.$invoice.'/cap-nhat')->assertOk();
        $pay=['revision'=>\App\Controllers\Services::checkout()->revision($invoice),'phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1];$this->postJson('/admin/hoa-don/'.$invoice.'/thanh-toan',$pay)->assertOk();$this->postJson('/admin/hoa-don/'.$invoice.'/thanh-toan',$pay)->assertOk();$this->assertSame('paid',Domain::row('hoa_don','ma_hoa_don',$invoice)->trang_thai);$this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?',[$invoice]));$this->assertSame($stock-1,Domain::row('san_pham','ma_san_pham',1)->ton_kho);$this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM the_lieu_trinh'));
        $void=['phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1,'da_nhan_lai'=>1,'ly_do'=>'Hủy giao dịch kiểm thử'];$this->postJson('/admin/hoa-don/'.$invoice.'/huy',$void)->assertOk();$this->postJson('/admin/hoa-don/'.$invoice.'/huy',$void)->assertOk();$this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM dieu_chinh_hoa_don WHERE ma_hoa_don=?',[$invoice]));$this->assertSame($stock,Domain::row('san_pham','ma_san_pham',1)->ton_kho);$this->assertSame('revoked',DB::scalar('SELECT trang_thai_quan_tri FROM the_lieu_trinh LIMIT 1'));$this->assertSame('completed',Domain::row('lich_hen','ma_lich_hen',$a->ma_lich_hen)->trang_thai);
    }
    public function test_http_booking_reschedule_cancel_no_show_and_counter(): void
    {
        Time::setTestNow(Time::parse('2026-08-31 01:00:00','UTC'));$manager=$this->manager();$tech=(int)DB::scalar("SELECT ma_nhan_vien FROM nhan_vien WHERE ten_dang_nhap='ktv1'");$shift=(new CatalogService())->save('lich-lam-viec',null,['ma_nhan_vien'=>$tech,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-31','trang_thai'=>'working'],$manager);$this->actingAs($manager);
        $data=['ho_ten'=>'Quầy thử','so_dien_thoai'=>'0981234569','ma_dich_vu'=>1,'bat_dau_at'=>'2026-08-31 10:00','ma_lich_lam_viec'=>$shift];$id=$this->postJson('/admin/lich-hen',$data)->assertOk()->json('data.id');$this->postJson('/admin/lich-hen/'.$id.'/doi-lich',['ma_lich_lam_viec'=>$shift,'bat_dau_at'=>'2026-08-31 10:15'])->assertOk();$this->assertSame('2026-08-31 03:15:00.000000',Domain::row('lich_hen','ma_lich_hen',$id)->bat_dau_at);$this->postJson('/admin/lich-hen/'.$id.'/huy',['ly_do'=>'Hủy fixture'])->assertOk();$this->assertSame('cancelled',Domain::row('lich_hen','ma_lich_hen',$id)->trang_thai);
        $data['so_dien_thoai']='0981234570';$id=$this->postJson('/admin/lich-hen',$data)->assertOk()->json('data.id');Time::setTestNow(Time::parse('2026-08-31 03:16:00','UTC'));$this->postJson('/admin/lich-hen/'.$id.'/khong-den',['ly_do'=>'Khách giả lập không đến'])->assertOk();$this->assertSame('no_show',Domain::row('lich_hen','ma_lich_hen',$id)->trang_thai);
    }
    public function test_http_card_adjustment_rejection_keeps_snapshot(): void
    {
        $manager=$this->manager();$customer=Domain::customer('Thẻ thử','0981234571')->ma_khach_hang;$checkout=\App\Controllers\Services::checkout();$id=$checkout->draft($customer,$manager);$checkout->addLine($id,'mua_the',1,1,$manager);$checkout->pay($id,'tien_mat',uuid(),true,$manager);$card=DB::one('SELECT * FROM the_lieu_trinh LIMIT 1');$before=(array)$card;$this->actingAs($manager);$this->postJson('/admin/the-lieu-trinh/'.$card->ma_the_lieu_trinh.'/yeu-cau-gia-han',['loai'=>'gia_han','ly_do'=>'Fixture đề nghị'])->assertOk();$request=(int)DB::scalar('SELECT ma_dieu_chinh_the FROM dieu_chinh_the LIMIT 1');$this->postJson('/admin/dieu-chinh-the/'.$request.'/tu-choi',['ly_do'=>'Fixture từ chối'])->assertOk();$this->assertSame('rejected',DB::scalar('SELECT trang_thai FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$request]));$this->assertSame($before,(array)Domain::row('the_lieu_trinh','ma_the_lieu_trinh',$card->ma_the_lieu_trinh));
    }
}
