<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Services\SeedService;
use App\Services\Spa\Domain;
use App\Controllers\Services;
use App\Support\{Database as DB,Time};

class InvoiceManagementTest extends TestCase
{
    private object $manager;
    private object $receptionist;
    private int $customer;
    private int $paid;
    private int $cancelled;
    private int $unfinished;
    protected function setUp(): void
    {
        parent::setUp();Time::setTestNow(Time::parse('2026-08-31 01:00:00','UTC'));
        (new SeedService())->run('TestPassword123!');DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='quan_ly' LIMIT 1");
        $this->receptionist=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='le_tan' LIMIT 1");
        $this->customer=Domain::customer('Khách hóa đơn','0981234588')->ma_khach_hang;
        $checkout=Services::checkout();
        foreach(['paid','cancelled'] as $property){$id=$checkout->draft($this->customer,$this->manager);$checkout->addLine($id,'mua_the',1,1,$this->manager);$checkout->pay($id,'tien_mat',uuid(),true,$this->manager);$this->$property=$id;}
        Services::voidInvoice()->void($this->cancelled,'Khách đổi ý không mua nữa','tien_mat',uuid(),false,true,$this->manager);
        $this->unfinished=$checkout->draft($this->customer,$this->manager);
    }
    public function test_invoice_management_filters_search_and_excludes_unconfirmed(): void
    {
        $this->actingAs($this->manager);
        $paid=Domain::row('hoa_don','ma_hoa_don',$this->paid)->so_hoa_don;
        $cancelled=Domain::row('hoa_don','ma_hoa_don',$this->cancelled)->so_hoa_don;
        $unfinished=Domain::row('hoa_don','ma_hoa_don',$this->unfinished)->so_hoa_don;
        $this->get('/admin/hoa-don')->assertOk()->assertSee('Quản lý hóa đơn')->assertSee('Tổng hóa đơn')->assertSee('Lập hóa đơn')->assertSee($paid)->assertSee($cancelled)->assertDontSee($unfinished)->assertDontSee('hóa đơn nháp')->assertDontSee('Dịch vụ chờ thu');
        $this->get('/admin/hoa-don?trang_thai=paid')->assertOk()->assertSee($paid)->assertDontSee($cancelled);
        $this->get('/admin/hoa-don?trang_thai=cancelled')->assertOk()->assertSee($cancelled)->assertDontSee($paid);
        $this->get('/admin/hoa-don?q='.$paid)->assertOk()->assertSee($paid)->assertDontSee($cancelled);
        $this->get('/admin/hoa-don?q=0981234588&trang_thai=paid')->assertOk()->assertSee($paid)->assertSee('q=0981234588');
        $this->get('/admin/hoa-don?q=NO-MATCH')->assertOk()->assertSee('Chưa có hóa đơn phù hợp.');
        $this->getJson('/admin/hoa-don?trang_thai=draft')->assertStatus(422);
    }
    public function test_invoice_management_create_resume_and_readonly_view(): void
    {
        $this->actingAs($this->manager);$before=(int)DB::scalar('SELECT COUNT(*) FROM hoa_don');
        $unfinished=Domain::row('hoa_don','ma_hoa_don',$this->unfinished)->so_hoa_don;
        $this->get('/admin/hoa-don/tao')->assertOk()->assertSee('Lập hóa đơn')->assertSee($unfinished)->assertSee('Dịch vụ chờ thu')->assertDontSee('hóa đơn nháp')->assertSee('data-invoice-customer-picker')->assertSee('data-invoice-customer-search')->assertSee('data-invoice-customer-options');
        $this->assertSame($before,(int)DB::scalar('SELECT COUNT(*) FROM hoa_don'));
        $this->get('/admin/hoa-don/'.$this->unfinished)->assertOk()->assertSee('Chưa xác nhận thanh toán')->assertDontSee('nháp')->assertDontSee('Nháp');
        $this->get('/admin/hoa-don/'.$this->paid)->assertOk()->assertDontSee('id="void-reason"')->assertDontSee('id="request-void-reason"');
        $this->get('/admin/hoa-don/'.$this->paid.'/huy')->assertOk()->assertSee('id="void-reason"');
        $this->get('/admin/hoa-don/'.$this->paid.'/dieu-chinh')->assertOk()->assertSee('Ghi nhận thu thêm / hoàn tiền');
        $this->get('/admin/hoa-don/tao?ma_hoa_don_goc='.$this->cancelled)->assertOk()->assertSee('name="ma_hoa_don_goc" type="number" min="1" step="1" value="'.$this->cancelled.'"')->assertSee('value="'.$this->customer.'" data-invoice-customer');
        $this->get('/admin/hoa-don/tao?ma_hoa_don_goc='.$this->paid)->assertStatus(409);
        $this->get('/admin/hoa-don/'.$this->cancelled.'/huy')->assertStatus(409);
    }
    public function test_invoice_management_receptionist_actions_are_restricted(): void
    {
        $this->actingAs($this->receptionist);
        $this->get('/admin/hoa-don')->assertOk()->assertSee('Lập hóa đơn')->assertDontSee('>Điều chỉnh</a>')->assertDontSee('>Hủy</a>');
        $this->get('/admin/hoa-don/tao')->assertOk()->assertDontSee('id="invoice-original"');
        $before=(int)DB::scalar('SELECT COUNT(*) FROM hoa_don');
        $this->postJson('/admin/hoa-don',['ma_khach_hang'=>$this->customer,'ma_hoa_don_goc'=>$this->cancelled])->assertForbidden();
        $this->assertSame($before,(int)DB::scalar('SELECT COUNT(*) FROM hoa_don'));
        $this->getJson('/admin/hoa-don/'.$this->paid.'/huy')->assertForbidden();
        $this->getJson('/admin/hoa-don/'.$this->paid.'/dieu-chinh')->assertForbidden();
        $this->getJson('/admin/hoa-don/tao?ma_hoa_don_goc='.$this->cancelled)->assertForbidden();
        $this->postJson('/admin/hoa-don/'.$this->paid.'/huy',['ly_do'=>'Không được phép hủy','phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1])->assertForbidden();
        $this->assertSame('paid',DB::scalar('SELECT trang_thai FROM hoa_don WHERE ma_hoa_don=?',[$this->paid]));
    }
}
