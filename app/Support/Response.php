<?php
namespace App\Support;
final class Response
{
    public function __construct(public string $body='',public int $status=200,public array $headers=[]){}
    public static function json(mixed $data=null,string $message='',array $errors=[],int $status=200): self { return new self(json_encode(['data'=>$data,'message'=>$message,'errors'=>$errors?:new \stdClass()],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$status,['Content-Type'=>'application/json; charset=utf-8']); }
    public static function view(string $name,array $data=[],int $status=200): self { return new self(View::render($name,$data),$status,['Content-Type'=>'text/html; charset=utf-8']); }
    public static function redirect(string $url,?string $message=null): self { if($message!==null)$_SESSION['status']=$message;return new self('',302,['Location'=>$url]); }
    public function send(): void { if($this->status===419)header('HTTP/1.1 419 Page Expired',true,419);else http_response_code($this->status);foreach($this->headers as $k=>$v)header($k.': '.$v);echo $this->body; }
}
