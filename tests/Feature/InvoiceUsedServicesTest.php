<?php
namespace Tests\Feature;

use App\Controllers\Services;
use App\Services\SeedService;
use App\Services\Spa\Domain;
use App\Support\{Database as DB,Time};
use Tests\TestCase;

class InvoiceUsedServicesTest extends TestCase
{
    private object $manager;
    private object $receptionist;
    private object $tech;
    private int $customer;
    private int $shift;

    protected function setUp(): void
    {
        parent::setUp();Time::setTestNow(Domain::local('2026-08-31 08:00'));
        (new SeedService())->run('TestPassword123!');
        DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        foreach(['manager'=>'quan_ly','receptionist'=>'le_tan','tech'=>'ky_thuat'] as $field=>$role)$this->$field=DB::one('SELECT * FROM nhan_vien WHERE vai_tro=? LIMIT 1',[$role]);
        $this->customer=Domain::customer('Khách đã sử dụng dịch vụ','0981234567')->ma_khach_hang;
        $this->shift=Domain::insert('lich_lam_viec',['ma_nhan_vien'=>$this->tech->ma_nhan_vien,'ma_ca_lam_viec'=>1,'ngay_lam_viec'=>'2026-08-30','gio_bat_dau'=>'08:00','gio_ket_thuc'=>'12:00','trang_thai'=>'working']);
    }

    private function visit(int $service=1,array $changes=[]): int
    {
        $item=Domain::row('dich_vu','ma_dich_vu',$service);$start=Domain::local('2026-08-30 09:00');
        return Domain::insert('lich_hen',array_replace([
            'ma_tra_cuu'=>Domain::bookingCode(),'ma_khach_hang'=>$this->customer,'ma_dich_vu'=>$service,
            'ma_nv_tiep_nhan'=>$this->manager->ma_nhan_vien,'nguon'=>'tai_quay','trang_thai'=>'completed','cach_thanh_toan'=>'tien',
            'ma_lich_lam_viec'=>$this->shift,'den_at'=>Domain::stamp($start),
            'bat_dau_at'=>Domain::stamp($start),'ket_thuc_giu_cho_at'=>Domain::stamp($start->addMinutes($item->thoi_luong_phut+15)),
            'bat_dau_thuc_te_at'=>Domain::stamp($start),'hoan_thanh_at'=>Domain::stamp($start->addMinutes($item->thoi_luong_phut)),
            'thoi_luong_phut'=>$item->thoi_luong_phut,'khoang_cach_ngay'=>$item->khoang_cach_ngay,
        ],$changes));
    }

    private function preview(): string { return '/admin/hoa-don/dich-vu-da-dung?ma_khach_hang='.$this->customer; }
    private function snapshot(): string
    {
        $rows=[];foreach(['hoa_don','chi_tiet_hoa_don','thanh_toan','nhat_ky_hoat_dong'] as $table)$rows[$table]=DB::all('SELECT * FROM '.DB::identifier($table));
        return json_encode($rows);
    }

