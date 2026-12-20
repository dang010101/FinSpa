<?php
namespace App\Support;
use App\Services\Spa\Domain;
final class Upload
{
    public static function validate(?array $file): ?array
    {
        if(!$file||($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_NO_FILE)return null;
        $error=static function():never{throw new HttpException(422,'Ảnh không hợp lệ.',['hinh_anh'=>['Chỉ nhận JPG/JPEG/PNG/WebP tối đa 5 MB, đúng nội dung ảnh.']]);};
        if(($file['error']??-1)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||filesize($file['tmp_name'])>5*1024*1024)$error();
        $ext=strtolower(pathinfo($file['name'],PATHINFO_EXTENSION));$mime=(new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);$allowed=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'];
        if(!isset($allowed[$ext])||$allowed[$ext]!==$mime||!getimagesize($file['tmp_name']))$error();return $file+['safe_extension'=>$ext];
    }
    public static function store(array $file): string
    {
        $dir=BASE_PATH.'/public/storage/catalog';if(!is_dir($dir))mkdir($dir,0755,true);$path='catalog/'.bin2hex(random_bytes(24)).'.'.$file['safe_extension'];if(!move_uploaded_file($file['tmp_name'],BASE_PATH.'/public/storage/'.$path))throw new \RuntimeException('Không lưu được ảnh.');return $path;
    }
}
