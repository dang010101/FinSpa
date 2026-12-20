<?php
require dirname(__DIR__).'/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
$record=static function(string $status,?int $count=null): void {
    $row=['at_utc'=>gmdate('c'),'pid'=>getmypid(),'status'=>$status,'processed'=>$count,'php'=>PHP_BINARY,'ini'=>php_ini_loaded_file(),'database'=>App\Support\Database::settings()['name']];
    if(file_put_contents(BASE_PATH.'/storage/logs/expiry-task.jsonl',json_encode($row,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR).PHP_EOL,FILE_APPEND|LOCK_EX)===false)throw new RuntimeException('Cannot record expiry execution');
};
try {
    App\Support\Database::settings();$lock=fopen(BASE_PATH.'/storage/expire.lock','c');
    if(!$lock)throw new RuntimeException('Cannot open expiry lock');
    if(!flock($lock,LOCK_EX|LOCK_NB)){echo "Expiry task already running; skipped.\n";exit(0);}
    $count=App\Controllers\Services::booking()->expire();
    $record('ok',$count);
    echo 'Đã xử lý '.$count." lịch hẹn hết hiệu lực.\n";
    flock($lock,LOCK_UN);fclose($lock);
}catch(Throwable $e){try{$record('failed');}catch(Throwable){}fwrite(STDERR,'Expiry failed: '.$e->getMessage().PHP_EOL);exit(1);}
