<?php
require dirname(__DIR__).'/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
try{$opt=getopt('',['file:']);if(!isset($opt['file']))throw new RuntimeException('Cần --file=<bản sao JSON>');App\Support\Database::settings();App\Support\CopyData::import($opt['file']);echo "Imported copy preserving IDs, hashes, snapshots, amounts and timestamps.\n";}catch(Throwable $e){fwrite(STDERR,'Import failed: '.$e->getMessage().PHP_EOL);exit(1);}
