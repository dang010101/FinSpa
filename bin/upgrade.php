<?php
require dirname(__DIR__).'/bootstrap.php';
use App\Support\{Database,SchemaUpgrade,Maintenance};
if(PHP_SAPI!=='cli')exit(1);
if(in_array('--test',$argv,true))define('FINSPA_TESTING',true);
try{
    if(!(defined('FINSPA_TESTING')&&FINSPA_TESTING)){
        $options=getopt('',['backup:']);$backup=$options['backup']??'';
        $meta=is_file($backup.'.json')?json_decode(file_get_contents($backup.'.json'),true,512,JSON_THROW_ON_ERROR):[];
        if(!is_file($backup)||($meta['format']??'')!=='finspa-mysqldump-v2'||!isset($meta['sha256'])||!hash_equals($meta['sha256'],hash_file('sha256',$backup))||($meta['database']??'')!==Database::settings()['name'])throw new RuntimeException('Cần --backup=<dump.sql> hợp lệ từ bin/backup.php trước khi nâng cấp.');
        if(($meta['manifest']??null)!==Maintenance::dumpManifest($backup))throw new RuntimeException('Manifest backup không khớp dump.');
    }
    SchemaUpgrade::run();echo "Schema v11 ready (33 application tables).\n";
}catch(Throwable $e){fwrite(STDERR,'Upgrade failed: '.$e->getMessage().PHP_EOL);exit(1);}
