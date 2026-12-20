<?php

// Real independent PHP processes and connections. Destructive only to the isolated *_test DB.
use App\Services\Spa\AvailabilityService;
use App\Services\Spa\BookingService;
use App\Services\Spa\CardService;
use App\Services\Spa\CatalogService;
use App\Services\Spa\CheckoutService;
use App\Services\Spa\Domain;
use App\Services\Spa\InventoryService;
use App\Services\Spa\InvoiceVoidService;
use App\Support\Time;


use App\Support\Database as DB;
use App\Support\Random;
use Tests\TestServices;
use App\Support\HttpException;

define('FINSPA_TESTING', true);
require dirname(__DIR__,2).'/bootstrap.php';
require dirname(__DIR__).'/TestServices.php';
set_exception_handler(static function (Throwable $error): void {fwrite(STDERR,get_class($error).': '.$error->getMessage().PHP_EOL);exit(1);});
if(DB::settings()['name']!=='finspa_phpthuan_test'||DB::scalar('SELECT DATABASE()')!=='finspa_phpthuan_test')throw new RuntimeException('Only isolated test database allowed');
if(($argv[1]??'')!=='child'){$suiteLock=fopen(BASE_PATH.'/storage/test-suite.lock','c');if(!flock($suiteLock,LOCK_EX|LOCK_NB))throw new RuntimeException('Another suite is using the test database');}
Time::setTestNow(Time::parse('2026-08-31 01:00:00', 'UTC'));

function test_hash(string $value): string { return password_hash($value,PASSWORD_BCRYPT,['cost'=>4]); }
function waitForSignal(string $path): void
{
    $until = microtime(true) + 25;
    do {
        clearstatcache(true, $path);
        if (is_file($path)) {
            return;
        }
        usleep(10000);
    } while (microtime(true) < $until);
    throw new RuntimeException('Timed out waiting for test signal.');
}

function pauseAction(array $task): void
{
    touch($task['entered']);
    waitForSignal($task['release']);
}

