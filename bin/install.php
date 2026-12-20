<?php
require dirname(__DIR__).'/bootstrap.php';
use App\Support\Database as DB;
if(PHP_SAPI!=='cli')exit(1);
if(in_array('--test',$argv,true))define('FINSPA_TESTING',true);
try {
    if(PHP_VERSION_ID<80400||PHP_VERSION_ID>=80500)throw new RuntimeException('Cần PHP 8.4.x.');
    DB::settings();
    $count=(int)DB::scalar('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()');
    if($count)throw new RuntimeException('DB đích phải trống; không ghi đè/xóa dữ liệu.');
    $schema=preg_replace('/^--.*$/m','',file_get_contents(BASE_PATH.'/database/schema.sql'));
    foreach(explode(';',$schema)as $sql)if(trim($sql)!=='')DB::pdo()->exec($sql);
    echo "Imported schema v11 (33 application tables).\n";
}catch(Throwable $e){fwrite(STDERR,'Install failed: '.$e->getMessage().PHP_EOL);exit(1);}
