<?php
namespace App\Services\Spa;

use App\Support\{Database as DB,Random};

/** Append-only cash adjustments; invoice snapshots, stock and card benefits stay unchanged. */
final class InvoiceAdjustmentService
{
    public function balance(int $invoiceId): array
    {
        $original=(string)(DB::scalar('SELECT so_tien FROM thanh_toan WHERE ma_hoa_don=?',[$invoiceId]) ?? '0');
        $totals=DB::one("SELECT COALESCE(SUM(CASE WHEN loai='thu_them' THEN so_tien ELSE 0 END),0) AS extra,COALESCE(SUM(CASE WHEN loai='hoan_tien' THEN so_tien ELSE 0 END),0) AS refunded FROM giao_dich_dieu_chinh WHERE ma_hoa_don=?",[$invoiceId]);
        $voided=(string)(DB::scalar('SELECT so_tien_hoan FROM dieu_chinh_hoa_don WHERE ma_hoa_don=?',[$invoiceId]) ?? '0');
        return ['original'=>$original,'extra'=>(string)$totals->extra,'refunded'=>(string)$totals->refunded,'voided'=>$voided,'remaining'=>bcsub(bcsub(bcadd($original,(string)$totals->extra,0),(string)$totals->refunded,0),$voided,0)];
    }

    public function record(int $invoiceId,string $type,string|int $amount,string $reason,string $method,string $key,bool $confirmed,object $actor): int
    {
        Domain::role($actor,['quan_ly']);
        $amount=Money::amount($amount);$reason=trim($reason);
        Domain::require(in_array($type,['thu_them','hoan_tien'],true)&&$amount>0&&in_array($method,['tien_mat','chuyen_khoan'],true)&&Random::isUuid($key)&&$confirmed,'Loại, số tiền, phương thức, mã thao tác hoặc xác nhận không hợp lệ.',422);
        Domain::require(mb_strlen($reason)>=10&&mb_strlen($reason)<=500,'Cần lý do từ 10 đến 500 ký tự.',422);
        return DB::transaction(function()use($invoiceId,$type,$amount,$reason,$method,$key,$actor){
            Domain::scheduleLock();
            $invoice=Domain::row('hoa_don','ma_hoa_don',$invoiceId);
            Domain::row('khach_hang','ma_khach_hang',$invoice->ma_khach_hang,true);
            $invoice=Domain::row('hoa_don','ma_hoa_don',$invoiceId,true);
            $existing=DB::one('SELECT * FROM giao_dich_dieu_chinh WHERE idempotency_key=?',[$key]);
            if($existing){
                Domain::require($existing->ma_hoa_don===$invoiceId&&$existing->ma_nv_xu_ly===$actor->ma_nhan_vien&&$existing->loai===$type&&bccomp((string)$existing->so_tien,(string)$amount,0)===0&&$existing->ly_do===$reason&&$existing->phuong_thuc===$method,'Mã thao tác đã dùng cho nội dung khác.');
                return $existing->ma_giao_dich_dieu_chinh;
            }
            Domain::require($invoice->trang_thai==='paid'&&(bool)DB::scalar('SELECT 1 FROM thanh_toan WHERE ma_hoa_don=?',[$invoiceId]),'Chỉ điều chỉnh hóa đơn đã thanh toán và chưa hủy.');
            $balance=$this->balance($invoiceId);
            $next=$type==='thu_them'?bcadd($balance['remaining'],(string)$amount,0):bcsub($balance['remaining'],(string)$amount,0);
            Domain::require(bccomp($next,'0',0)>=0,'Số tiền hoàn vượt số tiền còn giữ của hóa đơn.');
            Money::amount($next);
            $data=['ma_hoa_don'=>$invoiceId,'ma_nv_xu_ly'=>$actor->ma_nhan_vien,'loai'=>$type,'so_tien'=>$amount,'ly_do'=>$reason,'phuong_thuc'=>$method,'idempotency_key'=>$key,'thuc_hien_at'=>Domain::stamp(Domain::now())];
            $id=Domain::insert('giao_dich_dieu_chinh',$data);
            Domain::audit($actor,'invoice.adjust','giao_dich_dieu_chinh',$id,null,$data+['so_du_truoc'=>$balance['remaining'],'so_du_sau'=>$next]);
            return $id;
        },3);
    }

    public function entries(int $invoiceId): array
    {
        return DB::all('SELECT g.*,n.ho_ten AS ten_nguoi_xu_ly FROM giao_dich_dieu_chinh g JOIN nhan_vien n ON n.ma_nhan_vien=g.ma_nv_xu_ly WHERE g.ma_hoa_don=? ORDER BY g.ma_giao_dich_dieu_chinh DESC',[$invoiceId]);
    }

    public static function cash(array $range): array
    {
        $totals=DB::one("SELECT COALESCE(SUM(CASE WHEN loai='thu_them' THEN so_tien ELSE 0 END),0) AS extra,COALESCE(SUM(CASE WHEN loai='hoan_tien' THEN so_tien ELSE 0 END),0) AS refunded FROM giao_dich_dieu_chinh WHERE thuc_hien_at>=? AND thuc_hien_at<?",$range);
        return ['extra'=>(string)$totals->extra,'refunded'=>(string)$totals->refunded];
    }
}
