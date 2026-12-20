<?php
require dirname(__DIR__).'/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
$failed=0;
$check=static function(bool $ok,string $label)use(&$failed){echo ($ok?'PASS ':'FAIL ').$label.PHP_EOL;if(!$ok)$failed++;};
$check(PHP_VERSION_ID>=80400&&PHP_VERSION_ID<80500&&PHP_INT_SIZE===8,'PHP 8.4.x / 64-bit: '.PHP_VERSION);
foreach(['pdo_mysql','bcmath','fileinfo','mbstring','openssl','session','json']as $ext)$check(extension_loaded($ext),'extension '.$ext);
foreach(['app','views','config','bin','tests']as $dir)foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(BASE_PATH.'/'.$dir,FilesystemIterator::SKIP_DOTS))as $file)if($file->getExtension()==='php'){
    if(str_contains(str_replace('\\','/',$file->getPathname()),'/config/local.php'))continue;
    $p=proc_open([PHP_BINARY,'-l',$file->getPathname()],[1=>['pipe','w'],2=>['pipe','w']],$pipes);stream_get_contents($pipes[1]);stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$check(proc_close($p)===0,'syntax '.substr($file->getPathname(),strlen(BASE_PATH)+1));
}
foreach(['app','views','public/index.php','config/routes.php','bin']as $entry){$root=BASE_PATH.'/'.$entry;$files=is_file($root)?[new SplFileInfo($root)]:new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root,FilesystemIterator::SKIP_DOTS));foreach($files as $f)if($f->getExtension()==='php'&&$f->getRealPath()!==realpath(__FILE__)){$text=file_get_contents($f->getPathname());$check(!preg_match('/Illuminate\\\\|Carbon\\\\|\bartisan\b|@(extends|section|foreach|csrf|vite)\b|\bDB::table\(/',$text),'native runtime '.substr($f->getPathname(),strlen(BASE_PATH)+1));}}
$manifest=json_decode(file_get_contents(BASE_PATH.'/public/build/manifest.json'),true);foreach($manifest as $asset)$check(is_file(BASE_PATH.'/public/build/'.$asset['file']),'built asset '.$asset['file']);
try{$p=App\Support\Database::pdo();$check(str_starts_with($p->getAttribute(PDO::ATTR_SERVER_VERSION),'8.4.'),'MySQL '.$p->getAttribute(PDO::ATTR_SERVER_VERSION));$check(App\Support\Database::scalar('SELECT @@transaction_isolation')==='READ-COMMITTED','READ COMMITTED');$check(App\Support\Database::scalar('SELECT @@time_zone')==='+00:00','UTC connection');$schemaCount=count(App\Support\Database::schema());$check((int)App\Support\Database::scalar('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')===$schemaCount,$schemaCount.' application tables');}catch(Throwable){$check(false,'MySQL connection/configuration');}
echo $failed?"$failed checks failed\n":"All checks passed\n";exit($failed?1:0);
