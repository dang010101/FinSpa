<?php

namespace Tests\Feature;

use App\Controllers\Services;
use App\Services\SeedService;
use App\Services\Spa\Domain;
use App\Support\{Database as DB, Time};
use Tests\TestCase;

class SepaySettingsTest extends TestCase
{
    private object $manager;
    private object $receptionist;
    private object $accountant;
    private object $tech;
    private int $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Time::setTestNow(Domain::local('2026-08-31 08:00'));
        (new SeedService())->run('TestPassword123!');
        DB::execute('UPDATE nhan_vien SET buoc_doi_mat_khau = 0');

        $this->manager = DB::one("SELECT * FROM nhan_vien WHERE vai_tro = 'quan_ly' LIMIT 1");
        $this->receptionist = DB::one("SELECT * FROM nhan_vien WHERE vai_tro = 'le_tan' LIMIT 1");
        $this->tech = DB::one("SELECT * FROM nhan_vien WHERE vai_tro = 'ky_thuat' LIMIT 1");

        $accId = Domain::insert('nhan_vien', [
            'ho_ten' => 'Kế toán kiểm thử',
            'so_dien_thoai' => '0900000099',
            'email' => 'kt_test@spa.local',
            'ten_dang_nhap' => 'kto_test',
            'mat_khau' => password_hash('TestPassword123!', PASSWORD_BCRYPT),
            'vai_tro' => 'ke_toan',
            'trang_thai' => 'active',
            'buoc_doi_mat_khau' => 0,
        ]);
        $this->accountant = Domain::row('nhan_vien', 'ma_nhan_vien', $accId);
        $this->customer = Domain::customer('Khách SePay Settings', '0981113344')->ma_khach_hang;
    }

    public function test_sepay_settings_enforces_manager_role_sidebar_visibility_and_csrf(): void
    {
        $this->setTestConfig(['sepay' => []]);
        $checkout = Services::checkout();
        $invoiceId = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($invoiceId, 'mua_the', 1, 1, $this->manager);

        // Unauthenticated requests are blocked
        $this->get('/admin/cau-hinh-sepay')->assertRedirect('/dang-nhap');
        $this->getJson('/admin/cau-hinh-sepay')->assertUnauthorized();
        $this->postJson('/admin/cau-hinh-sepay', [])->assertUnauthorized();

        // Non-manager roles cannot access settings, see sidebar link, or see invoice shortcut
        foreach ([$this->receptionist, $this->accountant, $this->tech] as $nonManager) {
            $this->actingAs($nonManager);
            $this->get('/admin')
                ->assertOk()
                ->assertDontSee('Thanh toán VietQR')
                ->assertDontSee('/admin/cau-hinh-sepay');

            $this->get('/admin/cau-hinh-sepay')->assertForbidden();
            $this->getJson('/admin/cau-hinh-sepay')->assertForbidden();
            $this->postJson('/admin/cau-hinh-sepay', [
                'bank_code' => 'MBBank',
                'account_number' => '0123456789',
                'code_prefix' => 'FINSPA',
                'expire_minutes' => 15,
            ])->assertForbidden();

            if (in_array($nonManager->vai_tro, ['le_tan', 'ke_toan'], true)) {
                $this->get('/admin/hoa-don/' . $invoiceId)
                    ->assertOk()
                    ->assertSee('Chưa cấu hình tài khoản ngân hàng SePay')
                    ->assertDontSee('/admin/cau-hinh-sepay');
            }
        }

        // Manager sees sidebar menu, invoice shortcut (without forbidden draft words), and CSRF is enforced
        $this->actingAs($this->manager);
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Thanh toán VietQR')
            ->assertSee('/admin/cau-hinh-sepay');

        $this->get('/admin/hoa-don/' . $invoiceId)
            ->assertOk()
            ->assertSee('Chưa cấu hình tài khoản ngân hàng SePay')
            ->assertSee('/admin/cau-hinh-sepay')
            ->assertSee('Cấu hình thanh toán VietQR')
            ->assertDontSee('nháp')
            ->assertDontSee('Nháp');

        $this->get('/admin/cau-hinh-sepay')
            ->assertOk()
            ->assertDontSee('src=""')
            ->assertSee('name="bank_code"')
            ->assertSee('name="account_number"')
            ->assertSee('name="account_name"')
            ->assertSee('name="code_prefix"')
            ->assertSee('name="expire_minutes"')
            ->assertSee('name="webhook_api_key"');

        $this->omitCsrf = true;
        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'MBBank',
            'account_number' => '0123456789',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 15,
        ])->assertStatus(419);
        $this->omitCsrf = false;
    }

    public function test_sepay_settings_save_audit_secret_redaction_and_validation(): void
    {
        $this->setTestConfig(['sepay' => []]);
        $this->actingAs($this->manager);

        $secret1 = 'my-secret-webhook-key-2026-abcdef';
        $saveRes = $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'MBBank',
            'account_number' => '0123 - 456 789',
            'account_name' => 'SPA SEN HA NOI',
            'code_prefix' => 'đẹp12',
            'expire_minutes' => '25',
            'webhook_api_key' => $secret1,
        ])->assertOk()->assertDontSee($secret1);

        $this->assertTrue($saveRes->json('data.has_webhook_api_key'));
        $this->assertSame('db', $saveRes->json('data.account_source'));
        $this->assertSame('db', $saveRes->json('data.webhook_key_source'));

        $row = DB::one('SELECT * FROM cau_hinh_sepay WHERE id = 1');
        $this->assertNotNull($row);
        $this->assertSame('MBBank', $row->bank_code);
        $this->assertSame('0123456789', $row->account_number);
        $this->assertSame('SPA SEN HA NOI', $row->account_name);
        $this->assertSame('DEP12', $row->code_prefix);
        $this->assertSame(25, (int) $row->expire_minutes);
        $this->assertSame($secret1, $row->webhook_api_key);
        $this->assertSame((int) $this->manager->ma_nhan_vien, (int) $row->ma_nv_cap_nhat);

        // Audit log records boolean flag only and never leaks webhook_api_key
        $audit = DB::one("SELECT * FROM nhat_ky_hoat_dong WHERE hanh_dong = 'sepay_settings.update' AND doi_tuong = 'cau_hinh_sepay' AND ma_doi_tuong = 1 ORDER BY ma_nhat_ky DESC LIMIT 1");
        $this->assertNotNull($audit);
        $this->assertStringNotContainsString($secret1, (string) $audit->sau);
        $auditAfter = json_decode((string) $audit->sau, true, 512, JSON_THROW_ON_ERROR);
        $this->assertTrue($auditAfter['has_webhook_api_key'] ?? false);
        $this->assertFalse(array_key_exists('webhook_api_key', $auditAfter));

        // HTML and JSON GET never leak webhook_api_key
        $this->get('/admin/cau-hinh-sepay')
            ->assertOk()
            ->assertSee('Đã cấu hình API Key')
            ->assertSee('Đang dùng từ trang quản trị')
            ->assertDontSee($secret1);
        $this->getJson('/admin/cau-hinh-sepay')
            ->assertOk()
            ->assertJsonPath('data.has_webhook_api_key', true)
            ->assertDontSee($secret1);

        // Leaving webhook_api_key empty preserves existing DB key
        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'ACB',
            'account_number' => '88889999',
            'account_name' => 'CONG TY SPA SEN',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 30,
            'webhook_api_key' => '',
        ])->assertOk()->assertDontSee($secret1);

        $afterBlankKey = DB::one('SELECT * FROM cau_hinh_sepay WHERE id = 1');
        $this->assertSame('ACB', $afterBlankKey->bank_code);
        $this->assertSame('88889999', $afterBlankKey->account_number);
        $this->assertSame($secret1, $afterBlankKey->webhook_api_key);

        // Providing a new key rotates it
        $secret2 = 'rotated-secret-webhook-key-2026-xyz';
        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'ACB',
            'account_number' => '88889999',
            'account_name' => 'CONG TY SPA SEN',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 30,
            'webhook_api_key' => $secret2,
        ])->assertOk()->assertDontSee($secret2);
        $this->assertSame($secret2, DB::scalar('SELECT webhook_api_key FROM cau_hinh_sepay WHERE id = 1'));

        // Validation errors (422)
        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => '',
            'account_number' => '88889999',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 15,
        ])->assertUnprocessable()->assertJsonValidationErrors('bank_code');

        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'ACB',
            'account_number' => '',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 15,
        ])->assertUnprocessable()->assertJsonValidationErrors('account_number');

        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'MB@Bank',
            'account_number' => '123',
            'code_prefix' => 'A',
            'expire_minutes' => 121,
            'webhook_api_key' => 'too-short',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('bank_code')
            ->assertJsonValidationErrors('account_number')
            ->assertJsonValidationErrors('code_prefix')
            ->assertJsonValidationErrors('expire_minutes')
            ->assertJsonValidationErrors('webhook_api_key');

        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'ACB',
            'account_number' => '88889999',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 15,
            'webhook_api_key' => ' leading-space-secret-123456',
        ])->assertUnprocessable()->assertJsonValidationErrors('webhook_api_key');

        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'ACB',
            'account_number' => '88889999',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 15,
            'webhook_api_key' => 'valid-secret-key-1234567890',
            'xoa_webhook_api_key' => '1',
        ])->assertUnprocessable()->assertJsonValidationErrors('webhook_api_key');

        // Form POST error redirects back to /admin/cau-hinh-sepay and never flashes webhook_api_key into HTML
        $leakedCandidate = ' form-secret-should-not-flash-1234 ';
        $this->post('/admin/cau-hinh-sepay', [
            'bank_code' => 'ACB',
            'account_number' => '88889999',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 15,
            'webhook_api_key' => $leakedCandidate,
        ])->assertRedirect('/admin/cau-hinh-sepay');

        $this->get('/admin/cau-hinh-sepay')
            ->assertOk()
            ->assertSee('Webhook API Key không được chứa khoảng trắng ở đầu hoặc cuối.')
            ->assertDontSee(trim($leakedCandidate));

        // Clearing DB webhook API key works when checkbox is checked
        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'ACB',
            'account_number' => '88889999',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 15,
            'webhook_api_key' => '',
            'xoa_webhook_api_key' => '1',
        ])->assertOk()->assertJsonPath('data.has_db_webhook_api_key', false);

        $this->assertNull(DB::scalar('SELECT webhook_api_key FROM cau_hinh_sepay WHERE id = 1'));
    }

    public function test_sepay_settings_end_to_end_without_local_config_creates_qr_and_settles_webhook(): void
    {
        // Simulate empty config/local.php sepay block
        $this->setTestConfig(['sepay' => []]);

        $techShift = Domain::insert('lich_lam_viec', [
            'ma_nhan_vien' => $this->tech->ma_nhan_vien,
            'ma_ca_lam_viec' => 1,
            'ngay_lam_viec' => '2026-08-30',
            'gio_bat_dau' => '08:00',
            'gio_ket_thuc' => '12:00',
            'trang_thai' => 'working',
        ]);
        $service = Domain::row('dich_vu', 'ma_dich_vu', 1);
        $start = Domain::local('2026-08-30 09:00');
        Domain::insert('lich_hen', [
            'ma_tra_cuu' => Domain::bookingCode(),
            'ma_khach_hang' => $this->customer,
            'ma_dich_vu' => 1,
            'ma_nv_tiep_nhan' => $this->manager->ma_nhan_vien,
            'nguon' => 'tai_quay',
            'trang_thai' => 'completed',
            'cach_thanh_toan' => 'tien',
            'ma_lich_lam_viec' => $techShift,
            'den_at' => Domain::stamp($start),
            'bat_dau_at' => Domain::stamp($start),
            'ket_thuc_giu_cho_at' => Domain::stamp($start->addMinutes($service->thoi_luong_phut + 15)),
            'bat_dau_thuc_te_at' => Domain::stamp($start),
            'hoan_thanh_at' => Domain::stamp($start->addMinutes($service->thoi_luong_phut)),
            'thoi_luong_phut' => $service->thoi_luong_phut,
            'khoang_cach_ngay' => $service->khoang_cach_ngay,
        ]);

        $checkout = Services::checkout();
        $invoiceId = $checkout->draftWithUsedServices($this->customer, $this->manager);
        $revision = $checkout->revision($invoiceId);

        $this->actingAs($this->manager);

        // Creating VietQR fails before DB settings exist
        $this->postJson('/admin/hoa-don/' . $invoiceId . '/vietqr', ['revision' => $revision])->assertStatus(422);

        // Configure directly via web admin page
        $dbSecret = 'db-only-sepay-secret-key-2026';
        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'VCB',
            'account_number' => '9988776655',
            'account_name' => 'SPA SEN',
            'code_prefix' => 'SPASEN',
            'expire_minutes' => 20,
            'webhook_api_key' => $dbSecret,
        ])->assertOk();

        // Now creating VietQR succeeds using DB settings
        $qr = $this->postJson('/admin/hoa-don/' . $invoiceId . '/vietqr', ['revision' => $revision])
            ->assertOk()
            ->assertDontSee($dbSecret)
            ->json('data');

        $this->assertSame('VCB', $qr['bank_code']);
        $this->assertSame('9988776655', $qr['account_number']);
        $this->assertSame('SPA SEN', $qr['account_name']);
        $this->assertMatchesRegularExpression('/^SPASENHD' . $invoiceId . '[2-9A-Z]{6}$/', $qr['ma_tham_chieu']);

        $webhookPayload = [
            'id' => 991001,
            'gateway' => 'VCB',
            'transactionDate' => '2026-08-31 08:10:00',
            'accountNumber' => '9988776655',
            'content' => 'KHACH CK ' . $qr['ma_tham_chieu'],
            'transferType' => 'in',
            'transferAmount' => 200000,
            'referenceCode' => 'FT-DB-1',
            'code' => $qr['ma_tham_chieu'],
        ];

        $prevOmit = $this->omitCsrf;
        $this->omitCsrf = true;
        try {
            $this->postJson('/webhook/sepay', $webhookPayload, ['Authorization: Apikey wrong-secret'])->assertUnauthorized();

            $this->postJson('/webhook/sepay', $webhookPayload, ['Authorization: Apikey ' . $dbSecret])
                ->assertOk()
                ->assertJsonPath('success', true)
                ->assertJsonPath('status', 'paid');
        } finally {
            $this->omitCsrf = $prevOmit;
        }

        $this->assertSame('paid', Domain::row('hoa_don', 'ma_hoa_don', $invoiceId)->trang_thai);
        $payment = DB::one('SELECT * FROM thanh_toan WHERE ma_hoa_don = ?', [$invoiceId]);
        $this->assertNotNull($payment);
        $this->assertSame('chuyen_khoan', $payment->phuong_thuc);
        $this->assertSame('200000', (string) $payment->so_tien);
    }

    public function test_sepay_settings_account_or_prefix_change_cancels_pending_vietqr_sessions(): void
    {
        $this->setTestConfig(['sepay' => []]);
        $this->actingAs($this->manager);

        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'MBBank',
            'account_number' => '0123456789',
            'account_name' => 'SPA FINSPA',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 15,
            'webhook_api_key' => 'secret-rotate-prefix-test-2026',
        ])->assertOk();

        $checkout = Services::checkout();
        $invoiceId = $checkout->draft($this->customer, $this->manager);
        $checkout->addLine($invoiceId, 'mua_the', 1, 1, $this->manager);
        $revision = $checkout->revision($invoiceId);

        $qr1 = $this->postJson('/admin/hoa-don/' . $invoiceId . '/vietqr', ['revision' => $revision])
            ->assertOk()
            ->json('data');
        $this->assertStringStartsWith('FINSPAHD' . $invoiceId, $qr1['ma_tham_chieu']);

        // Updating only expire_minutes keeps the active pending session
        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'MBBank',
            'account_number' => '0123456789',
            'account_name' => 'SPA FINSPA',
            'code_prefix' => 'FINSPA',
            'expire_minutes' => 20,
        ])->assertOk();
        $this->assertSame('pending', DB::scalar('SELECT trang_thai FROM yeu_cau_vietqr WHERE ma_tham_chieu = ?', [$qr1['ma_tham_chieu']]));

        // Changing code_prefix (or bank_code / account_number) cancels active pending sessions
        $this->postJson('/admin/cau-hinh-sepay', [
            'bank_code' => 'VCB',
            'account_number' => '0123456789',
            'account_name' => 'SPA FINSPA',
            'code_prefix' => 'SPANEW',
            'expire_minutes' => 20,
        ])->assertOk();

        $this->assertSame('cancelled', DB::scalar('SELECT trang_thai FROM yeu_cau_vietqr WHERE ma_tham_chieu = ?', [$qr1['ma_tham_chieu']]));
        $this->getJson('/admin/hoa-don/' . $invoiceId . '/vietqr-status')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $qr2 = $this->postJson('/admin/hoa-don/' . $invoiceId . '/vietqr', ['revision' => $revision])
            ->assertOk()
            ->json('data');
        $this->assertFalse($qr2['reused']);
        $this->assertSame('VCB', $qr2['bank_code']);
        $this->assertStringStartsWith('SPANEWHD' . $invoiceId, $qr2['ma_tham_chieu']);
    }
}
