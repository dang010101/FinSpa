<?php
namespace Tests;
final class UploadedFile { public function __construct(public string $path,public string $name,mixed $mime=null,int $error=0,bool $test=true){} }