    public function test_used_services_preview_is_readonly_and_creation_imports_prices_and_discount(): void
    {
        $visits=[$this->visit(),$this->visit(2)];
        $promotion=Domain::insert('khuyen_mai',['ma_ap_dung'=>'USED10','ten'=>'Giảm dịch vụ đã dùng','phan_tram_giam'=>10,'bat_dau_at'=>'2026-08-01 00:00:00','ket_thuc_at'=>'2026-10-01 00:00:00','dang_ap_dung'=>1]);
        $this->actingAs($this->manager);$before=$this->snapshot();
        $this->getJson($this->preview())->assertOk()->assertJsonCount(2,'data.dich_vu')->assertJsonPath('data.tong_tien_dich_vu','600000')->assertJsonPath('data.so_dich_vu',2);
        $this->get('/admin/hoa-don/tao')->assertOk()->assertSee('/admin/hoa-don/dich-vu-da-dung')->assertSee('data-invoice-services-summary');$this->assertSame($before,$this->snapshot());
        $id=$this->postJson('/admin/hoa-don',['ma_khach_hang'=>$this->customer,'ma_khuyen_mai'=>$promotion,'tong_thanh_toan'=>0,'don_gia'=>1])->assertOk()->json('data.id');
        $invoice=Domain::row('hoa_don','ma_hoa_don',$id);
        $this->assertSame('600000',(string)$invoice->tong_tien_hang);$this->assertSame('60000',(string)$invoice->tong_tien_giam);$this->assertSame('540000',(string)$invoice->tong_thanh_toan);
        $lines=DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don=? ORDER BY ma_chi_tiet_hoa_don',[$id]);
        $this->assertSame($visits,array_column($lines,'ma_lich_hen'));$this->assertSame([1,1],array_column($lines,'so_luong'));
        $this->get('/admin/hoa-don/'.$id)->assertOk()->assertSee('Chăm sóc da cơ bản')->assertSee('Chăm sóc da chuyên sâu');
        $this->postJson('/admin/hoa-don/'.$id.'/thanh-toan',['phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1,'revision'=>Services::checkout()->revision($id)])->assertOk();
        $this->assertSame('540000',(string)DB::scalar('SELECT so_tien FROM thanh_toan WHERE ma_hoa_don=?',[$id]));
        $this->getJson($this->preview())->assertOk()->assertJsonPath('data.so_dich_vu',0)->assertJsonCount(0,'data.dich_vu');
    }

    public function test_used_services_exclude_paid_reserved_cards_pending_and_other_customers(): void
    {
        $reserved=$this->visit();$paid=$this->visit();
        $checkout=Services::checkout();$draft=$checkout->draft($this->customer,$this->manager);$checkout->addLine($draft,'dich_vu',$reserved,1,$this->manager);
        $settled=$checkout->draft($this->customer,$this->manager);$checkout->addLine($settled,'dich_vu',$paid,1,$this->manager);$checkout->pay($settled,'tien_mat',uuid(),true,$this->manager);
        $cardInvoice=$checkout->draft($this->customer,$this->manager);$checkout->addLine($cardInvoice,'mua_the',1,1,$this->manager);$checkout->pay($cardInvoice,'tien_mat',uuid(),true,$this->manager);
        $eligible=$this->visit();$consumed=$this->visit();
        $detail=(int)DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the LIMIT 1');
        Domain::insert('lich_su_dung_the',['ma_lich_hen'=>$consumed,'ma_chi_tiet_the'=>$detail,'ma_nv_ghi_nhan'=>$this->manager->ma_nhan_vien,'trang_thai'=>'consumed','giu_at'=>Domain::stamp(Domain::now()),'tru_at'=>Domain::stamp(Domain::now())]);
        $this->visit(1,['cach_thanh_toan'=>'the']);
        $booked=[];
        foreach(['pending','confirmed','in_progress'] as $status)$booked[]=$this->visit(1,['trang_thai'=>$status,'hoan_thanh_at'=>null]);
        $this->visit(1,['trang_thai'=>'no_show','hoan_thanh_at'=>null]);
        $this->visit(1,['trang_thai'=>'cancelled','bat_dau_thuc_te_at'=>null,'hoan_thanh_at'=>null]);
        $this->visit(1,['trang_thai'=>'cancelled','phi_dung_dich_vu'=>50000,'hoan_thanh_at'=>null]);
        $approved=$this->visit(1,['trang_thai'=>'cancelled','phi_dung_dich_vu'=>75000,'ma_nv_duyet_phi'=>$this->manager->ma_nhan_vien,'hoan_thanh_at'=>null]);
        $other=Domain::customer('Khách khác','0981234568')->ma_khach_hang;$this->visit(1,['ma_khach_hang'=>$other]);
        $this->actingAs($this->receptionist);
        $r=$this->getJson($this->preview())->assertOk()->assertJsonCount(3,'data.dich_vu')->assertJsonPath('data.so_dich_vu',2)->assertJsonPath('data.tong_tien_dich_vu','275000');
        $reservedByVisit=array_column($r->json('data.dich_vu'),'ma_hoa_don_nhap','ma_lich_hen');
        $this->assertSame($draft,$reservedByVisit[$reserved]);
        $id=$this->postJson('/admin/hoa-don',['ma_khach_hang'=>$this->customer])->assertOk()->json('data.id');
        $rows=DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don=? ORDER BY ma_chi_tiet_hoa_don',[$id]);
        $found=array_column($rows,'ma_lich_hen');sort($found);
        $expected=[$eligible,$approved];sort($expected);
        $this->assertSame($expected,$found);$this->assertSame('275000',(string)Domain::row('hoa_don','ma_hoa_don',$id)->tong_thanh_toan);
    }

    public function test_used_services_sync_existing_invoice_is_explicit_repeatable_and_keeps_purchases(): void
    {
        $this->visit();$this->visit(2);$checkout=Services::checkout();
        $id=$checkout->draft($this->customer,$this->manager);$checkout->addLine($id,'mua_the',1,1,$this->manager);
        $this->actingAs($this->manager);$before=$this->snapshot();
        $this->get('/admin/hoa-don/'.$id)->assertOk()->assertSee('data-invoice-auto-sync')->assertSee('/admin/hoa-don/'.$id.'/dich-vu-da-dung');$this->assertSame($before,$this->snapshot());
        $url='/admin/hoa-don/'.$id.'/dich-vu-da-dung';
        $this->postJson($url)->assertOk()->assertJsonPath('data.so_dich_vu_da_them',2);
        $before=$this->snapshot();$this->postJson($url)->assertOk()->assertJsonPath('data.so_dich_vu_da_them',0);$this->assertSame($before,$this->snapshot());
        $this->assertSame(3,(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$id]));
        $this->visit();$this->post($url)->assertRedirect('/admin/hoa-don/'.$id);
        $this->assertSame(4,(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$id]));
        $checkout->pay($id,'tien_mat',uuid(),true,$this->manager);
        $this->visit();$before=$this->snapshot();$this->get('/admin/hoa-don/'.$id)->assertOk()->assertDontSee('Tự lấy dịch vụ đã dùng')->assertDontSee('data-invoice-auto-sync');$this->postJson($url)->assertStatus(409);$this->assertSame($before,$this->snapshot());
    }