function action(array $task): mixed
{
    if (isset($task['now'])) {
        Time::setTestNow(Time::parse($task['now'], 'UTC'));
    }
    if (! empty($task['pause_after_availability'])) {
        TestServices::$overrides[AvailabilityService::class] = new class($task) extends AvailabilityService
        {
            public function __construct(private array $task) {}

            public function available(object $shift, object $service, Time $start, Time $end, ?int $ignore = null, bool $existing = false): bool
            {
                $result = parent::available($shift, $service, $start, $end, $ignore, $existing);
                if ($ignore === $this->task['id'] && $result) {
                    pauseAction($this->task);
                }

                return $result;
            }
        };
    }
    $actor = Domain::row('nhan_vien', 'ma_nhan_vien', $task['actor']);

    return match ($task['action']) {
        'invoice-services' => TestServices::get(CheckoutService::class)->draftWithUsedServices($task['customer'],$actor),
        'invoice-services-sync' => TestServices::get(CheckoutService::class)->appendUsedServices($task['id'],$actor),
        'invoice-products' => TestServices::get(CheckoutService::class)->addProducts($task['id'],$task['products'],$actor),
        'create-many' => TestServices::get(BookingService::class)->createMany($task['data'],$task['services']),
        'cancel-public' => TestServices::get(BookingService::class)->cancelPublic($task['id']),
        'edit-catalog' => DB::transaction(function () use ($task, $actor) {
            $id = TestServices::get(CatalogService::class)->save($task['kind'], $task['id'], $task['data'], $actor);
            if (!empty($task['pause_after_edit'])) pauseAction($task);
            return $id;
        }),
        'start' => TestServices::get(BookingService::class)->transition($task['id'], 'bat-dau', $actor),
        'phone' => DB::transaction(fn () => Domain::customer('Đồng thời', '+84 900 001 111')->ma_khach_hang, 3),
        'confirm' => TestServices::get(BookingService::class)->confirm($task['id'], $task['shift'], $task['detail'] ?? null, $actor),
        'request' => TestServices::get(CardService::class)->request($task['id'], $task['type'] ?? 'gia_han', 'Yêu cầu đồng thời', $actor, $task['usage'] ?? null),
        'approve' => TestServices::get(CardService::class)->decide($task['id'], true, 'Duyệt đồng thời', $actor),
        'pay' => TestServices::get(CheckoutService::class)->pay($task['id'], 'tien_mat', $task['key'], true, $actor, $task['revision'] ?? null),
        'adjust' => (new \App\Services\Spa\InvoiceAdjustmentService())->record($task['id'],$task['type'],$task['amount'],'Khách xác nhận điều chỉnh','tien_mat',$task['key'],true,$actor),
        'void' => TestServices::get(InvoiceVoidService::class)->void($task['id'], 'Hủy đồng thời', 'tien_mat', $task['key'], true, true, $actor),
        'edit-package' => TestServices::get(CatalogService::class)->save('loai-the', $task['id'], ['ma_goi' => 'RACE2-V1', 'ten' => 'Gói sửa đồng thời', 'hinh_thuc' => 'chuyen_biet', 'phien_ban' => 1, 'dang_ban' => 1, 'thanh_phan' => [['ma_dich_vu' => $task['service'], 'so_buoi' => 12]]], $actor),
    };
}
if (($argv[1] ?? '') === 'child') {
    $payload = json_decode(file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
    file_put_contents($argv[2].'.ready', json_encode(['connection' => DB::one('SELECT CONNECTION_ID() AS id')->id], JSON_THROW_ON_ERROR));
    $deadline = microtime(true) + 30;
    while (! is_file($payload['barrier'])) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Barrier timeout');
        }usleep(10000);
    }
    try {
        if (isset($payload['wait_for'])) {
            waitForSignal($payload['wait_for']);
        }
        $result = action($payload);
        echo json_encode(['ok' => true, 'result' => $result], JSON_THROW_ON_ERROR);
    } catch (Throwable $e) {
        echo json_encode(['ok' => false, 'type' => get_class($e), 'message' => $e->getMessage(), 'status' => $e instanceof HttpException ? $e->getStatusCode() : null], JSON_THROW_ON_ERROR);
    }
    touch($argv[2].'.done');
    exit;
}
function race(array $tasks, ?callable $interleave = null): array
{
    $prefix = sys_get_temp_dir().'/spa-race-'.uuid();
    $barrier = $prefix.'.go';
    $jobs = [];
    foreach ($tasks as $index => $task) {
        $file = $prefix.'.'.$index.'.json';
        file_put_contents($file, json_encode($task + ['barrier' => $barrier], JSON_THROW_ON_ERROR));
        $process = proc_open([PHP_BINARY, __FILE__, 'child', $file], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, BASE_PATH);
        if (! is_resource($process)) {
            throw new RuntimeException('Cannot launch child process');
        }
        fclose($pipes[0]);
        $jobs[] = [$process, $pipes, $file];
    }
    $deadline = microtime(true) + 30;
    do {
        $ready = true;
        foreach ($jobs as [$p,$pipes,$file]) {
            $ready = $ready && is_file($file.'.ready');
        }if ($ready) {
            break;
        }usleep(10000);
    } while (microtime(true) < $deadline);
    if (! $ready) {
        throw new RuntimeException('Children failed to reach barrier');
    }
    touch($barrier);
    if ($interleave) {
        $interleave($jobs);
    }
    // Chặn treo khi worker con lỗi/không trả kết quả, vẫn dùng nhiều process thật.
    $deadline=microtime(true)+40;
    do {
        $done=true;
        foreach($jobs as [$process,$pipes,$file])if(!is_file($file.'.done'))$done=false;
        if($done)break;
        if(microtime(true)>$deadline){foreach($jobs as [$process])proc_terminate($process);throw new RuntimeException('Child process completion timeout');}
        usleep(10000);
    }while(true);
    $results = [];
    foreach ($jobs as [$process,$pipes,$file]) {
        $output = stream_get_contents($pipes[1]);
        $error = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);
        if($exit!==0)throw new RuntimeException('Child process failed with exit '.$exit.': '.$error);
        $results[] = json_decode($output, true) ?? ['ok' => false, 'message' => 'Process '.$exit.': '.$error.' '.$output];
        unlink($file);
        unlink($file.'.ready');
        if (is_file($file.'.done')) {
            unlink($file.'.done');
        }
    }
    unlink($barrier);

    return $results;
}
function expect(bool $ok, string $label, array $evidence = []): void
{
    echo json_encode(['case' => $label, 'passed' => $ok, 'evidence' => $evidence], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
    if (! $ok) {
        throw new RuntimeException($label.' failed');
    }
}

DB::execute('SET FOREIGN_KEY_CHECKS=0');try{foreach(array_keys(DB::schema())as $t)DB::execute('TRUNCATE TABLE '.DB::identifier($t));}finally{DB::execute('SET FOREIGN_KEY_CHECKS=1');}
$managerId = Domain::insert('nhan_vien', ['ho_ten' => 'Quản lý', 'so_dien_thoai' => '0900000001', 'ten_dang_nhap' => 'race_manager', 'mat_khau' => test_hash(Random::string(30)), 'vai_tro' => 'quan_ly', 'trang_thai' => 'active', 'buoc_doi_mat_khau' => 0]);
$manager = Domain::row('nhan_vien', 'ma_nhan_vien', $managerId);
$base = ['actor' => $managerId];
$r = race([['action' => 'phone'] + $base, ['action' => 'phone'] + $base]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 2 && (int) DB::scalar('SELECT COUNT(*) FROM khach_hang WHERE so_dien_thoai = ?', ['0900001111']) === 1, 'TC01 concurrent normalized customer', $r);
$customer = Domain::customer('Khách A', '0900000010')->ma_khach_hang;
$customer2 = Domain::customer('Khách B', '0900000011')->ma_khach_hang;
$tech = Domain::insert('nhan_vien', ['ho_ten' => 'KTV', 'so_dien_thoai' => '0900000002', 'ten_dang_nhap' => 'race_tech', 'mat_khau' => test_hash(Random::string(30)), 'vai_tro' => 'ky_thuat', 'trang_thai' => 'active', 'buoc_doi_mat_khau' => 0]);
$cat = Domain::insert('danh_muc_dich_vu', ['ten' => 'Da', 'dang_hoat_dong' => 1]);
$service = Domain::insert('dich_vu', ['ma_danh_muc_dich_vu' => $cat, 'ma_hien_thi' => 'RACE01', 'ten' => 'Dịch vụ', 'gia_ban' => 200000, 'thoi_luong_phut' => 45, 'khoang_cach_ngay' => 0, 'dang_hoat_dong' => 1]);
Domain::insert('gio_hoat_dong', ['khoa_ngay' => 'MON', 'dong_cua' => 0, 'khung_gio' => json_encode([['tu' => '08:00', 'den' => '12:00']])]);
$template = Domain::insert('ca_lam_viec', ['ten' => 'Sáng', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'dang_hoat_dong' => 1]);
$shift = Domain::insert('lich_lam_viec', ['ma_nhan_vien' => $tech, 'ma_ca_lam_viec' => $template, 'ngay_lam_viec' => '2026-08-31', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'trang_thai' => 'working']);
function pending(int $customer, int $service, string $time = '09:00'): int
{
    $start = Domain::local('2026-08-31 '.$time);

    $id = Domain::insert('lich_hen', ['ma_tra_cuu' => strtoupper(Random::string(12)), 'ma_khach_hang' => $customer, 'ma_dich_vu' => $service, 'nguon' => 'online', 'trang_thai' => 'pending', 'cach_thanh_toan' => 'tien', 'bat_dau_at' => Domain::stamp($start), 'ket_thuc_giu_cho_at' => Domain::stamp($start->addMinutes(65)), 'thoi_luong_phut' => 45, 'khoang_cach_ngay' => 0, 'cho_xac_nhan_den' => Domain::stamp($start)]);
    TestServices::get(BookingService::class)->contact($id, 'khach_xac_nhan', 'Khách xác minh fixture', $GLOBALS['manager']);
    return $id;
}
$a = pending($customer, $service);
$b = pending($customer2, $service);
$r = race([['action' => 'confirm', 'id' => $a, 'shift' => $shift] + $base, ['action' => 'confirm', 'id' => $b, 'shift' => $shift] + $base]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 1 && (int) DB::scalar('SELECT COUNT(*) FROM lich_hen WHERE trang_thai = ?', ['confirmed']) === 1, 'TC08 concurrent same slot', $r);
foreach ([$a, $b] as $id) {
    if (Domain::row('lich_hen', 'ma_lich_hen', $id)->trang_thai === 'confirmed') {
        TestServices::get(BookingService::class)->transition($id, 'huy', $manager, 'Dọn suất thử');
    }
}
$package = Domain::insert('loai_the', ['ma_goi' => 'RACE-V1', 'ten' => 'Gói thử', 'hinh_thuc' => 'chuyen_biet', 'phien_ban' => 1, 'gia_ban' => 1600000, 'thoi_han_thang' => 6, 'dang_ban' => 1]);
Domain::insert('chi_tiet_loai_the', ['ma_loai_the' => $package, 'ma_dich_vu' => $service, 'so_buoi' => 10, 'gia_le_tham_chieu' => 200000]);
$checkout = TestServices::get(CheckoutService::class);
$invoice = $checkout->draft($customer, $manager);
$checkout->addLine($invoice, 'mua_the', $package, 1, $manager);
$key = (string) uuid();
$r = race([['action' => 'pay', 'id' => $invoice, 'key' => $key] + $base, ['action' => 'pay', 'id' => $invoice, 'key' => $key] + $base]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 2 && (int) DB::scalar('SELECT COUNT(*) FROM thanh_toan', []) === 1 && (int) DB::scalar('SELECT COUNT(*) FROM the_lieu_trinh', []) === 1, 'TC23 concurrent same payment key', $r);
$card = DB::one('SELECT * FROM the_lieu_trinh LIMIT '.(1), []);
$detail = DB::one('SELECT * FROM chi_tiet_the LIMIT '.(1), []);
DB::execute('UPDATE chi_tiet_the SET so_luot_con_lai=? WHERE ma_chi_tiet_the = ?', [1, $detail->ma_chi_tiet_the]);
$a = pending($customer, $service, '09:00');
$b = pending($customer, $service, '10:15');
$r = race([['action' => 'confirm', 'id' => $a, 'shift' => $shift, 'detail' => $detail->ma_chi_tiet_the] + $base, ['action' => 'confirm', 'id' => $b, 'shift' => $shift, 'detail' => $detail->ma_chi_tiet_the] + $base]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 1 && (int) DB::scalar('SELECT COUNT(*) FROM lich_su_dung_the WHERE trang_thai = ?', ['held']) === 1, 'TC15 concurrent last card benefit', $r);
$r = race([['action' => 'request', 'id' => $card->ma_the_lieu_trinh] + $base, ['action' => 'request', 'id' => $card->ma_the_lieu_trinh] + $base]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 1, 'TC22 concurrent extension requests', $r);
$request = DB::scalar('SELECT ma_dieu_chinh_the FROM dieu_chinh_the LIMIT '.(1), []);
$r = race([['action' => 'approve', 'id' => $request] + $base, ['action' => 'approve', 'id' => $request] + $base]);
$updated = Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $card->ma_the_lieu_trinh);
expect($updated->so_lan_gia_han == 1 && $updated->het_han_at === Domain::stamp(Time::parse($updated->het_han_ban_dau_at, 'UTC')->addDays(30)) && (int) DB::scalar('SELECT COUNT(*) FROM dieu_chinh_the WHERE trang_thai = ?', ['approved']) === 1, 'TC22 concurrent approval commits once', $r);
$voidKey = (string) uuid();
$r = race([['action' => 'void', 'id' => $invoice, 'key' => $voidKey] + $base, ['action' => 'void', 'id' => $invoice, 'key' => $voidKey] + $base]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 2 && (int) DB::scalar('SELECT COUNT(*) FROM dieu_chinh_hoa_don', []) === 1, 'TC28 concurrent void', $r);
// Two paid-service customers compete for the last physical product.
foreach ([$customer, $customer2] as $c) {
    $id = pending($c, $service);
    Domain::update('lich_hen', 'ma_lich_hen', $id, ['trang_thai' => 'completed', 'ma_lich_lam_viec' => $shift, 'bat_dau_thuc_te_at' => Domain::stamp(Domain::local('2026-08-31 09:00')), 'hoan_thanh_at' => Domain::stamp(Domain::local('2026-08-31 09:45'))]);
}
$pcat = Domain::insert('danh_muc_san_pham', ['ten' => 'Kem', 'dang_hoat_dong' => 1]);
$product = Domain::insert('san_pham', ['ma_danh_muc_san_pham' => $pcat, 'ma_hien_thi' => 'RACE-SP', 'ten' => 'Kem cuối', 'gia_ban' => 100000, 'don_vi_tinh' => 'Hộp', 'ton_kho' => 0, 'dang_ban' => 1]);
TestServices::get(InventoryService::class)->adjust($product, 1, false, 'Nhập thử', $manager);
$invoices = [];
foreach ([$customer, $customer2] as $c) {
    $i = $checkout->draftWithUsedServices($c, $manager);
    $checkout->addLine($i, 'san_pham', $product, 1, $manager);
    $invoices[] = $i;
}
$r = race([['action' => 'pay', 'id' => $invoices[0], 'key' => (string) uuid()] + $base, ['action' => 'pay', 'id' => $invoices[1], 'key' => (string) uuid()] + $base]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 1 && Domain::row('san_pham', 'ma_san_pham', $product)->ton_kho == 0 && (int) DB::scalar('SELECT COUNT(*) FROM bien_dong_kho WHERE loai = ?', ['ban']) === 1, 'TC24 concurrent last stock', $r);
$package2 = Domain::insert('loai_the', ['ma_goi' => 'RACE2-V1', 'ten' => 'Gói sửa đồng thời', 'hinh_thuc' => 'chuyen_biet', 'phien_ban' => 1, 'gia_ban' => 1600000, 'thoi_han_thang' => 6, 'dang_ban' => 1]);
Domain::insert('chi_tiet_loai_the', ['ma_loai_the' => $package2, 'ma_dich_vu' => $service, 'so_buoi' => 10, 'gia_le_tham_chieu' => 200000]);
$invoice3 = $checkout->draft($customer, $manager);
$checkout->addLine($invoice3, 'mua_the', $package2, 1, $manager);
$r = race([['action' => 'pay', 'id' => $invoice3, 'key' => (string) uuid()] + $base, ['action' => 'edit-package', 'id' => $package2, 'service' => $service] + $base]);
$card2 = DB::one('SELECT * FROM the_lieu_trinh WHERE ma_loai_the = ? LIMIT '.(1), [$package2]);
$consistent = $card2 ? ($card2->gia_ban_thuc_te == 1600000 && DB::scalar('SELECT so_luot_duoc_cap FROM chi_tiet_the WHERE ma_the_lieu_trinh = ? LIMIT '.(1), [$card2->ma_the_lieu_trinh]) == 10) : Domain::row('hoa_don', 'ma_hoa_don', $invoice3)->trang_thai === 'draft';
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 1 && $consistent, 'TC18 catalog edit vs checkout snapshot', $r);

