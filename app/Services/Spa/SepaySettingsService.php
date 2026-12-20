<?php

namespace App\Services\Spa;

use App\Support\{Config, Database as DB, HttpException};

/** Quản lý cấu hình tài khoản VietQR và Webhook SePay trong DB (ưu tiên DB, fallback config/local.php). */
final class SepaySettingsService
{
    public const BANKS = [
        'MBBank' => 'MB Bank (Ngân hàng Quân đội)',
        'VCB' => 'Vietcombank (VCB)',
        'ACB' => 'ACB (Á Châu)',
        'TPBank' => 'TPBank (Tiên Phong)',
        'Techcombank' => 'Techcombank (Kỹ Thương)',
        'VPBank' => 'VPBank (Việt Nam Thịnh Vượng)',
        'BIDV' => 'BIDV (Đầu tư và Phát triển)',
        'VietinBank' => 'VietinBank (Công Thương)',
        'Sacombank' => 'Sacombank (Sài Gòn Thương Tín)',
        'OCB' => 'OCB (Phương Đông)',
        'MSB' => 'MSB (Hàng Hải)',
        'VIB' => 'VIB (Quốc Tế)',
        'HDBank' => 'HDBank (Phát triển TP.HCM)',
        'SHB' => 'SHB (Sài Gòn - Hà Nội)',
        'Eximbank' => 'Eximbank (Xuất Nhập Khẩu)',
        'Agribank' => 'Agribank (Nông nghiệp & PTNT)',
        'LPBank' => 'LPBank (Lộc Phát)',
        'SeABank' => 'SeABank (Đông Nam Á)',
        'NamABank' => 'Nam A Bank',
        'ABBANK' => 'ABBANK (An Bình)',
        'SCB' => 'SCB (Sài Gòn)',
        'Cake' => 'CAKE by VPBank',
        'Ubank' => 'Ubank by VPBank',
    ];

    private const VIETNAMESE_ASCII_MAP = [
        'à' => 'a', 'á' => 'a', 'ả' => 'a', 'ã' => 'a', 'ạ' => 'a',
        'ă' => 'a', 'ằ' => 'a', 'ắ' => 'a', 'ẳ' => 'a', 'ẵ' => 'a', 'ặ' => 'a',
        'â' => 'a', 'ầ' => 'a', 'ấ' => 'a', 'ẩ' => 'a', 'ẫ' => 'a', 'ậ' => 'a',
        'đ' => 'd',
        'è' => 'e', 'é' => 'e', 'ẻ' => 'e', 'ẽ' => 'e', 'ẹ' => 'e',
        'ê' => 'e', 'ề' => 'e', 'ế' => 'e', 'ể' => 'e', 'ễ' => 'e', 'ệ' => 'e',
        'ì' => 'i', 'í' => 'i', 'ỉ' => 'i', 'ĩ' => 'i', 'ị' => 'i',
        'ò' => 'o', 'ó' => 'o', 'ỏ' => 'o', 'õ' => 'o', 'ọ' => 'o',
        'ô' => 'o', 'ồ' => 'o', 'ố' => 'o', 'ổ' => 'o', 'ỗ' => 'o', 'ộ' => 'o',
        'ơ' => 'o', 'ờ' => 'o', 'ớ' => 'o', 'ở' => 'o', 'ỡ' => 'o', 'ợ' => 'o',
        'ù' => 'u', 'ú' => 'u', 'ủ' => 'u', 'ũ' => 'u', 'ụ' => 'u',
        'ư' => 'u', 'ừ' => 'u', 'ứ' => 'u', 'ử' => 'u', 'ữ' => 'u', 'ự' => 'u',
        'ỳ' => 'y', 'ý' => 'y', 'ỷ' => 'y', 'ỹ' => 'y', 'ỵ' => 'y',
        'À' => 'A', 'Á' => 'A', 'Ả' => 'A', 'Ã' => 'A', 'Ạ' => 'A',
        'Ă' => 'A', 'Ằ' => 'A', 'Ắ' => 'A', 'Ẳ' => 'A', 'Ẵ' => 'A', 'Ặ' => 'A',
        'Â' => 'A', 'Ầ' => 'A', 'Ấ' => 'A', 'Ẩ' => 'A', 'Ẫ' => 'A', 'Ậ' => 'A',
        'Đ' => 'D',
        'È' => 'E', 'É' => 'E', 'Ẻ' => 'E', 'Ẽ' => 'E', 'Ẹ' => 'E',
        'Ê' => 'E', 'Ề' => 'E', 'Ế' => 'E', 'Ể' => 'E', 'Ễ' => 'E', 'Ệ' => 'E',
        'Ì' => 'I', 'Í' => 'I', 'Ỉ' => 'I', 'Ĩ' => 'I', 'Ị' => 'I',
        'Ò' => 'O', 'Ó' => 'O', 'Ỏ' => 'O', 'Õ' => 'O', 'Ọ' => 'O',
        'Ô' => 'O', 'Ồ' => 'O', 'Ố' => 'O', 'Ổ' => 'O', 'Ỗ' => 'O', 'Ộ' => 'O',
        'Ơ' => 'O', 'Ờ' => 'O', 'Ớ' => 'O', 'Ở' => 'O', 'Ỡ' => 'O', 'Ợ' => 'O',
        'Ù' => 'U', 'Ú' => 'U', 'Ủ' => 'U', 'Ũ' => 'U', 'Ụ' => 'U',
        'Ư' => 'U', 'Ừ' => 'U', 'Ứ' => 'U', 'Ử' => 'U', 'Ữ' => 'U', 'Ự' => 'U',
        'Ỳ' => 'Y', 'Ý' => 'Y', 'Ỷ' => 'Y', 'Ỹ' => 'Y', 'Ỵ' => 'Y',
    ];