    public function test_used_services_preview_and_sync_require_money_role_and_valid_requests(): void
    {
        $this->visit();$id=Services::checkout()->draft($this->customer,$this->manager);$url='/admin/hoa-don/'.$id.'/dich-vu-da-dung';
        $this->getJson($this->preview())->assertUnauthorized();$this->actingAs($this->tech);
        $this->getJson($this->preview())->assertForbidden();$this->postJson($url)->assertForbidden();
        $this->actingAs($this->receptionist);$this->getJson($this->preview())->assertOk();
        $this->getJson('/admin/hoa-don/dich-vu-da-dung')->assertStatus(422);
        $this->getJson('/admin/hoa-don/dich-vu-da-dung?ma_khach_hang=999999')->assertStatus(404);
        $this->omitCsrf=true;$this->postJson($url)->assertStatus(419);$this->omitCsrf=false;
        $this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don'));
        $this->postJson($url)->assertOk()->assertJsonPath('data.so_dich_vu_da_them',1);
    }

    public function test_used_services_batch_failure_rolls_back_invoice_lines_totals_and_audit(): void
    {
        $this->visit();$this->visit(2);
        DB::execute('UPDATE dich_vu SET gia_ban=600000000000000 WHERE ma_dich_vu IN (1,2)');
        $this->actingAs($this->manager);$before=$this->snapshot();
        $this->postJson('/admin/hoa-don',['ma_khach_hang'=>$this->customer])->assertStatus(422);$this->assertSame($before,$this->snapshot());
        $id=Services::checkout()->draft($this->customer,$this->manager);$before=$this->snapshot();
        $this->postJson('/admin/hoa-don/'.$id.'/dich-vu-da-dung')->assertStatus(422);$this->assertSame($before,$this->snapshot());
    }

