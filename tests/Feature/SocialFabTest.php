<?php

namespace Tests\Feature;

use App\Services\SeedService;
use App\Services\Spa\Domain;
use App\Support\Database as DB;
use Tests\TestCase;

class SocialFabTest extends TestCase
{
    public function test_social_fab_renders_on_public_pages_only(): void
    {
        (new SeedService())->run('TestPassword123!');

        $publicPages = ['/', '/dich-vu', '/goi-the', '/my-pham', '/dat-lich'];
        foreach ($publicPages as $uri) {
            $this->get($uri)
                ->assertOk()
                ->assertSee('data-social-fab')
                ->assertSee('data-social-fab-toggle')
                ->assertSee('data-social-fab-menu')
                ->assertSee('Zalo')
                ->assertSee('Facebook')
                ->assertSee('target="_blank"')
                ->assertSee('rel="noopener noreferrer"');
        }

        $this->get('/dang-nhap')
            ->assertOk()
            ->assertDontSee('data-social-fab');

        $u = DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ql'");
        Domain::update('nhan_vien', 'ma_nhan_vien', $u->ma_nhan_vien, ['buoc_doi_mat_khau' => 0]);
        $this->actingAs(Domain::row('nhan_vien', 'ma_nhan_vien', $u->ma_nhan_vien));

        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('data-social-fab');
    }

    public function test_social_fab_admin_contact_settings_management(): void
    {
        (new SeedService())->run('TestPassword123!');

        foreach (['ql', 'lt', 'ktv1'] as $username) {
            $staff = DB::one('SELECT * FROM nhan_vien WHERE ten_dang_nhap = ?', [$username]);
            Domain::update('nhan_vien', 'ma_nhan_vien', $staff->ma_nhan_vien, ['buoc_doi_mat_khau' => 0]);
        }

        $manager = DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap = 'ql'");
        $receptionist = DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap = 'lt'");
        $tech = DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap = 'ktv1'");

        foreach ([$receptionist, $tech] as $nonManager) {
            $this->actingAs($nonManager);
            $this->get('/admin')
                ->assertOk()
                ->assertDontSee('Kênh liên hệ');
            $this->getJson('/admin/kenh-lien-he')->assertForbidden();
            $this->postJson('/admin/kenh-lien-he', [
                'zalo_so' => '0901234567',
                'facebook_url' => 'https://www.facebook.com/finspa',
            ])->assertForbidden();
        }

        $this->actingAs($manager);
        $this->get('/admin')
            ->assertOk()
            ->assertSee('Kênh liên hệ')
            ->assertSee('/admin/kenh-lien-he');

        $this->get('/admin/kenh-lien-he')
            ->assertOk()
            ->assertSee('name="zalo_so"')
            ->assertSee('name="facebook_url"');

        $this->postJson('/admin/kenh-lien-he', [
            'zalo_so' => '+84 901 234 567',
            'facebook_url' => 'facebook.com/finspa.official',
        ])->assertOk();

        $saved = DB::one('SELECT * FROM cau_hinh_lien_he WHERE id = 1');
        $this->assertNotNull($saved);
        $this->assertSame('0901234567', $saved->zalo_so);
        $this->assertSame('https://facebook.com/finspa.official', $saved->facebook_url);
        $this->assertSame(
            1,
            (int) DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong = 'contact_settings.update' AND doi_tuong = 'cau_hinh_lien_he' AND ma_doi_tuong = 1")
        );

        $this->get('/')
            ->assertOk()
            ->assertSee('href="https://zalo.me/0901234567"')
            ->assertSee('href="https://facebook.com/finspa.official"');

        $this->postJson('/admin/kenh-lien-he', [
            'zalo_so' => 'khong-hop-le',
            'facebook_url' => 'https://www.facebook.com/finspa.official',
        ])->assertUnprocessable()->assertJsonValidationErrors('zalo_so');

        $this->postJson('/admin/kenh-lien-he', [
            'zalo_so' => '0901234567',
            'facebook_url' => 'javascript:alert(1)',
        ])->assertUnprocessable()->assertJsonValidationErrors('facebook_url');

        $this->postJson('/admin/kenh-lien-he', [
            'zalo_so' => '0901234567',
            'facebook_url' => 'https://example.com/abc',
        ])->assertUnprocessable()->assertJsonValidationErrors('facebook_url');

        $unchanged = DB::one('SELECT * FROM cau_hinh_lien_he WHERE id = 1');
        $this->assertSame('0901234567', $unchanged->zalo_so);
        $this->assertSame('https://facebook.com/finspa.official', $unchanged->facebook_url);

        $this->postJson('/admin/kenh-lien-he', [
            'zalo_so' => '0988777666',
            'facebook_url' => '',
        ])->assertOk();

        $this->get('/')
            ->assertOk()
            ->assertSee('data-social-fab')
            ->assertSee('href="https://zalo.me/0988777666"')
            ->assertDontSee('Facebook');

        $this->postJson('/admin/kenh-lien-he', [
            'zalo_so' => '',
            'facebook_url' => '',
        ])->assertOk();

        $this->get('/')
            ->assertOk()
            ->assertDontSee('data-social-fab');
    }
}
