<?php
namespace App\Controllers;
use App\Support\{Database as DB,Request,Response,RateLimiter,Time,ViewList,HttpException};
use App\Services\Spa\{BookingService,AvailabilityService,Domain,PackageAvailability};
final class PublicController
{
    private function serviceRows(int $limit=0): array
    {
        $rows=DB::all('SELECT d.*, c.ten AS danh_muc_ten FROM dich_vu d JOIN danh_muc_dich_vu c ON c.ma_danh_muc_dich_vu=d.ma_danh_muc_dich_vu WHERE d.dang_hoat_dong=1 AND c.dang_hoat_dong=1 ORDER BY d.ma_hien_thi'.($limit?' LIMIT '.$limit:''));
        foreach($rows as $row)$row->danhMuc=(object)['ten'=>$row->danh_muc_ten];return $rows;
    }
    private function packageRows(int $limit=0): array
    {
        $rows=DB::all("SELECT t.* FROM loai_the t WHERE ".PackageAvailability::SQL." ORDER BY ".($limit?'t.ma_goi':"FIELD(t.hinh_thuc,'chuyen_biet','combo'),t.ma_goi").($limit?' LIMIT '.$limit:''));
        foreach($rows as $row){$details=DB::all('SELECT d.*,s.ten,s.mo_ta,s.thoi_luong_phut,s.khoang_cach_ngay FROM chi_tiet_loai_the d JOIN dich_vu s ON s.ma_dich_vu=d.ma_dich_vu WHERE d.ma_loai_the=? ORDER BY d.ma_chi_tiet_loai_the',[$row->ma_loai_the]);foreach($details as $d)$d->dichVu=(object)['ten'=>$d->ten];$row->chiTietLoaiThe=new ViewList($details);}return $rows;
    }
    private function sellablePackage(int $id): ?object
    {
        if($id<1)return null;
        $row=DB::one('SELECT t.* FROM loai_the t WHERE t.ma_loai_the=? AND '.PackageAvailability::SQL.' LIMIT 1',[$id]);
        if(!$row)return null;
        $details=DB::all('SELECT d.*,s.ten,s.mo_ta,s.thoi_luong_phut,s.khoang_cach_ngay FROM chi_tiet_loai_the d JOIN dich_vu s ON s.ma_dich_vu=d.ma_dich_vu WHERE d.ma_loai_the=? ORDER BY d.ma_chi_tiet_loai_the',[$row->ma_loai_the]);
        foreach($details as $d)$d->dichVu=(object)['ten'=>$d->ten];
        $row->chiTietLoaiThe=new ViewList($details);
        return $row;
    }
    private function consultationPrefix(object $package): string
    {
        return 'Yêu cầu tư vấn gói '.$package->ten.' ('.$package->ma_goi.').';
    }
    private function activePopupPromotion(): ?object
    {
        $now = Domain::stamp(Domain::now());
        return DB::one(
            "SELECT ma_khuyen_mai, ma_ap_dung, ten, phan_tram_giam, bat_dau_at, ket_thuc_at, hinh_anh
             FROM khuyen_mai
             WHERE dang_ap_dung = 1
               AND bat_dau_at <= ?
               AND ket_thuc_at >= ?
               AND (gioi_han_luot IS NULL OR so_luot_da_dung < gioi_han_luot)
               AND hinh_anh IS NOT NULL
               AND hinh_anh <> ''
             ORDER BY ma_khuyen_mai DESC
             LIMIT 1",
            [$now, $now]
        );
    }
    public function home(Request $r): Response
    {
        $localNow=Time::now('Asia/Ho_Chi_Minh');$todayHours=(new AvailabilityService())->hoursForDate($localNow->toDateString());
        $todayWindows=$todayHours&&!$todayHours->dong_cua?json_decode($todayHours->khung_gio,true):[];
        return Response::view('public.home',['services'=>$this->serviceRows(4),'packages'=>$this->packageRows(3),'localNow'=>$localNow,'todayHours'=>$todayHours,'todayWindows'=>$todayWindows,'popupPromotion'=>$this->activePopupPromotion()]);
    }
    public function services(Request $r): Response { return Response::view('public.services',['services'=>$this->serviceRows()]); }
    public function packages(Request $r): Response { return Response::view('public.packages',['packages'=>$this->packageRows()]); }
    public function products(Request $r): Response
    {
        $rows=DB::all('SELECT s.ma_san_pham,s.ma_danh_muc_san_pham,s.ten,s.mo_ta,s.don_vi_tinh,s.hinh_anh,c.ten AS danh_muc_ten FROM san_pham s JOIN danh_muc_san_pham c ON c.ma_danh_muc_san_pham=s.ma_danh_muc_san_pham WHERE s.dang_ban=1 AND c.dang_hoat_dong=1 ORDER BY s.ten');foreach($rows as $row)$row->danhMuc=(object)['ten'=>$row->danh_muc_ten];return Response::view('public.products',['products'=>$rows]);
    }
    public function bookingForm(Request $r): Response
    {
        $services=$this->serviceRows();
        $packageId=old('ma_goi_tu_van',request('goi_the'));
        $validPackageId=filter_var($packageId,FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $package=$validPackageId!==false?$this->sellablePackage((int)$validPackageId):null;
        $chosenServices=old('ma_dich_vu_ids',[]);if(!is_array($chosenServices))$chosenServices=[];
        $chosenService=old('ma_dich_vu');
        if($chosenService===null||$chosenService==='')$chosenService=request('dich_vu');
        if(($chosenService===null||$chosenService==='')&&$package){
            $availableIds=array_map(static fn($s)=>(string)$s->ma_dich_vu,$services);
            foreach($package->chiTietLoaiThe as $detail)if(in_array((string)$detail->ma_dich_vu,$availableIds,true)){$chosenService=$detail->ma_dich_vu;break;}
        }
        return Response::view('operations.public-booking',['services'=>$services,'package'=>$package,'packageUnavailable'=>($packageId!==null&&$packageId!=='')&&$package===null,'chosenServices'=>$chosenServices,'chosenService'=>$chosenService===null?'':(string)$chosenService,'closedSchedule'=>(new AvailabilityService())->closedSchedule()]);
    }
    public function availability(Request $r): Response
    {
        RateLimiter::consume('availability:'.$r->ip(),60,60);
        $data=$r->validate(['ngay'=>'required|date_format:Y-m-d']);$availability=new AvailabilityService();
        if($r->input('dich_vu_ids')!==null){
            $services=$availability->selectedServices($r->input('dich_vu_ids'));
            if($availability->isClosedOnDate($data['ngay']))return Response::json([],AvailabilityService::CLOSED_DATE_MESSAGE);
            $slots=$availability->slotsMany(array_column($services,'ma_dich_vu'),$data['ngay']);
            return Response::json($slots,$slots===[]?$availability->emptyReason($services,$data['ngay']):'');
        }
        $legacy=$r->validate(['dich_vu'=>'required|integer|exists:dich_vu,ma_dich_vu']);
        if($availability->isClosedOnDate($data['ngay']))return Response::json([],AvailabilityService::CLOSED_DATE_MESSAGE);
        $slots=$availability->slots($legacy['dich_vu'],$data['ngay']);
        $message=$slots===[]?$availability->emptyReason([Domain::row('dich_vu','ma_dich_vu',(int)$legacy['dich_vu'])],$data['ngay']):'';
        return Response::json($slots,$message);
    }
    public function bookingStore(Request $r): Response
    {
        RateLimiter::consume('booking:'.$r->ip(),30,60);$data=$r->validate(['ho_ten'=>'required|string|max:100','so_dien_thoai'=>'required|string|max:25','email'=>'nullable|email|max:254','ma_dich_vu'=>($r->input('ma_dich_vu_ids')!==null?'nullable':'required').'|integer|exists:dich_vu,ma_dich_vu','bat_dau_at'=>'required|date_format:Y-m-d H:i','ghi_chu'=>'nullable|string|max:5000','ma_goi_tu_van'=>'nullable|integer|min:1']);
        if(isset($data['ma_goi_tu_van'])){
            $package=$this->sellablePackage((int)$data['ma_goi_tu_van']);
            if($package===null)throw new HttpException(422,'Vui lòng kiểm tra lại thông tin nhập.',['ma_goi_tu_van'=>['Gói tư vấn không tồn tại hoặc hiện không còn bán.']]);
            $prefix=$this->consultationPrefix($package);$note=trim((string)($data['ghi_chu']??''));$combined=$note===''?$prefix:$prefix."\n".$note;
            if(mb_strlen($combined)>5000){$remaining=max(0,5000-mb_strlen($prefix)-1);throw new HttpException(422,'Vui lòng kiểm tra lại thông tin nhập.',['ghi_chu'=>["Ghi chú quá dài khi kèm yêu cầu tư vấn gói. Vui lòng rút ngắn còn tối đa {$remaining} ký tự."]]);}
            $data['ghi_chu']=$combined;
        }
        $ids=$r->input('ma_dich_vu_ids');if($ids!==null)(new AvailabilityService())->selectedServices($ids);
        unset($data['ma_goi_tu_van']);
        $id=$ids!==null?Services::booking()->createMany($data,$ids):Services::booking()->create($data);$a=Domain::row('lich_hen','ma_lich_hen',$id);return $r->expectsJson()?Response::json(['ma_tra_cuu'=>$a->ma_tra_cuu,'trang_thai'=>'pending'],'Đã nhận yêu cầu. Spa sẽ liên hệ xác nhận giờ phục vụ.',[],201):Response::redirect('/dat-lich/thanh-cong/'.$a->ma_tra_cuu);
    }
    public function success(Request $r,string $code): Response
    {
        abort_unless((bool)preg_match('/^(?:[A-Z0-9]{8}|[A-Z0-9]{12})$/D',$code),404);
        return Response::view('operations.public-booking-success',['code'=>$code]);
    }
}
