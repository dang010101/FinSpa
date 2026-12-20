<?php
namespace Tests;
final class TestStorage
{
    public static function fake(string $disk): void { /* Thử upload HTTP thật vào thư mục catalog riêng của DB test. */ }
    public static function disk(string $disk): self { return new self(); }
    public function assertExists(string $path): void { TestCase::$assertions++;if(!is_file(BASE_PATH.'/public/storage/'.$path))throw new \RuntimeException('Upload file missing'); }
}
