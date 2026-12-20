<?php
namespace App\Services\Spa;
use App\Support\Database as DB;
use App\Support\RoleMatrix;
class ReportService
{
    public function period(string $from,string $to,$actor): array
    {
        Domain::role($actor,RoleMatrix::DESK);$start=Domain::local($from.' 00:00:00');$end=Domain::local($to.' 00:00:00')->addDay();Domain::require($end>$start&&$end<=$start->addYears(2),'Khoảng báo cáo không hợp lệ.',422);$range=[Domain::stamp($start),Domain::stamp($end)];
        $received=(string)DB::scalar('SELECT COALESCE(SUM(so_tien),0) FROM thanh_toan WHERE thu_at>=? AND thu_at<?',$range);$refunded=(string)DB::scalar('SELECT COALESCE(SUM(so_tien_hoan),0) FROM dieu_chinh_hoa_don WHERE hoan_at>=? AND hoan_at<?',$range);$gross=(string)DB::scalar('SELECT COALESCE(SUM(h.tong_tien_hang),0) FROM hoa_don h JOIN thanh_toan p ON p.ma_hoa_don=h.ma_hoa_don WHERE p.thu_at>=? AND p.thu_at<?',$range);$discount=(string)DB::scalar('SELECT COALESCE(SUM(h.tong_tien_giam),0) FROM hoa_don h JOIN thanh_toan p ON p.ma_hoa_don=h.ma_hoa_don WHERE p.thu_at>=? AND p.thu_at<?',$range);$categories=[];
        $cash=InvoiceAdjustmentService::cash($range);$received=bcadd($received,$cash['extra'],0);$refunded=bcadd($refunded,$cash['refunded'],0);
        foreach(['dich_vu','san_pham','mua_the']as $kind){$sales=DB::scalar('SELECT COALESCE(SUM(d.thanh_tien),0) FROM chi_tiet_hoa_don d JOIN thanh_toan p ON p.ma_hoa_don=d.ma_hoa_don WHERE d.loai=? AND p.thu_at>=? AND p.thu_at<?',[$kind,...$range]);$returns=DB::scalar('SELECT COALESCE(SUM(d.thanh_tien),0) FROM chi_tiet_hoa_don d JOIN dieu_chinh_hoa_don r ON r.ma_hoa_don=d.ma_hoa_don WHERE d.loai=? AND r.hoan_at>=? AND r.hoan_at<?',[$kind,...$range]);$categories[$kind]=bcsub((string)$sales,(string)$returns,0);}
        // Original categories reverse line snapshots on void; reconcile the actual residual refund separately.
        $offset=(string)DB::scalar('SELECT COALESCE(SUM(p.so_tien-r.so_tien_hoan),0) FROM dieu_chinh_hoa_don r JOIN thanh_toan p ON p.ma_hoa_don=r.ma_hoa_don WHERE r.hoan_at>=? AND r.hoan_at<?',$range);
        $categories['dieu_chinh_tien']=bcadd(bcsub($cash['extra'],$cash['refunded'],0),$offset,0);
        $daily=[];for($day=$start->setTimezone('Asia/Ho_Chi_Minh');$day<$end;$day=$day->addDay()){$period=[Domain::stamp($day->utc()),Domain::stamp($day->addDay()->utc())];$in=DB::scalar('SELECT COALESCE(SUM(so_tien),0) FROM thanh_toan WHERE thu_at>=? AND thu_at<?',$period);$out=DB::scalar('SELECT COALESCE(SUM(so_tien_hoan),0) FROM dieu_chinh_hoa_don WHERE hoan_at>=? AND hoan_at<?',$period);$cashDay=InvoiceAdjustmentService::cash($period);$in=bcadd((string)$in,$cashDay['extra'],0);$out=bcadd((string)$out,$cashDay['refunded'],0);$daily[]=['ngay'=>$day->format('d/m'),'thuc_thu'=>bcsub((string)$in,(string)$out,0)];}
        $movements=DB::all('SELECT s.ten,b.ma_san_pham,b.loai,SUM(b.thay_doi) AS thay_doi FROM bien_dong_kho b JOIN san_pham s ON s.ma_san_pham=b.ma_san_pham WHERE b.created_at>=? AND b.created_at<? GROUP BY s.ten,b.ma_san_pham,b.loai',$range);

        $statuses=['pending','confirmed','in_progress','completed','cancelled','no_show'];$byStatus=[];
        foreach(DB::all('SELECT trang_thai,COUNT(*) AS so_luong FROM lich_hen WHERE bat_dau_at>=? AND bat_dau_at<? GROUP BY trang_thai',$range)as $row)$byStatus[$row->trang_thai]=(int)$row->so_luong;
        $appointments=[];$appointmentTotal=0;foreach($statuses as $status){$count=$byStatus[$status]??0;$appointments[$status]=$count;$appointmentTotal+=$count;}
        $noShowRate=$appointmentTotal>0?intdiv($appointments['no_show']*10000,$appointmentTotal):0;

        $topServices=[];
        foreach(DB::all('SELECT l.ma_dich_vu,s.ten,COUNT(*) AS so_luong FROM lich_hen l JOIN dich_vu s ON s.ma_dich_vu=l.ma_dich_vu WHERE l.trang_thai=? AND l.bat_dau_at>=? AND l.bat_dau_at<? GROUP BY l.ma_dich_vu,s.ten ORDER BY so_luong DESC,s.ten ASC LIMIT 10',['completed',...$range])as $row)$topServices[]=['ma_dich_vu'=>(int)$row->ma_dich_vu,'ten'=>$row->ten,'so_luong'=>(int)$row->so_luong];

        $sold=[];
        foreach(DB::all('SELECT d.ma_san_pham,s.ten,SUM(d.so_luong) AS so_luong,SUM(d.thanh_tien) AS tien FROM chi_tiet_hoa_don d JOIN thanh_toan p ON p.ma_hoa_don=d.ma_hoa_don JOIN san_pham s ON s.ma_san_pham=d.ma_san_pham WHERE d.loai=? AND p.thu_at>=? AND p.thu_at<? GROUP BY d.ma_san_pham,s.ten',['san_pham',...$range])as $row)$sold[(int)$row->ma_san_pham]=['ten'=>$row->ten,'so_luong'=>(int)$row->so_luong,'tien'=>(string)$row->tien];
        $returned=[];
        foreach(DB::all('SELECT d.ma_san_pham,s.ten,SUM(d.so_luong) AS so_luong,SUM(d.thanh_tien) AS tien FROM chi_tiet_hoa_don d JOIN dieu_chinh_hoa_don r ON r.ma_hoa_don=d.ma_hoa_don JOIN san_pham s ON s.ma_san_pham=d.ma_san_pham WHERE d.loai=? AND r.hoan_at>=? AND r.hoan_at<? GROUP BY d.ma_san_pham,s.ten',['san_pham',...$range])as $row)$returned[(int)$row->ma_san_pham]=['ten'=>$row->ten,'so_luong'=>(int)$row->so_luong,'tien'=>(string)$row->tien];
        $topProducts=[];
        foreach(array_unique(array_merge(array_keys($sold),array_keys($returned)))as $id){$sale=$sold[$id]??null;$refund=$returned[$id]??null;$quantity=($sale['so_luong']??0)-($refund['so_luong']??0);$net=bcsub((string)($sale['tien']??0),(string)($refund['tien']??0),0);if($quantity===0&&bccomp($net,'0',0)===0)continue;$topProducts[]=['ma_san_pham'=>$id,'ten'=>$sale['ten']??$refund['ten'],'so_luong_thuan'=>$quantity,'tien_thuan'=>$net];}
        usort($topProducts,fn($a,$b)=>($b['so_luong_thuan']<=>$a['so_luong_thuan'])?:bccomp($b['tien_thuan'],$a['tien_thuan'],0));
        $topProducts=array_slice($topProducts,0,10);

        return ['tu'=>$from,'den'=>$to,'tien_thu'=>$received,'tien_hoan'=>$refunded,'thuc_thu'=>bcsub($received,$refunded,0),'truoc_giam_gia'=>$gross,'giam_gia'=>$discount,'phan_loai'=>$categories,'luot_dich_vu'=>(int)DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE trang_thai='completed' AND hoan_thanh_at>=? AND hoan_thanh_at<?",$range),'khach_da_phuc_vu'=>(int)DB::scalar("SELECT COUNT(DISTINCT ma_khach_hang) FROM lich_hen WHERE trang_thai='completed' AND hoan_thanh_at>=? AND hoan_thanh_at<?",$range),'khach_moi'=>(int)DB::scalar('SELECT COUNT(*) FROM khach_hang WHERE created_at>=? AND created_at<?',$range),'the_da_cap'=>(int)DB::scalar('SELECT COUNT(*) FROM the_lieu_trinh WHERE thanh_toan_at>=? AND thanh_toan_at<?',$range),'the_theo_goi'=>DB::all('SELECT ten_goi_snapshot,hinh_thuc_snapshot,COUNT(*) AS so_the FROM the_lieu_trinh WHERE thanh_toan_at>=? AND thanh_toan_at<? GROUP BY ten_goi_snapshot,hinh_thuc_snapshot',$range),'lich_hen_theo_trang_thai'=>$appointments,'tong_lich_hen'=>$appointmentTotal,'ty_le_khong_den'=>intdiv($noShowRate,100).'.'.str_pad((string)($noShowRate%100),2,'0',STR_PAD_LEFT),'dich_vu_hoan_thanh'=>$topServices,'san_pham_ban_chay'=>$topProducts,'hang_ngay'=>$daily,'bien_dong_ky'=>$movements,'ton_kho'=>DB::all('SELECT s.ma_san_pham,s.ten,s.ton_kho,(SELECT COALESCE(SUM(b.thay_doi),0) FROM bien_dong_kho b WHERE b.ma_san_pham=s.ma_san_pham) AS tong_bien_dong FROM san_pham s')];
    }
}
