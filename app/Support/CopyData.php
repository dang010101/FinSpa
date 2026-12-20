<?php
namespace App\Support;
use PDO;
final class CopyData
{
    public static function export(PDO $p,string $path): void
    {
        $p->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$p->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY');
        try{$tables=[];foreach(Database::schema()as $t=>$cols)$tables[$t]=$p->query('SELECT * FROM `'.$t.'` ORDER BY `'.array_key_first($cols).'`')->fetchAll(PDO::FETCH_ASSOC);$data=['format'=>'finspa-copy-v1','schema_manifest'=>hash_file('sha256',BASE_PATH.'/database/schema.json'),'schema_sql'=>Maintenance::schemaFingerprint($p),'tables'=>$tables];$json=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);if(file_put_contents($path,$json,LOCK_EX)===false)throw new \RuntimeException('Không ghi được bản sao.');file_put_contents($path.'.sha256',hash('sha256',$json));$p->commit();}catch(\Throwable $e){if($p->inTransaction())$p->rollBack();throw $e;}
    }
    public static function import(string $path): void
    {
        if(!is_file($path)||!is_file($path.'.sha256')||!hash_equals(trim(file_get_contents($path.'.sha256')),hash_file('sha256',$path)))throw new \RuntimeException('Checksum bản sao không hợp lệ.');
        $data=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if(($data['format']??'')!=='finspa-copy-v1'||!hash_equals(hash_file('sha256',BASE_PATH.'/database/schema.json'),$data['schema_manifest']??'')||!hash_equals(Maintenance::schemaFingerprint(Database::pdo()),$data['schema_sql']??'')||array_keys($data['tables']??[])!==array_keys(Database::schema()))throw new \RuntimeException('Sai schema/định dạng bản sao.');
        foreach($data['tables']as $table=>$rows){if(!is_array($rows))throw new \RuntimeException('Dữ liệu bảng sai.');foreach($rows as $row)if(!is_array($row)||array_keys($row)!==array_keys(Database::schema()[$table]))throw new \RuntimeException('Cột bản sao không khớp.');}
        Database::transaction(function()use($data){foreach(array_keys(Database::schema())as $table)if($table!=='spa_mutex' && Database::scalar('SELECT 1 FROM '.Database::identifier($table).' LIMIT 1')!==null)throw new \RuntimeException('Chỉ nhập bản sao vào schema đích không có dữ liệu.');if((int)Database::scalar('SELECT COUNT(*) FROM spa_mutex WHERE id<>1')>0)throw new \RuntimeException('Mutex đích không hợp lệ.');Database::execute('DELETE FROM spa_mutex');foreach($data['tables']as $table=>$rows)foreach($rows as $row)Database::insert($table,$row);});
    }
}
