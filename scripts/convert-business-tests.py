from pathlib import Path
import re,sys
source=Path(sys.argv[1]);dest=Path(__file__).resolve().parent.parent
# Reuse migration parser only at development time; shipped tests contain plain SQL.
parser=(dest/'scripts/convert-services.py').read_text(encoding='utf-8').split("names=['AvailabilityService'")[0]
exec(parser)
s=(source/'tests/Feature/BusinessRulesTest.php').read_text(encoding='utf-8-sig')
s=s.replace('use Carbon\\CarbonImmutable as Time;','use App\\Support\\Time;').replace('use Illuminate\\Support\\Facades\\DB;','use App\\Support\\Database as DB;').replace('use Symfony\\Component\\HttpKernel\\Exception\\HttpException;','use App\\Support\\HttpException;')
s=s.replace('use App\\Models\\NhanVien;','').replace('use Illuminate\\Foundation\\Testing\\RefreshDatabase;','').replace('    use RefreshDatabase;','')
s=s.replace('use Illuminate\\Http\\UploadedFile;','use Tests\\UploadedFile;').replace('use Illuminate\\Support\\Facades\\Storage;','use Tests\\TestStorage as Storage;').replace('use Illuminate\\Support\\Str;','use Tests\\TestServices;')
s=s.replace('app(', 'TestServices::get(').replace('Str::uuid()', 'uuid()').replace("bcrypt('TestPassword123!')", "password_hash('TestPassword123!', PASSWORD_BCRYPT)")
s=s.replace('NhanVien::findOrFail(', "Domain::row('nhan_vien', 'ma_nhan_vien', ")
i=0
while True:
 start=s.find('DB::table(',i)
 if start<0:break
 replacement,end=query(s,start);s=s[:start]+replacement+s[end:];i=start+len(replacement)
(dest/'tests/Feature').mkdir(parents=True,exist_ok=True)
(dest/'tests/Feature/BusinessRulesTest.php').write_text(s,encoding='utf-8')
print('Converted',len(re.findall('public function test_',s)),'business/HTTP tests with original assertions')