// Deliberately pause one real transaction after its decision read, then observe
// the other connection blocked on the shared parent row before releasing it.
function interleavedRace(array $first, array $second, string $waitingTable): array
{
    $prefix = sys_get_temp_dir().'/spa-reviewed-'.uuid();
    $entered = $prefix.'.entered';
    $release = $prefix.'.release';
    $waitObserved = false;
    $results = race([$first + ['entered' => $entered, 'release' => $release], $second + ['wait_for' => $entered]],
        function (array $jobs) use ($entered, $release, $waitingTable, &$waitObserved) {
            try {
                waitForSignal($entered);
                $connection = json_decode(file_get_contents($jobs[1][2].'.ready'), true, 512, JSON_THROW_ON_ERROR)['connection'];
                $until = microtime(true) + 10;
                do {
                    foreach (DB::all('SHOW FULL PROCESSLIST') as $thread) {
                        if ((int) $thread->Id === (int) $connection && (bool) preg_match('/\\b'.preg_quote($waitingTable,'/').'\\b/', (string) $thread->Info) && (str_contains(strtolower((string) $thread->Info), 'for update') || ($waitingTable==='spa_mutex' && str_starts_with(strtolower((string)$thread->Info),'insert into spa_mutex')))) {
                            $waitObserved = true;
                            break 2;
                        }
                    }
                    if (is_file($jobs[1][2].'.done')) {
                        break;
                    }
                    usleep(10000);
                } while (microtime(true) < $until);
            } finally {
                touch($release);
            }
        });
    foreach ([$entered, $release] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }

    return [$results, $waitObserved];
}

