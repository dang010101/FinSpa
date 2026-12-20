<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Services\{SeedService};
use App\Services\Spa\{Domain,InvoiceAdjustmentService,ReportService};
use App\Controllers\Services;
use App\Support\{Database as DB,Time,HttpException};
class InvoiceAdjustmentTest extends TestCase
{
    private object $manager; private object $receptionist; private int $id;
    protected function setUp(): void {
        parent::setUp();Time::setTestNow(Time::parse('2026-08-31 01:00:00','UTC'));
        (new SeedService())->run('TestPassword123!');DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='quan_ly' LIMIT 1");$this->receptionist=DB::one("SELECT * FROM nhan_vien WHERE vai_tro='le_tan' LIMIT 1");
        $customer=Domain::customer('Khách điều chỉnh','0981234599');$c=Services::checkout();$this->id=$c->draft($customer->ma_khach_hang,$this->manager);$c->addLine($this->id,'mua_the',1,1,$this->manager);$c->pay($this->id,'tien_mat',uuid(),true,$this->manager);
    }
    private function payload(string $type='thu_them',string $amount='10000'): array {return ['loai'=>$type,'so_tien'=>$amount,'ly_do'=>'Khách xác nhận chênh lệch','phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1];}
    private function snapshot(): string { $data=[];foreach(['hoa_don','chi_tiet_hoa_don','thanh_toan','the_lieu_trinh','chi_tiet_the','san_pham','bien_dong_kho'] as $t)$data[$t]=DB::all('SELECT * FROM '.DB::identifier($t));return json_encode($data); }
    public function test_invoice_adjustment_http_snapshot_idempotency_and_permissions(): void {
        $this->actingAs($this->manager);$before=$this->snapshot();$p=$this->payload();$url='/admin/hoa-don/'.$this->id.'/dieu-chinh';
        $this->postJson($url,$p)->assertOk();$this->postJson($url,$p)->assertOk();$this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM giao_dich_dieu_chinh'));$this->assertSame($before,$this->snapshot());
        $this->postJson($url,array_replace($p,['so_tien'=>'20000']))->assertStatus(409);
        $this->get($url)->assertOk()->assertSee('Khách xác nhận chênh lệch')->assertDontSee('name="noi_dung"')->assertDontSee('name="ma_tham_chieu"');$this->get('/admin/hoa-don/'.$this->id)->assertOk()->assertSee('Số tiền còn giữ')->assertDontSee('name="ma_tham_chieu"')->assertDontSee('Mã tham chiếu');
        $this->actingAs($this->receptionist);$this->postJson($url,$this->payload())->assertForbidden();$this->getJson($url)->assertForbidden();$this->get('/admin/hoa-don/'.$this->id)->assertOk()->assertSee('Khách xác nhận chênh lệch');
        $this->assertSame(1,(int)DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='invoice.adjust'"));
    }
    public function test_invoice_adjustment_validation_and_zero_balance_void(): void {
        $this->actingAs($this->manager);$url='/admin/hoa-don/'.$this->id.'/dieu-chinh';$service=new InvoiceAdjustmentService();$original=$service->balance($this->id)['original'];
        foreach(['0','-1','1000000000000000','1.5'] as $amount)$this->postJson($url,$this->payload('thu_them',$amount))->assertStatus(422);
        $this->postJson($url,$this->payload('hoan_tien',bcadd($original,'1',0)))->assertStatus(409);
        $this->omitCsrf=true;$this->postJson($url,$this->payload())->assertStatus(419);$this->omitCsrf=false;
        $this->postJson($url,$this->payload('hoan_tien',$original))->assertOk();$this->assertSame('0',$service->balance($this->id)['remaining']);
        $this->postJson($url,$this->payload('hoan_tien','1'))->assertStatus(409);
        $this->get('/admin/hoa-don/'.$this->id.'/huy')->assertOk()->assertSee('value="khong_thu"')->assertDontSee('name="ma_tham_chieu"');
        Services::voidInvoice()->void($this->id,'Khách xác nhận hủy toàn bộ','khong_thu',uuid(),false,true,$this->manager);
        $this->assertSame('0',(string)DB::scalar('SELECT so_tien_hoan FROM dieu_chinh_hoa_don WHERE ma_hoa_don=?',[$this->id]));
        $this->postJson($url,$this->payload())->assertStatus(409);
        $draft=Services::checkout()->draft(Domain::row('hoa_don','ma_hoa_don',$this->id)->ma_khach_hang,$this->manager);$this->postJson('/admin/hoa-don/'.$draft.'/dieu-chinh',$this->payload())->assertStatus(409);
    }
    public function test_invoice_adjustment_reports_and_residual_void_across_periods(): void {
        $s=new InvoiceAdjustmentService();$original=$s->balance($this->id)['original'];$s->record($this->id,'thu_them','20000','Khách đồng ý thu chênh lệch','tien_mat',uuid(),true,$this->manager);
        Time::setTestNow(Time::parse('2026-09-01 01:00:00','UTC'));
        $s->record($this->id,'hoan_tien','5000','Khách yêu cầu hoàn chênh lệch','chuyen_khoan',uuid(),true,$this->manager);
        $r=(new ReportService())->period('2026-09-01','2026-09-01',$this->manager);$this->assertSame('-5000',$r['thuc_thu']);$this->assertSame('-5000',$r['hang_ngay'][0]['thuc_thu']);
        Services::voidInvoice()->void($this->id,'Khách xác nhận hủy toàn bộ','tien_mat',uuid(),false,true,$this->manager);
        $this->assertSame(bcadd($original,'15000',0),(string)DB::scalar('SELECT so_tien_hoan FROM dieu_chinh_hoa_don WHERE ma_hoa_don=?',[$this->id]));
        $r=(new ReportService())->period('2026-08-31','2026-09-01',$this->manager);$this->assertSame('0',$r['thuc_thu']);$sum='0';foreach($r['phan_loai'] as $amount)$sum=bcadd($sum,$amount,0);$this->assertSame('0',$sum);$this->assertSame('0',$s->balance($this->id)['remaining']);
    }
    public function test_invoice_adjustment_payload_conflicts_limits_and_upgrade_preserves_ledger(): void {
        $s=new InvoiceAdjustmentService();$key=uuid();$args=[$this->id,'thu_them','10000','Khách đồng ý chênh lệch','tien_mat',$key,true,$this->manager];
        $entry=$s->record(...$args);$saved=DB::all('SELECT * FROM giao_dich_dieu_chinh');
        foreach([['index'=>2,'value'=>'10001'],['index'=>3,'value'=>'Lý do khác đã được xác nhận'],['index'=>4,'value'=>'chuyen_khoan']] as $change){$other=$args;$other[$change['index']]=$change['value'];try{$s->record(...$other);$this->fail('Must reject changed retry');}catch(HttpException $e){$this->assertSame(409,$e->getStatusCode());}}
        $otherManager=clone $this->manager;$otherManager->ma_nhan_vien=$this->receptionist->ma_nhan_vien;$other=$args;$other[7]=$otherManager;try{$s->record(...$other);$this->fail('Must reject changed actor');}catch(HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        try{$s->record($this->id,'thu_them','999999999999999','Khách đồng ý chênh lệch','tien_mat',uuid(),true,$this->manager);$this->fail('Must reject balance overflow');}catch(HttpException $e){$this->assertSame(422,$e->getStatusCode());}
        \App\Support\SchemaUpgrade::run();\App\Support\SchemaUpgrade::run();$this->assertSame(json_encode($saved),json_encode(DB::all('SELECT * FROM giao_dich_dieu_chinh')));
        Services::voidInvoice()->void($this->id,'Khách xác nhận hủy toàn bộ','tien_mat',uuid(),false,true,$this->manager);$this->assertSame($entry,$s->record(...$args));$this->assertSame('0',$s->balance($this->id)['remaining']);
    }
    public function test_invoice_list_filters_by_refund_and_extra_charge_adjustments(): void {
        $checkout=Services::checkout();$customerId=Domain::row('hoa_don','ma_hoa_don',$this->id)->ma_khach_hang;
        $newPaid=function()use($checkout,$customerId): int {$id=$checkout->draft($customerId,$this->manager);$checkout->addLine($id,'mua_the',1,1,$this->manager);$checkout->pay($id,'tien_mat',uuid(),true,$this->manager);return $id;};
        $plainId=$this->id;$extraId=$newPaid();$refundId=$newPaid();$bothId=$newPaid();$voidedId=$newPaid();
        $adjust=new InvoiceAdjustmentService();
        $adjust->record($extraId,'thu_them','10000','Thu thêm lần một cho hóa đơn','tien_mat',uuid(),true,$this->manager);
        $adjust->record($extraId,'thu_them','15000','Thu thêm lần hai cho hóa đơn','chuyen_khoan',uuid(),true,$this->manager);
        $adjust->record($refundId,'hoan_tien','10000','Hoàn tiền chênh lệch cho khách','tien_mat',uuid(),true,$this->manager);
        $adjust->record($bothId,'thu_them','20000','Thu thêm phát sinh cho hóa đơn','tien_mat',uuid(),true,$this->manager);
        $adjust->record($bothId,'hoan_tien','5000','Hoàn tiền lại một phần chênh lệch','chuyen_khoan',uuid(),true,$this->manager);
        Services::voidInvoice()->void($voidedId,'Khách xác nhận hủy hóa đơn gốc','tien_mat',uuid(),false,true,$this->manager);
        $this->assertGreaterThan(0,(int)DB::scalar('SELECT so_tien_hoan FROM dieu_chinh_hoa_don WHERE ma_hoa_don=?',[$voidedId]));
        $code=fn(int $id): string => (string)DB::scalar('SELECT so_hoa_don FROM hoa_don WHERE ma_hoa_don=?',[$id]);
        $plainCode=$code($plainId);$extraCode=$code($extraId);$refundCode=$code($refundId);$bothCode=$code($bothId);$voidedCode=$code($voidedId);

        $this->actingAs($this->manager);
        $all=$this->get('/admin/hoa-don')->assertOk();
        foreach(['Tất cả','Đã thanh toán','Đã hủy','Hoàn tiền','Thu thêm',$plainCode,$extraCode,$refundCode,$bothCode,$voidedCode] as $text)$all->assertSee($text);

        $this->get('/admin/hoa-don?trang_thai=hoan_tien')->assertOk()
            ->assertSee($refundCode)->assertSee($bothCode)
            ->assertDontSee($plainCode)->assertDontSee($extraCode)->assertDontSee($voidedCode);

        $extraResponse=$this->get('/admin/hoa-don?trang_thai=thu_them')->assertOk()
            ->assertSee($extraCode)->assertSee($bothCode)
            ->assertDontSee($plainCode)->assertDontSee($refundCode)->assertDontSee($voidedCode);
        $this->assertSame(1,substr_count($extraResponse->body,$extraCode));

        $this->get('/admin/hoa-don?trang_thai=hoan_tien&q='.urlencode($bothCode))->assertOk()
            ->assertSee($bothCode)->assertDontSee($refundCode)
            ->assertSee('name="trang_thai" value="hoan_tien"');

        $this->getJson('/admin/hoa-don?trang_thai=invalid')->assertStatus(422);
    }

}
