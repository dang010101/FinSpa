<?php
function e(mixed $v): string { return htmlspecialchars((string)($v??''),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'); }
function request_id(): string { static $id; return $id ??= uuid(); }
function uuid(): string { $b=random_bytes(16);$b[6]=chr((ord($b[6])&15)|64);$b[8]=chr((ord($b[8])&63)|128);$h=bin2hex($b);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20); }
function abort(int $status,string $message=''): never { throw new App\Support\HttpException($status,$message); }
function abort_unless(bool $ok,int $status,string $message=''): void { if(!$ok)abort($status,$message); }
function data_get(mixed $data,string $key,mixed $default=null): mixed { return is_array($data)?($data[$key]??$default):($data->{$key}??$default); }
function text_limit(string $s,int $n): string { return mb_strlen($s)>$n?mb_substr($s,0,$n).'...':$s; }
function view_list(array|App\Support\ViewList $items): App\Support\ViewList { return $items instanceof App\Support\ViewList?$items:new App\Support\ViewList($items); }
function request(?string $key=null,mixed $default=null): mixed { static $r;$r??=new App\Support\Request();return $key===null?$r:$r->input($key,$default); }
function now(string $zone='UTC'): App\Support\Time { return App\Support\Time::now($zone); }
function asset(string $path): string { return '/'.ltrim($path,'/'); }
function route(string $name,array|int|string $params=[]): string { return App\Support\Router::url($name,$params); }
function old(string $key,mixed $default=null): mixed { return $_SESSION['_old'][$key]??$default; }
function session(string $key,mixed $default=null): mixed { return $_SESSION[$key]??$default; }
function csrf_token(): string { return $_SESSION['_csrf']??''; }
function csrf_field(): string { return '<input type="hidden" name="_token" value="'.e(csrf_token()).'">'; }
function json_html(mixed $v): string { return json_encode($v,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); }
function frontend_assets(): string { static $manifest; $manifest??=json_decode(file_get_contents(BASE_PATH.'/public/build/manifest.json'),true,512,JSON_THROW_ON_ERROR); return '<link rel="stylesheet" href="/build/'.e($manifest['resources/scss/app.scss']['file']).'"><script type="module" src="/build/'.e($manifest['resources/js/app.js']['file']).'"></script>'; }
function auth(): object { return new class { public function user(): ?object { $u=App\Support\Auth::user();if(!$u)return null;return new class($u) extends stdClass { public function __construct(object $u){foreach((array)$u as $k=>$v)$this->$k=$v;}public function isKyThuat(): bool{return $this->vai_tro==='ky_thuat';}public function roleLabel():string{return App\Support\SpaFormat::status($this->vai_tro);} }; }public function check():bool{return App\Support\Auth::user()!==null;} }; }
function partial(string $name,array $data=[],array $scope=[]): void
{
    if(!preg_match('/^[a-zA-Z0-9_.-]+$/D',$name))throw new LogicException('Template khÃ´ng há»£p lá»‡.');
    $__viewPath=BASE_PATH.'/views/'.str_replace('.','/',$name).'.php';
    unset($scope['__viewPath'],$data['__viewPath']);
    extract($scope,EXTR_SKIP);extract($data,EXTR_OVERWRITE);
    $errors=new class {public function messages(): array{return $_SESSION['_errors']??[];}public function all(): array{return array_merge([], ...array_values($this->messages()));}public function any():bool{return (bool)$this->messages();}public function has(string $key):bool{return isset($this->messages()[$key]);}public function first(string $key):string{return $this->messages()[$key][0]??'';} };
    require $__viewPath;
}
function component(string $name,array $props=[]): void
{
    $attributes=new class($props) {public function __construct(private array $props){}public function class(array $classes): string{$allowed=['class','id','aria-label'];$s='class="'.e(trim(implode(' ',$classes).' '.($this->props['class']??''))).'"';foreach(['id','aria-label']as $key)if(isset($this->props[$key]))$s.=' '.$key.'="'.e($this->props[$key]).'"';return $s;} };
    partial('components.'.$name,$props+['attributes'=>$attributes]);
}
