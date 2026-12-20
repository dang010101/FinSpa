<?php
namespace App\Support;
use PDO;

/** Công cụ bảo trì: chỉ DB đích, tài khoản chỉ có quyền trên đúng một DB. */
final class Maintenance
{
    public static function connection(string $purpose): array
    {
        $name=match($purpose){'restore'=>'finspa_phpthuan_restore_test','staging'=>'finspa_phpthuan_import_staging',default=>throw new \LogicException('Unknown maintenance purpose')};
        $c=Config::get($purpose.'_database');
        if(!$c||$c['name']!==$name||!in_array(strtolower($c['host']),['localhost','127.0.0.1','::1'],true))throw new \RuntimeException('Cấu hình DB bảo trì không thuộc allowlist.');
        $p=new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4",$c['user'],$c['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_OBJ]);
        if(!str_starts_with($p->getAttribute(PDO::ATTR_SERVER_VERSION),'8.4.')||$p->query('SELECT DATABASE()')->fetchColumn()!==$name)throw new \RuntimeException('Sai MySQL/database bảo trì.');
        $p->exec("SET time_zone='+00:00'");self::limitedAccount($p,$name);return [$p,$c];
    }
    public static function limitedAccount(PDO $p,string $database): void
    {
        foreach($p->query('SHOW GRANTS')->fetchAll(PDO::FETCH_COLUMN)as $grant){
            if(str_starts_with($grant,'GRANT USAGE ON *.* '))continue;
            if(!preg_match('/^GRANT .+ ON `'.preg_quote($database,'/').'`\.\* TO /D',$grant)||str_contains($grant,'WITH GRANT OPTION'))throw new \RuntimeException('Dùng tài khoản riêng chỉ có quyền trên đúng DB đích, không dùng root/quyền toàn server.');
        }
    }
    public static function assertEmpty(PDO $p): void
    {
        if((int)$p->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn()!==0)throw new \RuntimeException('DB phục hồi thử phải trống; không ghi đè dữ liệu.');
    }
    public static function actualTables(PDO $p): array
    {
        $tables=array_map('strval',$p->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchAll(PDO::FETCH_COLUMN));
        sort($tables,SORT_STRING);
        $whitelist=array_map('strval',array_keys(Database::schema()));
        foreach($tables as $table)if(!in_array($table,$whitelist,true))throw new \RuntimeException('Bảng không thuộc schema whitelist: '.$table);
        return $tables;
    }
    public static function schemaFingerprint(PDO $p): string
    {
        $data=[];foreach(self::actualTables($p)as $table){$row=$p->query('SHOW CREATE TABLE `'.$table.'`')->fetch(PDO::FETCH_NUM);if(!is_array($row)||!isset($row[1]))throw new \RuntimeException('Không đọc được DDL bảng '.$table);$ddl=preg_replace('/ AUTO_INCREMENT=\d+/','',$row[1]);
            // mysqldump có thể viết CHARACTER SET tường minh; COLLATE đã quyết định charset đó.
            $data[$table]=str_replace(' CHARACTER SET utf8mb4 COLLATE utf8mb4_',' COLLATE utf8mb4_',$ddl);
        }return hash('sha256',json_encode($data,JSON_THROW_ON_ERROR));
    }
    public static function dataChecksums(PDO $p): array
    {
        $out=[];foreach(self::actualTables($p)as $table){$cols=Database::schema()[$table];$pk=array_key_first($cols);$hash=hash_init('sha256');$count=0;foreach($p->query('SELECT * FROM `'.$table.'` ORDER BY `'.$pk.'`')as $row){hash_update($hash,json_encode((array)$row,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)."\n");$count++;}$out[$table]=['rows'=>$count,'sha256'=>hash_final($hash)];}return $out;
    }
    public static function dumpArguments(string $database,string $resultFile): array
    {
        return ['--single-transaction','--skip-lock-tables','--skip-add-drop-table','--hex-blob','--no-tablespaces','--set-gtid-purged=OFF','--column-statistics=0','--skip-extended-insert','--order-by-primary','--result-file='.$resultFile,$database];
    }
    /** Manifest dòng dựng từ chính dump: mọi bảng đã tạo, số dòng và hash chuẩn hoá các INSERT đã sắp xếp. */
    public static function dumpManifest(string $path): array
    {
        $sql=is_file($path)?file_get_contents($path):false;if($sql===false)throw new \RuntimeException('Không đọc được dump để tạo manifest.');
        preg_match_all('~^CREATE TABLE `([^`]+)` \(~m',$sql,$created);
        $tables=array_values(array_unique($created[1]));sort($tables,SORT_STRING);
        if(!$tables)throw new \RuntimeException('Dump không có bảng để lập manifest.');
        $rows=array_fill_keys($tables,[]);
        preg_match_all('~^INSERT INTO `([^`]+)` VALUES (\(.*\));\r?$~m',$sql,$inserts,PREG_SET_ORDER);
        foreach($inserts as $insert){$table=$insert[1];if(!isset($rows[$table]))throw new \RuntimeException('INSERT cho bảng không có trong dump: '.$table);$rows[$table][]=hash('sha256',self::canonicalTuple($insert[2]));}
        $manifest=[];foreach($tables as $table){$hashes=$rows[$table];sort($hashes,SORT_STRING);$manifest[$table]=['rows'=>count($hashes),'sha256'=>hash('sha256',implode("\n",$hashes))];}
        return ['tables'=>$manifest,'table_list'=>$tables];
    }
    private static function canonicalTuple(string $tuple): string
    {
        $out='';$inString=false;$escaped=false;$length=strlen($tuple);
        for($i=0;$i<$length;$i++){$char=$tuple[$i];
            if($inString){$out.=$char;if($escaped)$escaped=false;elseif($char==='\\')$escaped=true;elseif($char==="'"){if($i+1<$length&&$tuple[$i+1]==="'")$out.=$tuple[++$i];else $inString=false;}}
            elseif($char==="'"){$inString=true;$out.=$char;}
            elseif(!ctype_space($char))$out.=$char;
        }
        if($inString)throw new \RuntimeException('Dump có chuỗi chưa đóng trong INSERT.');
        return $out;
    }
    public static function runClient(string $binary,array $c,array $args,?string $input=null): void
    {
        if(!is_file($binary))throw new \RuntimeException('Không tìm thấy MySQL client; chỉ rõ --mysql-bin.');
        $version=proc_open([$binary,'--version'],[1=>['pipe','w'],2=>['pipe','w']],$pipes);$text=stream_get_contents($pipes[1]);fclose($pipes[1]);fclose($pipes[2]);if(proc_close($version)!==0||!preg_match('/\b8\.4\./',$text))throw new \RuntimeException('Cần MySQL client 8.4.x.');
        $escape=static fn($s)=>'"'.str_replace(["\\","\"","\n","\r"],["\\\\","\\\"","\\n","\\r"],(string)$s).'"';
        $file=tempnam(BASE_PATH.'/storage','mysql-options-');chmod($file,0600);
        try{file_put_contents($file,"[client]\nhost=".$escape($c['host'])."\nport=".(int)$c['port']."\nuser=".$escape($c['user'])."\npassword=".$escape($c['password'])."\n",LOCK_EX);
            $descriptors=[0=>$input?['file',$input,'r']:['pipe','r'],1=>['pipe','w'],2=>['pipe','w']];
            $environment=getenv();unset($environment['MYSQL_PWD']);
            $process=proc_open([$binary,'--defaults-extra-file='.$file,...$args],$descriptors,$pipes,BASE_PATH,$environment);if(!is_resource($process))throw new \RuntimeException('Không mở được MySQL client.');if(!$input)fclose($pipes[0]);stream_get_contents($pipes[1]);$stderr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$exit=proc_close($process);if($exit!==0){$safe=str_replace([$c['password'],$c['user']],['[redacted]','[account]'],$stderr);$safe=preg_replace("/'[^']*'/","'[redacted]'",$safe);throw new \RuntimeException('MySQL client thất bại (exit '.$exit.'): '.mb_substr($safe,0,700));}
        }finally{if(is_file($file))unlink($file);}
    }
}
