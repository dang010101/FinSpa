<?php

namespace Tests\Feature;

use App\Services\SeedService;
use App\Services\Spa\{CatalogService, Domain};
use App\Support\{Database as DB, Time};
use Tests\{TestCase, UploadedFile};

class PromotionPopupTest extends TestCase
{
    private function manager(): object
    {
        (new SeedService())->run('TestPassword123!');
        $u = DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ql'");
        Domain::update('nhan_vien', 'ma_nhan_vien', $u->ma_nhan_vien, ['buoc_doi_mat_khau' => 0]);

        return Domain::row('nhan_vien', 'ma_nhan_vien', $u->ma_nhan_vien);
    }

    private function makeUpload(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'stu-promo-img-');
        file_put_contents($path, $contents);
        $this->beforeApplicationDestroyed(static function () use ($path) {
            if (is_file($path)) {
                unlink($path);
            }
        });

        return new UploadedFile($path, $name, null, UPLOAD_ERR_OK, true);
    }

    public function test_public_booking_removes_promo_code_field_and_ignores_submitted_code(): void
    {
        Time::setTestNow(Time::parse('2026-08-31 01:00:00', 'UTC'));
        $manager = $this->manager();
        $tech = (int) DB::scalar("SELECT ma_nhan_vien FROM nhan_vien WHERE ten_dang_nhap='ktv1'");
        (new CatalogService())->save('lich-lam-viec', null, [
            'ma_nhan_vien' => $tech,
            'ma_ca_lam_viec' => 1,
            'ngay_lam_viec' => '2026-08-31',
            'trang_thai' => 'working',
        ], $manager);
        Domain::insert('khuyen_mai', [
            'ma_ap_dung' => 'KM01',
            'ten' => 'Ưu đãi mùa thu',
            'phan_tram_giam' => 20,
            'bat_dau_at' => '2026-08-01 00:00:00',
            'ket_thuc_at' => '2026-09-30 23:59:59',
            'dang_ap_dung' => 1,
        ]);

        $this->get('/dat-lich')
            ->assertOk()
            ->assertDontSee('name="ma_ap_dung"')
            ->assertDontSee('Mã khuyến mãi');

        $created = $this->postJson('/dat-lich', [
            'ho_ten' => 'Khách không nhập mã',
            'so_dien_thoai' => '0981234588',
            'ma_dich_vu' => 1,
            'bat_dau_at' => '2026-08-31 10:00',
            'ma_ap_dung' => 'KM01',
        ])->assertCreated();

        $booking = DB::one('SELECT * FROM lich_hen WHERE ma_tra_cuu = ?', [$created->json('data.ma_tra_cuu')]);
        $this->assertNotNull($booking);
        $this->assertNull($booking->ma_khuyen_mai_de_xuat);
    }

    public function test_admin_promotion_auto_generates_km_codes_and_hides_input_on_create(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);

        $this->get('/admin/khuyen-mai/tao')
            ->assertOk()
            ->assertDontSee('name="ma_ap_dung"')
            ->assertSee('KM01')
            ->assertSee('name="hinh_anh"');

        $km1 = $this->postJson('/admin/khuyen-mai', [
            'ma_ap_dung' => 'MANUAL99', // Must be ignored on create
            'ten' => 'Khuyến mãi 1',
            'phan_tram_giam' => 15,
            'bat_dau_at' => '2026-08-01 00:00',
            'ket_thuc_at' => '2026-12-31 23:59',
            'dang_ap_dung' => 1,
        ])->assertOk()->json('data.id');
        $this->assertSame('KM01', Domain::row('khuyen_mai', 'ma_khuyen_mai', $km1)->ma_ap_dung);

        $km2 = $this->postJson('/admin/khuyen-mai', [
            'ten' => 'Khuyến mãi 2',
            'phan_tram_giam' => 20,
            'bat_dau_at' => '2026-08-01 00:00',
            'ket_thuc_at' => '2026-12-31 23:59',
            'dang_ap_dung' => 1,
        ])->assertOk()->json('data.id');
        $this->assertSame('KM02', Domain::row('khuyen_mai', 'ma_khuyen_mai', $km2)->ma_ap_dung);

        // Deleting KM01 while KM02 exists still advances cleanly to KM03
        $this->postJson('/admin/khuyen-mai/'.$km1.'/xoa')->assertOk();
        $this->get('/admin/khuyen-mai/tao')->assertOk()->assertSee('KM03');

        $km3 = $this->postJson('/admin/khuyen-mai', [
            'ten' => 'Khuyến mãi 3',
            'phan_tram_giam' => 25,
            'bat_dau_at' => '2026-08-01 00:00',
            'ket_thuc_at' => '2026-12-31 23:59',
            'dang_ap_dung' => 1,
        ])->assertOk()->json('data.id');
        $this->assertSame('KM03', Domain::row('khuyen_mai', 'ma_khuyen_mai', $km3)->ma_ap_dung);

        $this->get('/admin/khuyen-mai/'.$km3.'/sua')
            ->assertOk()
            ->assertSee('name="ma_ap_dung"')
            ->assertSee('value="KM03"')
            ->assertSee('readonly');

        $this->postJson('/admin/khuyen-mai/'.$km3, [
            'ma_ap_dung' => 'KM99',
            'ten' => 'Khuyến mãi 3',
            'phan_tram_giam' => 25,
            'bat_dau_at' => '2026-08-01 00:00',
            'ket_thuc_at' => '2026-12-31 23:59',
            'dang_ap_dung' => 1,
        ])->assertStatus(409);
    }

    public function test_promotion_image_upload_and_homepage_popup_visibility(): void
    {
        Time::setTestNow(Time::parse('2026-09-15 05:00:00', 'UTC'));
        $manager = $this->manager();
        $this->actingAs($manager);

        // 1. No promotion -> no popup on homepage
        $this->get('/')->assertOk()->assertDontSee('data-promo-popup');

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jC1sAAAAASUVORK5CYII=');
        $baseData = [
            'ten' => 'Giảm 20% tất cả dịch vụ chăm sóc da',
            'phan_tram_giam' => 20,
            'bat_dau_at' => '2026-09-01 00:00',
            'ket_thuc_at' => '2026-10-01 23:59',
            'dang_ap_dung' => 1,
        ];

        // 2. Reject invalid uploads
        $this->postJson('/admin/khuyen-mai', $baseData + ['hinh_anh' => $this->makeUpload('evil.php', $png)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hinh_anh');
        $this->postJson('/admin/khuyen-mai', $baseData + ['hinh_anh' => $this->makeUpload('fake.png', 'not-an-image')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hinh_anh');

        // 3. Active promotion without image -> no popup
        $noImgId = $this->postJson('/admin/khuyen-mai', $baseData)->assertOk()->json('data.id');
        $this->assertNull(Domain::row('khuyen_mai', 'ma_khuyen_mai', $noImgId)->hinh_anh);
        $this->get('/')->assertOk()->assertDontSee('data-promo-popup');

        // 4. Upload valid image -> stored safely and popup renders on homepage
        $promoId = $this->postJson('/admin/khuyen-mai', $baseData + [
            'ten' => 'Ưu đãi đặc biệt giảm 20%',
            'hinh_anh' => $this->makeUpload('banner.png', $png),
        ])->assertOk()->json('data.id');

        $promo = Domain::row('khuyen_mai', 'ma_khuyen_mai', $promoId);
        $this->assertSame('KM02', $promo->ma_ap_dung);
        $this->assertNotNull($promo->hinh_anh);
        $this->assertStringStartsWith('catalog/', $promo->hinh_anh);
        $this->assertTrue(is_file(BASE_PATH.'/public/storage/'.$promo->hinh_anh));
        $this->beforeApplicationDestroyed(static function () use ($promo) {
            $full = BASE_PATH.'/public/storage/'.$promo->hinh_anh;
            if (is_file($full)) {
                unlink($full);
            }
        });

        $this->get('/')
            ->assertOk()
            ->assertSee('data-promo-popup')
            ->assertSee(asset('storage/'.$promo->hinh_anh))
            ->assertSee('ĐẶT LỊCH NGAY')
            ->assertSee('KHÔNG, CẢM ƠN!');

        // Admin list & edit show preview
        $this->get('/admin/khuyen-mai')->assertOk()->assertSee('Có ảnh popup');
        $this->get('/admin/khuyen-mai/'.$promoId.'/sua')->assertOk()->assertSee('name="xoa_hinh_anh"');

        // 5. Paused promotion -> no popup
        Domain::update('khuyen_mai', 'ma_khuyen_mai', $promoId, ['dang_ap_dung' => 0]);
        $this->get('/')->assertOk()->assertDontSee('data-promo-popup');

        // 6. Expired promotion -> no popup
        Domain::update('khuyen_mai', 'ma_khuyen_mai', $promoId, [
            'dang_ap_dung' => 1,
            'ket_thuc_at' => '2026-09-10 00:00:00.000000',
        ]);
        $this->get('/')->assertOk()->assertDontSee('data-promo-popup');

        // 7. Future promotion -> no popup
        Domain::update('khuyen_mai', 'ma_khuyen_mai', $promoId, [
            'bat_dau_at' => '2026-09-20 00:00:00.000000',
            'ket_thuc_at' => '2026-10-20 00:00:00.000000',
        ]);
        $this->get('/')->assertOk()->assertDontSee('data-promo-popup');

        // 8. Usage-exhausted promotion -> no popup
        Domain::update('khuyen_mai', 'ma_khuyen_mai', $promoId, [
            'bat_dau_at' => '2026-09-01 00:00:00.000000',
            'ket_thuc_at' => '2026-10-01 00:00:00.000000',
            'gioi_han_luot' => 5,
            'so_luot_da_dung' => 5,
        ]);
        $this->get('/')->assertOk()->assertDontSee('data-promo-popup');

        // 9. Active again -> popup returns; removing image clears popup
        Domain::update('khuyen_mai', 'ma_khuyen_mai', $promoId, ['so_luot_da_dung' => 2]);
        $this->get('/')->assertOk()->assertSee('data-promo-popup');

        $this->postJson('/admin/khuyen-mai/'.$promoId, $baseData + [
            'ten' => 'Ưu đãi đặc biệt giảm 20%',
            'ma_ap_dung' => 'KM02',
            'xoa_hinh_anh' => '1',
        ])->assertOk();
        $this->assertNull(Domain::row('khuyen_mai', 'ma_khuyen_mai', $promoId)->hinh_anh);
        $this->get('/')->assertOk()->assertDontSee('data-promo-popup');
    }
}
