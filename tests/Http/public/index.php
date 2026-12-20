<?php
// Chỉ VirtualHost kiểm thử local, nằm ngoài DocumentRoot bàn giao public/.
define('FINSPA_TESTING',true);
define('FINSPA_TEST_HTTP',true);
require dirname(__DIR__,3).'/bootstrap.php';
$clock=BASE_PATH.'/storage/http-test-clock.txt';
if(is_file($clock))App\Support\Time::setTestNow(App\Support\Time::parse(trim(file_get_contents($clock))));
$cfg=BASE_PATH.'/storage/http-test-config.json';
if(is_file($cfg)){$decoded=json_decode(file_get_contents($cfg),true);if(is_array($decoded))App\Support\Config::setTestOverride($decoded);}
require BASE_PATH.'/public/index.php';
