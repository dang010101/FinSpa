<?php
namespace App\Controllers;

use App\Support\{Database as DB,Request,Response,Time,Paginator,Validator,Upload};
use App\Policies\OperationsPolicy;
use App\Services\Spa\{CatalogService,CardService,ContactSettingsService,InvoiceAdjustmentService,Domain,InventoryService,ReportService,ReceiptService,Money,SepaySettingsService};

final class OperationsController
{
    private function permit(Request $r,string $ability,?string $kind=null): void { Domain::require((new OperationsPolicy())->allows($r->user(),$ability,$kind),'Bạn không có quyền truy cập chức năng này.',403); }
    private function result(Request $r,string $message,string $url,mixed $data=null): Response { return $r->expectsJson()?Response::json($data,$message):Response::redirect($url,$message); }
    private function own(Request $r,int $customer): void
    {
        if($r->user()->vai_tro==='ky_thuat')Domain::require((bool)DB::scalar('SELECT 1 FROM lich_hen a JOIN lich_lam_viec s ON s.ma_lich_lam_viec=a.ma_lich_lam_viec WHERE a.ma_khach_hang=? AND s.ma_nhan_vien=? LIMIT 1',[$customer,$r->user()->ma_nhan_vien]),'Chỉ xem khách trong lịch của mình.',403);
    }
    private function lookups(Request $r): array
    {
        $params=[];$scope='';if($r->user()->vai_tro==='ky_thuat'){$scope=' WHERE ma_khach_hang IN (SELECT a.ma_khach_hang FROM lich_hen a JOIN lich_lam_viec s ON s.ma_lich_lam_viec=a.ma_lich_lam_viec WHERE s.ma_nhan_vien=?)';$params[]=$r->user()->ma_nhan_vien;}
        return ['customers'=>DB::all('SELECT * FROM khach_hang'.$scope.' ORDER BY ho_ten LIMIT 500',$params),'services'=>DB::all('SELECT * FROM dich_vu WHERE dang_hoat_dong=1'),'employees'=>DB::all("SELECT ma_nhan_vien,ho_ten,vai_tro FROM nhan_vien WHERE trang_thai='active'"),'templates'=>DB::all('SELECT * FROM ca_lam_viec'),'serviceCategories'=>DB::all('SELECT * FROM danh_muc_dich_vu'),'productCategories'=>DB::all('SELECT * FROM danh_muc_san_pham')];
    }
    private function data(Request $r): array
    {
        $id='required|integer|min:1';$opt='nullable|integer|min:1';
        if($r->name==='ops.booking.store'&&trim((string)($r->input('ho_ten')??''))===''&&$r->filled('so_dien_thoai')){
            $phone=preg_replace('/[\s().-]+/','',$r->string('so_dien_thoai'));
            if(str_starts_with($phone,'+84'))$phone='0'.substr($phone,3);
            if(preg_match('/^0[0-9]{9}$/D',$phone)&&($existing=DB::one('SELECT ho_ten,email FROM khach_hang WHERE so_dien_thoai=? LIMIT 1',[$phone]))){
                $_POST['ho_ten']=$existing->ho_ten;
                if(trim((string)($r->input('email')??''))===''&&$existing->email)$_POST['email']=$existing->email;
            }
        }
        $rules=match($r->name){
            'ops.booking.store'=>['ho_ten'=>'required|string|max:100','so_dien_thoai'=>'required|string|max:25','email'=>'nullable|email|max:254','ma_dich_vu'=>$r->input('ma_dich_vu_ids')!==null?$opt:$id,'bat_dau_at'=>'required|date','ma_lich_lam_viec'=>$id,'ma_chi_tiet_the'=>$opt,'ghi_chu'=>'nullable|string|max:5000'],
            'ops.booking.update'=>['ma_dich_vu'=>$id,'bat_dau_at'=>'required|date','ma_lich_lam_viec'=>$opt,'ma_chi_tiet_the'=>$opt,'ghi_chu'=>'nullable|string|max:5000'],
            'ops.booking.action'=>['ma_lich_lam_viec'=>$opt,'ma_chi_tiet_the'=>$opt,'bat_dau_at'=>'nullable|date','ly_do'=>'nullable|string|max:500','return_to'=>'nullable|string|max:500'],
            'ops.invoice.store'=>['ma_khach_hang'=>$id,'ma_khuyen_mai'=>$opt,'ma_hoa_don_goc'=>$opt],
            'ops.invoice.line'=>['loai'=>'required|in:dich_vu,san_pham,mua_the','tham_chieu'=>$id,'so_luong'=>'required|integer|min:1|max:99'],
            'ops.invoice.refresh'=>['ma_khuyen_mai'=>$opt],
            'ops.invoice.pay'=>['phuong_thuc'=>'required|in:tien_mat,chuyen_khoan,khong_thu','idempotency_key'=>'required|uuid','xac_nhan'=>'required|accepted'],
            'ops.invoice.void'=>['phuong_thuc'=>'required|in:tien_mat,chuyen_khoan,khong_thu','idempotency_key'=>'required|uuid','xac_nhan'=>'required|accepted','da_nhan_lai'=>'nullable|boolean','ly_do'=>'required|string|min:10|max:500'],
            'ops.card.request'=>['loai'=>'required|in:gia_han,hoan_luot,thu_hoi','ly_do'=>'required|string|max:500','ma_su_dung_the'=>$opt],
            'ops.card.decide'=>['ly_do'=>($r->route('decision')==='duyet'?'nullable':'required').'|string|max:500'],
            'ops.inventory.store'=>['ma_san_pham'=>$id,'so_luong'=>'required|integer|min:0|max:2147483647','loai'=>'required|in:dieu_chinh,hu_hong,het_han','ly_do'=>'required|string|max:500'],
            default=>[],
        };
        return $r->validate($rules);
    }
    public function catalog(Request $r,string $kind): Response
    {
        $this->permit($r,$kind==='khach-hang'?'customer.read':'catalog.read',$kind);[$table,$pk,$title]=CatalogService::TYPES[$kind];$where=[];$params=[];
        if($kind==='khach-hang'&&$r->user()->vai_tro==='ky_thuat'){$where[]='ma_khach_hang IN (SELECT a.ma_khach_hang FROM lich_hen a JOIN lich_lam_viec s ON s.ma_lich_lam_viec=a.ma_lich_lam_viec WHERE s.ma_nhan_vien=?)';$params[]=$r->user()->ma_nhan_vien;}
        if($r->filled('q')){
            $q=mb_substr($r->string('q'),0,100);
            if($kind==='lich-lam-viec'){
                $qId=ltrim($q,'#');
                $where[]='('.DB::identifier($table).'.'.DB::identifier($table,$pk).' LIKE ? OR EXISTS (SELECT 1 FROM nhan_vien n WHERE n.ma_nhan_vien='.DB::identifier($table).'.'.DB::identifier($table,'ma_nhan_vien').' AND n.ho_ten LIKE ?))';
                $params[]='%'.($qId!==''?$qId:$q).'%';$params[]='%'.$q.'%';
            }else{
                $col=in_array($kind,['khach-hang','nhan-vien'])?'ho_ten':($kind==='gio-hoat-dong'?'khoa_ngay':'ten');
                $where[]=DB::identifier($table,$col).' LIKE ?';$params[]='%'.$q.'%';
            }
        }
        if($kind==='lich-lam-viec'){
            if($r->filled('ma_ca_lam_viec')){$d=$r->validate(['ma_ca_lam_viec'=>'integer|min:1']);$where[]=DB::identifier($table,'ma_ca_lam_viec').'=?';$params[]=(int)$d['ma_ca_lam_viec'];}
            if($r->filled('ngay')){$d=$r->validate(['ngay'=>'date_format:Y-m-d']);$where[]=DB::identifier($table,'ngay_lam_viec').'=?';$params[]=$d['ngay'];}
        }
        $rows=Paginator::query('SELECT * FROM '.DB::identifier($table).($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY '.DB::identifier($table,$pk).' DESC',$params);
        if($kind==='nhan-vien')foreach($rows as $row)unset($row->mat_khau);
        if($r->expectsJson())return Response::json($rows);
        $extra=[];
        if($kind==='gio-hoat-dong'){
            $allHours=DB::all('SELECT * FROM gio_hoat_dong ORDER BY khoa_ngay ASC, ma_gio_hoat_dong ASC');
            $dayOrder=['MON','TUE','WED','THU','FRI','SAT','SUN'];
            $byDay=[];$holidays=[];
            foreach($allHours as $h){
                if(in_array($h->khoa_ngay,$dayOrder,true))$byDay[$h->khoa_ngay]=$h;
                elseif($h->dong_cua)$holidays[]=$h;
            }
            $regularHours=[];
            foreach($dayOrder as $dayKey)if(isset($byDay[$dayKey]))$regularHours[]=$byDay[$dayKey];
            $openDayCount=0;
            foreach($regularHours as $h){
                $w=$h->dong_cua?[]:(json_decode($h->khung_gio,true)?:[]);
                if(!$h->dong_cua&&count($w)>0)$openDayCount++;
            }
            $extra=['regularHours'=>$regularHours,'holidays'=>$holidays,'openDayCount'=>$openDayCount,'holidayCount'=>count($holidays)];
        }
        return Response::view('operations.catalog',compact('kind','pk','title','rows')+$extra+$this->lookups($r));
    }
    public function catalogForm(Request $r,string $kind,?int $id=null): Response
    {
        $this->permit($r,$kind==='khach-hang'?'customer.write':'catalog.write',$kind);[$table,$pk,$title]=CatalogService::TYPES[$kind];$row=$id?Domain::row($table,$pk,$id):null;$components=$kind==='loai-the'&&$id?DB::all('SELECT ma_dich_vu,so_buoi FROM chi_tiet_loai_the WHERE ma_loai_the=?',[$id]):[];$soldPackage=$kind==='loai-the'&&$id&&DB::scalar('SELECT 1 FROM chi_tiet_hoa_don d JOIN hoa_don h ON h.ma_hoa_don=d.ma_hoa_don WHERE d.ma_loai_the=? AND h.trang_thai IN (?, ?) LIMIT 1',[$id,'paid','cancelled'])!==null;$nextDisplayCode=!$id?(new CatalogService())->nextDisplayCode($kind):null;if($row&&$kind==='nhan-vien')unset($row->mat_khau);
        return Response::view('operations.catalog-form',compact('kind','pk','title','row','components','soldPackage','nextDisplayCode')+$this->lookups($r));
    }
    public function catalogSave(Request $r,string $kind,?int $id=null): Response
    {
        $this->permit($r,$kind==='khach-hang'?'customer.write':'catalog.write',$kind);
        if($kind==='lich-lam-viec'&&$id===null){
            $ids=(new CatalogService())->saveShiftBatch($_POST,$r->user());
            $count=count($ids);
            $message=$count>1?"Đã tạo {$count} phân ca.":'Đã lưu thông tin.';
            $payload=$count>1?['id'=>$ids[0],'ids'=>$ids,'count'=>$count]:['id'=>$ids[0]];
            return $this->result($r,$message,'/admin/'.$kind,$payload);
        }
        $upload=Upload::validate($_FILES['hinh_anh']??null);
        $removeImage=$kind==='khuyen-mai'&&$id!==null&&!empty($_POST['xoa_hinh_anh']);
        $id=(new CatalogService())->save($kind,$id,$_POST,$r->user());
        if($upload&&in_array($kind,['dich-vu','san-pham','khuyen-mai'],true)){$path=Upload::store($upload);[$table,$pk]=CatalogService::TYPES[$kind];try{DB::transaction(function()use($r,$table,$pk,$id,$path){$before=Domain::row($table,$pk,$id,true);Domain::update($table,$pk,$id,['hinh_anh'=>$path]);Domain::audit($r->user(),'catalog.image',$table,$id,['hinh_anh'=>$before->hinh_anh],['hinh_anh'=>$path]);});}catch(\Throwable $e){unlink(BASE_PATH.'/public/storage/'.$path);throw $e;}}
        elseif($removeImage){[$table,$pk]=CatalogService::TYPES[$kind];DB::transaction(function()use($r,$table,$pk,$id){$before=Domain::row($table,$pk,$id,true);if($before->hinh_anh!==null){Domain::update($table,$pk,$id,['hinh_anh'=>null]);Domain::audit($r->user(),'catalog.image',$table,$id,['hinh_anh'=>$before->hinh_anh],['hinh_anh'=>null]);}});}
        return $this->result($r,'Đã lưu thông tin.','/admin/'.$kind,['id'=>$id]);
    }
    public function catalogDelete(Request $r,string $kind,int $id): Response
    {
        $this->permit($r,$kind==='khach-hang'?'customer.write':'catalog.write',$kind);
        (new CatalogService())->delete($kind,$id,$r->user());
        return $this->result($r,'Đã xóa bản ghi.','/admin/'.$kind);
    }
    public function customer(Request $r,int $id): Response
    {
        $this->permit($r,'customer.read');$this->own($r,$id);$customer=Domain::row('khach_hang','ma_khach_hang',$id);$params=[$id];$own='';if($r->user()->vai_tro==='ky_thuat'){$own=' AND a.ma_lich_lam_viec IN (SELECT ma_lich_lam_viec FROM lich_lam_viec WHERE ma_nhan_vien=?)';$params[]=$r->user()->ma_nhan_vien;}$appointments=DB::all('SELECT a.*,d.ten AS ten_dich_vu FROM lich_hen a JOIN dich_vu d ON d.ma_dich_vu=a.ma_dich_vu WHERE a.ma_khach_hang=?'.$own.' ORDER BY a.bat_dau_at DESC',$params);$cards=DB::all('SELECT * FROM the_lieu_trinh WHERE ma_khach_hang=?',[$id]);foreach($cards as $card)$card->trang_thai_hien_thi=(new CardService())->displayState($card);return Response::view('operations.customer',compact('customer','appointments','cards'));
    }
    public function bookings(Request $r): Response
    {
        $this->permit($r,'booking.read');$where=['1=1'];$params=[];$now=Domain::now();
        if($r->user()->vai_tro==='ky_thuat'){$where[]='s.ma_nhan_vien=?';$params[]=$r->user()->ma_nhan_vien;}
        if($r->filled('trang_thai')){
            $status=$r->string('trang_thai');
            $cutoff=Domain::stamp($now->subMinutes(15));
            if($status==='chua_check_in'){
                $where[]="a.trang_thai='confirmed' AND a.den_at IS NULL AND a.bat_dau_at>=?";
                $params[]=$cutoff;
            }elseif($status==='qua_gio_check_in'){
                $where[]="a.trang_thai IN ('pending','confirmed') AND a.den_at IS NULL AND a.bat_dau_at<?";
                $params[]=$cutoff;
            }else{
                $where[]='a.trang_thai=?';
                $params[]=$status;
            }
        }
        if($r->filled('ngay')){$d=$r->validate(['ngay'=>'date_format:Y-m-d']);$from=Domain::local($d['ngay'].' 00:00');$where[]='a.bat_dau_at>=? AND a.bat_dau_at<?';$params[]=Domain::stamp($from);$params[]=Domain::stamp($from->addDay());}
        if($r->filled('q')){$q=mb_substr($r->string('q'),0,100);$qId=ltrim($q,'#');$where[]='(a.ma_lich_hen LIKE ? OR c.ho_ten LIKE ? OR c.so_dien_thoai LIKE ? OR a.ma_tra_cuu LIKE ?)';array_push($params,'%'.($qId!==''?$qId:$q).'%','%'.$q.'%','%'.$q.'%','%'.$q.'%');}
        $rows=Paginator::query('SELECT a.*,c.ho_ten,c.so_dien_thoai,d.ten AS ten_dich_vu,n.ho_ten AS ten_ky_thuat FROM lich_hen a JOIN khach_hang c ON c.ma_khach_hang=a.ma_khach_hang JOIN dich_vu d ON d.ma_dich_vu=a.ma_dich_vu LEFT JOIN lich_lam_viec s ON s.ma_lich_lam_viec=a.ma_lich_lam_viec LEFT JOIN nhan_vien n ON n.ma_nhan_vien=s.ma_nhan_vien WHERE '.implode(' AND ',$where).' ORDER BY a.bat_dau_at DESC',$params);return Response::view('operations.bookings',['rows'=>$rows,'checkInNow'=>$now]);
    }
    
    //     public function bookingsApi(Request $r): Response
    // {
    //     $this->permit($r, 'booking.read');

    //     $where = ['1=1'];
    //     $params = [];

    //     if ($r->user()->vai_tro === 'ky_thuat') {
    //         $where[] = 's.ma_nhan_vien = ?';
    //         $params[] = $r->user()->ma_nhan_vien;
    //     }
    //     if ($r->filled('trang_thai')) {
    //         $where[] = 'a.trang_thai = ?';
    //         $params[] = $r->string('trang_thai');
    //     }
    //     if ($r->filled('ngay')) {
    //         $d = $r->validate(['ngay' => 'date_format:Y-m-d']);
    //         $from = Domain::local($d['ngay'] . ' 00:00');
    //         $where[] = 'a.bat_dau_at >= ? AND a.bat_dau_at < ?';
    //         $params[] = Domain::stamp($from);
    //         $params[] = Domain::stamp($from->addDay());
    //     }
    //     if ($r->filled('q')) {
    //         $q = mb_substr($r->string('q'), 0, 100);
    //         $qId = ltrim($q, '#');
    //         $where[] = '(a.ma_lich_hen LIKE ? OR c.ho_ten LIKE ? OR c.so_dien_thoai LIKE ? OR a.ma_tra_cuu LIKE ?)';
    //         array_push(
    //             $params,
    //             '%' . ($qId !== '' ? $qId : $q) . '%',
    //             '%' . $q . '%',
    //             '%' . $q . '%',
    //             '%' . $q . '%'
    //         );
    //     }

    //     $rows = DB::all(
    //         'SELECT a.ma_lich_hen, a.bat_dau_at, a.trang_thai, a.ma_tra_cuu, c.ho_ten, c.so_dien_thoai, d.ten AS ten_dich_vu, n.ho_ten AS ten_ky_thuat
    //          FROM lich_hen a
    //          JOIN khach_hang c ON c.ma_khach_hang = a.ma_khach_hang
    //          JOIN dich_vu d ON d.ma_dich_vu = a.ma_dich_vu
    //          LEFT JOIN lich_lam_viec s ON s.ma_lich_lam_viec = a.ma_lich_lam_viec
    //          LEFT JOIN nhan_vien n ON n.ma_nhan_vien = s.ma_nhan_vien
    //          WHERE ' . implode(' AND ', $where) . '
    //          ORDER BY a.bat_dau_at DESC
    //          LIMIT 50',
    //         $params
    //     );

    //     return Response::json($rows);
    // }
    
    private function shifts(?int $current=null): array { return DB::all("SELECT s.*,n.ho_ten FROM lich_lam_viec s JOIN nhan_vien n ON n.ma_nhan_vien=s.ma_nhan_vien WHERE s.trang_thai='working' AND (s.ngay_lam_viec>=? OR s.ma_lich_lam_viec=?) ORDER BY s.ngay_lam_viec LIMIT 500",[Time::now('Asia/Ho_Chi_Minh')->toDateString(),$current]); }
    public function bookingForm(Request $r): Response { $this->permit($r,'booking.reception');return Response::view('operations.booking-form',['shifts'=>$this->shifts(),'customers'=>DB::all('SELECT * FROM khach_hang WHERE dang_hoat_dong=1 ORDER BY so_dien_thoai,ho_ten')]+$this->lookups($r)); }
    public function booking(Request $r,int $id): Response
    {
        $this->permit($r,'booking.read');$a=Domain::row('lich_hen','ma_lich_hen',$id);if($r->user()->vai_tro==='ky_thuat')Domain::require($a->ma_lich_lam_viec&&Domain::row('lich_lam_viec','ma_lich_lam_viec',$a->ma_lich_lam_viec)->ma_nhan_vien===$r->user()->ma_nhan_vien,'Chỉ xem lịch của mình.',403);
        $customer=Domain::row('khach_hang','ma_khach_hang',$a->ma_khach_hang);$service=Domain::row('dich_vu','ma_dich_vu',$a->ma_dich_vu);$shifts=$this->shifts($a->ma_lich_lam_viec);$benefits=DB::all("SELECT d.*,t.ma_the,t.het_han_at,t.trang_thai_quan_tri,(SELECT COUNT(*) FROM lich_su_dung_the u WHERE u.ma_chi_tiet_the=d.ma_chi_tiet_the AND u.trang_thai='held') AS held FROM chi_tiet_the d JOIN the_lieu_trinh t ON t.ma_the_lieu_trinh=d.ma_the_lieu_trinh WHERE t.ma_khach_hang=? AND d.ma_dich_vu=?",[$a->ma_khach_hang,$a->ma_dich_vu]);$usage=DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen=?',[$id]);return Response::view('operations.booking',compact('a','customer','service','shifts','benefits','usage'));
    }
    public function bookingEditForm(Request $r,int $id): Response
    {
        $this->permit($r,'booking.reception');
        $a=Domain::row('lich_hen','ma_lich_hen',$id);
        Domain::require(\App\Services\Spa\BookingService::editable($a),'Chỉ sửa lịch chờ xác nhận còn hạn hoặc lịch đã xác nhận chưa check-in.');
        $customer=Domain::row('khach_hang','ma_khach_hang',$a->ma_khach_hang);
        $service=Domain::row('dich_vu','ma_dich_vu',$a->ma_dich_vu);
        $services=DB::all('SELECT s.* FROM dich_vu s JOIN danh_muc_dich_vu c ON c.ma_danh_muc_dich_vu=s.ma_danh_muc_dich_vu WHERE s.dang_hoat_dong=1 AND c.dang_hoat_dong=1 ORDER BY s.ten');
        $shifts=$this->shifts($a->ma_lich_lam_viec);
        $benefits=DB::all("SELECT d.*,t.ma_the,t.het_han_at,t.trang_thai_quan_tri,dv.ten AS ten_dich_vu,(SELECT COUNT(*) FROM lich_su_dung_the u WHERE u.ma_chi_tiet_the=d.ma_chi_tiet_the AND u.trang_thai='held') AS held FROM chi_tiet_the d JOIN the_lieu_trinh t ON t.ma_the_lieu_trinh=d.ma_the_lieu_trinh JOIN dich_vu dv ON dv.ma_dich_vu=d.ma_dich_vu WHERE t.ma_khach_hang=? ORDER BY t.het_han_at ASC,d.ma_chi_tiet_the ASC",[$a->ma_khach_hang]);
        $usage=DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen=?',[$id]);
        $groupMembers=$a->ma_nhom_dat?DB::all('SELECT a.ma_lich_hen,a.bat_dau_at,a.ket_thuc_giu_cho_at,a.trang_thai,d.ten AS ten_dich_vu FROM lich_hen a JOIN dich_vu d ON d.ma_dich_vu=a.ma_dich_vu WHERE a.ma_nhom_dat=? AND a.ma_khach_hang=? ORDER BY a.bat_dau_at ASC,a.ma_lich_hen ASC',[$a->ma_nhom_dat,$a->ma_khach_hang]):[];
        return Response::view('operations.booking-edit',compact('a','customer','service','services','shifts','benefits','usage','groupMembers'));
    }
    public function bookingUpdate(Request $r,int $id): Response
    {
        $this->permit($r,'booking.reception');
        $d=$this->data($r);
        Services::booking()->update($id,$d,$r->user());
        return $this->result($r,'Đã cập nhật lịch hẹn.','/admin/lich-hen/'.$id,['id'=>$id]);
    }
    public function bookingStore(Request $r): Response
    {
        $this->permit($r,'booking.reception');
        $data=$this->data($r);$ids=$r->input('ma_dich_vu_ids');
        if($ids!==null){
            (new \App\Services\Spa\AvailabilityService())->selectedServices($ids);
            $id=Services::booking()->createMany($data,$ids,$r->user());
        }else{$id=Services::booking()->create($data,$r->user());}
        return $this->result($r,'Đã tiếp nhận lịch tại quầy.','/admin/lich-hen/'.$id,['id'=>$id]);
    }
    private function safeBookingReturnUrl(?string $target,int $id): string
    {
        $fallback='/admin/lich-hen/'.$id;
        if(!is_string($target)||$target===''||preg_match('/[\r\n\\\\]/',$target)||!str_starts_with($target,'/admin/lich-hen'))return $fallback;
        $parts=parse_url($target);
        if(!is_array($parts)||isset($parts['scheme'])||isset($parts['host'])||isset($parts['port'])||isset($parts['user'])||isset($parts['pass']))return $fallback;
        if(($parts['path']??'')!=='/admin/lich-hen')return $fallback;
        return '/admin/lich-hen'.(isset($parts['query'])&&$parts['query']!==''?'?'.$parts['query']:'');
    }
    public function bookingAction(Request $r,int $id,string $action): Response
    {
        $this->permit($r,match($action){'bat-dau'=>'booking.serve','hoan-thanh'=>'booking.complete',default=>'booking.reception'});$d=$this->data($r);$service=Services::booking();if($action==='lien-he'){$v=$r->validate(['ket_qua'=>'required|in:khach_xac_nhan,khong_nghe_may,khach_phu_nhan,so_sai','ghi_chu'=>'nullable|string|max:500']);$service->contact($id,$v['ket_qua'],$v['ghi_chu']??null,$r->user());}elseif($action==='duyet-phi'){$this->permit($r,'manager');$v=$r->validate(['so_tien'=>'required|integer|min:0|max:999999999999999','ly_do'=>'required|string|min:10|max:500']);$service->approveStoppedFee($id,$v['so_tien'],$v['ly_do'],$r->user());}elseif(in_array($action,['xac-nhan','doi-lich'])){$r->validate(['ma_lich_lam_viec'=>'required|integer|min:1']);$service->confirm($id,$d['ma_lich_lam_viec'],$d['ma_chi_tiet_the']??null,$r->user(),$d['bat_dau_at']??null);}else $service->transition($id,$action,$r->user(),$d['ly_do']??null);if($action==='check-in'){return $this->result($r,'Đã check-in khách đến.',$this->safeBookingReturnUrl($d['return_to']??null,$id),['ma_lich_hen'=>$id,'check_in'=>['label'=>'Đã check-in','badge'=>'text-bg-success']]);}return $this->result($r,'Đã cập nhật lịch hẹn.','/admin/lich-hen/'.$id);
    }
    public function invoices(Request $r): Response
    {
        $this->permit($r,'money');
        $filters=$r->validate(['q'=>'nullable|string|max:100','trang_thai'=>'nullable|in:paid,cancelled,hoan_tien,thu_them']);
        $where=["h.trang_thai IN ('paid','cancelled')"];$params=[];
        if(isset($filters['q']) && $filters['q']!==''){$where[]='(h.so_hoa_don LIKE ? OR c.ho_ten LIKE ? OR c.so_dien_thoai LIKE ?)';array_push($params,...array_fill(0,3,'%'.$filters['q'].'%'));}
        if(!empty($filters['trang_thai'])){
            if(in_array($filters['trang_thai'],['hoan_tien','thu_them'],true)){
                $where[]='EXISTS (SELECT 1 FROM giao_dich_dieu_chinh g WHERE g.ma_hoa_don=h.ma_hoa_don AND g.loai=?)';
            }else{
                $where[]='h.trang_thai=?';
            }
            $params[]=$filters['trang_thai'];
        }
        $rows=Paginator::query('SELECT h.*,c.ho_ten FROM hoa_don h JOIN khach_hang c ON c.ma_khach_hang=h.ma_khach_hang WHERE '.implode(' AND ',$where).' ORDER BY h.ma_hoa_don DESC',$params);
        $stats=DB::one("SELECT COUNT(*) AS total,COALESCE(SUM(trang_thai='paid'),0) AS paid,COALESCE(SUM(trang_thai='cancelled'),0) AS cancelled FROM hoa_don WHERE trang_thai IN ('paid','cancelled')");
        return Response::view('operations.invoices',compact('rows','stats'));
    }
    public function invoiceForm(Request $r): Response
    {
        $this->permit($r,'money');
        $replacement=null;
        if($r->filled('ma_hoa_don_goc')){
            $this->permit($r,'manager');$d=$r->validate(['ma_hoa_don_goc'=>'required|integer|min:1']);
            $replacement=Domain::row('hoa_don','ma_hoa_don',$d['ma_hoa_don_goc']);
            Domain::require($replacement->trang_thai==='cancelled','Hóa đơn gốc phải đã hủy.');
        }
        $customers=DB::all('SELECT * FROM khach_hang ORDER BY ho_ten');$promotions=DB::all('SELECT * FROM khuyen_mai WHERE dang_ap_dung=1');$unpaidAppointments=Services::checkout()->usedServices(null,true);
        $unfinished=DB::all("SELECT h.ma_hoa_don,h.so_hoa_don,h.tong_thanh_toan,c.ho_ten FROM hoa_don h JOIN khach_hang c ON c.ma_khach_hang=h.ma_khach_hang WHERE h.trang_thai='draft' ORDER BY h.ma_hoa_don DESC");
        return Response::view('operations.invoice-form',compact('customers','promotions','unpaidAppointments','unfinished','replacement'));
    }
    public function invoiceAdjustForm(Request $r,int $id): Response
    {
        $this->permit($r,'manager');
        $invoice=Domain::row('hoa_don','ma_hoa_don',$id);
        Domain::require($invoice->trang_thai==='paid','Chỉ điều chỉnh hóa đơn đã thanh toán.');
        $customer=Domain::row('khach_hang','ma_khach_hang',$invoice->ma_khach_hang);
        $adjustments=new InvoiceAdjustmentService();$balance=$adjustments->balance($id);$entries=$adjustments->entries($id);
        return Response::view('operations.invoice-adjust',compact('invoice','customer','balance','entries'));
    }
    public function invoiceAdjustStore(Request $r,int $id): Response
    {
        $this->permit($r,'manager');
        $d=$r->validate(['loai'=>'required|in:thu_them,hoan_tien','so_tien'=>'required|integer|min:1|max:999999999999999','ly_do'=>'required|string|min:10|max:500','phuong_thuc'=>'required|in:tien_mat,chuyen_khoan','idempotency_key'=>'required|uuid','xac_nhan'=>'accepted']);
        $entry=(new InvoiceAdjustmentService())->record($id,$d['loai'],$d['so_tien'],$d['ly_do'],$d['phuong_thuc'],$d['idempotency_key'],$r->boolean('xac_nhan'),$r->user());
        return $this->result($r,'Đã ghi nhận điều chỉnh tiền.','/admin/hoa-don/'.$id.'/dieu-chinh',['id'=>$entry]);
    }
    public function invoiceVoidForm(Request $r,int $id): Response
    {
        $this->permit($r,'manager');
        Domain::require(Domain::row('hoa_don','ma_hoa_don',$id)->trang_thai==='paid','Chỉ hủy hóa đơn đã thanh toán.');
        return $this->invoice($r,$id);
    }
    public function invoiceServices(Request $r): Response
    {
        $this->permit($r,'money');
        $data=$r->validate(['ma_khach_hang'=>'required|integer|min:1']);
        Domain::row('khach_hang','ma_khach_hang',$data['ma_khach_hang']);
        $rows=Services::checkout()->usedServices($data['ma_khach_hang'],true);
        $available=array_values(array_filter($rows,fn($row)=>$row->ma_hoa_don_nhap===null));
        return Response::json([
            'dich_vu'=>array_map(fn($row)=>[
                'ma_lich_hen'=>$row->ma_lich_hen,'ten_dich_vu'=>$row->ten_dich_vu,
                'bat_dau_at'=>$row->bat_dau_at,'hoan_thanh_at'=>$row->hoan_thanh_at,
                'don_gia'=>(string)$row->gia_ban,'trang_thai'=>$row->trang_thai,
                'ma_hoa_don_nhap'=>$row->ma_hoa_don_nhap,
            ],$rows),
            'tong_tien_dich_vu'=>(string)Money::sum(array_column($available,'gia_ban')),
            'so_dich_vu'=>count($available),
        ]);
    }
    public function invoiceSyncServices(Request $r,int $id): Response
    {
        $this->permit($r,'money');
        $count=Services::checkout()->appendUsedServices($id,$r->user());
        if($count>0)$_SESSION['status']='Đã bổ sung '.$count.' dịch vụ vào hóa đơn. Vui lòng kiểm tra các dòng mới và tổng tiền trước khi xác nhận thanh toán.';
        return $this->result($r,'Đã lấy '.$count.' dịch vụ đã dùng vào hóa đơn.','/admin/hoa-don/'.$id,['so_dich_vu_da_them'=>$count]);
    }
    public function invoiceStore(Request $r): Response { $this->permit($r,'money');$d=$this->data($r);$id=Services::checkout()->draftWithUsedServices($d['ma_khach_hang'],$r->user(),$d['ma_khuyen_mai']??null,$d['ma_hoa_don_goc']??null);return $this->result($r,'Đã mở biểu mẫu lập hóa đơn.','/admin/hoa-don/'.$id,['id'=>$id]); }
    public function invoice(Request $r,int $id): Response
    {
        $this->permit($r,'money');$invoice=Domain::row('hoa_don','ma_hoa_don',$id);$customer=Domain::row('khach_hang','ma_khach_hang',$invoice->ma_khach_hang);$lines=DB::all('SELECT d.*,COALESCE(a.bat_dau_thuc_te_at,a.bat_dau_at) AS su_dung_at,a.hoan_thanh_at AS dich_vu_hoan_thanh_at FROM chi_tiet_hoa_don d LEFT JOIN lich_hen a ON a.ma_lich_hen=d.ma_lich_hen WHERE d.ma_hoa_don=? ORDER BY d.ma_chi_tiet_hoa_don',[$id]);$revision=\App\Services\Spa\CheckoutService::revisionFor($invoice,$lines);$appointments=$invoice->trang_thai==='draft'?Services::checkout()->usedServices($invoice->ma_khach_hang,true):[];$bookedServices=$invoice->trang_thai==='draft'?Services::checkout()->bookedServices($invoice->ma_khach_hang):[];$products=DB::all('SELECT * FROM san_pham WHERE dang_ban=1');$packages=array_values(array_filter(DB::all('SELECT * FROM loai_the WHERE dang_ban=1'),function($p){try{Services::checkout()->package($p->ma_loai_the);return true;}catch(\App\Support\HttpException){return false;}}));$promotions=DB::all('SELECT * FROM khuyen_mai WHERE dang_ap_dung=1');$payment=DB::one('SELECT * FROM thanh_toan WHERE ma_hoa_don=?',[$id]);$refund=DB::one('SELECT * FROM dieu_chinh_hoa_don WHERE ma_hoa_don=?',[$id]);$collectorName=$payment?DB::scalar('SELECT ho_ten FROM nhan_vien WHERE ma_nhan_vien=?',[$payment->ma_nv_thu]):null;$requestedByName=$invoice->ma_nv_yeu_cau_huy?DB::scalar('SELECT ho_ten FROM nhan_vien WHERE ma_nhan_vien=?',[$invoice->ma_nv_yeu_cau_huy]):null;$adjustments=new InvoiceAdjustmentService();$balance=$adjustments->balance($id);$entries=$adjustments->entries($id);$canBuyProducts=Services::checkout()->canBuyProducts($invoice->ma_khach_hang);$customerBookingsUrl=route('ops.bookings',['q'=>$customer->so_dien_thoai]);$sepayConfig=Services::sepay()->publicConfig();return Response::view('operations.invoice',compact('revision','bookedServices','canBuyProducts','customerBookingsUrl','balance','entries','invoice','customer','lines','appointments','products','packages','promotions','payment','refund','collectorName','requestedByName','sepayConfig'));
    }
    public function invoiceLine(Request $r,int $id): Response { $this->permit($r,'money');$d=$this->data($r);Services::checkout()->addLine($id,$d['loai'],$d['tham_chieu'],$d['so_luong'],$r->user());return $this->result($r,'Đã thêm dòng hàng.','/admin/hoa-don/'.$id); }
    public function invoiceProducts(Request $r,int $id): Response
    {
        $this->permit($r,'money');
        $selected=$r->input('ma_san_pham');$quantities=$r->input('so_luong_my_pham');
        Domain::require(is_array($selected)&&count($selected)>=1&&count($selected)<=100,'Chọn từ 1 đến 100 loại mỹ phẩm.',422);
        Domain::require(is_array($quantities)&&count($quantities)<=100,'Số lượng mỹ phẩm không hợp lệ.',422);
        $products=[];
        foreach($selected as $reference){
            $item=Validator::validate(['ma_san_pham'=>$reference],['ma_san_pham'=>'required|integer|min:1']);
            $reference=$item['ma_san_pham'];
            Domain::require(!isset($products[$reference]),'Mỗi loại mỹ phẩm chỉ được chọn một lần.',422);
            $quantity=Validator::validate(['so_luong'=>$quantities[$reference]??null],['so_luong'=>'required|integer|min:1|max:99']);
            $products[$reference]=$quantity['so_luong'];
        }
        $count=Services::checkout()->addProducts($id,$products,$r->user());
        return $this->result($r,'Đã thêm '.$count.' loại mỹ phẩm vào hóa đơn.','/admin/hoa-don/'.$id,['so_my_pham_da_them'=>$count]);
    }
    public function invoiceRemove(Request $r,int $id,int $line): Response { $this->permit($r,'money');Services::checkout()->removeLine($id,$line,$r->user());return $this->result($r,'Đã xóa dòng hàng.','/admin/hoa-don/'.$id); }
    public function invoiceRefresh(Request $r,int $id): Response { $this->permit($r,'money');$d=$this->data($r);Services::checkout()->refresh($id,$r->user(),$d['ma_khuyen_mai']??null);return $this->result($r,'Đã cập nhật giá hiện tại.','/admin/hoa-don/'.$id); }
    public function invoicePay(Request $r,int $id): Response
    {
        $this->permit($r,'money');
        $d=$this->data($r);
        $revision=$r->input('revision');
        $paid=Services::checkout()->pay($id,$d['phuong_thuc'],$d['idempotency_key'],$r->boolean('xac_nhan'),
            $r->user(),is_string($revision)?$revision:'');
        if(!$paid){
            return $this->result($r,
                'Hóa đơn vừa được cập nhật. Chưa thu tiền. Vui lòng kiểm tra các dòng dịch vụ và tổng tiền mới, rồi xác nhận thanh toán lại.',
                '/admin/hoa-don/'.$id,['can_thanh_toan_lai'=>true]);
        }
        return $this->result($r,'Đã ghi nhận thanh toán.','/admin/hoa-don/'.$id);
    }
    public function invoiceVietQr(Request $r,int $id): Response
    {
        $this->permit($r,'money');
        $revision=$r->input('revision');
        $result=Services::sepay()->createSession($id,$r->user(),is_string($revision)?$revision:null);
        if(!empty($result['stale'])){
            return Response::json($result,$result['message'],[],409);
        }
        return Response::json($result,'Đã tạo mã VietQR.');
    }
    public function invoiceVietQrStatus(Request $r,int $id): Response
    {
        $this->permit($r,'money');
        return Response::json(Services::sepay()->status($id));
    }
    public function invoiceVoid(Request $r,int $id): Response { $this->permit($r,'manager');$d=$this->data($r);Services::voidInvoice()->void($id,$d['ly_do'],$d['phuong_thuc'],$d['idempotency_key'],$r->boolean('da_nhan_lai'),$r->boolean('xac_nhan'),$r->user());return $this->result($r,'Đã hủy và ghi nhận hoàn số tiền còn giữ.','/admin/hoa-don/'.$id); }

    public function invoiceDelete(Request $r,int $id): Response
    {
        $this->permit($r,'money');Services::checkout()->deleteDraft($id,$r->user());return $this->result($r,'Đã bỏ hóa đơn chưa xác nhận.','/admin/hoa-don');
    }
    public function invoiceRequestVoid(Request $r,int $id): Response
    {
        $this->permit($r,'money');$d=$r->validate(['ly_do'=>'required|string|min:10|max:500']);Services::checkout()->requestVoid($id,$d['ly_do'],$r->user());return $this->result($r,'Đã gửi yêu cầu hủy cho quản lý.','/admin/hoa-don/'.$id);
    }
    public function receipts(Request $r): Response
    {
        $this->permit($r,'report');
        $filters=$r->validate(['q'=>'nullable|string|max:100','trang_thai'=>'nullable|in:confirmed,draft']);
        $where=['1=1'];$params=[];
        $q=trim((string)($filters['q']??''));
        if($q!==''){
            $qId=ltrim($q,'#');
            if(str_starts_with($q,'#')&&$qId!==''&&ctype_digit($qId)){
                $where[]='(CAST(p.ma_phieu_nhap AS CHAR)=? OR n.ten LIKE ?)';
                $params[]=$qId;$params[]='%'.$q.'%';
            }elseif($qId!==''&&ctype_digit($qId)){
                $where[]='(CAST(p.ma_phieu_nhap AS CHAR) LIKE ? OR n.ten LIKE ?)';
                $params[]='%'.$qId.'%';$params[]='%'.$q.'%';
            }else{
                $where[]='n.ten LIKE ?';
                $params[]='%'.$q.'%';
            }
        }
        if(!empty($filters['trang_thai'])){$where[]='p.trang_thai=?';$params[]=$filters['trang_thai'];}
        $receipts=Paginator::query('SELECT p.*,n.ten,n.so_dien_thoai,n.dia_chi FROM phieu_nhap p JOIN nha_cung_cap n ON n.ma_nha_cung_cap=p.ma_nha_cung_cap WHERE '.implode(' AND ',$where).' ORDER BY p.ma_phieu_nhap DESC',$params,15);
        $stats=DB::one("SELECT COUNT(*) AS total,COALESCE(SUM(trang_thai='confirmed'),0) AS confirmed,COALESCE(SUM(trang_thai='draft'),0) AS draft FROM phieu_nhap");
        return Response::view('operations.receipts',compact('receipts','stats'));
    }
    public function suppliers(Request $r): Response
    {
        $this->permit($r,'report');
        $filters=$r->validate(['q'=>'nullable|string|max:100']);
        $where=['1=1'];$params=[];
        $q=trim((string)($filters['q']??''));
        if($q!==''){
            $where[]='(n.ten LIKE ? OR COALESCE(n.so_dien_thoai,\'\') LIKE ? OR COALESCE(n.dia_chi,\'\') LIKE ?)';
            $params[]='%'.$q.'%';$params[]='%'.$q.'%';$params[]='%'.$q.'%';
        }
        $suppliers=Paginator::query('SELECT n.*,(SELECT COUNT(*) FROM phieu_nhap p WHERE p.ma_nha_cung_cap=n.ma_nha_cung_cap) AS so_phieu_nhap FROM nha_cung_cap n WHERE '.implode(' AND ',$where).' ORDER BY n.dang_hoat_dong DESC,n.ten ASC,n.ma_nha_cung_cap DESC',$params,15);
        return Response::view('operations.suppliers',compact('suppliers','q'));
    }
    public function supplier(Request $r,int $id): Response
    {
        $this->permit($r,'report');
        $supplier=Domain::row('nha_cung_cap','ma_nha_cung_cap',$id);
        $receipts=Paginator::query('SELECT p.*,n.ho_ten AS ten_nv_lap FROM phieu_nhap p LEFT JOIN nhan_vien n ON n.ma_nhan_vien=p.ma_nv_lap WHERE p.ma_nha_cung_cap=? ORDER BY p.ma_phieu_nhap DESC',[$id],15);
        return Response::view('operations.supplier',compact('supplier','receipts'));
    }
    public function supplierUpdate(Request $r,int $id): Response
    {
        $this->permit($r,'manager');
        $d=$r->validate(['ten'=>'required|string|max:150','so_dien_thoai'=>'nullable|string|max:25','dia_chi'=>'nullable|string|max:500','dang_hoat_dong'=>'nullable|in:0,1']);
        (new ReceiptService())->updateSupplier($id,$d,$r->user());
        return $this->result($r,'Đã cập nhật thông tin nhà cung cấp.','/admin/phieu-nhap/nha-cung-cap/'.$id,['id'=>$id]);
    }
    public function receiptForm(Request $r): Response
    {
        $this->permit($r,'manager');
        $suppliers=DB::all('SELECT * FROM nha_cung_cap WHERE dang_hoat_dong=1 ORDER BY ten');
        $allSuppliers=DB::all('SELECT n.*,(SELECT COUNT(*) FROM phieu_nhap p WHERE p.ma_nha_cung_cap=n.ma_nha_cung_cap) AS so_phieu_nhap FROM nha_cung_cap n ORDER BY n.dang_hoat_dong DESC,n.ten ASC,n.ma_nha_cung_cap DESC');
        $drafts=DB::all("SELECT p.ma_phieu_nhap,p.created_at,n.ten AS ten_nha_cung_cap FROM phieu_nhap p JOIN nha_cung_cap n ON n.ma_nha_cung_cap=p.ma_nha_cung_cap WHERE p.trang_thai='draft' ORDER BY p.ma_phieu_nhap DESC LIMIT 20");
        return Response::view('operations.receipt-form',compact('suppliers','allSuppliers','drafts'));
    }
    public function receipt(Request $r,int $id): Response
    {
        $this->permit($r,'report');
        $receipt=Domain::row('phieu_nhap','ma_phieu_nhap',$id);
        $supplier=Domain::row('nha_cung_cap','ma_nha_cung_cap',$receipt->ma_nha_cung_cap);
        $lines=DB::all('SELECT d.*,s.ten,s.ma_hien_thi,s.don_vi_tinh FROM chi_tiet_phieu_nhap d JOIN san_pham s ON s.ma_san_pham=d.ma_san_pham WHERE d.ma_phieu_nhap=? ORDER BY d.ma_chi_tiet_phieu_nhap ASC',[$id]);
        $creatorName=DB::scalar('SELECT ho_ten FROM nhan_vien WHERE ma_nhan_vien=?',[$receipt->ma_nv_lap]);
        $confirmerName=$receipt->ma_nv_xac_nhan?DB::scalar('SELECT ho_ten FROM nhan_vien WHERE ma_nhan_vien=?',[$receipt->ma_nv_xac_nhan]):null;
        return Response::view('operations.receipt',compact('receipt','supplier','lines','creatorName','confirmerName'));
    }
    public function receiptEditForm(Request $r,int $id): Response
    {
        $this->permit($r,'manager');
        $receipt=Domain::row('phieu_nhap','ma_phieu_nhap',$id);
        Domain::require($receipt->trang_thai==='draft','Phiếu đã xác nhận không được sửa.');
        $supplier=Domain::row('nha_cung_cap','ma_nha_cung_cap',$receipt->ma_nha_cung_cap);
        $suppliers=DB::all('SELECT * FROM nha_cung_cap WHERE dang_hoat_dong=1 OR ma_nha_cung_cap=? ORDER BY ten',[$receipt->ma_nha_cung_cap]);
        $lines=DB::all('SELECT d.*,s.ten,s.ma_hien_thi,s.don_vi_tinh FROM chi_tiet_phieu_nhap d JOIN san_pham s ON s.ma_san_pham=d.ma_san_pham WHERE d.ma_phieu_nhap=? ORDER BY d.ma_chi_tiet_phieu_nhap ASC',[$id]);
        $products=DB::all('SELECT * FROM san_pham ORDER BY ten');
        return Response::view('operations.receipt-edit',compact('receipt','supplier','suppliers','lines','products'));
    }
    public function receiptAction(Request $r,string $action,?int $id=null): Response
    {
        abort_unless(in_array($action,['supplier','draft','update','line','confirm','cancel'],true),404);
        $this->permit($r,'manager');
        $service=new ReceiptService();
        abort_unless(in_array($action,['supplier','draft'],true)||$id!==null,404);
        if($action==='supplier'){
            $supId=$service->supplier($r->validate(['ten'=>'required|string|max:150','so_dien_thoai'=>'nullable|string|max:25','dia_chi'=>'nullable|string|max:500']),$r->user());
            $target=$r->input('redirect')==='suppliers'?'/admin/phieu-nhap/nha-cung-cap':'/admin/phieu-nhap/tao';
            return $this->result($r,'Đã thêm nhà cung cấp.',$target,['id'=>$supId]);
        }
        if($action==='draft'){
            $d=$r->validate(['ma_nha_cung_cap'=>'required|integer|min:1','ghi_chu'=>'nullable|string|max:500']);
            $id=$service->draft($d['ma_nha_cung_cap'],$d['ghi_chu']??null,$r->user());
            return $this->result($r,'Đã tạo phiếu nhập nháp.','/admin/phieu-nhap/'.$id.'/sua',['id'=>$id]);
        }
        if($action==='update'){
            $d=$r->validate(['ma_nha_cung_cap'=>'required|integer|min:1','ghi_chu'=>'nullable|string|max:500']);
            $service->update($id,$d['ma_nha_cung_cap'],$d['ghi_chu']??null,$r->user());
            return $this->result($r,'Đã cập nhật thông tin phiếu nhập.','/admin/phieu-nhap/'.$id.'/sua',['id'=>$id]);
        }
        if($action==='line'){
            $d=$r->validate(['ma_san_pham'=>'required|integer|min:1','so_luong'=>'required|integer|min:0|max:2147483647','gia_nhap'=>'required|integer|min:0|max:999999999999999']);
            $service->line($id,$d['ma_san_pham'],$d['so_luong'],$d['gia_nhap'],$r->user());
            return $this->result($r,'Đã cập nhật dòng hàng.','/admin/phieu-nhap/'.$id.'/sua',['id'=>$id]);
        }
        if($action==='cancel'){
            $service->cancel($id,$r->user());
            return $this->result($r,'Đã hủy phiếu nhập nháp.','/admin/phieu-nhap',['id'=>$id]);
        }
        $service->confirm($id,$r->user());
        return $this->result($r,'Đã xác nhận nhập kho.','/admin/phieu-nhap/'.$id,['id'=>$id]);
    }
    public function cards(Request $r): Response
    {
        $this->permit($r,'card.read');$where=['1=1'];$params=[];if($r->user()->vai_tro==='ky_thuat'){$where[]='t.ma_khach_hang IN (SELECT a.ma_khach_hang FROM lich_hen a JOIN lich_lam_viec s ON s.ma_lich_lam_viec=a.ma_lich_lam_viec WHERE s.ma_nhan_vien=?)';$params[]=$r->user()->ma_nhan_vien;}
        if($r->filled('q')){$where[]='(t.ma_the LIKE ? OR c.ho_ten LIKE ? OR c.so_dien_thoai LIKE ?)';array_push($params,...array_fill(0,3,'%'.$r->string('q').'%'));}$rows=Paginator::query('SELECT t.*,c.ho_ten,c.so_dien_thoai FROM the_lieu_trinh t JOIN khach_hang c ON c.ma_khach_hang=t.ma_khach_hang WHERE '.implode(' AND ',$where).' ORDER BY t.ma_the_lieu_trinh DESC',$params);foreach($rows as $card)$card->trang_thai_hien_thi=(new CardService())->displayState($card);return Response::view('operations.cards',compact('rows'));
    }
    public function cardUsages(Request $r): Response
    {
        $this->permit($r,'money');$where=['1=1'];$params=[];
        if($r->filled('q')){$where[]='(t.ma_the LIKE ? OR c.ho_ten LIKE ? OR c.so_dien_thoai LIKE ?)';array_push($params,...array_fill(0,3,'%'.mb_substr($r->string('q'),0,100).'%'));}
        $rows=Paginator::query('SELECT u.*,t.ma_the,t.ma_the_lieu_trinh,t.trang_thai_quan_tri,c.ho_ten,c.so_dien_thoai,d.ten_dich_vu_snapshot,d.so_luot_duoc_cap,d.so_luot_con_lai,(SELECT 1 FROM chi_tiet_hoa_don ch WHERE ch.ma_lich_hen=u.ma_lich_hen LIMIT 1) AS has_invoice,(SELECT dc.ma_dieu_chinh_the FROM dieu_chinh_the dc WHERE dc.ma_su_dung_the=u.ma_su_dung_the AND dc.loai=? AND dc.trang_thai=? LIMIT 1) AS pending_refund_id FROM lich_su_dung_the u JOIN chi_tiet_the d ON d.ma_chi_tiet_the=u.ma_chi_tiet_the JOIN the_lieu_trinh t ON t.ma_the_lieu_trinh=d.ma_the_lieu_trinh JOIN khach_hang c ON c.ma_khach_hang=t.ma_khach_hang WHERE '.implode(' AND ',$where).' ORDER BY u.ma_su_dung_the DESC',['hoan_luot','pending',...$params]);
        $mode='usage';return Response::view('operations.card-history',compact('rows','mode'));
    }
    public function cardRequests(Request $r): Response
    {
        $this->permit($r,'money');$where=["r.loai='gia_han'"];$params=[];
        if($r->filled('q')){$where[]='(t.ma_the LIKE ? OR c.ho_ten LIKE ? OR c.so_dien_thoai LIKE ?)';array_push($params,...array_fill(0,3,'%'.mb_substr($r->string('q'),0,100).'%'));}
        $rows=Paginator::query('SELECT r.*,t.ma_the,t.het_han_at,t.het_han_ban_dau_at,t.so_lan_gia_han,c.ho_ten,c.so_dien_thoai,n.ho_ten AS ten_nguoi_yeu_cau,nd.ho_ten AS ten_nguoi_duyet FROM dieu_chinh_the r JOIN the_lieu_trinh t ON t.ma_the_lieu_trinh=r.ma_the_lieu_trinh JOIN khach_hang c ON c.ma_khach_hang=t.ma_khach_hang LEFT JOIN nhan_vien n ON n.ma_nhan_vien=r.ma_nv_ghi_nhan LEFT JOIN nhan_vien nd ON nd.ma_nhan_vien=r.ma_nv_duyet WHERE '.implode(' AND ',$where).' ORDER BY r.ma_dieu_chinh_the DESC',$params);
        $pendingRefundCount=(int)DB::scalar("SELECT COUNT(*) FROM dieu_chinh_the WHERE loai='hoan_luot' AND trang_thai='pending'");
        $mode='renewals';return Response::view('operations.card-history',compact('rows','mode','pendingRefundCount'));
    }
    public function cardAdjustments(Request $r): Response
    {
        $this->permit($r,'money');
        $filters=$r->validate(['q'=>'nullable|string|max:100','loai'=>'nullable|in:gia_han,hoan_luot,thu_hoi','trang_thai'=>'nullable|in:pending,approved,rejected']);
        $where=['1=1'];$params=[];
        $q=trim((string)($filters['q']??''));
        if($q!==''){$where[]='(t.ma_the LIKE ? OR c.ho_ten LIKE ? OR c.so_dien_thoai LIKE ?)';array_push($params,...array_fill(0,3,'%'.$q.'%'));}
        if(!empty($filters['loai'])){$where[]='r.loai=?';$params[]=$filters['loai'];}
        if(!empty($filters['trang_thai'])){$where[]='r.trang_thai=?';$params[]=$filters['trang_thai'];}
        $rows=Paginator::query('SELECT r.*,t.ma_the,c.ho_ten,c.so_dien_thoai,n.ho_ten AS ten_nguoi_yeu_cau,nd.ho_ten AS ten_nguoi_duyet FROM dieu_chinh_the r JOIN the_lieu_trinh t ON t.ma_the_lieu_trinh=r.ma_the_lieu_trinh JOIN khach_hang c ON c.ma_khach_hang=t.ma_khach_hang LEFT JOIN nhan_vien n ON n.ma_nhan_vien=r.ma_nv_ghi_nhan LEFT JOIN nhan_vien nd ON nd.ma_nhan_vien=r.ma_nv_duyet WHERE '.implode(' AND ',$where).' ORDER BY r.ma_dieu_chinh_the DESC',$params);
        $pendingAdjustments=(int)DB::scalar("SELECT COUNT(*) FROM dieu_chinh_the WHERE trang_thai='pending'");
        $mode='adjustments';return Response::view('operations.card-history',compact('rows','mode','pendingAdjustments'));
    }
    public function card(Request $r,int $id): Response
    {
        $this->permit($r,'card.read');$card=Domain::row('the_lieu_trinh','ma_the_lieu_trinh',$id);$this->own($r,$card->ma_khach_hang);$customer=Domain::row('khach_hang','ma_khach_hang',$card->ma_khach_hang);$details=DB::all("SELECT d.*,(SELECT COUNT(*) FROM lich_su_dung_the u WHERE u.ma_chi_tiet_the=d.ma_chi_tiet_the AND u.trang_thai='held') AS held FROM chi_tiet_the d WHERE d.ma_the_lieu_trinh=?",[$id]);$usage=DB::all("SELECT u.*,(SELECT 1 FROM chi_tiet_hoa_don ch WHERE ch.ma_lich_hen=u.ma_lich_hen LIMIT 1) AS has_invoice,(SELECT dc.ma_dieu_chinh_the FROM dieu_chinh_the dc WHERE dc.ma_su_dung_the=u.ma_su_dung_the AND dc.loai='hoan_luot' AND dc.trang_thai='pending' LIMIT 1) AS pending_refund_id FROM lich_su_dung_the u WHERE u.ma_chi_tiet_the IN (SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh=?) ORDER BY u.ma_su_dung_the DESC",[$id]);$adjustments=DB::all('SELECT d.*,req.ho_ten AS ten_nguoi_yeu_cau,decider.ho_ten AS ten_nguoi_duyet FROM dieu_chinh_the d LEFT JOIN nhan_vien req ON req.ma_nhan_vien=d.ma_nv_ghi_nhan LEFT JOIN nhan_vien decider ON decider.ma_nhan_vien=d.ma_nv_duyet WHERE d.ma_the_lieu_trinh=? ORDER BY d.ma_dieu_chinh_the DESC',[$id]);$state=(new CardService())->displayState($card);return Response::view('operations.card',compact('card','customer','details','usage','adjustments','state'));
    }
    public function cardRequest(Request $r,int $id): Response { $this->permit($r,'card.request');$d=$this->data($r);if(!in_array($d['loai'],['gia_han','hoan_luot'],true))$this->permit($r,'manager');(new CardService())->request($id,$d['loai'],$d['ly_do'],$r->user(),$d['ma_su_dung_the']??null);$label=match($d['loai']){'gia_han'=>'gia hạn','hoan_luot'=>'hoàn lượt',default=>'thu hồi'};return $this->result($r,'Đã gửi yêu cầu '.$label.' để quản lý xác nhận duyệt hoặc từ chối.','/admin/the-lieu-trinh/'.$id); }
    public function cardDecide(Request $r,int $id,string $decision): Response { $this->permit($r,'manager');$d=$this->data($r);$a=Domain::row('dieu_chinh_the','ma_dieu_chinh_the',$id);(new CardService())->decide($id,$decision==='duyet',(string)($d['ly_do']??''),$r->user());return $this->result($r,'Đã ghi nhận quyết định.','/admin/the-lieu-trinh/'.$a->ma_the_lieu_trinh); }
    public function inventory(Request $r): Response
    {
        $this->permit($r,'report');$r->validate(['tu'=>'nullable|date_format:Y-m-d','den'=>'nullable|date_format:Y-m-d']);if($r->filled('tu')&&$r->filled('den'))Domain::require($r->string('den')>=$r->string('tu'),'Ngày kết thúc phải từ ngày bắt đầu trở đi.',422);$where=['1=1'];$params=[];if($r->filled('tu')){$where[]='b.created_at>=?';$params[]=Domain::stamp(Domain::local($r->string('tu').' 00:00'));}if($r->filled('den')){$where[]='b.created_at<?';$params[]=Domain::stamp(Domain::local($r->string('den').' 00:00')->addDay());}$products=DB::all('SELECT * FROM san_pham');$rows=Paginator::query('SELECT b.*,s.ten FROM bien_dong_kho b JOIN san_pham s ON s.ma_san_pham=b.ma_san_pham WHERE '.implode(' AND ',$where).' ORDER BY b.ma_bien_dong_kho DESC',$params,20);return Response::view('operations.inventory',compact('products','rows'));
    }
    public function inventoryStore(Request $r): Response { $this->permit($r,'manager');$d=$this->data($r);if($d['loai']==='dieu_chinh')(new InventoryService())->adjust($d['ma_san_pham'],$d['so_luong'],true,$d['ly_do'],$r->user());else (new InventoryService())->loss($d['ma_san_pham'],$d['so_luong'],$d['loai'],$d['ly_do'],$r->user());return $this->result($r,'Đã ghi biến động kho.','/admin/kho'); }
    public function report(Request $r): Response { $this->permit($r,'report');$r->validate(['tu'=>'nullable|date_format:Y-m-d','den'=>'nullable|date_format:Y-m-d']);$now=Time::now('Asia/Ho_Chi_Minh');$report=(new ReportService())->period($r->string('tu',$now->startOfMonth()->toDateString()),$r->string('den',$now->toDateString()),$r->user());return $r->expectsJson()?Response::json($report):Response::view('operations.report',compact('report')); }
    public function contactSettings(Request $r): Response
    {
        $this->permit($r,'manager');
        $settings=(new ContactSettingsService())->current();
        if($r->expectsJson())return Response::json($settings);
        return Response::view('operations.contact-settings',compact('settings'));
    }
    public function contactSettingsUpdate(Request $r): Response
    {
        $this->permit($r,'manager');
        $d=$r->validate(['zalo_so'=>'nullable|string|max:120','facebook_url'=>'nullable|string|max:255']);
        $saved=(new ContactSettingsService())->update($d,$r->user());
        return $this->result($r,'Đã cập nhật kênh liên hệ Zalo và Facebook.','/admin/kenh-lien-he',$saved);
    }
    public function sepaySettings(Request $r): Response
    {
        $this->permit($r,'manager');
        $settings=(new SepaySettingsService())->current();
        if($r->expectsJson())return Response::json($settings);
        return Response::view('operations.sepay-settings',['settings'=>$settings,'banks'=>SepaySettingsService::BANKS]);
    }
    public function sepaySettingsUpdate(Request $r): Response
    {
        $this->permit($r,'manager');
        $input=[
            'bank_code'=>$r->input('bank_code'),
            'account_number'=>$r->input('account_number'),
            'account_name'=>$r->input('account_name'),
            'code_prefix'=>$r->input('code_prefix'),
            'expire_minutes'=>$r->input('expire_minutes'),
            'webhook_api_key'=>$_POST['webhook_api_key']??null,
            'xoa_webhook_api_key'=>$r->input('xoa_webhook_api_key'),
        ];
        $saved=(new SepaySettingsService())->update($input,$r->user());
        return $this->result($r,'Đã lưu cấu hình thanh toán VietQR (SePay).','/admin/cau-hinh-sepay',$saved);
    }
    public function dashboard(Request $r): Response
    {
        $today=Time::now('Asia/Ho_Chi_Minh')->startOfDay();$params=[Domain::stamp($today->utc()),Domain::stamp($today->addDay()->utc())];$base=' FROM lich_hen a LEFT JOIN lich_lam_viec w ON w.ma_lich_lam_viec=a.ma_lich_lam_viec';$where=' WHERE a.bat_dau_at>=? AND a.bat_dau_at<?';if($r->user()->vai_tro==='ky_thuat'){$where.=' AND w.ma_nhan_vien=?';$params[]=$r->user()->ma_nhan_vien;}
        $stats=['san_pham_ton_thap'=>(int)DB::scalar('SELECT COUNT(*) FROM san_pham WHERE ton_kho<=ton_toi_thieu'),'dich_vu'=>(int)DB::scalar('SELECT COUNT(*) FROM dich_vu WHERE dang_hoat_dong=1'),'goi_the'=>(int)DB::scalar('SELECT COUNT(*) FROM loai_the WHERE dang_ban=1'),'my_pham'=>(int)DB::scalar('SELECT COUNT(*) FROM san_pham WHERE dang_ban=1'),'nhan_su'=>(int)DB::scalar("SELECT COUNT(*) FROM nhan_vien WHERE trang_thai='active'"),'lich_hom_nay'=>(int)DB::scalar('SELECT COUNT(*)'.$base.$where,$params),'cho_xac_nhan'=>(int)DB::scalar("SELECT COUNT(*)".$base.$where." AND a.trang_thai='pending'",$params),'the_active'=>(int)DB::scalar("SELECT COUNT(*) FROM the_lieu_trinh t WHERE trang_thai_quan_tri='active' AND het_han_at>? AND EXISTS(SELECT 1 FROM chi_tiet_the d WHERE d.ma_the_lieu_trinh=t.ma_the_lieu_trinh AND d.so_luot_con_lai>0)",[Domain::stamp(Domain::now())]),'yeu_cau_the_cho_duyet'=>(new OperationsPolicy())->allows($r->user(),'manager')?(int)DB::scalar("SELECT COUNT(*) FROM dieu_chinh_the WHERE trang_thai='pending'"):0];
        $recent=DB::all('SELECT a.ma_lich_hen,a.bat_dau_at,a.trang_thai,a.nguon,c.ho_ten AS khach_hang,c.so_dien_thoai,s.ten AS dich_vu,w.ma_nhan_vien'.$base.' JOIN khach_hang c ON c.ma_khach_hang=a.ma_khach_hang JOIN dich_vu s ON s.ma_dich_vu=a.ma_dich_vu'.$where.' ORDER BY a.bat_dau_at LIMIT 8',$params);$revenue=null;
        if((new OperationsPolicy())->allows($r->user(),'report')){$range=[Domain::stamp($today->startOfMonth()->utc()),Domain::stamp($today->startOfMonth()->addMonth()->utc())];$received=DB::scalar('SELECT COALESCE(SUM(so_tien),0) FROM thanh_toan WHERE thu_at>=? AND thu_at<?',$range);$refunded=DB::scalar('SELECT COALESCE(SUM(so_tien_hoan),0) FROM dieu_chinh_hoa_don WHERE hoan_at>=? AND hoan_at<?',$range);$cash=InvoiceAdjustmentService::cash($range);$revenue=bcsub(bcadd((string)$received,$cash['extra'],0),bcadd((string)$refunded,$cash['refunded'],0),0);}return Response::view('admin.dashboard',compact('stats','recent','revenue'));
    }
}
