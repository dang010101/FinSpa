<?php
namespace App\Support;
use App\Services\Spa\CatalogService;
final class Router
{
    private static ?array $routes=null;
    public static function routes(): array { return self::$routes??=require BASE_PATH.'/config/routes.php'; }
    public static function url(string $name,array|int|string $params=[]): string
    {
        foreach(self::routes()as $r)if($r[2]===$name){$path=$r[1];$params=is_array($params)?$params:[$params];$path=preg_replace_callback('~/?\{(\w+)(\?)?\}~',static function($m)use(&$params){$k=$m[1];if(array_key_exists($k,$params)){$v=$params[$k];unset($params[$k]);}elseif(array_key_exists(0,$params))$v=array_shift($params);elseif(isset($m[2]))return '';else throw new \LogicException('Thiếu tham số route '.$k);return '/'.rawurlencode((string)$v);},$path);return $path.($params?'?'.http_build_query($params):'');}
        throw new \LogicException('Tên route không tồn tại: '.$name);
    }
    public static function dispatch(Request $request): Response
    {
        $path=rtrim($request->path,'/')?:'/';$method=$_SERVER['REQUEST_METHOD']??'GET';$methodMismatch=false;
        foreach(self::routes()as $route){[$verb,$pattern,$name,$class,$action,$protection]=$route;
            $names=[];$regex=preg_replace_callback('~/?\{(\w+)(\?)?\}~',static function($m)use(&$names){$names[]=$m[1];$part=match($m[1]){'id','line'=>'[1-9][0-9]*','code'=>'(?:[A-Z0-9]{8}|[A-Z0-9]{12})','action'=>'xac-nhan|doi-lich|check-in|bat-dau|hoan-thanh|huy|khong-den|lien-he|duyet-phi|supplier|draft|update|line|confirm|cancel','decision'=>'duyet|tu-choi','kind'=>implode('|',array_keys(CatalogService::TYPES))};return isset($m[2])?'(?:/('.$part.'))?':'/('.$part.')';},$pattern);
            if(!preg_match('~^'.$regex.'$~D',$path,$matches))continue;
            if($verb!==$method){$methodMismatch=true;continue;}
            $request->name=$name;$params=[];foreach($names as $i=>$key)if(isset($matches[$i+1])&&$matches[$i+1]!=='')$params[$key]=in_array($key,['id','line'])?(int)$matches[$i+1]:$matches[$i+1];$request->parameters=$params;
            if($method==='POST' && $protection!=='webhook')Auth::csrf();
            if($protection && $protection!=='webhook'){if(!Auth::user()&&!$request->expectsJson())return Response::redirect('/dang-nhap');Auth::requireUser(false);if($protection===true && Auth::user()->buoc_doi_mat_khau){if($request->expectsJson())Auth::requireUser();return Response::redirect('/doi-mat-khau');}}
            return (new $class())->$action($request,...array_values($params));
        }
        throw new HttpException($methodMismatch?405:404,'Không tìm thấy dữ liệu hoặc trang yêu cầu.');
    }
}
