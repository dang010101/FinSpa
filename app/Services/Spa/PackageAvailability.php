<?php
namespace App\Services\Spa;

/** Shared sale/consultation eligibility; callers alias loai_the as t. */
final class PackageAvailability
{
    public const SQL = "t.dang_ban=1
        AND ((t.hinh_thuc='chuyen_biet' AND (SELECT COUNT(*) FROM chi_tiet_loai_the d WHERE d.ma_loai_the=t.ma_loai_the)=1)
          OR (t.hinh_thuc='combo' AND (SELECT COUNT(*) FROM chi_tiet_loai_the d WHERE d.ma_loai_the=t.ma_loai_the)>=2))
        AND NOT EXISTS(SELECT 1 FROM chi_tiet_loai_the d
          JOIN dich_vu s ON s.ma_dich_vu=d.ma_dich_vu
          JOIN danh_muc_dich_vu c ON c.ma_danh_muc_dich_vu=s.ma_danh_muc_dich_vu
          WHERE d.ma_loai_the=t.ma_loai_the AND (s.dang_hoat_dong=0 OR c.dang_hoat_dong=0))";
}
