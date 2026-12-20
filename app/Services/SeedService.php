<?php
namespace App\Services;
use App\Support\{Database as DB,Validator};
use App\Services\Spa\{Domain,InventoryService};
final class SeedService
{
    public function run(string $password): void
    {
        Validator::password($password);
        if(!DB::scalar("SELECT GET_LOCK(CONCAT(DATABASE(),':seed'),10)"))throw new \RuntimeException('Seed đang chạy.');
        try{DB::transaction(function()use($password){
            foreach(SeedData::SERVICES as [$code,$name,$category,$price,$minutes,$spacing]){
                $categoryId=$this->ensure('danh_muc_dich_vu','ma_danh_muc_dich_vu','ten',$category,['dang_hoat_dong'=>1]);
                $this->ensure('dich_vu','ma_dich_vu','ma_hien_thi',$code,['ma_danh_muc_dich_vu'=>$categoryId,'ten'=>$name,'mo_ta'=>'Liệu trình chăm sóc tại Spa Sen, thực hiện bởi đội ngũ kỹ thuật viên chuyên nghiệp.','gia_ban'=>$price,'thoi_luong_phut'=>$minutes,'khoang_cach_ngay'=>$spacing,'hinh_anh'=>null,'dang_hoat_dong'=>1]);
            }
            foreach(SeedData::PACKAGES as [$code,$name,$type,$price,$components]){
                if(DB::scalar('SELECT 1 FROM loai_the WHERE ma_goi=?',[$code]))continue;
                $id=Domain::insert('loai_the',['ma_goi'=>$code,'ten'=>$name,'hinh_thuc'=>$type,'phien_ban'=>1,'gia_ban'=>$price,'thoi_han_thang'=>6,'dang_ban'=>1]);
                foreach($components as $serviceCode=>$sessions){$s=DB::one('SELECT * FROM dich_vu WHERE ma_hien_thi=?',[$serviceCode]);Domain::insert('chi_tiet_loai_the',['ma_loai_the'=>$id,'ma_dich_vu'=>$s->ma_dich_vu,'so_buoi'=>$sessions,'gia_le_tham_chieu'=>$s->gia_ban]);}
            }
            foreach(SeedData::STAFF as [$username,$name,$phone,$role]){
                if(DB::scalar('SELECT 1 FROM nhan_vien WHERE ten_dang_nhap=?',[$username]))continue;
                Domain::insert('nhan_vien',['ho_ten'=>$name,'so_dien_thoai'=>$phone,'email'=>$username.'@spa.local','ten_dang_nhap'=>$username,'mat_khau'=>password_hash($password,PASSWORD_BCRYPT),'vai_tro'=>$role,'trang_thai'=>'active','buoc_doi_mat_khau'=>1]);
            }
            foreach(SeedData::HOURS as [$day,$windows])$this->ensure('gio_hoat_dong','ma_gio_hoat_dong','khoa_ngay',$day,['dong_cua'=>0,'khung_gio'=>json_encode($windows,JSON_THROW_ON_ERROR)]);
            foreach(SeedData::SHIFTS as [$name,$from,$to])$this->ensure('ca_lam_viec','ma_ca_lam_viec','ten',$name,['gio_bat_dau'=>$from,'gio_ket_thuc'=>$to,'dang_hoat_dong'=>1]);
            $manager=DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ql'");
            foreach(SeedData::PRODUCTS as [$code,$name,$category,$price,$unit,$stock]){
                if(DB::scalar('SELECT 1 FROM san_pham WHERE ma_hien_thi=?',[$code]))continue;
                $cat=$this->ensure('danh_muc_san_pham','ma_danh_muc_san_pham','ten',$category,['dang_hoat_dong'=>1]);$id=Domain::insert('san_pham',['ma_hien_thi'=>$code,'ten'=>$name,'ma_danh_muc_san_pham'=>$cat,'mo_ta'=>'Sản phẩm chăm sóc chuyên dụng đang bán tại Spa Sen.','gia_ban'=>$price,'don_vi_tinh'=>$unit,'ton_kho'=>0,'hinh_anh'=>null,'dang_ban'=>1]);
                (new InventoryService())->record(Domain::row('san_pham','ma_san_pham',$id,true),$stock,'nhap','manual:'.uuid(),'Nhập tồn kho khởi tạo cho dữ liệu demo.',$manager);
            }
        });}finally{DB::scalar("SELECT RELEASE_LOCK(CONCAT(DATABASE(),':seed'))");}
    }
    private function ensure(string $table,string $pk,string $key,mixed $value,array $data): int
    {
        $id=DB::scalar('SELECT '.DB::identifier($table,$pk).' FROM '.DB::identifier($table).' WHERE '.DB::identifier($table,$key).'=?',[$value]);return $id===null?Domain::insert($table,[$key=>$value]+$data):(int)$id;
    }
}
