<?php
namespace App\Support;
final class Random
{
    public static function string(int $length): string { $alphabet='0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';$s='';for($i=0;$i<$length;$i++)$s.=$alphabet[random_int(0,61)];return $s; }
    public static function isUuid(string $v): bool { return (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD',$v); }
}
