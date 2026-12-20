<?php
require dirname(__DIR__).'/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
try{$opt=getopt('',['file:','staging']);$path=$opt['file']??BASE_PATH.'/storage/copy-'.gmdate('Ymd-His').'.json';$p=array_key_exists('staging',$opt)?App\Support\Maintenance::connection('staging')[0]:App\Support\Database::pdo();App\Support\CopyData::export($p,$path);echo 'Exported 24-table copy with checksum: '.$path.PHP_EOL;}catch(Throwable $e){fwrite(STDERR,'Export failed: '.$e->getMessage().PHP_EOL);exit(1);}