function raceFixture(int $category, int $template, bool $withAppointment = true): array
{
    DB::execute("UPDATE lich_hen SET trang_thai='completed',bat_dau_thuc_te_at=COALESCE(bat_dau_thuc_te_at,bat_dau_at),hoan_thanh_at=ket_thuc_giu_cho_at WHERE trang_thai IN ('confirmed','in_progress')");
    DB::execute('UPDATE lich_hen SET bat_dau_at=DATE_SUB(bat_dau_at,INTERVAL 1 DAY),ket_thuc_giu_cho_at=DATE_SUB(ket_thuc_giu_cho_at,INTERVAL 1 DAY),bat_dau_thuc_te_at=DATE_SUB(bat_dau_thuc_te_at,INTERVAL 1 DAY),hoan_thanh_at=DATE_SUB(hoan_thanh_at,INTERVAL 1 DAY)');
    Time::setTestNow(Time::parse('2026-08-31 01:00:00', 'UTC'));
    $n = (int) DB::scalar('SELECT COUNT(*) FROM nhan_vien', []) + 100;
    $staff = [];
    foreach ([0, 1] as $offset) {
        $number = $n + $offset;
        $staff[] = Domain::insert('nhan_vien', ['ho_ten' => 'KTV race '.$number, 'so_dien_thoai' => '098000'.str_pad((string) $number, 4, '0', STR_PAD_LEFT), 'ten_dang_nhap' => 'cap_'.$number, 'mat_khau' => test_hash(Random::string(24)), 'vai_tro' => 'ky_thuat', 'trang_thai' => 'active', 'buoc_doi_mat_khau' => 0]);
    }
    $services = [];
    foreach (['A', 'B'] as $code) {
        $services[] = Domain::insert('dich_vu', ['ma_danh_muc_dich_vu' => $category, 'ma_hien_thi' => 'CAP'.$n.$code, 'ten' => 'Dịch vụ race '.$code, 'gia_ban' => 200000, 'thoi_luong_phut' => 45, 'khoang_cach_ngay' => 0, 'dang_hoat_dong' => 1]);
    }
    $shift = Domain::insert('lich_lam_viec', ['ma_nhan_vien' => $staff[0], 'ma_ca_lam_viec' => $template, 'ngay_lam_viec' => '2026-08-31', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'trang_thai' => 'working']);
    $customer = Domain::customer('Khách race '.$n, '097000'.str_pad((string) $n, 4, '0', STR_PAD_LEFT))->ma_khach_hang;
    $appointment = $withAppointment ? pending($customer, $services[0]) : 0;

    return compact('n', 'staff', 'services', 'shift', 'customer', 'appointment');
}

