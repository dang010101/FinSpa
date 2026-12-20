from pathlib import Path
import sys,re
source=Path(sys.argv[1]);dest=Path(__file__).resolve().parent.parent
parser=(dest/'scripts/convert-services.py').read_text(encoding='utf-8').split("names=['AvailabilityService'")[0];exec(parser)
s=(source/'tests/Concurrency/run.php').read_text(encoding='utf-8-sig')
s=s.replace('use Carbon\\CarbonImmutable as Time;','use App\\Support\\Time;').replace('use Illuminate\\Support\\Facades\\DB;','use App\\Support\\Database as DB;').replace('use Symfony\\Component\\HttpKernel\\Exception\\HttpExceptionInterface;','use App\\Support\\HttpException;').replace('HttpExceptionInterface','HttpException')
s=s.replace('use Illuminate\\Contracts\\Console\\Kernel;','').replace('use Illuminate\\Support\\Facades\\Artisan;','').replace('use Illuminate\\Support\\Str;','use App\\Support\\Random;\nuse Tests\\TestServices;')
start=s.index("putenv('APP_ENV=testing');");end=s.index('Time::setTestNow(',start)
s=s[:start]+'''define('FINSPA_TESTING', true);
require dirname(__DIR__,2).'/bootstrap.php';
require dirname(__DIR__).'/TestServices.php';
set_exception_handler(static function (Throwable $error): void {fwrite(STDERR,get_class($error).': '.$error->getMessage().PHP_EOL);exit(1);});
if(DB::settings()['name']!=='finspa_phpthuan_test'||DB::scalar('SELECT DATABASE()')!=='finspa_phpthuan_test')throw new RuntimeException('Only isolated test database allowed');
if(($argv[1]??'')!=='child'){$suiteLock=fopen(BASE_PATH.'/storage/test-suite.lock','c');if(!flock($suiteLock,LOCK_EX|LOCK_NB))throw new RuntimeException('Another suite is using the test database');}
''' +s[end:]
s=s.replace('Str::uuid()', 'uuid()').replace('Str::random(', 'Random::string(').replace('bcrypt(', 'test_hash(').replace('base_path()', 'BASE_PATH').replace('app(', 'TestServices::get(')
s=s.replace('TestServices::get()->instance(AvailabilityService::class, new class($task)', 'TestServices::$overrides[AvailabilityService::class] = new class($task)')
s=s.replace('        });\n    }\n    $actor =', '        };\n    }\n    $actor =')
s=s.replace("Artisan::call('migrate:fresh', ['--force' => true]);", "DB::execute('SET FOREIGN_KEY_CHECKS=0');try{foreach(array_keys(DB::schema())as $t)DB::execute('TRUNCATE TABLE '.DB::identifier($t));}finally{DB::execute('SET FOREIGN_KEY_CHECKS=1');}")
s=s.replace('DB::selectOne(', 'DB::one(').replace('DB::select(', 'DB::all(')
s=s.replace("str_contains((string) $thread->Info, '`'.$waitingTable.'`')", "(bool) preg_match('/\\\\b'.preg_quote($waitingTable,'/').'\\\\b/', (string) $thread->Info)")
i=0
while True:
 start=s.find('DB::table(',i)
 if start<0:break
 replacement,end=query(s,start);s=s[:start]+replacement+s[end:];i=start+len(replacement)
s=s.replace("function waitForSignal(string $path): void", "function test_hash(string $value): string { return password_hash($value,PASSWORD_BCRYPT,['cost'=>4]); }\nfunction waitForSignal(string $path): void")
(dest/'tests/Concurrency').mkdir(parents=True,exist_ok=True);(dest/'tests/Concurrency/run.php').write_text(s,encoding='utf-8')
print('Converted full source concurrency harness')
