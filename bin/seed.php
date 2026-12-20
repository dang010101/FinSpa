<?php
require dirname(__DIR__).'/bootstrap.php';
if(PHP_SAPI!=='cli')exit(1);
try{
    $path=BASE_PATH.'/storage/seed-password.php';
    if(!is_file($path))file_put_contents($path,"<?php\nreturn ".var_export(bin2hex(random_bytes(14)),true).";\n",LOCK_EX);
    (new App\Services\SeedService())->run(require $path);
    echo "Seed complete. Demo accounts: ql / lt / ktv1..ktv4. Read password locally in storage/seed-password.php. Existing hashes preserved.\n";
}catch(Throwable $e){fwrite(STDERR,'Seed failed: '.$e->getMessage().PHP_EOL);exit(1);}
