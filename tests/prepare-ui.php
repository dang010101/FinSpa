<?php
if(PHP_SAPI!=='cli')exit(1);
define('FINSPA_TESTING',true);
require dirname(__DIR__).'/bootstrap.php';
use App\Support\Database as DB;
use App\Services\Spa\Domain;
if(DB::settings()['name']!=='finspa_phpthuan_test')throw new RuntimeException('Wrong UI fixture DB');
$lock=fopen(BASE_PATH.'/storage/test-suite.lock','c');if(!flock($lock,LOCK_EX|LOCK_NB))throw new RuntimeException('Test suite running');
(new App\Services\SeedService())->run('UiFixtureSeed2026!');
foreach(['quan_ly','le_tan','ky_thuat']as $i=>$role){$name='ui_'.$role;if(!DB::scalar('SELECT 1 FROM nhan_vien WHERE ten_dang_nhap=?',[$name]))Domain::insert('nhan_vien',['ho_ten'=>'UI thử '.$role,'so_dien_thoai'=>'099888777'.$i,'ten_dang_nhap'=>$name,'mat_khau'=>password_hash('UiTestPassword123!',PASSWORD_BCRYPT),'vai_tro'=>$role,'trang_thai'=>'active','buoc_doi_mat_khau'=>0]);}
require BASE_PATH.'/bin/demo.php';
file_put_contents(BASE_PATH.'/storage/http-test-clock.txt',gmdate('Y-m-d H:i:s.u'));
echo "UI fixtures only in finspa_phpthuan_test; do not use these accounts in application DB.\n";
