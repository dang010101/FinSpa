<?php
namespace App\Support;
final class Request
{
    public string $name='';public array $parameters=[];public readonly string $path;
    public function __construct(){ $this->path=rawurldecode(parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)); }
    public function input(string $key,mixed $default=null): mixed { return $_POST[$key]??$_GET[$key]??$default; }
    public function string(string $key,string $default=''): string { $v=$this->input($key,$default);return is_scalar($v)?(string)$v:$default; }
    public function integer(string $key,int $default=0): int { return (int)$this->string($key,(string)$default); }
    public function boolean(string $key): bool { return in_array($this->input($key),[true,1,'1','true','on','yes'],true); }
    public function filled(string $key): bool { return $this->input($key)!==null&&$this->input($key)!==''; }
    public function user(): ?object { return Auth::user(); }
    public function ip(): string { return $_SERVER['REMOTE_ADDR']??'127.0.0.1'; }
    public function expectsJson(): bool { return str_starts_with($this->path,'/webhook/')||str_contains(strtolower($_SERVER['HTTP_ACCEPT']??''),'application/json')||strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='xmlhttprequest'; }
    public function validate(array $rules): array { return Validator::validate($_POST+$_GET,$rules); }
    public function route(string $key): mixed { return $this->parameters[$key]??null; }
    public function routeIs(string $pattern): bool { return fnmatch($pattern,$this->name); }
}
