<?php
namespace App\Support;
/** flock giữ nguyên cửa sổ giới hạn giữa nhiều process Apache/CLI. */
final class RateLimiter
{
    public static function mutate(string $key,callable $callback): mixed
    {
        $dir=BASE_PATH.'/storage/'.(defined('FINSPA_TESTING')&&FINSPA_TESTING?'test-rate-limits':'rate-limits');if(!is_dir($dir))mkdir($dir,0700,true);
        $file=fopen($dir.'/'.hash('sha256',$key).'.json','c+');
        if(!$file||!flock($file,LOCK_EX))throw new \RuntimeException('Không khóa được rate limiter.');
        try{$raw=stream_get_contents($file);$state=$raw?json_decode($raw,true):null;if(!$state||$state['until']<=time())$state=['count'=>0,'until'=>0];$result=$callback($state);rewind($file);ftruncate($file,0);fwrite($file,json_encode($state,JSON_THROW_ON_ERROR));fflush($file);return $result;}
        finally{flock($file,LOCK_UN);fclose($file);}
    }
    public static function consume(string $key,int $max,int $seconds): void
    {
        self::mutate($key,static function(&$s)use($max,$seconds){if($s['count']>=$max)throw new HttpException(429,'Quá nhiều yêu cầu. Vui lòng thử lại sau.');if(!$s['count'])$s['until']=time()+$seconds;$s['count']++;});
    }
}
