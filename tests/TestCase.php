<?php
namespace Tests;
use App\Support\{Database as DB,Time};

abstract class TestCase
{
    public static int $assertions=0;
    private array $cleanup=[];
    protected string $cookie='';protected bool $omitCsrf=false;
    protected function setUp(): void
    {
        if(!defined('FINSPA_TESTING')||!FINSPA_TESTING||DB::settings()['name']!=='finspa_phpthuan_test'||DB::scalar('SELECT DATABASE()')!=='finspa_phpthuan_test')throw new \RuntimeException('Refusing reset outside isolated test DB.');
        DB::execute('SET FOREIGN_KEY_CHECKS=0');try{foreach(array_keys(DB::schema())as $table)DB::execute('TRUNCATE TABLE '.DB::identifier($table));}finally{DB::execute('SET FOREIGN_KEY_CHECKS=1');}
        TestServices::$overrides=[];Time::setTestNow();$this->cookie=tempnam(BASE_PATH.'/storage','http-cookie-');
        \App\Support\Config::setTestOverride(null);
        $cfgFile=BASE_PATH.'/storage/http-test-config.json';if(is_file($cfgFile))unlink($cfgFile);
        foreach(glob(BASE_PATH.'/storage/test-rate-limits/*.json')as $file)unlink($file);
    }
    protected function tearDown(): void { foreach($this->cleanup as $fn)$fn();if(is_file($this->cookie))unlink($this->cookie);Time::setTestNow();\App\Support\Config::setTestOverride(null);$cfgFile=BASE_PATH.'/storage/http-test-config.json';if(is_file($cfgFile))unlink($cfgFile); }
    protected function setTestConfig(?array $overrides): void
    {
        \App\Support\Config::setTestOverride($overrides);
        $cfgFile=BASE_PATH.'/storage/http-test-config.json';
        if($overrides===null){if(is_file($cfgFile))unlink($cfgFile);}
        else file_put_contents($cfgFile,json_encode($overrides,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
    }
    public function run(string $method): void { try{$this->setUp();$this->$method();}finally{$this->tearDown();} }
    protected function beforeApplicationDestroyed(callable $fn): void { $this->cleanup[]=$fn; }
    protected function actingAs(object $user): static
    {
        $this->get('/dang-nhap');$this->post('/dang-nhap',['ten_dang_nhap'=>$user->ten_dang_nhap,'password'=>'TestPassword123!'])->assertStatus(302);return $this;
    }
    protected function get(string $url,array $extraHeaders=[]): TestResponse { return $this->http('GET',$url,[],false,$extraHeaders); }
    protected function getJson(string $url,array $extraHeaders=[]): TestResponse { return $this->http('GET',$url,[],true,$extraHeaders); }
    protected function post(string $url,array $data=[],array $extraHeaders=[]): TestResponse { return $this->http('POST',$url,$data,false,$extraHeaders); }
    protected function postJson(string $url,array $data=[],array $extraHeaders=[]): TestResponse { return $this->http('POST',$url,$data,true,$extraHeaders); }
    protected function http(string $method,string $url,array $data=[],bool $json=false,array $extraHeaders=[]): TestResponse
    {
        file_put_contents(BASE_PATH.'/storage/http-test-clock.txt',Time::now()->format('Y-m-d H:i:s.uP'));
        $base='http://127.0.0.1:8087';$headers=[];$csrf='';
        if($method==='POST'&&!$this->omitCsrf){$probe=$this->http('GET','/dang-nhap');preg_match('/(?:name="_token" value|name="csrf-token" content)="([^"]+)"/',$probe->body,$m);$csrf=$m[1]??'';if(!$csrf){$probe=$this->http('GET','/doi-mat-khau');preg_match('/(?:name="_token" value|name="csrf-token" content)="([^"]+)"/',$probe->body,$m);$csrf=$m[1]??'';}$data['_token']=$csrf;}
        $ch=curl_init($base.$url);curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$this->cookie,CURLOPT_COOKIEJAR=>$this->cookie,CURLOPT_TIMEOUT=>20,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_HEADERFUNCTION=>static function($ch,$line)use(&$headers){$p=explode(':',$line,2);if(count($p)===2)$headers[strtolower(trim($p[0]))]=trim($p[1]);return strlen($line);}]);
        $hasFiles=false;foreach($data as &$value)if($value instanceof UploadedFile){$value=new \CURLFile($value->path,'application/octet-stream',$value->name);$hasFiles=true;}unset($value);
        $requestHeaders=$json?['Accept: application/json']:[];
        foreach($extraHeaders as $h)$requestHeaders[]=$h;
        if($method==='POST'){curl_setopt($ch,CURLOPT_POST,true);if($hasFiles)curl_setopt($ch,CURLOPT_POSTFIELDS,$data);elseif($json){$requestHeaders[]='Content-Type: application/json';curl_setopt($ch,CURLOPT_POSTFIELDS,json_encode($data,JSON_THROW_ON_ERROR));}else curl_setopt($ch,CURLOPT_POSTFIELDS,http_build_query($data));}
        curl_setopt($ch,CURLOPT_HTTPHEADER,$requestHeaders);$body=curl_exec($ch);if($body===false)throw new \RuntimeException('HTTP test connection failed: '.curl_error($ch));$status=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);return new TestResponse($status,$body,$headers);
    }
    public function assertMatchesRegularExpression(string $pattern,string $value): void { $this->assertSame(1,preg_match($pattern,$value)); }
    protected function fail(string $message): never { throw new \RuntimeException($message); }
    public function assertSame(mixed $a,mixed $b,string $m=''): void { self::$assertions++;if($a!==$b)$this->fail($m.' expected '.var_export($a,true).' got '.var_export($b,true)); }
    public function assertNotSame(mixed $a,mixed $b,string $m=''): void { self::$assertions++;if($a===$b)$this->fail($m.' values unexpectedly identical'); }
    public function assertTrue(mixed $v,string $m=''): void { $this->assertSame(true,$v,$m); }
    public function assertFalse(mixed $v,string $m=''): void { $this->assertSame(false,$v,$m); }
    public function assertNull(mixed $v,string $m=''): void { $this->assertSame(null,$v,$m); }
    public function assertNotNull(mixed $v,string $m=''): void { $this->assertNotSame(null,$v,$m); }
    public function assertContains(mixed $v,array $all,string $m=''): void { $this->assertTrue(in_array($v,$all,true),$m); }
    public function assertNotContains(mixed $v,array $all,string $m=''): void { $this->assertFalse(in_array($v,$all,true),$m); }
    public function assertGreaterThan(mixed $a,mixed $b,string $m=''): void { $this->assertTrue($b>$a,$m); }
    public function assertStringContainsString(string $needle,string $haystack,string $m=''): void { $this->assertTrue(str_contains($haystack,$needle),$m.' missing '.$needle); }
    public function assertStringNotContainsString(string $needle,string $haystack,string $m=''): void { $this->assertFalse(str_contains($haystack,$needle),$m.' contains '.$needle); }
    public function assertStringStartsWith(string $needle,string $haystack,string $m=''): void { $this->assertTrue(str_starts_with($haystack,$needle),$m); }
}
