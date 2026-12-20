<?php
namespace Tests\Feature;
use Tests\TestCase;
use App\Support\{Database as DB,CopyData,Maintenance,Config};
use App\Services\SeedService;
use App\Services\Spa\Domain;
class DataCopyTest extends TestCase
{
    public function test_import_copy_preserves_all_rows_hashes_and_checksums(): void
    {
        (new SeedService())->run('CopyTestPassword2026!');$path=BASE_PATH.'/storage/test-copy.json';$before=Maintenance::dataChecksums(DB::pdo());CopyData::export(DB::pdo(),$path);
        try{CopyData::import($path);$this->fail('Nonempty import accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('không có dữ liệu',$e->getMessage());}
        DB::execute('SET FOREIGN_KEY_CHECKS=0');try{foreach(array_keys(DB::schema())as $t)DB::execute('TRUNCATE TABLE '.DB::identifier($t));}finally{DB::execute('SET FOREIGN_KEY_CHECKS=1');}
        CopyData::import($path);$this->assertSame($before,Maintenance::dataChecksums(DB::pdo()));file_put_contents($path.'bad',file_get_contents($path).' ');copy($path.'.sha256',$path.'bad.sha256');try{CopyData::import($path.'bad');$this->fail('Bad checksum accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('Checksum',$e->getMessage());}
        foreach([$path,$path.'.sha256',$path.'bad',$path.'bad.sha256']as $file)unlink($file);
    }
    public function test_database_guards_reject_source_names_and_remote_servers(): void
    {
        $property=new \ReflectionProperty(Config::class,'values');$old=$property->getValue();$config=$old??require BASE_PATH.'/config/local.php';
        try{foreach(['spa','spa_test','spa_restore_test','finspa_phpthuan']as $name){$bad=$config;$bad['test_database']['name']=$name;$property->setValue(null,$bad);try{DB::settings();$this->fail('Wrong DB accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('allowlist',$e->getMessage());}}$bad=$config;$bad['test_database']['host']='mysql';$property->setValue(null,$bad);try{DB::settings();$this->fail('Docker/source server accepted');}catch(\RuntimeException $e){$this->assertStringContainsString('allowlist',$e->getMessage());}}
        finally{$property->setValue(null,$old);}
    }
}