foreach (['confirm', 'start'] as $operation) {
    $f = raceFixture($cat, $template, false);
    $packageId = Domain::insert('loai_the', ['ma_goi' => 'REG-'.$f['n'], 'ten' => 'Gói race thu hồi', 'hinh_thuc' => 'chuyen_biet', 'phien_ban' => 1, 'gia_ban' => 1600000, 'thoi_han_thang' => 6, 'dang_ban' => 1]);
    Domain::insert('chi_tiet_loai_the', ['ma_loai_the' => $packageId, 'ma_dich_vu' => $f['services'][0], 'so_buoi' => 10, 'gia_le_tham_chieu' => 200000]);
    $i = $checkout->draft($f['customer'], $manager);
    $checkout->addLine($i, 'mua_the', $packageId, 1, $manager);
    $checkout->pay($i, 'tien_mat', (string) uuid(), true, $manager);
    $cardId = DB::scalar('SELECT ma_the_lieu_trinh FROM the_lieu_trinh WHERE ma_loai_the = ? LIMIT '.(1), [$packageId]);
    $detailId = DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh = ? LIMIT '.(1), [$cardId]);
    $f['appointment'] = pending($f['customer'], $f['services'][0]);
    TestServices::get(BookingService::class)->confirm($f['appointment'], $f['shift'], $detailId, $manager);
    $requestId = TestServices::get(CardService::class)->request($cardId, 'thu_hoi', 'Race thu hồi', $manager);
    if ($operation === 'start') {
        Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
        TestServices::get(BookingService::class)->transition($f['appointment'], 'check-in', $manager);
    }
    [$r,$waited] = interleavedRace(
        ['action' => $operation, 'id' => $f['appointment'], 'shift' => $f['shift'], 'pause_after_availability' => true, 'now' => $operation === 'start' ? '2026-08-31 02:00:00' : '2026-08-31 01:00:00'] + $base,
        ['action' => 'approve', 'id' => $requestId, 'now' => $operation === 'start' ? '2026-08-31 02:00:00' : '2026-08-31 01:00:00'] + $base,
        'spa_mutex');
    $a = Domain::row('lich_hen', 'ma_lich_hen', $f['appointment']);
    $c = Domain::row('the_lieu_trinh', 'ma_the_lieu_trinh', $cardId);
    $u = DB::one('SELECT * FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$f['appointment']]);
    $consistent = $operation === 'confirm'
        ? ($r[1]['ok'] && $a->trang_thai === 'confirmed' && $a->cach_thanh_toan === 'tien' && $u->trang_thai === 'released' && $c->trang_thai_quan_tri === 'revoked')
        : (! $r[1]['ok'] && ($r[1]['status'] ?? null) === 409 && $a->trang_thai === 'in_progress' && $a->cach_thanh_toan === 'the' && $u->trang_thai === 'held' && $c->trang_thai_quan_tri === 'active' && Domain::row('dieu_chinh_the', 'ma_dieu_chinh_the', $requestId)->trang_thai === 'pending');
    expect($waited && $r[0]['ok'] && $consistent, 'REG revoke waits for '.($operation === 'confirm' ? 'switch to money' : 'actual card start'), ['wait_observed' => $waited, 'results' => $r]);
}
foreach (['nhan-vien', 'gio-hoat-dong'] as $kind) {
    foreach ([false, true] as $editFirst) {
        $f = raceFixture($cat, $template);
        if ($kind === 'nhan-vien') {
            $employee = Domain::row('nhan_vien', 'ma_nhan_vien', $f['staff'][0]);
            $edit = ['action' => 'edit-catalog', 'kind' => $kind, 'id' => $employee->ma_nhan_vien, 'data' => ['ho_ten' => $employee->ho_ten, 'so_dien_thoai' => $employee->so_dien_thoai, 'ten_dang_nhap' => $employee->ten_dang_nhap, 'vai_tro' => 'ky_thuat', 'trang_thai' => 'inactive']] + $base;
        } else {
            $hours = DB::one("SELECT * FROM gio_hoat_dong WHERE khoa_ngay='MON'");
            $edit = ['action' => 'edit-catalog', 'kind' => $kind, 'id' => $hours->ma_gio_hoat_dong, 'data' => ['khoa_ngay' => 'MON', 'dong_cua' => 1, 'khung_gio' => []]] + $base;
        }
        $confirm = ['action' => 'confirm', 'id' => $f['appointment'], 'shift' => $f['shift']] + $base;
        [$r, $waited] = $editFirst
            ? interleavedRace($edit + ['pause_after_edit' => true], $confirm, 'spa_mutex')
            : interleavedRace($confirm + ['pause_after_availability' => true], $edit, 'spa_mutex');
        expect($waited && $r[0]['ok'] && ! $r[1]['ok'] && ($r[1]['status'] ?? null) === 409 && Domain::row('lich_hen', 'ma_lich_hen', $f['appointment'])->trang_thai === ($editFirst ? 'pending' : 'confirmed'), 'AUDIT '.$kind.($editFirst ? ' before confirmation' : ' after confirmation'), ['wait_observed' => $waited, 'results' => $r]);
        if ($kind === 'gio-hoat-dong' && $editFirst) {
            TestServices::get(CatalogService::class)->save($kind, $hours->ma_gio_hoat_dong, ['khoa_ngay' => 'MON', 'dong_cua' => 0, 'khung_gio' => [['tu' => '08:00', 'den' => '12:00']]], $manager);
        }
    }
}
$f = raceFixture($cat, $template);
$capacityTasks = [];
for ($i = 0; $i < 6; $i++) {
    $staffId = Domain::insert('nhan_vien', ['ho_ten' => 'Công suất '.$i, 'so_dien_thoai' => '096000000'.$i, 'ten_dang_nhap' => 'capacity_'.$i, 'mat_khau' => test_hash(Random::string(24)), 'vai_tro' => 'ky_thuat', 'trang_thai' => 'active', 'buoc_doi_mat_khau' => 0]);
    $shiftId = Domain::insert('lich_lam_viec', ['ma_nhan_vien' => $staffId, 'ma_ca_lam_viec' => $template, 'ngay_lam_viec' => '2026-08-31', 'gio_bat_dau' => '08:00', 'gio_ket_thuc' => '12:00', 'trang_thai' => 'working']);
    $customerId = Domain::customer('Công suất '.$i, '095000000'.$i)->ma_khach_hang;
    $id = pending($customerId, $f['services'][0]);
    if ($i < 4) {
        TestServices::get(BookingService::class)->confirm($id, $shiftId, null, $manager);
    } else {
        $capacityTasks[] = ['action' => 'confirm', 'id' => $id, 'shift' => $shiftId] + $base;
    }
}
$r = race($capacityTasks);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 1 && (int) DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE ma_dich_vu=? AND trang_thai='confirmed'",[$f['services'][0]]) === 5, 'AUDIT capacity fifth place commits once across different staff', $r);

// Monetary ledger races use real connections and the shared checkout/void mutex.
foreach (['refunds','same-key','refund-void'] as $scenario) {
    $id=$checkout->draft($customer,$manager);$checkout->addLine($id,'mua_the',$package,1,$manager);$checkout->pay($id,'tien_mat',uuid(),true,$manager);
    $amount=(string)DB::scalar('SELECT so_tien FROM thanh_toan WHERE ma_hoa_don=?',[$id]);
    $task=['action'=>'adjust','id'=>$id,'type'=>'hoan_tien','amount'=>$scenario==='refund-void'?'10000':$amount,'key'=>uuid()]+$base;
    $other=$scenario==='refund-void'?['action'=>'void','id'=>$id,'key'=>uuid()]+$base:array_replace($task,['key'=>$scenario==='same-key'?$task['key']:uuid()]);
    $r=race([$task,$other]);$balance=(new \App\Services\Spa\InvoiceAdjustmentService())->balance($id);
    $success=count(array_filter($r,fn($v)=>$v['ok']));
    foreach($r as $result)expect($result['ok']||($result['status']??null)===409,'LEDGER expected conflict '.$scenario,$result);
    expect($balance['remaining']==='0'&&($scenario==='same-key'?$success===2:($scenario==='refunds'?$success===1:$r[1]['ok'])),'LEDGER '.$scenario,$r);
    expect((int)DB::scalar('SELECT COUNT(*) FROM giao_dich_dieu_chinh WHERE ma_hoa_don=?',[$id])<=1,'LEDGER once '.$scenario);
}

$f=raceFixture($cat,$template);
DB::execute('UPDATE dich_vu SET thoi_luong_phut=40 WHERE ma_dich_vu IN (?,?)',$f['services']);
$task=['action'=>'create-many','services'=>$f['services'],'data'=>['ho_ten'=>'Khách nhóm đồng thời','so_dien_thoai'=>'0941234567','bat_dau_at'=>'2026-08-31 10:00']]+$base;
$r=race([$task,$task]);
$rows=DB::all("SELECT h.* FROM lich_hen h JOIN khach_hang c ON c.ma_khach_hang=h.ma_khach_hang WHERE c.so_dien_thoai='0941234567' ORDER BY h.ma_lich_hen");
expect(count(array_filter($r,fn($v)=>$v['ok']))===1&&count($rows)===2&&$rows[0]->ma_nhom_dat===$rows[1]->ma_nhom_dat&&$rows[0]->ma_nhom_dat!==null,'MULTI concurrent submission creates exactly one complete group',$r);
$r=race([['action'=>'cancel-public','id'=>$rows[0]->ma_lich_hen]+$base,['action'=>'cancel-public','id'=>$rows[1]->ma_lich_hen]+$base]);
expect(count(array_filter($r,fn($v)=>$v['ok']))===1&&(int)DB::scalar("SELECT COUNT(*) FROM lich_hen WHERE ma_nhom_dat=? AND trang_thai='cancelled'",[$rows[0]->ma_nhom_dat])===2&&(int)DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong='booking.public_cancel' AND ma_doi_tuong IN (?,?)",array_column($rows,'ma_lich_hen'))===2,'MULTI concurrent cancellation commits whole group once',$r);

$invoiceCustomer=Domain::customer('Khách thu dịch vụ đồng thời','0971234567')->ma_khach_hang;
$completedForInvoice=function(string $time)use($invoiceCustomer,$service,$shift){
    $id=pending($invoiceCustomer,$service,$time);
    $start=Time::parse(Domain::row('lich_hen','ma_lich_hen',$id)->bat_dau_at,'UTC');
    Domain::update('lich_hen','ma_lich_hen',$id,['trang_thai'=>'completed','ma_lich_lam_viec'=>$shift,
        'den_at'=>Domain::stamp($start),'bat_dau_thuc_te_at'=>Domain::stamp($start),'hoan_thanh_at'=>Domain::stamp($start->addMinutes(45))]);
    return $id;
};
$visits=[$completedForInvoice('09:00'),$completedForInvoice('10:15')];
$task=['action'=>'invoice-services','customer'=>$invoiceCustomer]+$base;
$r=race([$task,$task]);
$rows=DB::all('SELECT ma_hoa_don,ma_lich_hen FROM chi_tiet_hoa_don WHERE ma_lich_hen IN (?,?)',$visits);
expect(count(array_filter($r,fn($v)=>$v['ok']))===2&&count($rows)===2&&count(array_unique(array_column($rows,'ma_hoa_don')))===1,
    'INVOICE concurrent auto-import bills each used service once in one complete invoice',$r);
$invoice=(int)$rows[0]->ma_hoa_don;$newVisit=$completedForInvoice('11:15');
$task=['action'=>'invoice-services-sync','id'=>$invoice]+$base;$r=race([$task,$task]);
$counts=array_column($r,'result');sort($counts);
expect(count(array_filter($r,fn($v)=>$v['ok']))===2&&$counts===[0,1]
    &&(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_lich_hen=?',[$newVisit])===1,
    'INVOICE concurrent sync appends new used service once',$r);

// A sync and a stale payment must both leave collection pending, regardless of lock order.
$staleRevision=$checkout->revision($invoice);
$lateVisit=$completedForInvoice('12:30');
$r=race([['action'=>'invoice-services-sync','id'=>$invoice]+$base,
    ['action'=>'pay','id'=>$invoice,'key'=>uuid(),'revision'=>$staleRevision]+$base]);
expect($r[0]['ok']&&$r[1]['ok']&&$r[1]['result']===false
    &&(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_lich_hen=?',[$lateVisit])===1
    &&DB::scalar('SELECT 1 FROM thanh_toan WHERE ma_hoa_don=?',[$invoice])===null,
    'INVOICE sync versus stale payment persists one new line without charging',$r);
// Two stale confirmations cannot turn the first import into an unseen payment.
$staleRevision=$checkout->revision($invoice);
$lateVisit=$completedForInvoice('13:30');
$task=['action'=>'pay','id'=>$invoice,'key'=>uuid(),'revision'=>$staleRevision]+$base;
$r=race([$task,array_replace($task,['key'=>uuid()])]);
expect($r[0]['ok']&&$r[1]['ok']&&array_column($r,'result')===[false,false]
    &&(int)DB::scalar('SELECT COUNT(*) FROM chi_tiet_hoa_don WHERE ma_lich_hen=?',[$lateVisit])===1
    &&DB::scalar('SELECT 1 FROM thanh_toan WHERE ma_hoa_don=?',[$invoice])===null,
    'INVOICE concurrent stale confirmations both require review',$r);
$key=uuid();$task=['action'=>'pay','id'=>$invoice,'key'=>$key,'revision'=>$checkout->revision($invoice)]+$base;
$r=race([$task,$task]);
expect($r[0]['ok']&&$r[1]['ok']&&array_column($r,'result')===[true,true]
    &&(int)DB::scalar('SELECT COUNT(*) FROM thanh_toan WHERE ma_hoa_don=?',[$invoice])===1,
    'INVOICE reviewed revision concurrent retry charges once',$r);

$batchProducts=[];
foreach([1,2] as $number){
    $batchProduct=Domain::insert('san_pham',['ma_danh_muc_san_pham'=>$pcat,'ma_hien_thi'=>'BATCH-'.$number,'ten'=>'Mỹ phẩm đồng thời '.$number,'gia_ban'=>100000,'don_vi_tinh'=>'Hộp','ton_kho'=>0,'dang_ban'=>1]);
    TestServices::get(InventoryService::class)->adjust($batchProduct,5,false,'Nhập thử lô mỹ phẩm',$manager);
    $batchProducts[$batchProduct]=3;
}
$batchInvoice=$checkout->draft($invoiceCustomer,$manager);
$task=['action'=>'invoice-products','id'=>$batchInvoice,'products'=>$batchProducts]+$base;
$r=race([$task,$task]);
$batchLines=DB::all('SELECT ma_san_pham,so_luong FROM chi_tiet_hoa_don WHERE ma_hoa_don=? ORDER BY ma_san_pham',[$batchInvoice]);
expect(count(array_filter($r,fn($v)=>$v['ok']))===1&&count($batchLines)===2
    &&array_column($batchLines,'so_luong')===[3,3]
    &&(string)Domain::row('hoa_don','ma_hoa_don',$batchInvoice)->tong_thanh_toan==='600000',
    'INVOICE concurrent product batches respect cumulative stock without partial lines',$r);

$receptionistId = Domain::insert('nhan_vien', ['ho_ten' => 'Lễ tân race', 'so_dien_thoai' => '0900000009', 'ten_dang_nhap' => 'race_receptionist', 'mat_khau' => test_hash(Random::string(24)), 'vai_tro' => 'le_tan', 'trang_thai' => 'active', 'buoc_doi_mat_khau' => 0]);
$f = raceFixture($cat, $template, false);
$refundPkg = Domain::insert('loai_the', ['ma_goi' => 'REFUND-RACE', 'ten' => 'Gói race hoàn lượt', 'hinh_thuc' => 'chuyen_biet', 'phien_ban' => 1, 'gia_ban' => 1600000, 'thoi_han_thang' => 6, 'dang_ban' => 1]);
Domain::insert('chi_tiet_loai_the', ['ma_loai_the' => $refundPkg, 'ma_dich_vu' => $f['services'][0], 'so_buoi' => 10, 'gia_le_tham_chieu' => 200000]);
$invRefund = $checkout->draft($f['customer'], $manager);
$checkout->addLine($invRefund, 'mua_the', $refundPkg, 1, $manager);
$checkout->pay($invRefund, 'tien_mat', (string) uuid(), true, $manager);
$refundCardId = (int) DB::scalar('SELECT ma_the_lieu_trinh FROM the_lieu_trinh WHERE ma_loai_the = ? LIMIT '.(1), [$refundPkg]);
$refundDetailId = (int) DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh = ? LIMIT '.(1), [$refundCardId]);
$refundBookingId = pending($f['customer'], $f['services'][0]);
TestServices::get(BookingService::class)->confirm($refundBookingId, $f['shift'], $refundDetailId, $manager);
$techStaff = Domain::row('nhan_vien', 'ma_nhan_vien', $f['staff'][0]);
Time::setTestNow(Time::parse('2026-08-31 02:00:00', 'UTC'));
TestServices::get(BookingService::class)->transition($refundBookingId, 'check-in', $manager);
TestServices::get(BookingService::class)->transition($refundBookingId, 'bat-dau', $techStaff);
Time::setTestNow(Time::parse('2026-08-31 02:45:00', 'UTC'));
TestServices::get(BookingService::class)->transition($refundBookingId, 'hoan-thanh', $techStaff);
$refundUsageId = (int) DB::scalar('SELECT ma_su_dung_the FROM lich_su_dung_the WHERE ma_lich_hen = ? LIMIT '.(1), [$refundBookingId]);
$r = race([['action' => 'request', 'type' => 'hoan_luot', 'id' => $refundCardId, 'usage' => $refundUsageId, 'actor' => $receptionistId], ['action' => 'request', 'type' => 'hoan_luot', 'id' => $refundCardId, 'usage' => $refundUsageId, 'actor' => $receptionistId]]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 1 && (int) DB::scalar("SELECT COUNT(*) FROM dieu_chinh_the WHERE ma_the_lieu_trinh = ? AND loai = 'hoan_luot' AND trang_thai = 'pending'", [$refundCardId]) === 1, 'CARD concurrent receptionist refund requests commit once', $r);
$refundReqId = (int) DB::scalar("SELECT ma_dieu_chinh_the FROM dieu_chinh_the WHERE ma_the_lieu_trinh = ? AND loai = 'hoan_luot' LIMIT ".(1), [$refundCardId]);
$r = race([['action' => 'approve', 'id' => $refundReqId] + $base, ['action' => 'approve', 'id' => $refundReqId] + $base]);
expect(count(array_filter($r, fn ($v) => $v['ok'])) === 2 && (int) Domain::row('chi_tiet_the', 'ma_chi_tiet_the', $refundDetailId)->so_luot_con_lai === 10 && Domain::row('lich_su_dung_the', 'ma_su_dung_the', $refundUsageId)->trang_thai === 'released' && Domain::row('lich_hen', 'ma_lich_hen', $refundBookingId)->trang_thai === 'cancelled' && (int) DB::scalar("SELECT COUNT(*) FROM nhat_ky_hoat_dong WHERE hanh_dong = 'card.refund' AND ma_doi_tuong = ?", [$refundUsageId]) === 1, 'CARD concurrent refund approval restores once', $r);

echo "All real MySQL concurrency checks passed.\n";
