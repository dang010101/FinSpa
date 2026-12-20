<?php
namespace App\Support;

final class Config
{
    private static ?array $values = null;
    private static ?array $testOverrides = null;
    public static function setTestOverride(?array $overrides = null): void
    {
        $test = defined('FINSPA_TESTING') && FINSPA_TESTING && (PHP_SAPI === 'cli' || defined('FINSPA_TEST_HTTP'));
        if (!$test) {
            throw new \LogicException('Ghi đè cấu hình chỉ dành cho kiểm thử cô lập.');
        }
        self::$testOverrides = $overrides;
    }
    public static function get(string $key, mixed $default = null): mixed
    {
        if (self::$testOverrides !== null && array_key_exists($key, self::$testOverrides)) {
            return self::$testOverrides[$key];
        }
        self::$values ??= is_file(BASE_PATH.'/config/local.php') ? require BASE_PATH.'/config/local.php' : require BASE_PATH.'/config/local.example.php';
        return self::$values[$key] ?? $default;
    }
}
