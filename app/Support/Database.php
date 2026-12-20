<?php
namespace App\Support;

use PDO;
use PDOException;

/** PDO dùng chung mỗi request; service giữ SQL rõ ràng, không query builder. */
final class Database
{
    private static ?PDO $connection = null;
    private static int $depth = 0;
    private static ?array $schema = null;
    public static function transactionLevel(): int { return self::$depth; }
    public static function settings(): array
    {
        $test = defined('FINSPA_TESTING') && FINSPA_TESTING;
        $c = Config::get($test ? 'test_database' : 'database');
        $allowed = $test ? ['finspa_phpthuan_test'] : ['finspa_phpthuan'];
        if (!$c || !in_array($c['name'] ?? '', $allowed, true) || !in_array(strtolower($c['host'] ?? ''), ['localhost','127.0.0.1','::1'], true)) {
            throw new \RuntimeException('Từ chối DB/server ngoài allowlist FinSpa PHP thuần.');
        }
        return $c;
    }
    public static function pdo(): PDO
    {
        if (!self::$connection) {
            $c = self::settings();
            self::$connection = new PDO("mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4", $c['user'], $c['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES=>false, PDO::ATTR_STRINGIFY_FETCHES=>false, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_OBJ]);
            $version = self::$connection->getAttribute(PDO::ATTR_SERVER_VERSION);
            if (!preg_match('/^8\.4\./', $version) || stripos($version, 'MariaDB') !== false) {
                self::$connection = null;
                throw new \RuntimeException('Cần đúng MySQL 8.4.x, không dùng MariaDB hoặc phiên bản khác.');
            }
            self::$connection->exec("SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED");
            self::$connection->exec("SET SESSION time_zone = '+00:00'");
            self::$connection->exec("SET SESSION sql_mode = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION'");
        }
        return self::$connection;
    }
    public static function statement(string $sql, array $params = []): \PDOStatement
    {
        $s = self::pdo()->prepare($sql);
        foreach (array_values($params) as $i=>$value) $s->bindValue($i+1, $value, is_int($value) ? PDO::PARAM_INT : (is_bool($value) ? PDO::PARAM_BOOL : ($value === null ? PDO::PARAM_NULL : PDO::PARAM_STR)));
        $s->execute();
        return $s;
    }
    public static function all(string $sql, array $params = []): array { return self::statement($sql,$params)->fetchAll(); }
    public static function one(string $sql, array $params = []): ?object { return self::statement($sql,$params)->fetch() ?: null; }
    public static function scalar(string $sql, array $params = []): mixed { $v=self::statement($sql,$params)->fetchColumn(); return $v===false ? null : $v; }
    public static function execute(string $sql, array $params = []): int { return self::statement($sql,$params)->rowCount(); }
    public static function schema(): array { return self::$schema ??= json_decode(file_get_contents(BASE_PATH.'/database/schema.json'), true, 512, JSON_THROW_ON_ERROR); }
    public static function identifier(string $table, ?string $column = null): string
    {
        $s=self::schema();
        if (!isset($s[$table]) || ($column !== null && !isset($s[$table][$column]))) throw new \LogicException('Tên bảng/cột không thuộc schema.');
        return '`'.($column ?? $table).'`';
    }
    public static function insert(string $table, array $data): int
    {
        $t=self::identifier($table);
        $cols=array_map(fn($c)=>self::identifier($table,$c),array_keys($data));
        self::execute('INSERT INTO '.$t.' ('.implode(',',$cols).') VALUES ('.implode(',',array_fill(0,count($cols),'?')).')',array_values($data));
        return (int)self::pdo()->lastInsertId();
    }
    public static function update(string $table, string $pk, int $id, array $data): void
    {
        $t=self::identifier($table); $p=self::identifier($table,$pk);
        $cols=array_map(fn($c)=>self::identifier($table,$c).'=?',array_keys($data));
        self::execute('UPDATE '.$t.' SET '.implode(',',$cols).' WHERE '.$p.'=?',[...array_values($data),$id]);
    }
    public static function placeholders(array $values): string { return $values ? implode(',',array_fill(0,count($values),'?')) : 'NULL'; }
    public static function transaction(callable $callback, int $attempts = 3): mixed
    {
        $pdo=self::pdo();
        if (self::$depth > 0) {
            $savepoint='finspa_'.self::$depth;
            $pdo->exec('SAVEPOINT '.$savepoint); self::$depth++;
            try { $result=$callback(); $pdo->exec('RELEASE SAVEPOINT '.$savepoint); return $result; }
            catch (\Throwable $e) { if($pdo->inTransaction()) $pdo->exec('ROLLBACK TO SAVEPOINT '.$savepoint); throw $e; }
            finally { self::$depth--; }
        }
        for($attempt=1;;$attempt++) {
            $pdo->beginTransaction(); self::$depth=1;
            try { $result=$callback(); $pdo->commit(); return $result; }
            catch (\Throwable $e) {
                if($pdo->inTransaction()) $pdo->rollBack();
                if(!($e instanceof PDOException) || !in_array((int)($e->errorInfo[1]??0),[1205,1213],true) || $attempt >= $attempts) throw $e;
                usleep(random_int(10000,50000)*$attempt);
            } finally { self::$depth=0; }
        }
    }
}
