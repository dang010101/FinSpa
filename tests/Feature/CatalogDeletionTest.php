<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Services\SeedService;
use App\Services\Spa\{CatalogService,Domain,InventoryService};
use App\Controllers\Services;
use App\Support\{Database as DB,Time};
class CatalogDeletionTest extends TestCase {
    private object $manager;private object $receptionist;private object $tech;
    protected function setUp(): void {parent::setUp();Time::setTestNow(Time::parse('2026-08-31 01:00:00','UTC'));(new SeedService())->run('TestPassword123!');DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');foreach(['manager'=>'quan_ly','receptionist'=>'le_tan','tech'=>'ky_thuat'] as $p=>$role)$this->$p=DB::one('SELECT * FROM nhan_vien WHERE vai_tro=? LIMIT 1',[$role]);}
    private function fixture(string $kind): int {
        if($kind==='khach-hang')return Domain::customer('Khách cần xóa','0981234567')->ma_khach_hang;
        [$t,$pk]=CatalogService::TYPES[$kind];
        if($kind==='khuyen-mai')return Domain::insert($t,['ma_ap_dung'=>'DELETE','ten'=>'Khuyến mãi xóa','phan_tram_giam'=>10,'bat_dau_at'=>'2026-08-01 00:00:00','ket_thuc_at'=>'2026-10-01 00:00:00']);
        if($kind==='nhan-vien')return Domain::insert($t,['ho_ten'=>'Nhân sự thử xóa','so_dien_thoai'=>'0981234571','ten_dang_nhap'=>'delete_user','mat_khau'=>password_hash('TestPassword123!',PASSWORD_BCRYPT),'vai_tro'=>'le_tan','trang_thai'=>'active','buoc_doi_mat_khau'=>0]);
        if($kind==='gio-hoat-dong')return Domain::insert($t,['khoa_ngay'=>'2026-12-30','dong_cua'=>1,'khung_gio'=>'[]']);
        if($kind==='lich-lam-viec')return $this->shift('2026-12-30');
        $data=(array)DB::one('SELECT * FROM '.DB::identifier($t).' LIMIT 1');unset($data[$pk],$data['created_at'],$data['updated_at']);
        foreach(['ma_hien_thi','ma_goi'] as $code)if(isset($data[$code]))$data[$code]='DELETE-TEST';
        $data['ten']='Bản ghi thử xóa';if($kind==='san-pham')$data['ton_kho']=0;
        $id=Domain::insert($t,$data);
        if($kind==='loai-the')Domain::insert('chi_tiet_loai_the',['ma_loai_the'=>$id,'ma_dich_vu'=>1,'so_buoi'=>10,'gia_le_tham_chieu'=>200000]);
        return $id;
    }
    private function shift(string $date): int {
        return Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>(int)DB::scalar('SELECT MIN(ma_ca_lam_viec) FROM ca_lam_viec'),'ngay_lam_viec'=>$date,'gio_bat_dau'=>'08:00:00','gio_ket_thuc'=>'12:00:00','trang_thai'=>'working']);
    }
    private function appointment(string $code,int $shift,int $service,string $local='2026-12-30 09:00'): int {
        $start=Time::parse($local,'Asia/Ho_Chi_Minh')->utc();
        return Domain::insert('lich_hen',['ma_tra_cuu'=>$code,'ma_khach_hang'=>Domain::customer('Khách giữ lịch','0987654322')->ma_khach_hang,'ma_dich_vu'=>$service,'ma_lich_lam_viec'=>$shift,'nguon'=>'tai_quay','trang_thai'=>'confirmed','cach_thanh_toan'=>'tien','bat_dau_at'=>Domain::stamp($start),'ket_thuc_giu_cho_at'=>Domain::stamp($start->addMinutes(30)),'thoi_luong_phut'=>20,'khoang_cach_ngay'=>0]);
    }
    public function test_catalog_delete_all_eleven_unused_kinds_and_audit(): void {
        $this->actingAs($this->manager);
        $this->assertSame(11,count(CatalogService::TYPES));
        foreach(CatalogService::DELETABLE as $kind){$id=$this->fixture($kind);[$t,$pk]=CatalogService::TYPES[$kind];$this->get('/admin/'.$kind)->assertOk()->assertSee('/admin/'.$kind.'/'.$id.'/xoa')->assertSee('>Xóa</button>');$this->postJson('/admin/'.$kind.'/'.$id.'/xoa')->assertOk();$this->assertNull(DB::scalar('SELECT 1 FROM '.DB::identifier($t).' WHERE '.DB::identifier($t,$pk).'=?',[$id]));$this->postJson('/admin/'.$kind.'/'.$id.'/xoa')->assertStatus(404);}
        $this->assertSame(count(CatalogService::TYPES),(int)DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='catalog.delete'"));$this->assertSame(0,(int)DB::scalar("SELECT COUNT(*) FROM chi_tiet_loai_the c LEFT JOIN loai_the t ON t.ma_loai_the=c.ma_loai_the WHERE t.ma_loai_the IS NULL"));
    }
    public function test_shift_template_delete_is_blocked_when_schedules_reference_it(): void {
        $this->actingAs($this->manager);$id=$this->fixture('ca-lam-viec');$shift=$this->shift('2026-12-30');
        DB::execute('UPDATE lich_lam_viec SET ma_ca_lam_viec=? WHERE ma_lich_lam_viec=?',[$id,$shift]);
        $this->postJson('/admin/ca-lam-viec/'.$id.'/xoa')->assertStatus(409);
        $this->assertNotNull(Domain::row('ca_lam_viec','ma_ca_lam_viec',$id));
        $this->assertSame(0,(int)DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='catalog.delete'"));
    }
    public function test_staff_delete_keeps_current_login_last_manager_and_linked_history(): void {
        $this->actingAs($this->manager);
        $this->postJson('/admin/nhan-vien/'.$this->manager->ma_nhan_vien.'/xoa')->assertStatus(409);
        $second=Domain::insert('nhan_vien',['ho_ten'=>'Quản lý hai','so_dien_thoai'=>'0987654320','ten_dang_nhap'=>'ql2','mat_khau'=>password_hash('TestPassword123!',PASSWORD_BCRYPT),'vai_tro'=>'quan_ly','trang_thai'=>'active','buoc_doi_mat_khau'=>0]);
        $this->postJson('/admin/nhan-vien/'.$second.'/xoa')->assertOk();
        $this->assertNull(DB::scalar('SELECT 1 FROM nhan_vien WHERE ma_nhan_vien=?',[$second]));
        $id=$this->fixture('nhan-vien');
        $this->postJson('/admin/nhan-vien/'.$id.'/xoa')->assertOk();
        $this->assertNull(DB::scalar('SELECT 1 FROM nhan_vien WHERE ma_nhan_vien=?',[$id]));
        $shift=$this->shift('2026-12-30');$this->appointment('GUARDSHIFT01',$shift,(int)DB::scalar('SELECT MIN(ma_dich_vu) FROM dich_vu'));
        $this->postJson('/admin/nhan-vien/'.$this->tech->ma_nhan_vien.'/xoa')->assertStatus(409);
        $this->assertNotNull(Domain::row('nhan_vien','ma_nhan_vien',$this->tech->ma_nhan_vien));
        $this->assertSame(2,(int)DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='catalog.delete'"));
    }
    public function test_opening_hours_delete_is_blocked_when_it_invalidates_confirmed_appointment(): void {
        $this->actingAs($this->manager);
        $apptId=$this->appointment('GUARDHOU0001',$this->shift('2026-12-30'),(int)DB::scalar('SELECT MIN(ma_dich_vu) FROM dich_vu'));
        $wed=(int)DB::scalar("SELECT ma_gio_hoat_dong FROM gio_hoat_dong WHERE khoa_ngay='WED'");
        $blocked=$this->postJson('/admin/gio-hoat-dong/'.$wed.'/xoa')->assertStatus(409);
        $this->assertStringContainsString('GUARDHOU0001 (#'.$apptId.', 30/12/2026 09:00 - Đã xác nhận)',(string)$blocked->json('message'));
        $this->assertNotNull(Domain::row('gio_hoat_dong','ma_gio_hoat_dong',$wed));
        $sun=(int)DB::scalar("SELECT ma_gio_hoat_dong FROM gio_hoat_dong WHERE khoa_ngay='SUN'");
        $this->postJson('/admin/gio-hoat-dong/'.$sun.'/xoa')->assertOk();
        $this->assertNull(DB::scalar('SELECT 1 FROM gio_hoat_dong WHERE ma_gio_hoat_dong=?',[$sun]));
    }
    public function test_schedule_delete_is_blocked_when_appointment_references_it(): void {
        $this->actingAs($this->manager);
        $shift=$this->shift('2026-12-30');$this->appointment('GUARDSHIFT02',$shift,(int)DB::scalar('SELECT MIN(ma_dich_vu) FROM dich_vu'));
        $this->postJson('/admin/lich-lam-viec/'.$shift.'/xoa')->assertStatus(409);
        $this->assertNotNull(Domain::row('lich_lam_viec','ma_lich_lam_viec',$shift));
        $free=$this->shift('2026-12-29');
        $this->postJson('/admin/lich-lam-viec/'.$free.'/xoa')->assertOk();
        $this->assertNull(DB::scalar('SELECT 1 FROM lich_lam_viec WHERE ma_lich_lam_viec=?',[$free]));
    }
    public function test_catalog_delete_used_records_and_stock_are_preserved(): void {
        $this->actingAs($this->manager);$customer=$this->fixture('khach-hang');$promotion=$this->fixture('khuyen-mai');$id=Services::checkout()->draft($customer,$this->manager,$promotion);Services::checkout()->addLine($id,'mua_the',1,1,$this->manager);Services::checkout()->pay($id,'tien_mat',uuid(),true,$this->manager);
        foreach(['khach-hang'=>$customer,'loai-the'=>1,'khuyen-mai'=>$promotion,'dich-vu'=>1,'danh-muc-dich-vu'=>1,'danh-muc-san-pham'=>1] as $kind=>$record){[$t,$pk]=CatalogService::TYPES[$kind];$before=Domain::row($t,$pk,$record);$this->postJson('/admin/'.$kind.'/'.$record.'/xoa')->assertStatus(409);$this->assertSame(json_encode($before),json_encode(Domain::row($t,$pk,$record)));}
        $product=$this->fixture('san-pham');(new InventoryService())->adjust($product,3,false,'Nhập kho kiểm thử',$this->manager);$this->postJson('/admin/san-pham/'.$product.'/xoa')->assertStatus(409);(new InventoryService())->loss($product,3,'hu_hong','Hàng hư đã loại bỏ',$this->manager);$this->postJson('/admin/san-pham/'.$product.'/xoa')->assertStatus(409);
        $this->assertSame(0,(int)DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='catalog.delete'"));
    }
    public function test_catalog_delete_permissions_csrf_and_missing_record(): void {
        $customer=$this->fixture('khach-hang');$product=$this->fixture('san-pham');$this->actingAs($this->receptionist);
        foreach(['san-pham','nhan-vien','gio-hoat-dong','lich-lam-viec'] as $kind)$this->postJson('/admin/'.$kind.'/1/xoa')->assertForbidden();
        $this->postJson('/admin/nang-luc/1/xoa')->assertStatus(404);
        $this->get('/admin/san-pham')->assertOk()->assertDontSee('>Xóa</button>');
        $this->postJson('/admin/khach-hang/'.$customer.'/xoa')->assertOk();
        $customer=$this->fixture('khach-hang');$this->actingAs($this->tech);$this->postJson('/admin/khach-hang/'.$customer.'/xoa')->assertForbidden();
        $this->actingAs($this->manager);$this->omitCsrf=true;$this->postJson('/admin/san-pham/'.$product.'/xoa')->assertStatus(419);$this->omitCsrf=false;
        $this->postJson('/admin/nhan-vien/999999/xoa')->assertStatus(404);$this->get('/admin/san-pham/'.$product.'/xoa')->assertStatus(405);
    }
    public function test_inventory_damage_shortcuts_reduce_stock_and_validate(): void {
        $this->actingAs($this->manager);$id=$this->fixture('san-pham');(new InventoryService())->adjust($id,5,false,'Nhập kho kiểm thử',$this->manager);
        $this->get('/admin/kho?ma_san_pham='.$id.'&loai=hu_hong')->assertOk()->assertSee('Xuất hư hỏng')->assertSee('value="'.$id.'" selected')->assertSee('id="stock-adjustment"');
        $p=['ma_san_pham'=>$id,'so_luong'=>2,'loai'=>'hu_hong','ly_do'=>'Sản phẩm bị vỡ nắp'];$this->postJson('/admin/kho',$p)->assertOk();$this->assertSame(3,Domain::row('san_pham','ma_san_pham',$id)->ton_kho);$row=DB::one("SELECT * FROM bien_dong_kho WHERE ma_san_pham=? AND loai='hu_hong'",[$id]);$this->assertSame(-2,$row->thay_doi);$this->assertSame(5,$row->so_luong_truoc);$this->assertSame(3,$row->so_luong_sau);
        $this->postJson('/admin/kho',array_replace($p,['so_luong'=>4]))->assertStatus(409);$this->postJson('/admin/kho',array_replace($p,['so_luong'=>0]))->assertStatus(422);$this->assertSame(3,Domain::row('san_pham','ma_san_pham',$id)->ton_kho);$this->actingAs($this->receptionist);$this->postJson('/admin/kho',$p)->assertForbidden();
    }
}
