<?php
namespace Tests\Feature;

use App\Services\SeedService;
use App\Services\Spa\{CardService,CatalogService,Domain};
use App\Controllers\Services;
use App\Support\{Database as DB,Time,HttpException};
use Tests\TestCase;

class CardNavigationTest extends TestCase
{
    private object $manager;
    private object $receptionist;
    private object $tech;
    private object $card;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow(Time::parse('2026-08-31 01:00:00','UTC'));
        (new SeedService())->run('TestPassword123!');
        DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='quan_ly' LIMIT 1");
        $this->receptionist=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='le_tan' LIMIT 1");
        $this->tech=DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ktv1'");
        $customer=Domain::customer('Khách kiểm tra menu','0981234578');
        $checkout=Services::checkout();
        $invoice=$checkout->draft($customer->ma_khach_hang,$this->manager);
        $checkout->addLine($invoice,'mua_the',1,1,$this->manager);
        $checkout->pay($invoice,'tien_mat',uuid(),true,$this->manager);
        $this->card=DB::one('SELECT * FROM the_lieu_trinh LIMIT 1');
    }

    public function test_card_navigation_manager_lists_search_and_pagination(): void
    {
        $this->actingAs($this->manager);
        $this->get('/admin/the-lieu-trinh')->assertOk()->assertSee('Bán / cấp thẻ')->assertSee('Danh mục loại thẻ')->assertSee('Lịch sử sử dụng')->assertSee('Yêu cầu gia hạn')->assertSee('Lịch sử điều chỉnh')->assertSee('id="adminCardMenu" class="collapse show"');
        $this->get('/admin/loai-the')->assertOk()->assertSee('id="adminCardMenu" class="collapse show"');
        $service=new CardService();
        $renewal=$service->request($this->card->ma_the_lieu_trinh,'gia_han','Khách đề nghị gia hạn',$this->manager);
        $service->request($this->card->ma_the_lieu_trinh,'thu_hoi','Khách đề nghị thu hồi',$this->manager);
        $this->get('/admin/the-lieu-trinh/yeu-cau-gia-han')->assertOk()->assertSee('Lý do: Khách đề nghị gia hạn')->assertDontSee('Khách đề nghị thu hồi')->assertSee('Lý do duyệt')->assertSee('id="approve-'.$renewal.'" name="ly_do" maxlength="500" placeholder="Không bắt buộc"')->assertSee('id="reject-'.$renewal.'" name="ly_do" maxlength="500" required');
        $this->get('/admin/the-lieu-trinh/lich-su-dieu-chinh?q=0981234578')->assertOk()->assertSee('Lý do: Khách đề nghị thu hồi');
        $this->get('/admin/the-lieu-trinh/lich-su-dieu-chinh?q=NO-MATCH')->assertOk()->assertDontSee('Khách đề nghị thu hồi')->assertSee('Chưa có dữ liệu phù hợp');
        for($i=0;$i<15;$i++)Domain::insert('dieu_chinh_the',['ma_the_lieu_trinh'=>$this->card->ma_the_lieu_trinh,'ma_nv_ghi_nhan'=>$this->manager->ma_nhan_vien,'loai'=>'gia_han','trang_thai'=>'rejected','ly_do'=>'Bản ghi phân trang '.$i,'yeu_cau_at'=>Domain::stamp(Domain::now())]);
        $this->get('/admin/the-lieu-trinh/lich-su-dieu-chinh?q=0981234578')->assertOk()->assertSee('q=0981234578&amp;page=2');
        $this->get('/admin/the-lieu-trinh/lich-su-dieu-chinh?q=0981234578&page=2')->assertOk()->assertSee('Lý do: Khách đề nghị gia hạn');
        $this->postJson('/admin/dieu-chinh-the/'.$renewal.'/tu-choi',['ly_do'=>''])->assertStatus(422);
        $this->postJson('/admin/dieu-chinh-the/'.$renewal.'/tu-choi',['ly_do'=>'Đối chiếu chưa đủ điều kiện'])->assertOk();
        $this->assertSame('rejected',DB::scalar('SELECT trang_thai FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$renewal]));
    }

    public function test_card_navigation_receptionist_requests_renewal_and_refund_but_cannot_decide(): void
    {
        $this->actingAs($this->receptionist);
        $path='/admin/the-lieu-trinh/'.$this->card->ma_the_lieu_trinh;
        $detail=DB::one('SELECT * FROM chi_tiet_the WHERE ma_the_lieu_trinh=? LIMIT 1',[$this->card->ma_the_lieu_trinh]);
        $shift=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-30','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'12:00','trang_thai'=>'working']);
        $start=Domain::local('2026-08-30 09:00');
        $appointment=Domain::insert('lich_hen',['ma_tra_cuu'=>Domain::bookingCode(),'ma_khach_hang'=>$this->card->ma_khach_hang,'ma_dich_vu'=>$detail->ma_dich_vu,'ma_nv_tiep_nhan'=>$this->manager->ma_nhan_vien,'ma_lich_lam_viec'=>$shift,'nguon'=>'tai_quay','trang_thai'=>'completed','cach_thanh_toan'=>'the','den_at'=>Domain::stamp($start),'bat_dau_at'=>Domain::stamp($start),'ket_thuc_giu_cho_at'=>Domain::stamp($start->addMinutes(60)),'bat_dau_thuc_te_at'=>Domain::stamp($start),'hoan_thanh_at'=>Domain::stamp($start->addMinutes(45)),'thoi_luong_phut'=>45,'khoang_cach_ngay'=>0]);
        $remaining=(int)$detail->so_luot_con_lai;
        Domain::update('chi_tiet_the','ma_chi_tiet_the',$detail->ma_chi_tiet_the,['so_luot_con_lai'=>$remaining-1]);
        $usage=Domain::insert('lich_su_dung_the',['ma_lich_hen'=>$appointment,'ma_chi_tiet_the'=>$detail->ma_chi_tiet_the,'ma_nv_ghi_nhan'=>$this->manager->ma_nhan_vien,'trang_thai'=>'consumed','giu_at'=>Domain::stamp($start),'tru_at'=>Domain::stamp($start->addMinutes(45))]);

        $this->get($path)->assertOk()->assertSee('value="gia_han"')->assertSee('value="hoan_luot"')->assertDontSee('value="thu_hoi"')->assertSee('cần quản lý duyệt');
        $this->get('/admin/loai-the')->assertOk()->assertDontSee('href="/admin/loai-the/tao"');
        $this->postJson('/admin/loai-the',['ten'=>'Không được phép'])->assertForbidden();
        $this->postJson($path.'/yeu-cau-gia-han',['loai'=>'thu_hoi','ly_do'=>'Thử vượt quyền'])->assertForbidden();
        $this->postJson($path.'/yeu-cau-gia-han',['loai'=>'hoan_luot','ly_do'=>'Thiếu mã lượt sử dụng'])->assertStatus(422);
        try{(new CardService())->request($this->card->ma_the_lieu_trinh,'thu_hoi','Thử vượt quyền',$this->receptionist);$this->fail('Service must forbid receptionist revocation');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM dieu_chinh_the'));

        $this->get('/admin/the-lieu-trinh/lich-su-su-dung?q='.$this->card->ma_the)->assertOk()->assertSee('Đề nghị hoàn buổi')->assertSee('loai=hoan_luot')->assertSee('ma_su_dung_the='.$usage);
        $this->get($path.'?loai=hoan_luot&ma_su_dung_the='.$usage)->assertOk()->assertSee('<option value="hoan_luot" selected')->assertSee('value="'.$usage.'" selected');
        $this->postJson($path.'/yeu-cau-gia-han',['loai'=>'gia_han','ly_do'=>'Tiếp nhận từ khách'])->assertOk();
        $this->postJson($path.'/yeu-cau-gia-han',['loai'=>'hoan_luot','ma_su_dung_the'=>$usage,'ly_do'=>'Khách báo trừ nhầm lượt'])->assertOk();
        $this->get($path)->assertOk()->assertSee('Đang chờ quản lý xác nhận duyệt hoặc từ chối.')->assertSee('Chờ duyệt hoàn lượt');
        $renewal=(int)DB::scalar("SELECT ma_dieu_chinh_the FROM dieu_chinh_the WHERE loai='gia_han'");
        $refund=(int)DB::scalar("SELECT ma_dieu_chinh_the FROM dieu_chinh_the WHERE loai='hoan_luot'");
        $this->assertSame($this->receptionist->ma_nhan_vien,(int)DB::scalar('SELECT ma_nv_ghi_nhan FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$refund]));
        $this->assertSame($remaining-1,(int)DB::scalar('SELECT so_luot_con_lai FROM chi_tiet_the WHERE ma_chi_tiet_the=?',[$detail->ma_chi_tiet_the]));
        $this->assertSame('consumed',DB::scalar('SELECT trang_thai FROM lich_su_dung_the WHERE ma_su_dung_the=?',[$usage]));
        foreach([$renewal,$refund] as $request)foreach(['duyet','tu-choi'] as $decision)$this->postJson('/admin/dieu-chinh-the/'.$request.'/'.$decision,['ly_do'=>'Thử vượt quyền'])->assertForbidden();
        try{(new CardService())->decide($refund,true,'Thử vượt quyền',$this->receptionist);$this->fail('Service must forbid receptionist decision');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->assertSame('pending',DB::scalar('SELECT trang_thai FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$refund]));
        foreach(['lich-su-su-dung','yeu-cau-gia-han','lich-su-dieu-chinh'] as $list)$this->get('/admin/the-lieu-trinh/'.$list)->assertOk()->assertDontSee('Lý do duyệt')->assertDontSee('Lý do từ chối');
        $this->get('/admin/the-lieu-trinh')->assertOk()->assertSee('Bán / cấp thẻ');

        $this->post('/dang-xuat');$this->actingAs($this->manager);
        $this->get('/admin')->assertOk()->assertSee('yêu cầu điều chỉnh thẻ đang chờ quản lý xác nhận duyệt hoặc từ chối');
        $this->get('/admin/the-lieu-trinh/yeu-cau-gia-han')->assertOk()->assertSee('yêu cầu hoàn lượt đang chờ quản lý xác nhận duyệt hoặc từ chối');
        $this->get('/admin/the-lieu-trinh/lich-su-dieu-chinh?loai=hoan_luot&trang_thai=pending')->assertOk()->assertSee('Lý do: Khách báo trừ nhầm lượt')->assertSee('Lý do duyệt')->assertSee('Lý do từ chối')->assertDontSee('Tiếp nhận từ khách');
        $this->postJson('/admin/dieu-chinh-the/'.$refund.'/tu-choi',['ly_do'=>'Chưa đúng thông tin đối chiếu'])->assertOk();
        $this->assertSame('rejected',DB::scalar('SELECT trang_thai FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$refund]));
        $this->assertSame($this->manager->ma_nhan_vien,(int)DB::scalar('SELECT ma_nv_duyet FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$refund]));
        $this->assertSame($remaining-1,(int)DB::scalar('SELECT so_luot_con_lai FROM chi_tiet_the WHERE ma_chi_tiet_the=?',[$detail->ma_chi_tiet_the]));
        $this->assertSame('consumed',DB::scalar('SELECT trang_thai FROM lich_su_dung_the WHERE ma_su_dung_the=?',[$usage]));
        $this->assertSame('completed',Domain::row('lich_hen','ma_lich_hen',$appointment)->trang_thai);

        $this->post('/dang-xuat');$this->actingAs($this->receptionist);
        $this->postJson($path.'/yeu-cau-gia-han',['loai'=>'hoan_luot','ma_su_dung_the'=>$usage,'ly_do'=>'Gửi lại kèm đối chiếu lịch'])->assertOk();
        $refund2=(int)DB::scalar("SELECT ma_dieu_chinh_the FROM dieu_chinh_the WHERE loai='hoan_luot' AND trang_thai='pending'");
        $this->post('/dang-xuat');$this->actingAs($this->manager);
        $this->get($path)->assertOk()->assertSee('Lý do: Gửi lại kèm đối chiếu lịch')->assertSee('id="approve-reason-'.$refund2.'" name="ly_do" type="text" maxlength="500" placeholder="Không bắt buộc"')->assertSee('id="reject-reason-'.$refund2.'" name="ly_do" type="text" maxlength="500" required');
        try{(new CardService())->decide($refund2,false,'   ',$this->manager);$this->fail('Rejection requires a non-empty reason');}catch(HttpException $e){$this->assertSame(422,$e->getStatusCode());}
        $this->postJson('/admin/dieu-chinh-the/'.$refund2.'/duyet',[])->assertOk();
        $this->assertSame('approved',DB::scalar('SELECT trang_thai FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$refund2]));
        $this->assertSame('Gửi lại kèm đối chiếu lịch',DB::scalar('SELECT ly_do FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$refund2]));
        $this->assertSame('Gửi lại kèm đối chiếu lịch',DB::scalar('SELECT ly_do FROM lich_su_dung_the WHERE ma_su_dung_the=?',[$usage]));
        $this->assertSame($this->manager->ma_nhan_vien,(int)DB::scalar('SELECT ma_nv_duyet FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$refund2]));
        $this->assertSame('released',DB::scalar('SELECT trang_thai FROM lich_su_dung_the WHERE ma_su_dung_the=?',[$usage]));
        $this->assertSame('cancelled',Domain::row('lich_hen','ma_lich_hen',$appointment)->trang_thai);
        $this->assertSame('Gửi lại kèm đối chiếu lịch',Domain::row('lich_hen','ma_lich_hen',$appointment)->ly_do_ket_thuc);
        $this->assertSame($remaining,(int)DB::scalar('SELECT so_luot_con_lai FROM chi_tiet_the WHERE ma_chi_tiet_the=?',[$detail->ma_chi_tiet_the]));
        $this->get('/admin/the-lieu-trinh/lich-su-dieu-chinh?loai=hoan_luot&trang_thai=approved')->assertOk()->assertSee('Lý do: Gửi lại kèm đối chiếu lịch');
        $this->postJson('/admin/dieu-chinh-the/'.$renewal.'/duyet',['ly_do'=>''])->assertOk();
        $this->assertSame('approved',DB::scalar('SELECT trang_thai FROM dieu_chinh_the WHERE ma_dieu_chinh_the=?',[$renewal]));
    }

    public function test_card_navigation_usage_rows_and_technician_scope(): void
    {
        $shift=(new CatalogService())->save('lich-lam-viec',null,['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-31','trang_thai'=>'working'],$this->manager);
        $detail=DB::one('SELECT * FROM chi_tiet_the WHERE ma_the_lieu_trinh=? LIMIT 1',[$this->card->ma_the_lieu_trinh]);
        Services::booking()->create(['ho_ten'=>'Khách kiểm tra menu','so_dien_thoai'=>'0981234578','ma_dich_vu'=>$detail->ma_dich_vu,'bat_dau_at'=>'2026-08-31 10:00','ma_lich_lam_viec'=>$shift,'ma_chi_tiet_the'=>$detail->ma_chi_tiet_the],$this->manager);
        $this->actingAs($this->manager);
        $this->get('/admin/the-lieu-trinh/lich-su-su-dung?q='.$this->card->ma_the)->assertOk()->assertSee($detail->ten_dich_vu_snapshot)->assertSee('Còn lại:')->assertSee('Đang giữ');
        $this->get('/admin/the-lieu-trinh/lich-su-su-dung?q=NO-MATCH')->assertOk()->assertDontSee($this->card->ma_the);
        $this->post('/dang-xuat');$this->actingAs($this->tech);
        $this->get('/admin/the-lieu-trinh')->assertOk()->assertSee($this->card->ma_the)->assertDontSee('Bán / cấp thẻ')->assertDontSee('Danh mục loại thẻ');
        foreach(['lich-su-su-dung','yeu-cau-gia-han','lich-su-dieu-chinh'] as $list)$this->getJson('/admin/the-lieu-trinh/'.$list)->assertForbidden();
        $this->post('/dang-xuat');
        $other=DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ktv2'");$this->actingAs($other);
        $this->get('/admin/the-lieu-trinh')->assertOk()->assertDontSee($this->card->ma_the);
        $this->getJson('/admin/the-lieu-trinh/'.$this->card->ma_the_lieu_trinh)->assertForbidden();
    }
}