    public static function webhookUrl(): string
    {
        $appUrl = trim((string) Config::get('app_url', ''));
        if ($appUrl === '') {
            $scheme = ! empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http';
            $host = trim((string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
            $appUrl = $scheme . '://' . $host;
        }

        return rtrim($appUrl, '/') . '/webhook/sepay';
    }

    public static function resolveEffectiveSettings(?object $row = null, bool $rowLoaded = false): array
    {
        $raw = Config::get('sepay', []);
        if (! is_array($raw)) {
            $raw = [];
        }

        if (! $rowLoaded) {
            $row = DB::one('SELECT * FROM cau_hinh_sepay WHERE id = 1 LIMIT 1');
        }

        $dbBank = trim((string) ($row->bank_code ?? ''));
        $dbAccount = trim((string) ($row->account_number ?? ''));
        $dbAccountName = trim((string) ($row->account_name ?? ''));
        $dbKey = (string) ($row->webhook_api_key ?? '');
        $dbPrefix = trim((string) ($row->code_prefix ?? ''));
        $dbExpire = $row?->expire_minutes !== null ? (int) $row->expire_minutes : null;

        $cfgBank = trim((string) ($raw['bank_code'] ?? ''));
        $cfgAccount = trim((string) ($raw['account_number'] ?? ''));
        $cfgAccountName = trim((string) ($raw['account_name'] ?? ''));
        $cfgKey = (string) ($raw['webhook_api_key'] ?? '');
        $cfgPrefix = trim((string) ($raw['code_prefix'] ?? ''));
        $cfgExpire = isset($raw['expire_minutes']) ? (int) $raw['expire_minutes'] : 15;

        if ($dbBank !== '' && $dbAccount !== '') {
            $bankCode = $dbBank;
            $accountNumber = $dbAccount;
            $accountName = $dbAccountName;
            $accountSource = 'db';
        } elseif ($cfgBank !== '' && $cfgAccount !== '') {
            $bankCode = $cfgBank;
            $accountNumber = $cfgAccount;
            $accountName = $cfgAccountName;
            $accountSource = 'config';
        } else {
            $bankCode = '';
            $accountNumber = '';
            $accountName = '';
            $accountSource = 'none';
        }

        if (trim($dbKey) !== '') {
            $webhookApiKey = $dbKey;
            $webhookKeySource = 'db';
        } elseif (trim($cfgKey) !== '') {
            $webhookApiKey = $cfgKey;
            $webhookKeySource = 'config';
        } else {
            $webhookApiKey = '';
            $webhookKeySource = 'none';
        }

        $prefixSource = $dbPrefix !== '' ? $dbPrefix : ($cfgPrefix !== '' ? $cfgPrefix : 'FINSPA');
        $prefix = preg_replace('/[^A-Z0-9]/', '', strtoupper(self::stripVietnameseAccents($prefixSource))) ?: 'FINSPA';
        $prefix = substr($prefix, 0, 12);

        $expire = ($dbExpire !== null && $dbExpire >= 1 && $dbExpire <= 120) ? $dbExpire : $cfgExpire;
        if ($expire < 1 || $expire > 120) {
            $expire = 15;
        }

        return [
            'bank_code' => $bankCode,
            'account_number' => $accountNumber,
            'account_name' => $accountName,
            'webhook_api_key' => $webhookApiKey,
            'code_prefix' => $prefix,
            'expire_minutes' => $expire,
            'account_source' => $accountSource,
            'webhook_key_source' => $webhookKeySource,
            'has_db_webhook_api_key' => trim($dbKey) !== '',
        ];
    }

    /** Trả về cấu hình hiển thị an toàn cho màn hình quản trị; tuyệt đối không trả webhook_api_key. */
    public function current(): array
    {
        $row = DB::one(
            'SELECT c.*, n.ho_ten AS updated_by_name'
            . ' FROM cau_hinh_sepay c'
            . ' LEFT JOIN nhan_vien n ON n.ma_nhan_vien = c.ma_nv_cap_nhat'
            . ' WHERE c.id = 1 LIMIT 1'
        );

        $effective = self::resolveEffectiveSettings($row, true);

        return [
            'has_db_record' => $row !== null,
            'configured' => $effective['bank_code'] !== '' && $effective['account_number'] !== '',
            'account_source' => $effective['account_source'],
            'bank_code' => $effective['bank_code'],
            'account_number' => $effective['account_number'],
            'account_name' => $effective['account_name'],
            'code_prefix' => $effective['code_prefix'],
            'expire_minutes' => $effective['expire_minutes'],
            'has_webhook_api_key' => $effective['webhook_key_source'] !== 'none',
            'has_db_webhook_api_key' => $effective['has_db_webhook_api_key'],
            'webhook_key_source' => $effective['webhook_key_source'],
            'webhook_url' => self::webhookUrl(),
            'updated_at' => $row?->updated_at,
            'updated_by_name' => $row?->updated_by_name,
        ];
    }

    public function update(array $input, object $actor): array
    {
        Domain::role($actor, ['quan_ly']);

        $errors = [];

        $bankCodeRaw = is_scalar($input['bank_code'] ?? null) ? trim((string) $input['bank_code']) : '';
        $bankCode = $bankCodeRaw === '' ? null : $bankCodeRaw;
        if ($bankCode !== null && preg_match('/^[A-Za-z0-9_-]{2,30}$/D', $bankCode) !== 1) {
            $errors['bank_code'][] = 'Mã ngân hàng chỉ gồm chữ cái, chữ số, dấu gạch ngang hoặc gạch dưới (2–30 ký tự).';
        }

        $accountNumberRaw = is_scalar($input['account_number'] ?? null) ? trim((string) $input['account_number']) : '';
        $accountNumberClean = preg_replace('/[\s-]+/', '', $accountNumberRaw) ?? '';
        $accountNumber = $accountNumberClean === '' ? null : $accountNumberClean;
        if ($accountNumber !== null && preg_match('/^[A-Za-z0-9]{4,40}$/D', $accountNumber) !== 1) {
            $errors['account_number'][] = 'Số tài khoản chỉ gồm chữ số hoặc chữ cái không dấu (4–40 ký tự).';
        }

        if ($accountNumber !== null && $bankCode === null) {
            $errors['bank_code'][] = 'Vui lòng chọn hoặc nhập mã ngân hàng khi khai báo số tài khoản.';
        }
        if ($bankCode !== null && $accountNumber === null) {
            $errors['account_number'][] = 'Vui lòng nhập số tài khoản tương ứng với ngân hàng đã chọn.';
        }

        $accountNameRaw = is_scalar($input['account_name'] ?? null) ? trim((string) $input['account_name']) : '';
        $accountName = $accountNameRaw === '' ? null : $accountNameRaw;
        if ($accountName !== null && mb_strlen($accountName) > 120) {
            $errors['account_name'][] = 'Tên chủ tài khoản không vượt quá 120 ký tự.';
        }

        $prefixRaw = is_scalar($input['code_prefix'] ?? null) ? trim((string) $input['code_prefix']) : '';
        $codePrefix = strtoupper(self::stripVietnameseAccents($prefixRaw));
        if ($codePrefix === '' || preg_match('/^[A-Z0-9]{2,12}$/D', $codePrefix) !== 1) {
            $errors['code_prefix'][] = 'Tiền tố nội dung chuyển khoản chỉ gồm chữ cái in hoa không dấu và chữ số (2–12 ký tự, VD: FINSPA).';
        }

        $expireRaw = $input['expire_minutes'] ?? null;
        $expireMinutes = null;
        if (is_int($expireRaw)) {
            $expireMinutes = $expireRaw;
        } elseif (is_string($expireRaw) && preg_match('/^\d+$/D', trim($expireRaw)) === 1) {
            $expireMinutes = (int) trim($expireRaw);
        }
        if ($expireMinutes === null || $expireMinutes < 1 || $expireMinutes > 120) {
            $errors['expire_minutes'][] = 'Thời hạn mã QR phải là số nguyên từ 1 đến 120 phút.';
        }

        $clearKey = in_array($input['xoa_webhook_api_key'] ?? null, [true, 1, '1', 'on', 'yes', 'true'], true);
        $rawKeyInput = $input['webhook_api_key'] ?? null;
        if ($rawKeyInput !== null && ! is_string($rawKeyInput)) {
            $errors['webhook_api_key'][] = 'Webhook API Key không hợp lệ.';
            $rawKey = '';
        } else {
            $rawKey = (string) ($rawKeyInput ?? '');
        }

        if ($rawKey !== '') {
            if ($clearKey) {
                $errors['webhook_api_key'][] = 'Không thể vừa nhập API Key mới vừa chọn xóa API Key đang lưu.';
            } elseif ($rawKey !== trim($rawKey) || preg_match('/^\s|\s$/u', $rawKey) === 1) {
                $errors['webhook_api_key'][] = 'Webhook API Key không được chứa khoảng trắng ở đầu hoặc cuối.';
            } elseif (strlen($rawKey) < 16 || strlen($rawKey) > 200 || preg_match('/[\x00-\x1f\x7f]/', $rawKey) === 1) {
                $errors['webhook_api_key'][] = 'Webhook API Key phải dài 16–200 ký tự và không chứa ký tự điều khiển.';
            }
        }

        if ($errors !== []) {
            throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', $errors);
        }

        $sanitizeForAudit = static function (?object $row): ?array {
            if ($row === null) {
                return null;
            }

            return [
                'id' => (int) $row->id,
                'bank_code' => $row->bank_code,
                'account_number' => $row->account_number,
                'account_name' => $row->account_name,
                'code_prefix' => $row->code_prefix,
                'expire_minutes' => (int) $row->expire_minutes,
                'ma_nv_cap_nhat' => $row->ma_nv_cap_nhat !== null ? (int) $row->ma_nv_cap_nhat : null,
                'has_webhook_api_key' => is_string($row->webhook_api_key) && trim($row->webhook_api_key) !== '',
            ];
        };

        DB::transaction(static function () use ($bankCode, $accountNumber, $accountName, $codePrefix, $expireMinutes, $rawKey, $clearKey, $actor, $sanitizeForAudit): void {
            Domain::scheduleLock();
            $before = DB::one('SELECT * FROM cau_hinh_sepay WHERE id = 1 FOR UPDATE');
            $prevEffective = self::resolveEffectiveSettings($before, true);

            if ($rawKey !== '') {
                $finalKey = $rawKey;
            } elseif ($clearKey) {
                $finalKey = null;
            } else {
                $finalKey = $before?->webhook_api_key;
            }

            $payload = [
                'bank_code' => $bankCode,
                'account_number' => $accountNumber,
                'account_name' => $accountName,
                'webhook_api_key' => $finalKey,
                'code_prefix' => $codePrefix,
                'expire_minutes' => $expireMinutes,
                'ma_nv_cap_nhat' => $actor->ma_nhan_vien,
            ];

            if ($before) {
                Domain::update('cau_hinh_sepay', 'id', 1, $payload);
            } else {
                Domain::insert('cau_hinh_sepay', ['id' => 1] + $payload);
            }

            $after = Domain::row('cau_hinh_sepay', 'id', 1);
            $nextEffective = self::resolveEffectiveSettings($after, true);

            if (
                $prevEffective['bank_code'] !== $nextEffective['bank_code']
                || $prevEffective['account_number'] !== $nextEffective['account_number']
                || $prevEffective['code_prefix'] !== $nextEffective['code_prefix']
            ) {
                DB::execute(
                    "UPDATE yeu_cau_vietqr SET trang_thai = 'cancelled', updated_at = ? WHERE trang_thai = 'pending'",
                    [Domain::stamp(Domain::now())]
                );
            }

            Domain::audit(
                $actor,
                'sepay_settings.update',
                'cau_hinh_sepay',
                1,
                $sanitizeForAudit($before),
                $sanitizeForAudit($after)
            );
        });

        return $this->current();
    }

    public static function stripVietnameseAccents(string $value): string
    {
        return strtr($value, self::VIETNAMESE_ASCII_MAP);
    }
}
