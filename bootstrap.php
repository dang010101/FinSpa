<?php
declare(strict_types=1);

define('BASE_PATH', __DIR__);
date_default_timezone_set('UTC');
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'App\\')) {
        $path = BASE_PATH.'/app/'.str_replace('\\', '/', substr($class, 4)).'.php';
        if (is_file($path)) require $path;
    }
});
require __DIR__.'/app/Support/helpers.php';

