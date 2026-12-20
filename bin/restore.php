<?php
require dirname(__DIR__).'/bootstrap.php';
use App\Support\{Database as DB,Maintenance};
if(PHP_SAPI!=='cli')exit(1);
if(in_array('--test',$argv,true))define('FINSPA_TESTING',true);
try{$opt=getopt('',['mysql-bin:','file:','test']);$path=$opt['file']??'';if(!is_file($path)||!is_file($path.'.json'))throw new RuntimeException('Cần SQL backup và metadata .json.');$meta=json_decode(file_get_contents($path.'.json'),true,512,JSON_THROW_ON_ERROR);$format=$meta['format']??'';
    if($format==='finspa-mysqldump-v1')throw new RuntimeException('Backup định dạng v1 không có manifest dòng nên không thể xác minh dữ liệu nguồn; từ chối. Tạo lại backup v2 bằng bin/backup.php.');
    if($format!=='finspa-mysqldump-v2'||($meta['database']??'')!=='finspa_phpthuan'||!hash_equals((string)($meta['sha256']??''),hash_file('sha256',$path)))throw new RuntimeException('Checksum/nguồn backup không hợp lệ.');
    $manifest=$meta['manifest']??null;if(!is_array($manifest)||!isset($manifest['tables'],$manifest['table_list'])||!is_array($manifest['tables'])||!is_array($manifest['table_list'])||$manifest['table_list']!==array_keys($manifest['tables']))throw new RuntimeException('Manifest backup v2 không hợp lệ.');
    $sorted=$manifest['table_list'];sort($sorted,SORT_STRING);if($sorted!==$manifest['table_list'])throw new RuntimeException('Manifest backup v2 không được sắp xếp.');
    if(defined('FINSPA_TESTING')&&FINSPA_TESTING){$p=DB::pdo();$c=DB::settings();Maintenance::limitedAccount($p,$c['name']);}else{[$p,$c]=Maintenance::connection('restore');}Maintenance::assertEmpty($p);$binDir=rtrim($opt['mysql-bin']??'','/\\');
    Maintenance::runClient($binDir.'/mysql.exe',$c,[$c['name']],$path);
    if(!hash_equals((string)($meta['schema']??''),Maintenance::schemaFingerprint($p)))throw new RuntimeException('Schema sau phục hồi không khớp backup.');
    if(Maintenance::actualTables($p)!==$manifest['table_list'])throw new RuntimeException('Danh sách bảng phục hồi không khớp manifest.');
    $redump=BASE_PATH.'/storage/restore-redump-'.bin2hex(random_bytes(6)).'.sql';
    try{Maintenance::runClient($binDir.'/mysqldump.exe',$c,Maintenance::dumpArguments($c['name'],$redump));$restored=Maintenance::dumpManifest($redump);}finally{if(is_file($redump))unlink($redump);}
    if($restored!==$manifest)throw new RuntimeException('Manifest dòng sau phục hồi không khớp nguồn; dữ liệu không toàn vẹn.');
    file_put_contents($path.'.restored.json',json_encode(['format'=>'finspa-restore-verification-v2','verified'=>true,'tables'=>$restored['tables'],'restored_utc'=>gmdate('c')],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));echo 'Restored and verified '.count($restored['table_list']).' tables in empty '.$c['name'].'. Row manifest: '.$path.'.restored.json'.PHP_EOL;
}catch(Throwable $e){fwrite(STDERR,'Restore failed: '.$e->getMessage().PHP_EOL);exit(1);}
