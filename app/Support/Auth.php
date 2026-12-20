<?php
namespace App\Support;
use App\Services\Spa\Domain;

final class Auth
{
    private static ?object $user=null;
    public static function canAccessWeb(?object $u): bool { return $u && $u->trang_thai==='active' && in_array($u->vai_tro,RoleMatrix::ALL,true); }
    public static function start(): void
    {
        $path=BASE_PATH.'/storage/'.(defined('FINSPA_TESTING')&&FINSPA_TESTING?'test-sessions':'sessions');if(!is_dir($path))mkdir($path,0700,true);
        ini_set('session.use_strict_mode','1');ini_set('session.use_only_cookies','1');ini_set('session.gc_maxlifetime','1800');session_save_path($path);session_name('FINSPA_PHPTHUAN');
        session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>(bool)Config::get('session_secure',false),'httponly'=>true,'samesite'=>'Lax']);session_start();
        $_SESSION['_csrf']??=bin2hex(random_bytes(32));
        if(isset($_SESSION['user_id'])) {
            $u=Database::one('SELECT * FROM nhan_vien WHERE ma_nhan_vien=?',[(int)$_SESSION['user_id']]);
            if(!self::canAccessWeb($u)||!hash_equals($u->mat_khau,$_SESSION['password_stamp']??'')||time()-($_SESSION['last_active']??0)>1800){self::logout();}
            else {self::$user=$u;$_SESSION['last_active']=time();}
        }
    }
    public static function user(): ?object { return self::$user; }
    public static function login(string $name,string $password,string $ip): void
    {
        $name=mb_strtolower(trim($name));Validator::validate(['ten_dang_nhap'=>$name,'password'=>$password],['ten_dang_nhap'=>'required|string|max:50','password'=>'required|string|max:200|password_size']);
        $u=Database::one('SELECT * FROM nhan_vien WHERE ten_dang_nhap=?',[$name]);
        $ok=self::canAccessWeb($u)&&password_verify($password,$u->mat_khau);
        if(!$ok)throw new HttpException(422,'Tên đăng nhập hoặc mật khẩu không đúng.',['ten_dang_nhap'=>['Tên đăng nhập hoặc mật khẩu không đúng.']]);
        session_regenerate_id(true);$_SESSION['user_id']=$u->ma_nhan_vien;$_SESSION['password_stamp']=$u->mat_khau;$_SESSION['last_active']=time();$_SESSION['_csrf']=bin2hex(random_bytes(32));self::$user=$u;
    }
    public static function logout(): void
    {
        self::$user=null;$_SESSION=[];session_regenerate_id(true);$_SESSION['_csrf']=bin2hex(random_bytes(32));
    }
    public static function requireUser(bool $changed=true): object
    {
        if(!self::$user)throw new HttpException(401,'Vui lòng đăng nhập để tiếp tục.');
        if($changed&&self::$user->buoc_doi_mat_khau)throw new HttpException(403,'Bạn cần đổi mật khẩu trước khi tiếp tục.',['password'=>['Vui lòng mở màn hình đổi mật khẩu.']]);
        return self::$user;
    }
    public static function change(array $data): void
    {
        $u=self::requireUser(false);
        Validator::validate($data,['current_password'=>'required|string|password_size','password'=>'required|string|min:10|password_size|letters_digits|confirmed|different:current_password']);
        $hash=Database::transaction(static function()use($u,$data){$locked=Domain::row('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien,true);Domain::require(self::canAccessWeb($locked),'Tài khoản đã bị vô hiệu hóa.',403);if(!password_verify($data['current_password'],$locked->mat_khau))throw new HttpException(422,'Mật khẩu hiện tại không đúng.',['current_password'=>['Mật khẩu hiện tại không đúng.']]);$hash=password_hash($data['password'],PASSWORD_BCRYPT);Domain::update('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien,['mat_khau'=>$hash,'buoc_doi_mat_khau'=>0]);Domain::audit($u,'auth.password.change','nhan_vien',$u->ma_nhan_vien,null,['buoc_doi_mat_khau'=>false]);return $hash;});
        session_regenerate_id(true);$_SESSION['password_stamp']=$hash;$_SESSION['_csrf']=bin2hex(random_bytes(32));self::$user=Domain::row('nhan_vien','ma_nhan_vien',$u->ma_nhan_vien);
    }
    public static function csrf(): void
    {
        $token=$_POST['_token']??($_SERVER['HTTP_X_CSRF_TOKEN']??'');
        if(!is_string($token)||!hash_equals($_SESSION['_csrf']??'', $token))throw new HttpException(419,'Phiên làm việc đã hết hạn. Vui lòng tải lại trang.');
    }
}
