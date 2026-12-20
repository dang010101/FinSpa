<?php
define('FINSPA_TESTING',true);
require dirname(__DIR__,3).'/bootstrap.php';
header('Content-Type: application/json');
$extensions=[];foreach(['pdo_mysql','bcmath','fileinfo','mbstring','openssl','session']as $ext)$extensions[$ext]=extension_loaded($ext);
echo json_encode(['php'=>PHP_VERSION,'sapi'=>PHP_SAPI,'ini'=>php_ini_loaded_file(),'extensions'=>$extensions,'mysql'=>App\Support\Database::pdo()->getAttribute(PDO::ATTR_SERVER_VERSION),'isolation'=>App\Support\Database::scalar('SELECT @@transaction_isolation'),'timezone'=>App\Support\Database::scalar('SELECT @@time_zone')],JSON_THROW_ON_ERROR);
