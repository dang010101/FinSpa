<?php
// Demo dùng đồng hồ riêng trong process CLI; không đổi đồng hồ HTTP/Windows.
if(PHP_SAPI!=='cli')exit(1);
define('FINSPA_DEMO',true);
require_once dirname(__DIR__).'/bootstrap.php';
use App\Support\Database as DB;
use App\Support\Time;
use App\Services\Spa\{Domain,CatalogService,CardService};
use App\Controllers\Services;
function demo_info(string $message): void { echo $message.PHP_EOL; }
try {
        if ((DB::scalar('SELECT 1 FROM khach_hang WHERE so_dien_thoai = ? LIMIT '.(1), ['0911111101']) !== null)) {
            demo_info('Kịch bản demo đã tồn tại; không tạo lặp.');

            exit(0);
        }
        $manager = DB::one("SELECT * FROM nhan_vien WHERE ten_dang_nhap='ql'") ?? throw new RuntimeException('Chạy seed trước.');
        $actual = Domain::now();
        $yesterday = $actual->setTimezone('Asia/Ho_Chi_Minh')->subDay()->startOfDay();
        $tomorrow = $actual->setTimezone('Asia/Ho_Chi_Minh')->addDay()->startOfDay();
        try {
            DB::transaction(function () use ($manager, $yesterday, $tomorrow, $actual) {
                $catalog = (new CatalogService());
                $booking = Services::booking();
                $checkout = Services::checkout();
                $techs = DB::all("SELECT * FROM nhan_vien WHERE ten_dang_nhap IN ('ktv1','ktv2','ktv3','ktv4') ORDER BY ma_nhan_vien");
                // This explicit demo command records a manager's dated assignment, never default attendance.
                foreach ([$yesterday, $tomorrow] as $day) {
                    foreach ($techs as $tech) {
                        foreach (DB::all('SELECT * FROM ca_lam_viec', []) as $template) {
                            if (! (DB::scalar('SELECT 1 FROM lich_lam_viec WHERE ma_nhan_vien = ? AND ngay_lam_viec = ? AND ma_ca_lam_viec = ? LIMIT '.(1), [$tech->ma_nhan_vien, $day->toDateString(), $template->ma_ca_lam_viec]) !== null)) {
                                $catalog->save('lich-lam-viec', null, ['ma_nhan_vien' => $tech->ma_nhan_vien, 'ma_ca_lam_viec' => $template->ma_ca_lam_viec, 'ngay_lam_viec' => $day->toDateString(), 'trang_thai' => 'working'], $manager);
                            }
                        }
                    }
                }
                $shift = fn ($tech, $day) => DB::scalar('SELECT ma_lich_lam_viec FROM lich_lam_viec WHERE ma_nhan_vien = ? AND ngay_lam_viec = ? AND gio_bat_dau = ? LIMIT '.(1), [$tech->ma_nhan_vien, $day->toDateString(), '08:00:00']);
                $service = fn ($code) => DB::scalar('SELECT ma_dich_vu FROM dich_vu WHERE ma_hien_thi = ? LIMIT '.(1), [$code]);
                $make = function ($name, $phone, $code, $hour, $tech, ?int $detail = null) use ($booking, $manager, $yesterday, $shift, $service) {
                    Time::setTestNow($detail ? Domain::local($yesterday->toDateString().' '.$hour)->subMinutes(15) : $yesterday->addHours(8)->utc());
                    $id = $booking->create(['ho_ten' => $name, 'so_dien_thoai' => $phone, 'ma_dich_vu' => $service($code), 'bat_dau_at' => $yesterday->toDateString().' '.$hour, 'ma_lich_lam_viec' => $shift($tech, $yesterday), 'ma_chi_tiet_the' => $detail, 'ghi_chu' => 'Dữ liệu minh họa luận văn STU.'], $manager);
                    Time::setTestNow(Domain::local($yesterday->toDateString().' '.$hour));
                    $booking->transition($id, 'check-in', $manager);
                    $booking->transition($id, 'bat-dau', $tech);
                    $minutes = Domain::row('dich_vu', 'ma_dich_vu', $service($code))->thoi_luong_phut;
                    Time::setTestNow(Domain::now()->addMinutes($minutes));
                    $booking->transition($id, 'hoan-thanh', $tech);

                    return $id;
                };
                $first = $make('Nguyễn Minh An', '0911111101', 'DV01', '09:00', $techs[0]);
                $customer = Domain::row('lich_hen', 'ma_lich_hen', $first)->ma_khach_hang;
                $invoice = $checkout->draft($customer, $manager);
                $checkout->addLine($invoice, 'dich_vu', $first, 1, $manager);
                $product = DB::scalar('SELECT ma_san_pham FROM san_pham WHERE ma_hien_thi = ? LIMIT '.(1), ['SP01']);
                $checkout->addLine($invoice, 'san_pham', $product, 1, $manager);
                $package = DB::scalar('SELECT ma_loai_the FROM loai_the WHERE ma_goi = ? LIMIT '.(1), ['CO01-V1']);
                $checkout->addLine($invoice, 'mua_the', $package, 1, $manager);
                $checkout->pay($invoice, 'tien_mat', (string) uuid(), true, $manager);
                $card = DB::one('SELECT * FROM the_lieu_trinh WHERE ma_khach_hang = ? LIMIT '.(1), [$customer]);
                $detail = DB::scalar('SELECT ma_chi_tiet_the FROM chi_tiet_the WHERE ma_the_lieu_trinh = ? AND ma_dich_vu = ? LIMIT '.(1), [$card->ma_the_lieu_trinh, $service('DV07')]);
                $make('Nguyễn Minh An', '0911111101', 'DV07', '10:15', $techs[0], $detail);
                (new CardService())->request($card->ma_the_lieu_trinh, 'gia_han', 'Khách đề nghị gia hạn lịch chăm sóc (minh họa).', $manager);
                $second = $make('Trần Ngọc Mai', '0911111102', 'DV05', '09:00', $techs[1]);
                $customer2 = Domain::row('lich_hen', 'ma_lich_hen', $second)->ma_khach_hang;
                $invoice2 = $checkout->draft($customer2, $manager);
                $checkout->addLine($invoice2, 'dich_vu', $second, 1, $manager);
                $checkout->pay($invoice2, 'chuyen_khoan', (string) uuid(), true, $manager);
                Time::setTestNow($actual);
                $booking->create(['ho_ten' => 'Lê Hoàng Phương', 'so_dien_thoai' => '0911111103', 'ma_dich_vu' => $service('DV02'), 'bat_dau_at' => $tomorrow->toDateString().' 09:00', 'ghi_chu' => 'Lịch online minh họa; nhân viên cần liên hệ xác nhận.']);
            }, 3);
        } finally {
            Time::setTestNow();
        }
        demo_info('Đã tạo 3 khách demo, lịch đã phục vụ, hóa đơn, thẻ combo, yêu cầu gia hạn và lịch online.');
        demo_info('Phân ca minh họa đã lập rõ theo hai ngày: '.$yesterday->toDateString().' và '.$tomorrow->toDateString().'.');


}catch(Throwable $e){fwrite(STDERR,'Demo failed: '.$e->getMessage().PHP_EOL);exit(1);}
