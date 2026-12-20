<?php
namespace App\Services\Spa;
use App\Support\Database as DB;
use App\Support\Time;
use App\Support\HttpException;

final class Domain
{
    public static function scheduleLock(): void
    {
        self::require(DB::transactionLevel()>0,'Khóa lịch cần giao dịch.');
        DB::execute('INSERT INTO spa_mutex (id) VALUES (1) ON DUPLICATE KEY UPDATE id=id');
        DB::one('SELECT id FROM spa_mutex WHERE id=1 FOR UPDATE');
    }
    public static function bookingCode(): string
    {
        $alphabet='23456789ABCDEFGHJKMNPQRSTUVWXYZ';$code='';
        for($i=0;$i<8;$i++)$code.=$alphabet[random_int(0,strlen($alphabet)-1)];
        return $code;
    }
    public static function now(): Time { return Time::now('UTC'); }
    public static function local(string $value): Time { return Time::parse($value,'Asia/Ho_Chi_Minh')->utc(); }
    public static function stamp(mixed $value): string { return Time::parse($value)->utc()->format('Y-m-d H:i:s.u'); }
    public static function require(bool $condition,string $message,int $status=409): void { if(!$condition) throw new HttpException($status,$message); }
    public static function role($actor,array $roles): void { self::require($actor && $actor->trang_thai==='active' && in_array($actor->vai_tro,$roles,true),'Bạn không có quyền thực hiện thao tác này.',403); }
    public static function row(string $table,string $pk,int $id,bool $lock=false): object
    {
        return DB::one('SELECT * FROM '.DB::identifier($table).' WHERE '.DB::identifier($table,$pk).'=?'.($lock?' FOR UPDATE':''),[$id]) ?? throw new HttpException(404,'Không tìm thấy dữ liệu.');
    }
    public static function insert(string $table,array $data): int { $now=self::stamp(self::now());return DB::insert($table,$data+['created_at'=>$now,'updated_at'=>$now]); }
    public static function update(string $table,string $pk,int $id,array $data): void { DB::update($table,$pk,$id,$data+['updated_at'=>self::stamp(self::now())]); }
    public static function audit($actor,string $action,string $table,?int $id,$before,$after): void
    {
        $clean=static function($v) { if($v===null)return null; $a=(array)$v; foreach(['mat_khau','password','remember_token','password_confirmation','current_password','token','secret','webhook_api_key'] as $key)unset($a[$key]); return json_encode($a,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); };
        self::insert('nhat_ky_hoat_dong',['ma_nhan_vien'=>$actor?->ma_nhan_vien,'hanh_dong'=>$action,'doi_tuong'=>$table,'ma_doi_tuong'=>$id,'truoc'=>$clean($before),'sau'=>$clean($after),'request_id'=>request_id()]);
    }
    public static function customer(string $name,string $phone,?string $email=null): object
    {
        $phone=self::phone($phone); $stamp=self::stamp(self::now());
        // ON DUPLICATE chỉ bỏ qua trùng điện thoại; không nuốt lỗi FK/CHECK như INSERT IGNORE.
        DB::execute('INSERT INTO khach_hang (ho_ten,so_dien_thoai,email,created_at,updated_at) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE ma_khach_hang=ma_khach_hang',[$name,$phone,$email,$stamp,$stamp]);
        $customer=DB::one('SELECT * FROM khach_hang WHERE so_dien_thoai=? FOR UPDATE',[$phone]);
        if(!$customer->email && $email){self::update('khach_hang','ma_khach_hang',$customer->ma_khach_hang,['email'=>$email]);$customer->email=$email;}
        return $customer;
    }
    public static function phone(string $phone): string
    {
        $phone=preg_replace('/[\s().-]+/','',$phone);
        if(str_starts_with($phone,'+84'))$phone='0'.substr($phone,3);
        self::require((bool)preg_match('/^0[0-9]{9}$/D',$phone),'Số điện thoại Việt Nam phải gồm 10 chữ số.',422);
        return $phone;
    }
}
