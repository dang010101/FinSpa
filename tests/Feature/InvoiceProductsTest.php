<?php
namespace Tests\Feature;

use App\Controllers\Services;
use App\Services\SeedService;
use App\Services\Spa\Domain;
use App\Support\{Database as DB, Time};
use Tests\TestCase;

class InvoiceProductsTest extends TestCase
{
    private object $manager;
    private object $receptionist;
    private object $tech;
    private int $customer;
    private int $invoice;

    protected function setUp(): void
    {
        parent::setUp();Time::setTestNow(Domain::local('2026-08-31 08:00'));
        (new SeedService())->run('TestPassword123!');
        DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        foreach(['manager'=>'quan_ly','receptionist'=>'le_tan','tech'=>'ky_thuat'] as $field=>$role)$this->$field=DB::one('SELECT * FROM nhan_vien WHERE vai_tro=? LIMIT 1',[$role]);
        $this->customer=Domain::customer('Khách mua nhiều mỹ phẩm','0981234567')->ma_khach_hang;
        $shift=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-30','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'12:00','trang_thai'=>'working']);
        $start=Domain::local('2026-08-30 09:00');
        Domain::insert('lich_hen',[
            'ma_tra_cuu'=>Domain::bookingCode(),'ma_khach_hang'=>$this->customer,'ma_dich_vu'=>1,
            'ma_nv_tiep_nhan'=>$this->manager->ma_nhan_vien,'nguon'=>'tai_quay','trang_thai'=>'completed','cach_thanh_toan'=>'tien',
            'ma_lich_lam_viec'=>$shift,'bat_dau_at'=>Domain::stamp($start),'ket_thuc_giu_cho_at'=>Domain::stamp($start->addMinutes(75)),
            'bat_dau_thuc_te_at'=>Domain::stamp($start),'hoan_thanh_at'=>Domain::stamp($start->addMinutes(60)),
            'thoi_luong_phut'=>60,'khoang_cach_ngay'=>1,
        ]);
        $reservation=Services::checkout()->draftWithUsedServices($this->customer,$this->manager);
        $this->invoice=Services::checkout()->draft($this->customer,$this->manager);
    }

    private function url(): string { return '/admin/hoa-don/'.$this->invoice.'/my-pham'; }
    private function payload(array $selected=[1,2],array $quantities=[1=>2,2=>3]): array
    {
        return ['loai'=>'san_pham','ma_san_pham'=>$selected,'so_luong_my_pham'=>$quantities];
    }
    private function snapshot(): string
    {
        $rows=[];foreach(['hoa_don','chi_tiet_hoa_don','thanh_toan','san_pham','bien_dong_kho','nhat_ky_hoat_dong'] as $table)$rows[$table]=DB::all('SELECT * FROM '.DB::identifier($table));
        return json_encode($rows);
    }

    public function test_invoice_products_batch_uses_distinct_quantities_server_prices_promotion_and_payment(): void
    {
        $promotion=Domain::insert('khuyen_mai',['ma_ap_dung'=>'PRODUCT10','ten'=>'Giảm mỹ phẩm','phan_tram_giam'=>10,'pham_vi'=>'san_pham','bat_dau_at'=>'2026-08-01 00:00:00','ket_thuc_at'=>'2026-10-01 00:00:00','dang_ap_dung'=>1]);
        Services::checkout()->refresh($this->invoice,$this->manager,$promotion);
        $this->actingAs($this->manager);
        $this->postJson($this->url(),$this->payload()+['don_gia'=>1,'tong_thanh_toan'=>1])->assertOk()->assertJsonPath('data.so_my_pham_da_them',2);
        $lines=DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don=? ORDER BY ma_san_pham',[$this->invoice]);
        $this->assertSame([1,2],array_column($lines,'ma_san_pham'));$this->assertSame([2,3],array_column($lines,'so_luong'));
        $invoice=Domain::row('hoa_don','ma_hoa_don',$this->invoice);
        $this->assertSame('1760000',(string)$invoice->tong_tien_hang);$this->assertSame('176000',(string)$invoice->tong_tien_giam);$this->assertSame('1584000',(string)$invoice->tong_thanh_toan);
        $this->assertSame([20,15],array_column(DB::all('SELECT ton_kho FROM san_pham WHERE ma_san_pham IN (1,2) ORDER BY ma_san_pham'),'ton_kho'));
        $this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM thanh_toan'));
        $this->postJson('/admin/hoa-don/'.$this->invoice.'/thanh-toan',['revision'=>Services::checkout()->revision($this->invoice),'phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1])->assertOk();
        $this->assertSame([18,12],array_column(DB::all('SELECT ton_kho FROM san_pham WHERE ma_san_pham IN (1,2) ORDER BY ma_san_pham'),'ton_kho'));
        $this->assertSame('1584000',(string)DB::scalar('SELECT so_tien FROM thanh_toan WHERE ma_hoa_don=?',[$this->invoice]));
    }

    public function test_invoice_products_batch_html_selection_and_single_line_remain_compatible(): void
    {
        $this->actingAs($this->receptionist);
        $this->post($this->url(),$this->payload([2],[1=>99,2=>4]))->assertRedirect('/admin/hoa-don/'.$this->invoice);
        $lines=DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$this->invoice]);
        $this->assertSame(1,count($lines));$this->assertSame(2,$lines[0]->ma_san_pham);$this->assertSame(4,$lines[0]->so_luong);
        $this->postJson('/admin/hoa-don/'.$this->invoice.'/dong',['loai'=>'san_pham','tham_chieu'=>1,'so_luong'=>1])->assertOk();
        $this->assertSame(2,(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$this->invoice]));
    }

    public function test_invoice_products_batch_rejects_empty_malformed_duplicate_and_out_of_range_inputs(): void
    {
        $this->actingAs($this->manager);$before=$this->snapshot();
        $bad=[[],['ma_san_pham'=>'1','so_luong_my_pham'=>[1=>1]],$this->payload([],[]),$this->payload([1,1],[1=>1]),$this->payload([0],[0=>1]),$this->payload([[1]],[1=>1]),$this->payload([1],[]),$this->payload([1],[1=>0]),$this->payload([1],[1=>100]),$this->payload([1],[1=>1.5]),$this->payload([1],[1=>[1]]),$this->payload([1],[1=>true]),$this->payload(range(1,101),[1=>1])];
        foreach($bad as $payload){$this->postJson($this->url(),$payload)->assertStatus(422);$this->assertSame($before,$this->snapshot());}
    }

    public function test_invoice_products_batch_rolls_back_prior_lines_totals_and_audit_on_later_failure(): void
    {
        $this->actingAs($this->manager);
        foreach([[[2=>16],409],[[999999=>1],404]] as [$second,$status]){
            $before=$this->snapshot();$ref=array_key_first($second);
            $this->postJson($this->url(),$this->payload([1,$ref],[1=>1]+$second))->assertStatus($status);$this->assertSame($before,$this->snapshot());
        }
        DB::execute('UPDATE san_pham SET dang_ban=0 WHERE ma_san_pham=2');$before=$this->snapshot();
        $this->postJson($this->url(),$this->payload())->assertStatus(409);$this->assertSame($before,$this->snapshot());
        DB::execute('UPDATE san_pham SET dang_ban=1 WHERE ma_san_pham=2');
        Services::checkout()->addLine($this->invoice,'san_pham',2,14,$this->manager);$before=$this->snapshot();
        $this->postJson($this->url(),$this->payload([1,2],[1=>1,2=>2]))->assertStatus(409);$this->assertSame($before,$this->snapshot());
    }

    public function test_invoice_products_batch_keeps_customer_eligibility_roles_csrf_and_paid_guards(): void
    {
        $before=$this->snapshot();$this->postJson($this->url(),$this->payload())->assertUnauthorized();$this->assertSame($before,$this->snapshot());
        $this->actingAs($this->tech);$before=$this->snapshot();$this->postJson($this->url(),$this->payload())->assertForbidden();$this->assertSame($before,$this->snapshot());
        $this->actingAs($this->receptionist);$before=$this->snapshot();$this->omitCsrf=true;$this->postJson($this->url(),$this->payload())->assertStatus(419);$this->omitCsrf=false;$this->assertSame($before,$this->snapshot());
        $new=Domain::customer('Khách chưa sử dụng dịch vụ','0981234568')->ma_khach_hang;$empty=Services::checkout()->draft($new,$this->manager);$before=$this->snapshot();
        $this->postJson('/admin/hoa-don/'.$empty.'/my-pham',$this->payload())->assertStatus(409);$this->assertSame($before,$this->snapshot());
        Services::checkout()->addLine($this->invoice,'mua_the',1,1,$this->manager);Services::checkout()->pay($this->invoice,'tien_mat',uuid(),true,$this->manager);$before=$this->snapshot();
        $this->postJson($this->url(),$this->payload())->assertStatus(409);$this->assertSame($before,$this->snapshot());
    }

    public function test_invoice_products_form_restores_selections_and_handles_empty_catalog(): void
    {
        $this->actingAs($this->manager);
        $this->get('/admin/hoa-don/'.$this->invoice)->assertOk()->assertSee('name="ma_san_pham[]"')->assertSee('Thêm mỹ phẩm đã chọn')->assertSee($this->url());
        $this->post($this->url(),$this->payload([1,2],[1=>4,2=>0]))->assertRedirect('/admin/hoa-don/'.$this->invoice);
        $view=$this->get('/admin/hoa-don/'.$this->invoice)->assertOk()->assertSee('Đã chọn 2 loại mỹ phẩm.');
        $this->assertMatchesRegularExpression('~id="invoice-product-1"[^>]*checked~',$view->body);
        $this->assertMatchesRegularExpression('~id="invoice-product-qty-1"[^>]*value="4"~',$view->body);
        $this->assertMatchesRegularExpression('~id="invoice-product-qty-2"[^>]*value="0"~',$view->body);
        $this->assertMatchesRegularExpression('~action="'.preg_quote($this->url(),'~').'"[^>]*data-invoice-line-form~',$view->body);
        DB::execute('UPDATE san_pham SET dang_ban=0');
        $this->get('/admin/hoa-don/'.$this->invoice)->assertOk()->assertSee('Chưa có mỹ phẩm đang bán để thêm vào hóa đơn.')->assertDontSee('name="ma_san_pham[]"');
    }
}
