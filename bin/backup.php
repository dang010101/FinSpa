<?php
require dirname(__DIR__).'/bootstrap.php';
use App\Support\{Database as DB,Maintenance};
if(PHP_SAPI!=='cli')exit(1);
try{$opt=getopt('',['mysql-bin:']);$c=DB::settings();$pdo=DB::pdo();Maintenance::limitedAccount($pdo,$c['name']);$actual=Maintenance::actualTables($pdo);$dir=BASE_PATH.'/storage/backups';if(!is_dir($dir))mkdir($dir,0700,true);$path=$dir.'/finspa-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(3)).'.sql';$binary=rtrim($opt['mysql-bin']??'','/\\').'/mysqldump.exe';
    Maintenance::runClient($binary,$c,Maintenance::dumpArguments($c['name'],$path));
    $manifest=Maintenance::dumpManifest($path);if($manifest['table_list']!==$actual)throw new \RuntimeException('Manifest dump không khớp danh sách bảng hiện có.');
    $meta=['format'=>'finspa-mysqldump-v2','database'=>$c['name'],'sha256'=>hash_file('sha256',$path),'schema'=>Maintenance::schemaFingerprint($pdo),'manifest'=>$manifest,'created_utc'=>gmdate('c')];file_put_contents($path.'.json',json_encode($meta,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));file_put_contents($path.'.sha256',$meta['sha256'].'  '.basename($path).PHP_EOL);echo $path.PHP_EOL;
}catch(Throwable $e){if(isset($path)&&is_file($path))unlink($path);if(isset($path)&&is_file($path.'.json'))unlink($path.'.json');fwrite(STDERR,'Backup failed: '.$e->getMessage().PHP_EOL);exit(1);}
