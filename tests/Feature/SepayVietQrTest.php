<?php

namespace Tests\Feature;

use App\Controllers\Services;
use App\Services\SeedService;
use App\Services\Spa\Domain;
use App\Support\Database as DB;
use App\Support\Time;
use Tests\TestCase;

class SepayVietQrTest extends TestCase
{
    private object $manager;
    private object $receptionist;
    private object $tech;
    private int $customer;
    private int $shift;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow(Domain::local('2026-08-31 08:00'));
        (new SeedService())->run('TestPassword123!');
        DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau=0');
        $this->manager = DB::one("SELECT * FROM nhan_vien WHERE vai_tro='quan_ly' LIMIT 1");
        $this->receptionist = DB::one("SELECT * FROM nhan_vien WHERE vai_tro='le_tan' LIMIT 1");
        $this->tech = DB::one("SELECT * FROM nhan_vien WHERE vai_tro='ky_thuat' LIMIT 1");
        $this->customer = Domain::customer('Khách VietQR', '0981112233')->ma_khach_hang;
        $this->shift = Domain::insert('lich_lam_viec', [
            'ma_nhan_vien' => $this->tech->ma_nhan_vien,
            'ma_ca_lam_viec' => 1,
            'ngay_lam_viec' => '2026-08-30',
            'gio_bat_dau' => '08:00',
            'gio_ket_thuc' => '12:00',
            'trang_thai' => 'working',
        ]);
        $this->setSepayConfig();
    }

    private function setSepayConfig(array $overrides = []): void
    {
        $this->setTestConfig([
            'sepay' => array_merge([
                'bank_code' => 'MBBank',
                'account_number' => '0123456789',
                'account_name' => 'SPA FINSPA',
                'webhook_api_key' => 'sepay-test-secret-key-2026',
                'code_prefix' => 'FINSPA',
                'expire_minutes' => 15,
            ], $overrides),
        ]);
    }

    private function completedVisit(int $serviceId = 1, array $changes = []): int
    {
        $service = Domain::row('dich_vu', 'ma_dich_vu', $serviceId);
        $start = Domain::local('2026-08-30 09:00');

        return Domain::insert('lich_hen', array_replace([
            'ma_tra_cuu' => Domain::bookingCode(),
            'ma_khach_hang' => $this->customer,
            'ma_dich_vu' => $serviceId,
            'ma_nv_tiep_nhan' => $this->manager->ma_nhan_vien,
            'nguon' => 'tai_quay',
            'trang_thai' => 'completed',
            'cach_thanh_toan' => 'tien',
            'ma_lich_lam_viec' => $this->shift,
            'den_at' => Domain::stamp($start),
            'bat_dau_at' => Domain::stamp($start),
            'ket_thuc_giu_cho_at' => Domain::stamp($start->addMinutes($service->thoi_luong_phut + 15)),
            'bat_dau_thuc_te_at' => Domain::stamp($start),
            'hoan_thanh_at' => Domain::stamp($start->addMinutes($service->thoi_luong_phut)),
            'thoi_luong_phut' => $service->thoi_luong_phut,
            'khoang_cach_ngay' => $service->khoang_cach_ngay,
        ], $changes));
    }

    private function postWebhook(array $payload, array $headers = ['Authorization: Apikey sepay-test-secret-key-2026']): \Tests\TestResponse
    {
        $prevOmit = $this->omitCsrf;
        $this->omitCsrf = true;
        try {
            return $this->postJson('/webhook/sepay', $payload, $headers);
        } finally {
            $this->omitCsrf = $prevOmit;
        }
    }

    public function test_vietqr_create_reuses_valid_session_and_rejects_invalid_states(): void
    {
        $checkout = Services::checkout();
        $this->completedVisit(1);
        $invoiceId = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $revision = $checkout->revision($invoiceId);

        // Auth, role & CSRF enforcement
        $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $revision])->assertUnauthorized();
        $this->getJson('/admin/hoa-don/'.$invoiceId.'/vietqr-status')->assertUnauthorized();

        $this->actingAs($this->tech);
        $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $revision])->assertForbidden();
        $this->getJson('/admin/hoa-don/'.$invoiceId.'/vietqr-status')->assertForbidden();

        $this->actingAs($this->receptionist);
        $this->omitCsrf = true;
        $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $revision])->assertStatus(419);
        $this->omitCsrf = false;

        // Invoice HTML never leaks secret API key and renders VietQR controls
        $page = $this->get('/admin/hoa-don/'.$invoiceId)->assertOk()
            ->assertSee('data-invoice-vietqr')
            ->assertSee('Tạo mã VietQR')
            ->assertSee('Đã thanh toán thành công')
            ->assertDontSee('sepay-test-secret-key-2026');

        // Create VietQR session
        $created = $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $revision])
            ->assertOk()
            ->assertDontSee('sepay-test-secret-key-2026');
        $data = $created->json('data');
        $this->assertFalse($data['reused']);
        $this->assertSame('MBBank', $data['bank_code']);
        $this->assertSame('0123456789', $data['account_number']);
        $this->assertSame('SPA FINSPA', $data['account_name']);
        $this->assertSame('200000', $data['so_tien']);
        $this->assertMatchesRegularExpression('/^FINSPAHD'.$invoiceId.'[2-9A-Z]{6}$/', $data['ma_tham_chieu']);
        $this->assertStringContainsString('https://qr.sepay.vn/img?', $data['qr_url']);
        $this->assertStringContainsString('des='.$data['ma_tham_chieu'], $data['qr_url']);

        // Reuse active pending session when amount & revision match
        $reused = $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $revision])->assertOk();
        $this->assertTrue($reused->json('data.reused'));
        $this->assertSame($data['ma_tham_chieu'], $reused->json('data.ma_tham_chieu'));
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM yeu_cau_vietqr WHERE ma_hoa_don=?', [$invoiceId]));

        // Status endpoint reports pending
        $this->getJson('/admin/hoa-don/'.$invoiceId.'/vietqr-status')
            ->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.ma_tham_chieu', $data['ma_tham_chieu']);

        // Unconfigured SePay rejects QR creation and renders fallback notice
        $this->setSepayConfig(['bank_code' => '', 'account_number' => '']);
        $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $revision])->assertStatus(422);
        $this->get('/admin/hoa-don/'.$invoiceId)->assertOk()->assertSee('Chưa cấu hình tài khoản ngân hàng SePay');
        $this->setSepayConfig();

        // Zero-amount draft invoice is rejected
        $zeroVisit = $this->completedVisit(2, ['trang_thai' => 'cancelled', 'phi_dung_dich_vu' => 0, 'ma_nv_duyet_phi' => $this->manager->ma_nhan_vien, 'hoan_thanh_at' => null]);
        $zeroInvoice = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($zeroInvoice, 'dich_vu', $zeroVisit, 1, $this->manager);
        $this->postJson('/admin/hoa-don/'.$zeroInvoice.'/vietqr', ['revision' => $checkout->revision($zeroInvoice)])->assertStatus(422);

        // Paid invoice cannot create new VietQR
        $checkout->pay($invoiceId, 'tien_mat', uuid(), true, $this->manager, $revision);
        $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr')->assertStatus(409);
        $this->assertSame('cancelled', DB::scalar('SELECT trang_thai FROM yeu_cau_vietqr WHERE ma_tham_chieu=?', [$data['ma_tham_chieu']]));
        $this->getJson('/admin/hoa-don/'.$invoiceId.'/vietqr-status')
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.phuong_thuc', 'tien_mat')
            ->assertJsonPath('data.via_vietqr', false);
    }

    public function test_sepay_webhook_pays_invoice_deducts_stock_issues_card_and_is_idempotent(): void
    {
        $this->completedVisit(1);
        $checkout = Services::checkout();
        $invoiceId = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $checkout->addProducts($invoiceId, [1 => 2], $this->manager);
        $checkout->addLine($invoiceId, 'mua_the', 1, 1, $this->manager);

        $invoice = Domain::row('hoa_don', 'ma_hoa_don', $invoiceId);
        $expectedAmount = (int) $invoice->tong_thanh_toan;
        $stockBefore = (int) DB::scalar('SELECT ton_kho FROM san_pham WHERE ma_san_pham=1');

        $this->actingAs($this->receptionist);
        $qr = $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', [
            'revision' => $checkout->revision($invoiceId),
        ])->assertOk()->json('data');

        $ref = $qr['ma_tham_chieu'];

        // Ignore outgoing transfers, wrong receiving account, and unrelated content safely with HTTP 200
        $this->postWebhook([
            'id' => 90001,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-08-31 08:05:00',
            'accountNumber' => '0123456789',
            'content' => 'Chuyen tien '.$ref,
            'transferType' => 'out',
            'transferAmount' => $expectedAmount,
            'referenceCode' => 'FT-OUT',
            'code' => $ref,
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('ignored', 'transfer_type');

        $this->postWebhook([
            'id' => 90002,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-08-31 08:05:00',
            'accountNumber' => '9999999999',
            'content' => 'Chuyen tien '.$ref,
            'transferType' => 'in',
            'transferAmount' => $expectedAmount,
            'referenceCode' => 'FT-ACC',
            'code' => $ref,
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('ignored', 'account_mismatch');

        $this->postWebhook([
            'id' => 90003,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-08-31 08:05:00',
            'accountNumber' => '0123456789',
            'content' => 'Khach chuyen khoan khong co ma hoa don',
            'transferType' => 'in',
            'transferAmount' => $expectedAmount,
            'referenceCode' => 'FT-NOREF',
            'code' => null,
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('ignored', 'reference_not_found');

        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $invoiceId)->trang_thai);

        // Valid SePay Webhook settles invoice, deducts stock, issues card, and records thanh_toan
        $this->postWebhook([
            'id' => 91001,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-08-31 08:06:00',
            'accountNumber' => '0123456789',
            'content' => 'NGUYEN VAN A CK '.$ref.' THANH TOAN',
            'transferType' => 'in',
            'transferAmount' => $expectedAmount,
            'referenceCode' => 'FT26243001',
            'code' => $ref,
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('status', 'paid');

        $settledInvoice = Domain::row('hoa_don', 'ma_hoa_don', $invoiceId);
        $this->assertSame('paid', $settledInvoice->trang_thai);
        $this->assertNotNull($settledInvoice->thanh_toan_at);

        $payment = DB::one('SELECT * FROM thanh_toan WHERE ma_hoa_don=?', [$invoiceId]);
        $this->assertNotNull($payment);
        $this->assertSame('chuyen_khoan', $payment->phuong_thuc);
        $this->assertSame((string) $expectedAmount, (string) $payment->so_tien);
        $this->assertSame((int) $this->receptionist->ma_nhan_vien, (int) $payment->ma_nv_thu);

        $this->assertSame($stockBefore - 2, (int) DB::scalar('SELECT ton_kho FROM san_pham WHERE ma_san_pham=1'));
        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM the_lieu_trinh WHERE ma_khach_hang=?', [$this->customer]));

        $sessionRow = DB::one('SELECT * FROM yeu_cau_vietqr WHERE ma_tham_chieu=?', [$ref]);
        $this->assertSame('paid', $sessionRow->trang_thai);
        $this->assertSame('91001', $sessionRow->sepay_tx_id);
        $this->assertSame('FT26243001', $sessionRow->sepay_reference_code);
        $this->assertSame((string) $expectedAmount, (string) $sessionRow->so_tien_thuc_nhan);

        // Status endpoint returns paid metadata for real-time cashier modal
        $this->getJson('/admin/hoa-don/'.$invoiceId.'/vietqr-status')
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.so_hoa_don', $settledInvoice->so_hoa_don)
            ->assertJsonPath('data.so_tien', (string) $expectedAmount)
            ->assertJsonPath('data.phuong_thuc', 'chuyen_khoan')
            ->assertJsonPath('data.via_vietqr', true);

        // Duplicate webhook with same sepay_tx_id is idempotent
        $this->postWebhook([
            'id' => 91001,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-08-31 08:06:00',
            'accountNumber' => '0123456789',
            'content' => 'NGUYEN VAN A CK '.$ref,
            'transferType' => 'in',
            'transferAmount' => $expectedAmount,
            'referenceCode' => 'FT26243001',
            'code' => $ref,
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('duplicate', true);

        // Replay with different tx_id when invoice already paid is also idempotent
        $this->postWebhook([
            'id' => 91002,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-08-31 08:06:10',
            'accountNumber' => '0123456789',
            'content' => $ref,
            'transferType' => 'in',
            'transferAmount' => $expectedAmount,
            'referenceCode' => 'FT26243002',
            'code' => $ref,
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('already_paid', true);

        $this->assertSame(1, (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?', [$invoiceId]));
        $this->assertSame($stockBefore - 2, (int) DB::scalar('SELECT ton_kho FROM san_pham WHERE ma_san_pham=1'));
    }

    public function test_sepay_webhook_rejects_missing_wrong_or_unconfigured_api_key(): void
    {
        $this->completedVisit(1);
        $invoiceId = Services::checkout()->draftWithUsedServices($this->customer, $this->manager);
        $this->actingAs($this->manager);
        $qr = $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', [
            'revision' => Services::checkout()->revision($invoiceId),
        ])->assertOk()->json('data');

        $payload = [
            'id' => 92001,
            'gateway' => 'MBBank',
            'accountNumber' => '0123456789',
            'content' => $qr['ma_tham_chieu'],
            'transferType' => 'in',
            'transferAmount' => 200000,
            'code' => $qr['ma_tham_chieu'],
        ];

        $this->postWebhook($payload, [])->assertUnauthorized()->assertJsonPath('success', false);
        $this->postWebhook($payload, ['Authorization: Bearer sepay-test-secret-key-2026'])->assertUnauthorized()->assertJsonPath('success', false);
        $this->postWebhook($payload, ['Authorization: Apikey wrong-key'])->assertUnauthorized()->assertJsonPath('success', false);

        $this->setSepayConfig(['webhook_api_key' => '']);
        $this->postWebhook($payload, ['Authorization: Apikey anything'])->assertForbidden()->assertJsonPath('success', false);

        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $invoiceId)->trang_thai);
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?', [$invoiceId]));
    }

    public function test_sepay_webhook_marks_mismatch_on_wrong_amount_changed_revision_or_expired_session(): void
    {
        $this->completedVisit(1);
        $checkout = Services::checkout();
        $this->actingAs($this->manager);

        // 1. Wrong transfer amount
        $inv1 = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $qr1 = $this->postJson('/admin/hoa-don/'.$inv1.'/vietqr', ['revision' => $checkout->revision($inv1)])->assertOk()->json('data');
        $this->postWebhook([
            'id' => 93001,
            'gateway' => 'MBBank',
            'accountNumber' => '0123456789',
            'content' => $qr1['ma_tham_chieu'],
            'transferType' => 'in',
            'transferAmount' => 150000,
            'referenceCode' => 'FT-SHORT',
            'code' => $qr1['ma_tham_chieu'],
        ])->assertOk()->assertJsonPath('status', 'mismatch')->assertJsonPath('reason', 'amount_mismatch');

        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $inv1)->trang_thai);
        $this->getJson('/admin/hoa-don/'.$inv1.'/vietqr-status')
            ->assertOk()
            ->assertJsonPath('data.status', 'mismatch')
            ->assertJsonPath('data.so_tien_thuc_nhan', '150000');
        $this->assertSame(1, (int) DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='invoice.vietqr.mismatch'"));

        // Second mismatching webhook on same reference must preserve first sepay_tx_id & amount
        $this->postWebhook([
            'id' => 93009,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-08-31 08:07:00',
            'accountNumber' => '0123456789',
            'content' => $qr1['ma_tham_chieu'],
            'transferType' => 'in',
            'transferAmount' => 200000,
            'referenceCode' => 'FT-RETRY2',
            'code' => $qr1['ma_tham_chieu'],
        ])->assertOk()->assertJsonPath('status', 'mismatch')->assertJsonPath('reason', 'session_status_mismatch');

        $mismatchRow = DB::one('SELECT * FROM yeu_cau_vietqr WHERE ma_tham_chieu=?', [$qr1['ma_tham_chieu']]);
        $this->assertSame('93001', $mismatchRow->sepay_tx_id);
        $this->assertSame('150000', (string) $mismatchRow->so_tien_thuc_nhan);

        // Replaying the first mismatching webhook must still be recognized as duplicate
        $this->postWebhook([
            'id' => 93001,
            'gateway' => 'MBBank',
            'transactionDate' => '2026-08-31 08:06:00',
            'accountNumber' => '0123456789',
            'content' => $qr1['ma_tham_chieu'],
            'transferType' => 'in',
            'transferAmount' => 150000,
            'referenceCode' => 'FT-SHORT',
            'code' => $qr1['ma_tham_chieu'],
        ])->assertOk()->assertJsonPath('success', true)->assertJsonPath('duplicate', true);

        // 2. Expired session cannot auto-settle
        $inv2 = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($inv2, 'mua_the', 1, 1, $this->manager);
        $qr2 = $this->postJson('/admin/hoa-don/'.$inv2.'/vietqr', ['revision' => $checkout->revision($inv2)])->assertOk()->json('data');
        Time::setTestNow(Time::now()->addMinutes(16));
        $this->getJson('/admin/hoa-don/'.$inv2.'/vietqr-status')->assertOk()->assertJsonPath('data.status', 'expired');

        $this->postWebhook([
            'id' => 93002,
            'gateway' => 'MBBank',
            'accountNumber' => '0123456789',
            'content' => $qr2['ma_tham_chieu'],
            'transferType' => 'in',
            'transferAmount' => (int) Domain::row('hoa_don', 'ma_hoa_don', $inv2)->tong_thanh_toan,
            'referenceCode' => 'FT-EXP',
            'code' => $qr2['ma_tham_chieu'],
        ])->assertOk()->assertJsonPath('status', 'mismatch')->assertJsonPath('reason', 'session_expired');
        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $inv2)->trang_thai);

        // 3. Newly completed service invalidates revision when webhook arrives
        $inv3 = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($inv3, 'mua_the', 1, 1, $this->manager);
        $qr3 = $this->postJson('/admin/hoa-don/'.$inv3.'/vietqr', ['revision' => $checkout->revision($inv3)])->assertOk()->json('data');
        $this->completedVisit(2);

        $this->postWebhook([
            'id' => 93003,
            'gateway' => 'MBBank',
            'accountNumber' => '0123456789',
            'content' => $qr3['ma_tham_chieu'],
            'transferType' => 'in',
            'transferAmount' => (int) Domain::row('hoa_don', 'ma_hoa_don', $inv3)->tong_thanh_toan,
            'referenceCode' => 'FT-LATESVC',
            'code' => $qr3['ma_tham_chieu'],
        ])->assertOk()->assertJsonPath('status', 'mismatch')->assertJsonPath('reason', 'new_used_services_pending');
        $this->assertSame('draft', Domain::row('hoa_don', 'ma_hoa_don', $inv3)->trang_thai);
    }

    public function test_invoice_mutations_and_manual_pay_cancel_pending_vietqr_sessions(): void
    {
        $this->completedVisit(1);
        $checkout = Services::checkout();
        $invoiceId = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $this->actingAs($this->manager);

        $qr1 = $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $checkout->revision($invoiceId)])->assertOk()->json('data');
        $lineId = $checkout->addLine($invoiceId, 'mua_the', 1, 1, $this->manager);
        $this->assertSame('cancelled', DB::scalar('SELECT trang_thai FROM yeu_cau_vietqr WHERE ma_tham_chieu=?', [$qr1['ma_tham_chieu']]));

        $qr2 = $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $checkout->revision($invoiceId)])->assertOk()->json('data');
        $checkout->removeLine($invoiceId, $lineId, $this->manager);
        $this->assertSame('cancelled', DB::scalar('SELECT trang_thai FROM yeu_cau_vietqr WHERE ma_tham_chieu=?', [$qr2['ma_tham_chieu']]));

        $qr3 = $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $checkout->revision($invoiceId)])->assertOk()->json('data');
        $promo = Domain::insert('khuyen_mai', ['ma_ap_dung' => 'QR10', 'ten' => 'Giảm QR', 'phan_tram_giam' => 10, 'bat_dau_at' => '2026-08-01 00:00:00', 'ket_thuc_at' => '2026-10-01 00:00:00', 'dang_ap_dung' => 1]);
        $checkout->refresh($invoiceId, $this->manager, $promo);
        $this->assertSame('cancelled', DB::scalar('SELECT trang_thai FROM yeu_cau_vietqr WHERE ma_tham_chieu=?', [$qr3['ma_tham_chieu']]));

        // Stale revision when creating QR after a newly completed visit returns 409
        $staleRev = $checkout->revision($invoiceId);
        $this->completedVisit(2);
        $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $staleRev])
            ->assertStatus(409)
            ->assertJsonPath('data.stale', true);

        // Delete draft cleanly deletes child VietQR records
        $this->postJson('/admin/hoa-don/'.$invoiceId.'/vietqr', ['revision' => $checkout->revision($invoiceId)])->assertOk();
        $checkout->deleteDraft($invoiceId, $this->manager);
        $this->assertSame(0, (int) DB::scalar('SELECT COUNT(*) FROM yeu_cau_vietqr WHERE ma_hoa_don=?', [$invoiceId]));
    }
}
