<?php
namespace Tests\Feature;

use App\Controllers\Services;
use App\Services\SeedService;
use App\Services\Spa\Domain;
use App\Support\{Database as DB, ErrorNavigation, Request, Time};
use Tests\TestCase;

class ErrorNavigationTest extends TestCase
{
    private object $manager;
    private int $customer;
    private int $shift;
    private int $booking;
    private int $invoice;

    protected function setUp(): void
    {
        parent::setUp();Time::setTestNow(Domain::local('2026-08-31 08:00'));
        (new SeedService())->run('TestPassword123!');DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='quan_ly' LIMIT 1");
        $tech=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='ky_thuat' LIMIT 1");
        $this->customer=Domain::customer('Khách cần quay lại đúng lịch','0981234567')->ma_khach_hang;
        $this->shift=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$tech->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-31','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'12:00','trang_thai'=>'working']);
        $this->booking=$this->visit($this->customer,'pending');
        $this->invoice=Services::checkout()->draft($this->customer,$this->manager);
    }

    private function visit(int $customer,string $state): int
    {
        $start=Domain::local('2026-08-31 09:00');
        return Domain::insert('lich_hen',[
            'ma_tra_cuu'=>Domain::bookingCode(),'ma_khach_hang'=>$customer,'ma_dich_vu'=>1,'ma_nv_tiep_nhan'=>$this->manager->ma_nhan_vien,
            'nguon'=>'tai_quay','trang_thai'=>$state,'cach_thanh_toan'=>'tien','ma_lich_lam_viec'=>$state==='pending'?null:$this->shift,
            'bat_dau_at'=>Domain::stamp($start),'ket_thuc_giu_cho_at'=>Domain::stamp($start->addMinutes(75)),
            'thoi_luong_phut'=>60,'khoang_cach_ngay'=>1,
        ]);
    }
    private function snapshot(): string
    {
        $rows=[];foreach(['lich_hen','hoa_don','chi_tiet_hoa_don','nhat_ky_hoat_dong'] as $table)$rows[$table]=DB::all('SELECT * FROM '.DB::identifier($table));
        return json_encode($rows);
    }
    private function target(string $name,array $params=[],int $status=409,?string $referer=null,string $method='POST'): array
    {
        $saved=$_SERVER;
        try {
            $_SERVER['REQUEST_URI']='/admin/test';$_SERVER['REQUEST_METHOD']=$method;$_SERVER['HTTP_HOST']='127.0.0.1:8087';unset($_SERVER['HTTPS'],$_SERVER['HTTP_REFERER']);
            if($referer!==null)$_SERVER['HTTP_REFERER']=$referer;
            $r=new Request();$r->name=$name;$r->parameters=$params;
            return ErrorNavigation::target($r,$status,$this->manager);
        } finally { $_SERVER=$saved; }
    }

    public function test_error_navigation_route_matrix_uses_safe_get_destinations(): void
    {
        $cases=[
            ['ops.booking.action',['id'=>12,'action'=>'xac-nhan'],409,'/admin/lich-hen/12'],
            ['ops.booking.action',['id'=>12],404,'/admin/lich-hen'],
            ['ops.booking.store',[],422,'/admin/lich-hen/tao'],
            ['ops.invoice.products',['id'=>12],409,'/admin/hoa-don/12'],
            ['ops.invoice.void',['id'=>12],409,'/admin/hoa-don/12'],
            ['ops.invoice.adjust.store',['id'=>12],422,'/admin/hoa-don/12'],
            ['ops.invoice.store',[],422,'/admin/hoa-don/tao'],
            ['ops.catalog.save',['kind'=>'san-pham','id'=>12],422,'/admin/san-pham/12/sua'],
            ['ops.catalog.save',['kind'=>'khach-hang'],422,'/admin/khach-hang/tao'],
            ['ops.catalog.save',['kind'=>'lich-lam-viec','id'=>12],409,'/admin/lich-lam-viec'],
            ['ops.catalog.delete',['kind'=>'dich-vu','id'=>12],409,'/admin/dich-vu'],
            ['ops.receipt.action',['id'=>12,'action'=>'confirm'],409,'/admin/phieu-nhap/12'],
            ['ops.receipt.action',['action'=>'draft'],422,'/admin/phieu-nhap'],
            ['ops.card.request',['id'=>12],409,'/admin/the-lieu-trinh/12'],
            ['ops.card.decide',['id'=>999999],404,'/admin/the-lieu-trinh/yeu-cau-gia-han'],
            ['ops.inventory.store',[],409,'/admin/kho'],
            ['ops.sepay.update',[],422,'/admin/cau-hinh-sepay'],
            ['public.booking.store',[],422,'/dat-lich'],
            ['password.update',[],422,'/doi-mat-khau'],
            ['ops.invoice.pay',['id'=>12],403,'/admin'],
        ];
        foreach($cases as [$name,$params,$status,$url])$this->assertSame($url,$this->target($name,$params,$status)[0],$name);
        $this->assertSame('/admin/hoa-don',$this->target('ops.invoice',['id'=>12],404,null,'GET')[0]);
        Services::checkout()->appendUsedServices($this->invoice,$this->manager);
        Services::checkout()->addLine($this->invoice,'mua_the',1,1,$this->manager);
        Services::checkout()->pay($this->invoice,'tien_mat',uuid(),true,$this->manager);
        $this->assertSame('/admin/hoa-don/'.$this->invoice.'/huy',$this->target('ops.invoice.void',['id'=>$this->invoice])[0]);
        $this->assertSame('/admin/hoa-don/'.$this->invoice.'/dieu-chinh',$this->target('ops.invoice.adjust.store',['id'=>$this->invoice],422)[0]);
    }

    public function test_error_navigation_preserves_only_related_same_origin_screen_and_safe_filters(): void
    {
        $params=['id'=>12,'action'=>'xac-nhan'];
        foreach(['https://evil.example/admin/lich-hen/12','//evil.example/admin/lich-hen/12','http://127.0.0.1:9999/admin/lich-hen/12','javascript:alert(1)','/admin/lich-hen/99','/admin/lich-hen/12/xac-nhan','/admin/hoa-don/12','/admin/lich-hen/12?x=%0d%0aLocation:evil'] as $bad)$this->assertSame('/admin/lich-hen/12',$this->target('ops.booking.action',$params,409,$bad)[0]);
        $source='http://127.0.0.1:8087/admin/san-pham?q=Kem%20duong&page=2&return_url=https://evil.example&ngay=bad';
        $this->assertSame('/admin/san-pham?q=Kem+duong&page=2',$this->target('ops.catalog.delete',['kind'=>'san-pham','id'=>12],409,$source)[0]);
        $this->assertSame('/admin/san-pham/12/sua',$this->target('ops.catalog.save',['kind'=>'san-pham','id'=>12],422,'http://evil.example/admin/san-pham')[0]);
        $this->assertSame('/admin/hoa-don',$this->target('ops.invoice',['id'=>12],404,'/admin/hoa-don/12','GET')[0]);
        $this->assertSame(
            '/admin/the-lieu-trinh/lich-su-dieu-chinh?page=2&loai=hoan_luot&trang_thai=pending',
            $this->target('ops.card.decide',['id'=>12],409,'/admin/the-lieu-trinh/lich-su-dieu-chinh?loai=hoan_luot&trang_thai=pending&page=2&ignored=1')[0]
        );
    }

    public function test_error_navigation_conflicting_technician_returns_same_booking_without_changing_it(): void
    {
        $other=Domain::customer('Khách giữ kỹ thuật viên','0981234568')->ma_khach_hang;$this->visit($other,'confirmed');
        $this->actingAs($this->manager);$before=$this->snapshot();$detail='/admin/lich-hen/'.$this->booking;
        $this->post($detail.'/xac-nhan',['ma_lich_lam_viec'=>$this->shift])->assertStatus(409)->assertSee('Phân ca hoặc giờ hẹn không còn phù hợp.')->assertSee('href="'.$detail.'"')->assertSee('Về lịch hẹn của khách')->assertDontSee('Về trang quản trị');
        $this->assertSame($before,$this->snapshot());$this->get($detail)->assertOk()->assertSee('Khách cần quay lại đúng lịch');$this->assertSame($before,$this->snapshot());
        $this->postJson($detail.'/xac-nhan',['ma_lich_lam_viec'=>$this->shift])->assertStatus(409)->assertJsonPath('message','Phân ca hoặc giờ hẹn không còn phù hợp.')->assertDontSee('<!doctype');
        $this->assertSame($before,$this->snapshot());
    }

    public function test_error_navigation_validation_returns_same_form_and_missing_record_returns_list(): void
    {
        $this->actingAs($this->manager);$detail='/admin/lich-hen/'.$this->booking;$before=$this->snapshot();
        $this->post($detail.'/xac-nhan',[])->assertRedirect($detail);$this->get($detail)->assertOk();
        $this->post('/admin/lich-hen/999999/xac-nhan',['ma_lich_lam_viec'=>$this->shift])->assertStatus(404)->assertSee('href="/admin/lich-hen"');
        $this->post($detail.'/xac-nhan',['ma_lich_lam_viec'=>999999])->assertStatus(404)->assertSee('href="'.$detail.'"');
        $this->assertSame($before,$this->snapshot());
        $this->post('/admin/kho',[])->assertRedirect('/admin/kho');
        $invoice='/admin/hoa-don/'.$this->invoice;
        $this->post($invoice.'/dong',['loai'=>'mua_the','tham_chieu'=>999999,'so_luong'=>1])->assertStatus(404)->assertSee('href="'.$invoice.'"');
    }

    public function test_error_navigation_cosmetics_eligibility_is_clear_and_server_guard_keeps_invoice_intact(): void
    {
        $this->actingAs($this->manager);$url='/admin/hoa-don/'.$this->invoice;$before=$this->snapshot();
        $this->assertFalse(Services::checkout()->canBuyProducts($this->customer));
        $this->get($url)->assertOk()->assertSee('data-products-eligible="false"')->assertSee('Xem lịch hẹn của khách')->assertSee('/admin/lich-hen?q=0981234567');
        $this->post($url.'/my-pham',['loai'=>'san_pham','ma_san_pham'=>[1],'so_luong_my_pham'=>[1=>1]])->assertStatus(409)->assertSee('Đã hoàn thành')->assertSee('href="'.$url.'"')->assertDontSee('Về trang quản trị');
        $this->assertSame($before,$this->snapshot());
        // A previous completed visit qualifies even when it is not on this invoice.
        Domain::update('lich_hen','ma_lich_hen',$this->booking,['trang_thai'=>'completed','ma_lich_lam_viec'=>$this->shift,'bat_dau_thuc_te_at'=>'2026-08-31 02:00:00','hoan_thanh_at'=>'2026-08-31 03:00:00']);
        $this->assertTrue(Services::checkout()->canBuyProducts($this->customer));
        $this->get($url)->assertOk()->assertSee('data-products-eligible="true"');
        $this->postJson($url.'/my-pham',['ma_san_pham'=>[1],'so_luong_my_pham'=>[1=>1]])->assertOk();
        $this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$this->invoice]));
    }
}