    public function test_used_services_cancelled_invoice_can_be_replaced_without_duplicate_active_charge(): void
    {
        $visit=$this->visit();$checkout=Services::checkout();
        $old=$checkout->draftWithUsedServices($this->customer,$this->manager);$checkout->pay($old,'tien_mat',uuid(),true,$this->manager);
        Services::voidInvoice()->void($old,'Khách yêu cầu lập lại hóa đơn','tien_mat',uuid(),false,true,$this->manager);
        $this->actingAs($this->manager);
        $new=$this->postJson('/admin/hoa-don',['ma_khach_hang'=>$this->customer,'ma_hoa_don_goc'=>$old])->assertOk()->json('data.id');
        $this->assertSame($old,Domain::row('hoa_don','ma_hoa_don',$new)->ma_hoa_don_goc);
        $this->assertSame($visit,(int)DB::scalar('SELECT ma_lich_hen FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$new]));
        $this->assertSame(1,(int)DB::scalar("SELECT COUNT(*) FROM chi_tiet_hoa_don d JOIN hoa_don h ON h.ma_hoa_don=d.ma_hoa_don WHERE d.ma_lich_hen=? AND h.trang_thai IN ('draft','paid')",[$visit]));
    }

    public function test_used_services_empty_customer_can_still_open_purchase_invoice(): void
    {
        $this->actingAs($this->manager);
        $this->getJson($this->preview())->assertOk()->assertJsonPath('data.so_dich_vu',0)->assertJsonPath('data.tong_tien_dich_vu','0');
        $id=$this->postJson('/admin/hoa-don',['ma_khach_hang'=>$this->customer])->assertOk()->json('data.id');
        $this->assertSame('0',(string)Domain::row('hoa_don','ma_hoa_don',$id)->tong_thanh_toan);
        $this->postJson('/admin/hoa-don/'.$id.'/dong',['loai'=>'mua_the','tham_chieu'=>1,'so_luong'=>1])->assertOk();
        $this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$id]));
    }

    private function lineForm(string $html): \DOMXPath
    {
        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try { $document->loadHTML('<?xml encoding="UTF-8">'.$html); }
        finally { libxml_clear_errors(); libxml_use_internal_errors($previous); }
        return new \DOMXPath($document);
    }

    public function test_invoice_booked_services_are_visible_before_completion_without_charging(): void
    {
        $visits = [];
        foreach (['pending','confirmed','in_progress'] as $status) {
            $visits[] = $this->visit(1, ['trang_thai'=>$status, 'hoan_thanh_at'=>null]);
        }
        $cardVisit = $this->visit(2, ['trang_thai'=>'confirmed', 'hoan_thanh_at'=>null, 'cach_thanh_toan'=>'the']);
        foreach (['completed','cancelled','no_show'] as $status) {
            $this->visit(1, $status === 'completed' ? [] : ['trang_thai'=>$status, 'bat_dau_thuc_te_at'=>null, 'hoan_thanh_at'=>null]);
        }
        $this->visit(1, ['trang_thai'=>'cancelled','ly_do_ket_thuc'=>'Hết hạn xác nhận','bat_dau_thuc_te_at'=>null,'hoan_thanh_at'=>null]);
        $other = Domain::customer('Khách khác', '0981234568')->ma_khach_hang;
        $otherVisit = $this->visit(2, ['ma_khach_hang'=>$other, 'trang_thai'=>'pending']);
        $checkout = Services::checkout();
        $id = $checkout->draft($this->customer, $this->manager);
        $this->actingAs($this->manager);
        $before = $this->snapshot();
        $this->assertSame([...$visits, $cardVisit], array_column($checkout->bookedServices($this->customer), 'ma_lich_hen'));
        $view = $this->get('/admin/hoa-don/'.$id)->assertOk()
            ->assertSee('Dịch vụ đã đặt, chưa hoàn thành')
            ->assertSee('Chờ xác nhận')->assertSee('Đã xác nhận')->assertSee('Đang phục vụ')->assertSee('Dùng thẻ')
            ->assertDontSee('data-booked-service="'.$otherVisit.'"');
        $xpath = $this->lineForm($view->body);
        $this->assertSame(4, $xpath->query('//tr[@data-booked-service]')->length);
        $this->assertSame(2, $xpath->query('//select[@id="invoice-line-type"]/option')->length);
        $this->assertSame($before, $this->snapshot());
        $this->postJson('/admin/hoa-don/'.$id.'/dong', ['loai'=>'dich_vu','tham_chieu'=>$cardVisit,'so_luong'=>1])->assertStatus(409);
        $this->assertSame($before, $this->snapshot());
        foreach ($visits as $visit) {
            $this->postJson('/admin/hoa-don/'.$id.'/dong', ['loai'=>'dich_vu','tham_chieu'=>$visit,'so_luong'=>1])->assertStatus(409);
        }
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('0', (string) Domain::row('hoa_don','ma_hoa_don',$id)->tong_thanh_toan);
    }

    public function test_invoice_booked_service_moves_to_billable_only_after_completion(): void
    {
        $visit = $this->visit(1, ['trang_thai'=>'confirmed', 'hoan_thanh_at'=>null]);
        $checkout = Services::checkout();
        $this->actingAs($this->manager);
        $this->get('/admin/hoa-don/tao')->assertOk()
            ->assertSee('0 dịch vụ')
            ->assertSee('Không có dịch vụ chờ thu.')
            ->assertDontSee('Lập hóa đơn cho khách');
        $id = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $url = '/admin/hoa-don/'.$id;
        $this->assertSame(0,(int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$id]));
        $this->assertSame('0',(string) Domain::row('hoa_don','ma_hoa_don',$id)->tong_thanh_toan);
        $this->get($url)->assertOk()
            ->assertSee('data-booked-service="'.$visit.'"')
            ->assertSee('Dịch vụ xuất hiện ngay khi khách đặt lịch. Danh sách này để theo dõi, chưa cộng vào tổng tiền hóa đơn.')
            ->assertDontSee('Lịch #'.$visit)
            ->assertDontSee('data-ready-services');
        $this->postJson($url.'/dich-vu-da-dung')->assertOk()->assertJsonPath('data.so_dich_vu_da_them',0);

        Domain::update('lich_hen', 'ma_lich_hen', $visit, ['trang_thai'=>'completed', 'hoan_thanh_at'=>Domain::stamp(Domain::now())]);
        $this->get('/admin/hoa-don/tao')->assertOk()
            ->assertSee('1 dịch vụ')
            ->assertSee('Lập hóa đơn cho khách')
            ->assertSee('Chăm sóc da cơ bản');
        $this->get($url)->assertOk()->assertSee('data-ready-services');
        $this->postJson($url.'/dich-vu-da-dung')->assertOk()->assertJsonPath('data.so_dich_vu_da_them',1);
        $this->assertSame('200000',(string) Domain::row('hoa_don','ma_hoa_don',$id)->tong_thanh_toan);
        $checkout->pay($id,'tien_mat',uuid(),true,$this->manager);
        $this->get($url)->assertOk()->assertDontSee('data-booked-services');
    }

    public function test_invoice_reference_empty_services_never_selects_available_package(): void
    {
        $this->actingAs($this->manager);
        $id = Services::checkout()->draft($this->customer, $this->manager);
        $url = '/admin/hoa-don/'.$id;
        $before = $this->snapshot();
        $view = $this->get($url)->assertOk()
            ->assertSee('Khách hiện không có dịch vụ đang chờ xác nhận, đã xác nhận hoặc đang phục vụ.')
            ->assertDontSee('data-ready-services')
            ->assertSee('/admin/lich-hen?q=0981234567')->assertDontSee('Tự lấy dịch vụ đã dùng')
            ->assertSee('Thêm ít nhất một dòng hàng trước khi thanh toán.');
        $xpath = $this->lineForm($view->body);
        $this->assertSame(1, $xpath->query('//select[@id="invoice-line-type"]/option[@selected and @value="san_pham"]')->length);
        $this->assertSame(1, $xpath->query('//select[@id="invoice-reference" and @disabled and not(@required)]')->length);
        $this->assertSame(0, $xpath->query('//select[@id="invoice-line-type"]/option[@value="dich_vu"]')->length);
        $this->assertSame(0, $xpath->query('//optgroup[@data-reference-type="dich_vu"]')->length);
        $this->assertGreaterThan(0, $xpath->query('//optgroup[@data-reference-type="mua_the"]/option[@value!=""]')->length);
        $this->assertSame(0, $xpath->query('//optgroup[@data-reference-type="mua_the"]/option[@selected]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-line-submit and @disabled]')->length);
        $this->assertSame(1, $xpath->query('//input[@data-line-quantity and @disabled and not(@required)]')->length);
        $this->assertSame($before, $this->snapshot());
        $this->postJson($url.'/thanh-toan', ['phuong_thuc'=>'khong_thu','idempotency_key'=>uuid(),'xac_nhan'=>1,'revision'=>Services::checkout()->revision($id)])->assertStatus(422);
        $this->assertSame($before, $this->snapshot());
    }

    public function test_invoice_reference_restores_only_current_type_and_available_options(): void
    {
        $first = $this->visit(); $second = $this->visit(2);
        $id = Services::checkout()->draft($this->customer, $this->manager);
        $url = '/admin/hoa-don/'.$id;
        $this->actingAs($this->manager);
        foreach ([['dich_vu',$second,'san_pham'], ['dich_vu',999999,'san_pham'], ['mua_the',2,'mua_the']] as [$type,$reference,$expectedType]) {
            $this->post($url.'/dong', ['loai'=>$type,'tham_chieu'=>$reference,'so_luong'=>0])->assertRedirect($url);
            $view = $this->get($url)->assertOk(); $xpath = $this->lineForm($view->body);
            $this->assertSame(1, $xpath->query('//select[@id="invoice-line-type"]/option[@selected and @value="'.$expectedType.'"]')->length);
            $this->assertSame(1, $xpath->query('//select[@id="invoice-reference"]//option[@selected]')->length);
            if ($expectedType === 'mua_the') {
                $this->assertSame(1, $xpath->query('//optgroup[@data-reference-type="mua_the"]/option[@selected and @value="2"]')->length);
                $this->assertSame(1, $xpath->query('//input[@data-line-quantity and @value="1" and @required and not(@disabled)]')->length);
            } else {
                $this->assertSame(1, $xpath->query('//option[@data-line-placeholder and @selected]')->length);
                $this->assertSame(1, $xpath->query('//select[@id="invoice-reference" and @disabled]')->length);
            }
        }
        DB::execute('UPDATE loai_the SET dang_ban=0');
        $this->post($url.'/dong', ['loai'=>'mua_the','tham_chieu'=>$first,'so_luong'=>0])->assertRedirect($url);
        $view = $this->get($url)->assertOk(); $xpath = $this->lineForm($view->body);
        $this->assertSame(1, $xpath->query('//optgroup[@data-reference-type="mua_the"]/option[@selected and @value=""]')->length);
        $this->assertSame(0, $xpath->query('//optgroup[@data-reference-type="dich_vu"]/option[@selected]')->length);
        $this->assertSame(1, $xpath->query('//button[@data-line-submit and @disabled]')->length);
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?', [$id]));
    }

    public function test_invoice_services_distinguishes_remaining_from_already_imported(): void
    {
        $this->visit(); $this->visit(2);
        $id = Services::checkout()->draft($this->customer, $this->manager);
        $url = '/admin/hoa-don/'.$id;
        $this->actingAs($this->manager);
        $this->get($url)->assertOk()->assertSee('Dịch vụ chờ đưa vào hóa đơn')->assertSee('data-invoice-auto-sync');
        $this->postJson($url.'/dich-vu-da-dung')->assertOk()->assertJsonPath('data.so_dich_vu_da_them',2);
        $view = $this->get($url)->assertOk()->assertSee('Dòng hàng đã có trong hóa đơn')
            ->assertDontSee('data-ready-services')
            ->assertDontSee('Tự lấy dịch vụ đã dùng')->assertSee('data-products-eligible="true"');
        $xpath = $this->lineForm($view->body);
        $this->assertSame(1, $xpath->query('//button[@data-line-submit and @disabled]')->length);
        $this->postJson($url.'/dich-vu-da-dung')->assertOk()->assertJsonPath('data.so_dich_vu_da_them',0);
        $this->assertSame(2, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?', [$id]));
    }

    public function test_used_services_auto_late_import_persists_lines_then_fresh_revision_pays(): void
    {
        $checkout = Services::checkout();
        $this->visit(1);
        $historyInvoice = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $this->assertTrue($checkout->pay($historyInvoice, 'tien_mat', uuid(), true, $this->manager));
        $id = $checkout->draft($this->customer, $this->manager);
        $checkout->addProducts($id, [1 => 2], $this->manager);
        $checkout->addLine($id, 'mua_the', 1, 1, $this->manager);
        $stock = (int) DB::scalar('SELECT ton_kho FROM san_pham WHERE ma_san_pham=1');
        $late = $this->visit(2, ['trang_thai' => 'confirmed', 'hoan_thanh_at' => null]);
        Domain::update('lich_hen', 'ma_lich_hen', $late, ['trang_thai' => 'completed', 'hoan_thanh_at' => Domain::stamp(Domain::now())]);
        $this->assertFalse($checkout->pay($id, 'tien_mat', uuid(), true, $this->manager));
        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $id)->trang_thai);
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?', [$id]));
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM the_lieu_trinh'));
        $this->assertSame($stock, (int) DB::scalar('SELECT ton_kho FROM san_pham WHERE ma_san_pham=1'));
        $this->assertSame(3, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?', [$id]));
        $this->assertSame($late, (int) DB::scalar("SELECT ma_lich_hen FROM chi_tiet_hoa_don WHERE ma_hoa_don=? AND loai='dich_vu'", [$id]));
        $this->assertTrue($checkout->pay($id, 'tien_mat', uuid(), true, $this->manager, $checkout->revision($id)));
        $this->assertSame('paid', Domain::row('hoa_don', 'ma_hoa_don', $id)->trang_thai);
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?', [$id]));
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM the_lieu_trinh'));
        $this->assertSame($stock - 2, (int) DB::scalar('SELECT ton_kho FROM san_pham WHERE ma_san_pham=1'));
    }

    public function test_used_services_auto_stale_revision_after_zero_fee_sync_requires_review(): void
    {
        $this->visit();
        $checkout = Services::checkout();
        $id = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $revision = $checkout->revision($id);
        $this->visit(2, ['trang_thai' => 'cancelled', 'phi_dung_dich_vu' => 0, 'ma_nv_duyet_phi' => $this->manager->ma_nhan_vien, 'hoan_thanh_at' => null]);
        $this->assertSame(1, $checkout->appendUsedServices($id, $this->manager));
        $this->assertSame('200000', (string) Domain::row('hoa_don', 'ma_hoa_don', $id)->tong_thanh_toan);
        $this->assertSame(2, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?', [$id]));
        $this->assertNotSame($revision, $checkout->revision($id));
        $this->actingAs($this->manager);
        $url = '/admin/hoa-don/'.$id.'/thanh-toan';
        $this->postJson($url, ['phuong_thuc' => 'tien_mat', 'idempotency_key' => uuid(), 'xac_nhan' => 1, 'revision' => $revision])
            ->assertOk()->assertJsonPath('data.can_thanh_toan_lai', true);
        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $id)->trang_thai);
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?', [$id]));
        $this->postJson($url, ['phuong_thuc' => 'tien_mat', 'idempotency_key' => uuid(), 'xac_nhan' => 1, 'revision' => $checkout->revision($id)])->assertOk();
        $this->assertSame('paid', Domain::row('hoa_don', 'ma_hoa_don', $id)->trang_thai);
        $this->assertSame('200000', (string) DB::scalar('SELECT so_tien FROM thanh_toan WHERE ma_hoa_don=?', [$id]));
    }

    public function test_used_services_auto_paid_invoice_stays_immutable(): void
    {
        $this->visit();
        $checkout = Services::checkout();
        $id = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $key = uuid();
        $this->assertTrue($checkout->pay($id, 'tien_mat', $key, true, $this->manager, $checkout->revision($id)));
        $this->visit(2);
        $this->actingAs($this->manager);
        $url = '/admin/hoa-don/'.$id;
        $before = $this->snapshot();
        $this->get($url)->assertOk()->assertDontSee('data-invoice-auto-sync')->assertDontSee('data-ready-services')->assertDontSee('data-booked-services');
        $this->assertSame($before, $this->snapshot());
        $this->postJson($url.'/dich-vu-da-dung')->assertStatus(409);
        $this->assertSame($before, $this->snapshot());
        $this->assertTrue($checkout->pay($id, 'tien_mat', $key, true, $this->manager, $checkout->revision($id)));
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?', [$id]));
    }

    public function test_used_services_auto_consumed_card_after_draft_rejects_payment(): void
    {
        $visit = $this->visit();
        $checkout = Services::checkout();
        $id = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $cardInvoice = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($cardInvoice, 'mua_the', 1, 1, $this->manager);
        $this->assertTrue($checkout->pay($cardInvoice, 'tien_mat', uuid(), true, $this->manager));
        $detail = (int) DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the LIMIT 1');
        Domain::insert('lich_su_dung_the', ['ma_lich_hen' => $visit, 'ma_chi_tiet_the' => $detail, 'ma_nv_ghi_nhan' => $this->manager->ma_nhan_vien, 'trang_thai' => 'consumed', 'giu_at' => Domain::stamp(Domain::now()), 'tru_at' => Domain::stamp(Domain::now())]);
        $this->actingAs($this->manager);
        $before = $this->snapshot();
        $this->postJson('/admin/hoa-don/'.$id.'/thanh-toan', ['phuong_thuc' => 'tien_mat', 'idempotency_key' => uuid(), 'xac_nhan' => 1, 'revision' => $checkout->revision($id)])
            ->assertStatus(409);
        $this->assertSame($before, $this->snapshot());
        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $id)->trang_thai);
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?', [$id]));
    }

    public function test_used_services_auto_detail_shows_own_and_other_draft_reservations(): void
    {
        $own = $this->visit(1);
        $other = $this->visit(2);
        $checkout = Services::checkout();
        $id = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($id, 'dich_vu', $own, 1, $this->manager);
        $otherDraft = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($otherDraft, 'dich_vu', $other, 1, $this->manager);
        $otherInvoice = Domain::row('hoa_don', 'ma_hoa_don', $otherDraft);
        $this->actingAs($this->manager);
        $view = $this->get('/admin/hoa-don/'.$id)->assertOk()
            ->assertSee('Dòng hàng đã có trong hóa đơn')
            ->assertSee('Lịch #'.$own)
            ->assertSee('Chăm sóc da chuyên sâu');
        $this->assertTrue(str_contains($view->body, '/admin/hoa-don/'.$otherDraft) || str_contains($view->body, $otherInvoice->so_hoa_don), 'Other draft reservation is not visible on invoice detail.');
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=?', [$id]));
        $this->assertSame('200000', (string) Domain::row('hoa_don', 'ma_hoa_don', $id)->tong_thanh_toan);
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=? AND ma_lich_hen=?', [$id, $other]));
    }

    public function test_used_services_auto_form_is_readonly_and_posts_with_csrf_and_money_role(): void
    {
        $this->visit();
        $checkout = Services::checkout();
        $id = $checkout->draft($this->customer, $this->manager);
        $checkout->addProducts($id, [1 => 1], $this->manager);
        $url = '/admin/hoa-don/'.$id.'/dich-vu-da-dung';
        $revision = $checkout->revision($id);
        $this->actingAs($this->manager);
        $before = $this->snapshot();
        $view = $this->get('/admin/hoa-don/'.$id)->assertOk()
            ->assertSee('data-invoice-auto-sync')
            ->assertSee($url)
            ->assertDontSee('Tự lấy dịch vụ đã dùng');
        $this->assertSame($before, $this->snapshot());
        $xpath = $this->lineForm($view->body);
        $this->assertSame(1, $xpath->query('//form[@data-invoice-auto-sync and translate(@method,"POST","post")="post" and @action="'.$url.'"]')->length);
        $this->assertSame(1, $xpath->query('//form[@data-invoice-auto-sync]//input[@name="_token"]')->length);
        $this->assertSame(1, $xpath->query('//form[@action="/admin/hoa-don/'.$id.'/thanh-toan"]//input[@name="revision" and @type="hidden" and @value="'.$revision.'"]')->length);
        $this->actingAs($this->tech);
        $this->postJson($url)->assertForbidden();
        $this->assertSame(0, (int) DB::scalar("SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=? AND loai='dich_vu'", [$id]));
        $this->actingAs($this->manager);
        $this->omitCsrf = true;
        $this->postJson($url)->assertStatus(419);
        $this->omitCsrf = false;
        $this->assertSame(0, (int) DB::scalar("SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=? AND loai='dich_vu'", [$id]));
        $this->postJson($url)->assertOk()->assertJsonPath('data.so_dich_vu_da_them', 1);
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_hoa_don=? AND loai='dich_vu'", [$id]));
    }
    public function test_used_services_auto_http_payment_imports_late_lines_and_requires_fresh_confirmation(): void
    {
        $this->visit();$checkout=Services::checkout();
        $id=$checkout->draftWithUsedServices($this->customer,$this->manager);
        $revision=$checkout->revision($id);$late=$this->visit(2);
        $this->actingAs($this->manager);$url='/admin/hoa-don/'.$id;
        $payload=['phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1,'revision'=>$revision];
        $this->postJson($url.'/thanh-toan',$payload)->assertOk()->assertJsonPath('data.can_thanh_toan_lai',true);
        $this->assertSame('draft',Domain::row('hoa_don','ma_hoa_don',$id)->trang_thai);
        $this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?',[$id]));
        $view=$this->get($url)->assertOk()->assertSee('Lịch #'.$late)->assertSee('Sử dụng:')->assertSee('Đơn giá')->assertSee('Giảm')->assertSee('Thành tiền')->assertSee('600.000');
        $xpath=$this->lineForm($view->body);
        $this->assertSame(0,$xpath->query('//input[@id="pay-confirm" and @checked]')->length);
        $payload['revision']=$checkout->revision($id);
        $this->postJson($url.'/thanh-toan',$payload)->assertOk();
        $this->assertSame('paid',Domain::row('hoa_don','ma_hoa_don',$id)->trang_thai);
        $this->assertSame('600000',(string)DB::scalar('SELECT so_tien FROM thanh_toan WHERE ma_hoa_don=?',[$id]));
    }

    public function test_used_services_auto_revalidates_service_state_and_approved_fee_at_payment(): void
    {
        $visit=$this->visit();$checkout=Services::checkout();$id=$checkout->draftWithUsedServices($this->customer,$this->manager);
        $this->actingAs($this->manager);$url='/admin/hoa-don/'.$id.'/thanh-toan';
        foreach([
            ['trang_thai'=>'no_show','hoan_thanh_at'=>null],
            ['trang_thai'=>'cancelled','hoan_thanh_at'=>null,'phi_dung_dich_vu'=>200000,'ma_nv_duyet_phi'=>null],
        ] as $changes){
            Domain::update('lich_hen','ma_lich_hen',$visit,$changes);$before=$this->snapshot();
            $this->postJson($url,['phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1,'revision'=>$checkout->revision($id)])->assertStatus(409);
            $this->assertSame($before,$this->snapshot());
        }
        Domain::update('lich_hen','ma_lich_hen',$visit,['ma_nv_duyet_phi'=>$this->manager->ma_nhan_vien,'phi_dung_dich_vu'=>75000]);
        $this->postJson($url,['phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1,'revision'=>$checkout->revision($id)])->assertStatus(409);
        $checkout->refresh($id,$this->manager);
        $this->assertSame('75000',(string)Domain::row('hoa_don','ma_hoa_don',$id)->tong_thanh_toan);
        $this->postJson($url,['phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1,'revision'=>$checkout->revision($id)])->assertOk();
        $this->assertSame('75000',(string)DB::scalar('SELECT so_tien FROM thanh_toan WHERE ma_hoa_don=?',[$id]));
    }

    public function test_used_services_auto_missing_revision_and_conflicting_draft_cannot_charge(): void
    {
        $this->visit();$checkout=Services::checkout();$id=$checkout->draftWithUsedServices($this->customer,$this->manager);
        $this->actingAs($this->manager);$url='/admin/hoa-don/'.$id.'/thanh-toan';
        $payload=['phuong_thuc'=>'tien_mat','idempotency_key'=>uuid(),'xac_nhan'=>1];$before=$this->snapshot();
        $this->postJson($url,$payload)->assertOk()->assertJsonPath('data.can_thanh_toan_lai',true);
        $this->assertSame($before,$this->snapshot());
        // Simulate conflicting historic data; ordinary import/addLine already prevents this.
        $other=$checkout->draft($this->customer,$this->manager);
        $line=(array)DB::one('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don=?',[$id]);
        unset($line['ma_chi_tiet_hoa_don'],$line['created_at'],$line['updated_at']);$line['ma_hoa_don']=$other;
        Domain::insert('chi_tiet_hoa_don',$line);$before=$this->snapshot();
        $this->postJson($url,$payload+['revision'=>$checkout->revision($id)])->assertStatus(409);
        $this->assertSame($before,$this->snapshot());
    }

}
