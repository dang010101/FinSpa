<?php
require dirname(__DIR__).'/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
$file=BASE_PATH.'/storage/tools/mysql-admin.php';if(!is_file($file))exit(0);$c=require $file;
try{$p=new PDO('mysql:host=127.0.0.1;port='.(int)$c['port'].';charset=utf8mb4','root',$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$dir=str_replace('\\','/',rtrim($p->query('SELECT @@datadir')->fetchColumn(),'/\\'));if(strtolower($dir)!==strtolower(str_replace('\\','/',BASE_PATH.'/storage/mysql84-data')))throw new RuntimeException('Refusing to shut down a different database server');$p->exec('SHUTDOWN');echo "Isolated MySQL shutdown requested.\n";}catch(PDOException $e){if((int)($e->errorInfo[1]??0)===2002)exit(0);fwrite(STDERR,"Cannot verify/stop isolated MySQL.\n");exit(1);}
