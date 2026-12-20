<?php
// Focused audit regression runner; these same cases are included in tests/run.php.
define('FINSPA_TESTING',true);
require dirname(__DIR__).'/bootstrap.php';
spl_autoload_register(static function(string $class){if(str_starts_with($class,'Tests\\')){$path=__DIR__.'/'.str_replace('\\','/',substr($class,6)).'.php';if(is_file($path))require $path;}});
$lock=fopen(BASE_PATH.'/storage/test-suite.lock','c');if(!flock($lock,LOCK_EX|LOCK_NB)){fwrite(STDERR,"Another suite is using the test database.\n");exit(1);}
$passed=0;$failed=0;
foreach(get_class_methods(Tests\Feature\BusinessAuditProbeTest::class) as $method){
    if(!str_starts_with($method,'test_audit_'))continue;
    try{(new Tests\Feature\BusinessAuditProbeTest())->run($method);echo "PASS $method\n";$passed++;}
    catch(Throwable $error){$message=preg_replace('/ body=.*$/s','',$error->getMessage());echo 'FAIL '.$method.': '.get_class($error).' '.$message.' at '.basename($error->getFile()).':'.$error->getLine()."\n";$failed++;}
}
echo "$passed passed, $failed failed, ".Tests\TestCase::$assertions." assertions\n";
flock($lock,LOCK_UN);exit($failed?1:0);
