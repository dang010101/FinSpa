<?php

namespace App\Services\Spa;

use App\Support\{Config, Database as DB, HttpException};

final class ContactSettingsService
{
    private const FACEBOOK_DOMAINS = [
        'facebook.com',
        'fb.com',
        'fb.me',
        'm.me',
        'messenger.com',
    ];

    public function current(): array
    {
        $row = DB::one(
            'SELECT c.*, n.ho_ten AS updated_by_name'
            . ' FROM cau_hinh_lien_he c'
            . ' LEFT JOIN nhan_vien n ON n.ma_nhan_vien = c.ma_nv_cap_nhat'
            . ' WHERE c.id = 1 LIMIT 1'
        );

        if ($row) {
            $zaloSo = is_string($row->zalo_so) && trim($row->zalo_so) !== ''
                ? trim($row->zalo_so)
                : null;
            $zaloUrl = $zaloSo !== null ? 'https://zalo.me/' . $zaloSo : null;
            $facebookUrl = is_string($row->facebook_url) && trim($row->facebook_url) !== ''
                ? trim($row->facebook_url)
                : null;

            return [
                'configured' => true,
                'zalo_so' => $zaloSo,
                'zalo_url' => $zaloUrl,
                'facebook_url' => $facebookUrl,
                'updated_at' => $row->updated_at,
                'updated_by_name' => $row->updated_by_name,
            ];
        }

        $social = Config::get('social', []);
        $zaloFallback = (is_array($social) && is_string($social['zalo'] ?? null) && trim($social['zalo']) !== '')
            ? trim($social['zalo'])
            : 'https://zalo.me/';
        $fbFallback = (is_array($social) && is_string($social['facebook'] ?? null) && trim($social['facebook']) !== '')
            ? trim($social['facebook'])
            : 'https://www.facebook.com/';

        return [
            'configured' => false,
            'zalo_so' => null,
            'zalo_url' => $zaloFallback,
            'facebook_url' => $fbFallback,
            'updated_at' => null,
            'updated_by_name' => null,
        ];
    }

    public static function normalizeZalo(?string $raw): ?string
    {
        $value = trim((string) ($raw ?? ''));
        if ($value === '') {
            return null;
        }

        $value = preg_replace('#^(?:https?://)?(?:www\.)?zalo\.me/#i', '', $value) ?? $value;
        $value = preg_replace('/[\/?#].*$/', '', $value) ?? $value;
        $digits = preg_replace('/[\s().-]+/', '', $value) ?? '';
        if (str_starts_with($digits, '+84')) {
            $digits = '0' . substr($digits, 3);
        }

        if (preg_match('/^[0-9]{8,15}$/D', $digits) !== 1) {
            throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', [
                'zalo_so' => ['Số Zalo phải gồm 8–15 chữ số (VD: 0901234567).'],
            ]);
        }

        return $digits;
    }

    public static function normalizeFacebook(?string $raw): ?string
    {
        $url = trim((string) ($raw ?? ''));
        if ($url === '') {
            return null;
        }

        if (! str_contains($url, '://') && preg_match('/^(?:(?:www|m|web)\.)?(?:facebook\.com|fb\.com|fb\.me|m\.me|messenger\.com)(?:[\/?#].*)?$/i', $url) === 1) {
            $url = 'https://' . $url;
        }

        $parts = mb_strlen($url) <= 255 && filter_var($url, FILTER_VALIDATE_URL) !== false
            ? parse_url($url)
            : false;
        $scheme = is_array($parts) ? strtolower((string) ($parts['scheme'] ?? '')) : '';
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';

        $allowedHost = false;
        if ($host !== '') {
            foreach (self::FACEBOOK_DOMAINS as $domain) {
                if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                    $allowedHost = true;
                    break;
                }
            }
        }

        if (! in_array($scheme, ['http', 'https'], true) || ! $allowedHost) {
            throw new HttpException(422, 'Vui lòng kiểm tra lại thông tin nhập.', [
                'facebook_url' => ['Link Facebook không hợp lệ. Vui lòng nhập đường dẫn Facebook/Messenger hợp lệ (VD: https://www.facebook.com/finspa).'],
            ]);
        }

        return $url;
    }

    public function update(array $input, object $actor): object
    {
        Domain::role($actor, ['quan_ly']);

        $zaloSo = self::normalizeZalo(isset($input['zalo_so']) ? (string) $input['zalo_so'] : null);
        $facebookUrl = self::normalizeFacebook(isset($input['facebook_url']) ? (string) $input['facebook_url'] : null);

        return DB::transaction(static function () use ($zaloSo, $facebookUrl, $actor): object {
            $before = DB::one('SELECT * FROM cau_hinh_lien_he WHERE id = 1 FOR UPDATE');
            $payload = [
                'zalo_so' => $zaloSo,
                'facebook_url' => $facebookUrl,
                'ma_nv_cap_nhat' => $actor->ma_nhan_vien,
            ];

            if ($before) {
                Domain::update('cau_hinh_lien_he', 'id', 1, $payload);
            } else {
                Domain::insert('cau_hinh_lien_he', ['id' => 1] + $payload);
            }

            $after = Domain::row('cau_hinh_lien_he', 'id', 1);
            Domain::audit($actor, 'contact_settings.update', 'cau_hinh_lien_he', 1, $before, $after);

            return $after;
        });
    }
}
