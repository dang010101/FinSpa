<?php
namespace App\Services;
final class SeedData
{
    public const SERVICES = [
        ['DV01', 'Chăm sóc da cơ bản', 'Chăm sóc da', 200000, 45, 7],
        ['DV02', 'Chăm sóc da chuyên sâu', 'Chăm sóc da', 400000, 60, 14],
        ['DV03', 'Chăm sóc da mụn', 'Chăm sóc da', 600000, 75, 14],
        ['DV04', 'Massage mặt', 'Massage', 150000, 30, 0],
        ['DV05', 'Massage cổ vai gáy', 'Massage', 250000, 45, 0],
        ['DV06', 'Massage toàn thân', 'Massage', 450000, 90, 0],
        ['DV07', 'Gội đầu thư giãn', 'Chăm sóc tóc', 120000, 30, 0],
        ['DV08', 'Gội đầu dưỡng sinh', 'Chăm sóc tóc', 200000, 60, 0],
    ];

    public const PACKAGES = [
        ['CB01-V1', 'Chuyên biệt chăm sóc da cơ bản', 'chuyen_biet', 1600000, ['DV01' => 10]],
        ['CB02-V1', 'Chuyên biệt chăm sóc da chuyên sâu', 'chuyen_biet', 3200000, ['DV02' => 10]],
        ['CB03-V1', 'Chuyên biệt chăm sóc da mụn', 'chuyen_biet', 5760000, ['DV03' => 12]],
        ['CB04-V1', 'Chuyên biệt massage mặt', 'chuyen_biet', 1800000, ['DV04' => 15]],
        ['CB05-V1', 'Chuyên biệt massage cổ vai gáy', 'chuyen_biet', 3000000, ['DV05' => 15]],
        ['CB06-V1', 'Chuyên biệt massage toàn thân', 'chuyen_biet', 5400000, ['DV06' => 15]],
        ['CB07-V1', 'Chuyên biệt gội đầu thư giãn', 'chuyen_biet', 960000, ['DV07' => 10]],
        ['CB08-V1', 'Chuyên biệt gội đầu dưỡng sinh', 'chuyen_biet', 1600000, ['DV08' => 10]],
        ['CO01-V1', 'Combo 01', 'combo', 1280000, ['DV01' => 5, 'DV07' => 5]],
        ['CO02-V1', 'Combo 02', 'combo', 1600000, ['DV01' => 5, 'DV08' => 5]],
        ['CO03-V1', 'Combo 03', 'combo', 2400000, ['DV02' => 5, 'DV08' => 5]],
        ['CO04-V1', 'Combo 04', 'combo', 3200000, ['DV03' => 5, 'DV08' => 5]],
        ['CO05-V1', 'Combo 05', 'combo', 1680000, ['DV04' => 10, 'DV07' => 5]],
        ['CO06-V1', 'Combo 06', 'combo', 2800000, ['DV05' => 10, 'DV08' => 5]],
        ['CO07-V1', 'Combo 07', 'combo', 2600000, ['DV06' => 5, 'DV08' => 5]],
        ['CO08-V1', 'Combo 08', 'combo', 1480000, ['DV05' => 5, 'DV07' => 5]],
        ['CO09-V1', 'Combo 09', 'combo', 1400000, ['DV01' => 5, 'DV04' => 5]],
        ['CO10-V1', 'Combo 10', 'combo', 2600000, ['DV02' => 5, 'DV05' => 5]],
        ['CO11-V1', 'Combo 11', 'combo', 3400000, ['DV03' => 5, 'DV05' => 5]],
        ['CO12-V1', 'Combo 12', 'combo', 3400000, ['DV02' => 5, 'DV05' => 5, 'DV08' => 5]],
    ];

    public const STAFF = [
        ['ql', 'Quản lý Spa', '0900000001', 'quan_ly'],
        ['ktv1', 'Kỹ thuật viên 01', '0900000002', 'ky_thuat'],
        ['ktv2', 'Kỹ thuật viên 02', '0900000003', 'ky_thuat'],
        ['ktv3', 'Kỹ thuật viên 03', '0900000004', 'ky_thuat'],
        ['ktv4', 'Kỹ thuật viên 04', '0900000005', 'ky_thuat'],
        ['lt', 'Lễ tân', '0900000006', 'le_tan'],
    ];

    public const HOURS = [
        ['MON', [['tu'=>'08:00','den'=>'21:00']]],
        ['TUE', [['tu'=>'08:00','den'=>'21:00']]],
        ['WED', [['tu'=>'08:00','den'=>'21:00']]],
        ['THU', [['tu'=>'08:00','den'=>'21:00']]],
        ['FRI', [['tu'=>'08:00','den'=>'21:00']]],
        ['SAT', [['tu'=>'08:00','den'=>'21:00']]],
        ['SUN', [['tu'=>'08:00','den'=>'21:00']]],
    ];

    public const SHIFTS = [
        ['Ca sáng', '08:00:00', '12:00:00'],
        ['Ca chiều', '13:00:00', '17:00:00'],
        ['Ca tối', '17:00:00', '22:00:00'],
    ];

    public const PRODUCTS = [
        ['SP01', 'Sữa rửa mặt dịu nhẹ', 'Chăm sóc da', 250000, 'Chai', 20],
        ['SP02', 'Kem dưỡng ẩm phục hồi', 'Chăm sóc da', 420000, 'Hộp', 15],
        ['SP03', 'Tinh chất vitamin C', 'Chăm sóc da', 520000, 'Lọ', 12],
        ['SP04', 'Dầu gội thảo mộc', 'Chăm sóc tóc', 320000, 'Chai', 18],
        ['SP05', 'Ủ tóc phục hồi', 'Chăm sóc tóc', 380000, 'Hũ', 10],
        ['SP06', 'Xịt dưỡng da ban ngày', 'Chăm sóc da', 290000, 'Chai', 8],
    ];

}
