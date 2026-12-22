<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Support\{Database as DB,RoleMatrix,Time};
use App\Services\Spa\Domain;
use App\Services\SeedService;

class FoundationTest extends TestCase
{
    private function user(bool $forced=false,string $status='active'): object
    {
        $id=Domain::insert('nhan_vien',['ho_ten'=>'Quản lý thử','so_dien_thoai'=>'0900000001','ten_dang_nhap'=>'ql_test','mat_khau'=>password_hash('TestPassword2026!',PASSWORD_BCRYPT),'vai_tro'=>'quan_ly','trang_thai'=>$status,'buoc_doi_mat_khau'=>(int)$forced]);return Domain::row('nhan_vien','ma_nhan_vien',$id);
    }
    public function test_tc32_seed_is_repeatable_and_preserves_passwords_and_no_implicit_attendance(): void
    {
        (new SeedService())->run('SeedTestPassword2026!');$hash=DB::scalar("SELECT mat_khau FROM nhan_vien WHERE ten_dang_nhap='ql'");(new SeedService())->run('ChangedSeedPassword2026!');
        foreach(['nhan_vien'=>6,'dich_vu'=>8,'loai_the'=>20,'gio_hoat_dong'=>7,'ca_lam_viec'=>3,'lich_lam_viec'=>0,'bien_dong_kho'=>6]as $table=>$n)$this->assertSame($n,(int)DB::scalar('SELECT COUNT(*) FROM '.DB::identifier($table)));
        $this->assertSame(6,(int)DB::scalar('SELECT COUNT(*) FROM nhan_vien WHERE buoc_doi_mat_khau=1'));$this->assertSame($hash,DB::scalar("SELECT mat_khau FROM nhan_vien WHERE ten_dang_nhap='ql'"));
        foreach(DB::all('SELECT * FROM san_pham')as $p)$this->assertSame($p->ton_kho,(int)DB::scalar('SELECT SUM(thay_doi) FROM bien_dong_kho WHERE ma_san_pham=?',[$p->ma_san_pham]));foreach(DB::all('SELECT khoa_phat_sinh FROM bien_dong_kho')as $b)$this->assertStringStartsWith('manual:',$b->khoa_phat_sinh);
        $this->assertSame(12,(int)DB::scalar("SELECT d.so_buoi FROM chi_tiet_loai_the d JOIN loai_the t ON t.ma_loai_the=d.ma_loai_the JOIN dich_vu s ON s.ma_dich_vu=d.ma_dich_vu WHERE t.ma_goi='CB03-V1' AND s.ma_hien_thi='DV03'"));
    }
    public function test_sec02_login_is_case_insensitive_and_forces_password_change(): void
    {
        $this->user(true);$this->post('/dang-nhap',['ten_dang_nhap'=>' QL_TEST ','password'=>'TestPassword2026!'])->assertRedirect('/doi-mat-khau');$this->get('/admin')->assertRedirect('/doi-mat-khau');$this->getJson('/admin')->assertForbidden()->assertJsonStructure(['data','message','errors']);
    }
    public function test_sec02_inactive_account_cannot_login(): void
    {
        $this->user(false,'inactive');$this->postJson('/dang-nhap',['ten_dang_nhap'=>'ql_test','password'=>'TestPassword2026!'])->assertUnprocessable()->assertJsonValidationErrors('ten_dang_nhap');$this->getJson('/admin')->assertUnauthorized();
    }
    public function test_login_can_retry_after_repeated_failures_and_previous_lock(): void
    {
        $this->user();
        \App\Support\RateLimiter::mutate('login:'.sha1('ql_test'), static function (&$state) { $state=['count'=>5,'until'=>time()+900]; });
        for($i=0;$i<6;$i++) $this->postJson('/dang-nhap',['ten_dang_nhap'=>'ql_test','password'=>'wrong'])->assertUnprocessable()->assertJsonValidationErrors('ten_dang_nhap');
        $this->post('/dang-nhap',['ten_dang_nhap'=>'QL_TEST','password'=>'TestPassword2026!'])->assertRedirect('/admin');
        $this->get('/admin')->assertStatus(200);
    }
    public function test_sec02_password_validation_change_and_old_session_invalidation(): void
    {
        $u=$this->user(true);$this->post('/dang-nhap',['ten_dang_nhap'=>'ql_test','password'=>'TestPassword2026!'])->assertRedirect('/doi-mat-khau');$first=$this->cookie;$this->cookie=tempnam(BASE_PATH.'/storage','http-cookie-');$this->post('/dang-nhap',['ten_dang_nhap'=>'ql_test','password'=>'TestPassword2026!'])->assertRedirect('/doi-mat-khau');$other=$this->cookie;$this->cookie=$first;
        $this->postJson('/doi-mat-khau',['current_password'=>'TestPassword2026!','password'=>'short','password_confirmation'=>'short'])->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->post('/doi-mat-khau',['current_password'=>'TestPassword2026!','password'=>'NewTestPassword2026!','password_confirmation'=>'NewTestPassword2026!'])->assertRedirect('/admin');$fresh=Domain::row('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien);$this->assertSame(0,$fresh->buoc_doi_mat_khau);$this->assertTrue(password_verify('NewTestPassword2026!',$fresh->mat_khau));$this->assertSame(1,(int)DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='auth.password.change'"));
        $this->cookie=$other;$this->getJson('/admin')->assertUnauthorized();unlink($first);
    }
    public function test_sec02_csrf_is_checked_outside_phpunit_bypass(): void
    {
        $this->get('/dang-nhap');$this->omitCsrf=true;$this->postJson('/dang-nhap',['ten_dang_nhap'=>'ql_test','password'=>'invalid'])->assertStatus(419);
    }
    public function test_sec03_long_password_aliases_are_rejected(): void
    {
        $u=$this->user();Domain::update('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien,['mat_khau'=>password_hash(str_repeat('A',72),PASSWORD_BCRYPT)]);$this->postJson('/dang-nhap',['ten_dang_nhap'=>'ql_test','password'=>str_repeat('A',72).'extra'])->assertUnprocessable()->assertJsonValidationErrors('password');$this->getJson('/admin')->assertUnauthorized();
    }
    public function test_tc03_backend_matrix_matches_three_roles_and_legacy_accountant(): void
    {
        $u=$this->user();foreach(['quan_ly','le_tan','ky_thuat','ke_toan']as $role){$u->vai_tro=$role;$desk=in_array($role,['quan_ly','le_tan','ke_toan'],true);$this->assertSame($desk,RoleMatrix::allows($u,RoleMatrix::CONFIRM_ONLINE_BOOKING));$this->assertSame($desk,RoleMatrix::allows($u,RoleMatrix::PAY_INVOICE));$this->assertSame($desk,RoleMatrix::allows($u,RoleMatrix::REQUEST_CARD_ADJUSTMENT));$this->assertSame($role==='quan_ly',RoleMatrix::allows($u,RoleMatrix::DECIDE_CARD_ADJUSTMENT));$this->assertSame(in_array($role,['quan_ly','ky_thuat'],true),RoleMatrix::allows($u,RoleMatrix::START_SERVICE));$this->assertTrue(RoleMatrix::allows($u,RoleMatrix::COMPLETE_SERVICE));}
        $this->assertSame(['quan_ly','le_tan','ky_thuat'],array_keys(RoleMatrix::LABELS));
    }
    public function test_regression_nested_transaction_rolls_back_without_early_commit(): void
    {
        try{DB::transaction(function(){Domain::customer('Outer','0999999998');DB::transaction(fn()=>Domain::customer('Inner','0999999999'));throw new \RuntimeException('Rollback test');});}catch(\RuntimeException){}$this->assertSame(0,(int)DB::scalar('SELECT COUNT(*) FROM khach_hang'));
        DB::transaction(function(){Domain::customer('Keep','0999999998');try{DB::transaction(function(){Domain::customer('Undo','0999999999');throw new \RuntimeException('savepoint');});}catch(\RuntimeException){}});$this->assertSame(1,(int)DB::scalar('SELECT COUNT(*) FROM khach_hang'));
    }
    public function test_regression_local_month_addition_preserves_time_and_leap_day(): void
    {
        $this->assertSame('2024-02-29 23:59:12.123456',Time::parse('2023-08-31 23:59:12.123456','Asia/Ho_Chi_Minh')->addMonthsNoOverflow(6)->format('Y-m-d H:i:s.u'));$this->assertSame('2027-02-28',Time::parse('2026-08-31')->addMonthsNoOverflow(6)->toDateString());
    }
    public function test_schema_connection_casts_and_all_columns_constraints(): void
    {
        $this->assertSame('READ-COMMITTED',DB::scalar('SELECT @@transaction_isolation'));$this->assertSame('+00:00',DB::scalar('SELECT @@time_zone'));
        $this->assertSame(33,count(DB::schema()));
        $this->assertNull(DB::scalar("SELECT 1 FROM information_schema.TABLES WHERE table_schema=DATABASE() AND table_name='nhan_vien_dich_vu'"));
        $columns=DB::all('SELECT table_name,column_name,column_type,is_nullable,datetime_precision FROM information_schema.columns WHERE table_schema=DATABASE()');$this->assertSame(array_sum(array_map('count',DB::schema())),count($columns));
        foreach($columns as $col){$expected=DB::schema()[$col->TABLE_NAME??$col->table_name][$col->COLUMN_NAME??$col->column_name];$type=strtolower($col->COLUMN_TYPE??$col->column_type);$this->assertSame(strtolower($expected['type']),$type);$this->assertSame($expected['nullable']?'YES':'NO',$col->IS_NULLABLE??$col->is_nullable);}
        $sql=file_get_contents(BASE_PATH.'/database/schema.sql');preg_match_all('/(?:ADD CONSTRAINT|CONSTRAINT|UNIQUE (?:KEY|INDEX)|KEY)\s+`?([a-z][a-z0-9_]+)`?/i',$sql,$m);
        $actual=DB::all('SELECT constraint_name FROM information_schema.table_constraints WHERE table_schema=DATABASE() UNION SELECT index_name FROM information_schema.statistics WHERE table_schema=DATABASE()');$names=array_map(fn($r)=>strtolower(array_values((array)$r)[0]),$actual);foreach(array_unique($m[1])as $name)$this->assertContains(strtolower($name),$names);
    }
}
