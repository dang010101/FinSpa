<?php
namespace App\Services\Spa;
use App\Support\{Database as DB,Time};

class BookingGuard
{
    private function lock(array $keys): array
    {
        sort($keys,SORT_STRING);$rows=[];
        foreach($keys as $key){
            DB::execute('INSERT INTO gioi_han_yeu_cau (khoa) VALUES (?) ON DUPLICATE KEY UPDATE khoa=khoa',[$key]);
            $rows[$key]=DB::one('SELECT * FROM gioi_han_yeu_cau WHERE khoa=? FOR UPDATE',[$key]);
        }
        return $rows;
    }
    public function attempt(string $phone,?string $ip): void
    {
        $keys=['phone'=>hash('sha256','booking-phone:'.Domain::phone($phone))];
        if($ip)$keys['ip']=hash('sha256','booking-ip:'.$ip);
        $message=DB::transaction(function()use($keys){
            $rows=$this->lock(array_values($keys));$now=Domain::now();
            foreach($rows as $row){
                if($row->chan_den_at&&$now<Time::parse($row->chan_den_at,'UTC'))return 'Tạm chặn yêu cầu. Vui lòng thử lại sau hoặc liên hệ spa.';
                if($row->lan_cuoi_at&&$now<Time::parse($row->lan_cuoi_at,'UTC')->addSeconds(60))return 'Vui lòng chờ đủ 60 giây giữa hai yêu cầu.';
            }
            $day=$now->setTimezone('Asia/Ho_Chi_Minh')->startOfDay()->utc();
            $row=$rows[$keys['phone']];$count=$row->cua_so_at===Domain::stamp($day)?(int)$row->so_lan:0;
            if($count>=10){DB::execute('UPDATE gioi_han_yeu_cau SET chan_den_at=? WHERE khoa=?',[Domain::stamp($now->addDay()),$keys['phone']]);return 'Đã đạt 10 yêu cầu trong ngày. Tạm chặn 24 giờ.';}
            foreach($keys as $kind=>$key)DB::execute('UPDATE gioi_han_yeu_cau SET lan_cuoi_at=?,cua_so_at=?,so_lan=? WHERE khoa=?',[Domain::stamp($now),Domain::stamp($day),$kind==='phone'?$count+1:0,$key]);
            return null;
        });
        Domain::require($message===null,$message??'',429);
    }
    public function lookup(string $phone,string $code): int
    {
        $phone=Domain::phone($phone);$key=hash('sha256','lookup:'.$phone);
        $result=DB::transaction(function()use($phone,$code,$key){
            $row=$this->lock([$key])[$key];$now=Domain::now();
            if($row->chan_den_at&&$now<Time::parse($row->chan_den_at,'UTC'))return ['blocked'=>true];
            $a=DB::one('SELECT a.ma_lich_hen FROM lich_hen a JOIN khach_hang c ON c.ma_khach_hang=a.ma_khach_hang WHERE c.so_dien_thoai=? AND a.ma_tra_cuu=?',[$phone,strtoupper(trim($code))]);
            if($a){DB::execute('UPDATE gioi_han_yeu_cau SET so_lan=0,cua_so_at=NULL,chan_den_at=NULL WHERE khoa=?',[$key]);return ['id'=>(int)$a->ma_lich_hen];}
            $within=$row->cua_so_at&&$now<Time::parse($row->cua_so_at,'UTC')->addMinutes(15);$count=$within?$row->so_lan+1:1;
            DB::execute('UPDATE gioi_han_yeu_cau SET so_lan=?,cua_so_at=?,chan_den_at=? WHERE khoa=?',[$count,$within?$row->cua_so_at:Domain::stamp($now),$count>5?Domain::stamp($now->addMinutes(30)):null,$key]);
            return ['blocked'=>$count>5];
        });
        Domain::require(!($result['blocked']??false),'Tra cứu tạm khóa 30 phút do nhiều lần nhập sai.',429);
        Domain::require(isset($result['id']),'Số điện thoại hoặc mã tra cứu không đúng.',404);
        return $result['id'];
    }
}
