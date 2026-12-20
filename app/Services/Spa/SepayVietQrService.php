<?php

namespace App\Services\Spa;

use App\Support\Database as DB;
use App\Support\HttpException;
use App\Support\RoleMatrix;
use App\Support\SpaFormat;
use App\Support\Time;

/** Quản lý phiên thanh toán VietQR và đối khớp webhook tự động qua SePay. */
final class SepayVietQrService
{
    public function __construct(private CheckoutService $checkout) {}

    public function settings(): array
    {
        $resolved = SepaySettingsService::resolveEffectiveSettings();

        return [
            'bank_code' => $resolved['bank_code'],
            'account_number' => $resolved['account_number'],
            'account_name' => $resolved['account_name'],
            'webhook_api_key' => $resolved['webhook_api_key'],
            'code_prefix' => $resolved['code_prefix'],
            'expire_minutes' => $resolved['expire_minutes'],
        ];
    }

    /** Cấu hình an toàn hiển thị ra giao diện; tuyệt đối không trả webhook_api_key. */
    public function publicConfig(): array
    {
        $cfg = $this->settings();

        return [
            'configured' => $cfg['bank_code'] !== '' && $cfg['account_number'] !== '',
            'bank_code' => $cfg['bank_code'],
            'account_number' => $cfg['account_number'],
            'account_name' => $cfg['account_name'],
            'expire_minutes' => $cfg['expire_minutes'],
        ];
    }

    public function qrUrl(string $bankCode, string $accountNumber, int|string $amount, string $reference): string
    {
        return 'https://qr.sepay.vn/img?'.http_build_query([
            'acc' => $accountNumber,
            'bank' => $bankCode,
            'amount' => (string) $amount,
            'des' => $reference,
            'template' => 'compact',
        ]);
    }

    public function createSession(int $invoiceId, object $actor, ?string $expectedRevision = null): array
    {
        Domain::role($actor, RoleMatrix::DESK);
        $cfg = $this->settings();
        Domain::require(
            $cfg['bank_code'] !== '' && $cfg['account_number'] !== '',
            'Chưa cấu hình đầy đủ thông tin tài khoản ngân hàng SePay. Vui lòng thiết lập tại mục Thanh toán VietQR hoặc config/local.php.',
            422
        );

        return DB::transaction(function () use ($invoiceId, $actor, $expectedRevision, $cfg): array {
            Domain::scheduleLock();
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $invoiceId);
            Domain::row('khach_hang', 'ma_khach_hang', $invoice->ma_khach_hang, true);
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $invoiceId, true);
            Domain::require($invoice->trang_thai === 'draft', 'Chỉ tạo mã VietQR cho hóa đơn chưa xác nhận thanh toán.');

            $added = $this->checkout->appendUsedServices($invoiceId, $actor);
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $invoiceId, true);
            $lines = DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don = ? ORDER BY ma_chi_tiet_hoa_don ASC', [$invoiceId]);
            $currentRevision = CheckoutService::revisionFor($invoice, $lines);

            if ($added > 0 || ($expectedRevision !== null && $expectedRevision !== '' && !hash_equals($currentRevision, $expectedRevision))) {
                return [
                    'stale' => true,
                    'revision' => $currentRevision,
                    'message' => 'Hóa đơn vừa thay đổi dòng hàng hoặc tổng tiền. Vui lòng tải lại trang để kiểm tra trước khi tạo mã VietQR.',
                ];
            }

            Domain::require(count($lines) > 0, 'Hóa đơn chưa có dòng hàng để tạo mã VietQR.', 422);
            Domain::require(bccomp((string) $invoice->tong_thanh_toan, '0', 0) > 0, 'Hóa đơn 0 ₫ không áp dụng chuyển khoản VietQR.', 422);

            $now = Domain::now();
            $nowStamp = Domain::stamp($now);
            DB::execute(
                "UPDATE yeu_cau_vietqr SET trang_thai = 'expired', updated_at = ? WHERE ma_hoa_don = ? AND trang_thai = 'pending' AND het_han_at <= ?",
                [$nowStamp, $invoiceId, $nowStamp]
            );

            $existing = DB::one(
                "SELECT * FROM yeu_cau_vietqr WHERE ma_hoa_don = ? AND trang_thai = 'pending' AND het_han_at > ? ORDER BY ma_yeu_cau_vietqr DESC LIMIT 1 FOR UPDATE",
                [$invoiceId, $nowStamp]
            );

            $reused = false;
            $expectedPrefix = substr($cfg['code_prefix'], 0, max(1, 40 - strlen('HD'.$invoiceId) - 6)).'HD'.$invoiceId;
            if (
                $existing
                && (string) $existing->so_tien === (string) $invoice->tong_thanh_toan
                && hash_equals($existing->invoice_revision, $currentRevision)
                && str_starts_with($existing->ma_tham_chieu, $expectedPrefix)
            ) {
                $session = $existing;
                $reused = true;
            } else {
                DB::execute(
                    "UPDATE yeu_cau_vietqr SET trang_thai = 'cancelled', updated_at = ? WHERE ma_hoa_don = ? AND trang_thai = 'pending'",
                    [$nowStamp, $invoiceId]
                );

                $expiresAt = $now->addMinutes($cfg['expire_minutes']);
                $reference = $this->generateUniqueReference($cfg['code_prefix'], $invoiceId);
                $idempotencyKey = uuid();
                $sessionId = Domain::insert('yeu_cau_vietqr', [
                    'ma_hoa_don' => $invoiceId,
                    'ma_nv_tao' => $actor->ma_nhan_vien,
                    'ma_tham_chieu' => $reference,
                    'so_tien' => (string) $invoice->tong_thanh_toan,
                    'invoice_revision' => $currentRevision,
                    'idempotency_key' => $idempotencyKey,
                    'trang_thai' => 'pending',
                    'sepay_tx_id' => null,
                    'sepay_reference_code' => null,
                    'so_tien_thuc_nhan' => null,
                    'noi_dung_nhan' => null,
                    'het_han_at' => Domain::stamp($expiresAt),
                    'thanh_toan_at' => null,
                ]);
                $session = Domain::row('yeu_cau_vietqr', 'ma_yeu_cau_vietqr', $sessionId, true);
                Domain::audit($actor, 'invoice.vietqr.create', 'yeu_cau_vietqr', $sessionId, null, [
                    'ma_hoa_don' => $invoiceId,
                    'ma_tham_chieu' => $reference,
                    'so_tien' => (string) $invoice->tong_thanh_toan,
                    'het_han_at' => $session->het_han_at,
                ]);
            }

            $expiresTime = Time::parse($session->het_han_at, 'UTC');
            $remainingSeconds = max(0, $expiresTime->getTimestamp() - $now->getTimestamp());

            return [
                'stale' => false,
                'reused' => $reused,
                'session_id' => (int) $session->ma_yeu_cau_vietqr,
                'ma_hoa_don' => $invoiceId,
                'so_hoa_don' => $invoice->so_hoa_don,
                'qr_url' => $this->qrUrl($cfg['bank_code'], $cfg['account_number'], $session->so_tien, $session->ma_tham_chieu),
                'bank_code' => $cfg['bank_code'],
                'account_number' => $cfg['account_number'],
                'account_name' => $cfg['account_name'],
                'so_tien' => (string) $session->so_tien,
                'so_tien_hien_thi' => SpaFormat::money($session->so_tien),
                'ma_tham_chieu' => $session->ma_tham_chieu,
                'het_han_at' => $session->het_han_at,
                'het_han_hien_thi' => SpaFormat::time($session->het_han_at),
                'het_han_iso' => $expiresTime->format(\DateTimeInterface::ATOM),
                'server_now_iso' => $now->format(\DateTimeInterface::ATOM),
                'remaining_seconds' => $remainingSeconds,
                'revision' => $currentRevision,
            ];
        }, 3);
    }

    public function status(int $invoiceId): array
    {
        $invoice = Domain::row('hoa_don', 'ma_hoa_don', $invoiceId);
        $lines = DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don = ? ORDER BY ma_chi_tiet_hoa_don ASC', [$invoiceId]);
        $currentRevision = CheckoutService::revisionFor($invoice, $lines);
        $session = DB::one('SELECT * FROM yeu_cau_vietqr WHERE ma_hoa_don = ? ORDER BY ma_yeu_cau_vietqr DESC LIMIT 1', [$invoiceId]);

        if ($invoice->trang_thai === 'paid') {
            $payment = DB::one('SELECT * FROM thanh_toan WHERE ma_hoa_don = ? LIMIT 1', [$invoiceId]);
            $method = $payment?->phuong_thuc ?? 'chuyen_khoan';

            return [
                'status' => 'paid',
                'ma_hoa_don' => $invoiceId,
                'so_hoa_don' => $invoice->so_hoa_don,
                'so_tien' => (string) ($payment?->so_tien ?? $invoice->tong_thanh_toan),
                'so_tien_hien_thi' => SpaFormat::money($payment?->so_tien ?? $invoice->tong_thanh_toan),
                'phuong_thuc' => $method,
                'phuong_thuc_label' => SpaFormat::status($method),
                'via_vietqr' => $session !== null && $session->trang_thai === 'paid' && $method === 'chuyen_khoan',
                'thanh_toan_at' => $invoice->thanh_toan_at,
                'thanh_toan_hien_thi' => SpaFormat::time($invoice->thanh_toan_at),
                'ma_tham_chieu' => $session?->ma_tham_chieu,
                'sepay_reference_code' => $session?->sepay_reference_code,
                'revision' => $currentRevision,
            ];
        }

        if ($invoice->trang_thai === 'cancelled') {
            return [
                'status' => 'cancelled',
                'ma_hoa_don' => $invoiceId,
                'so_hoa_don' => $invoice->so_hoa_don,
                'revision' => $currentRevision,
            ];
        }

        if (!$session) {
            return [
                'status' => 'none',
                'ma_hoa_don' => $invoiceId,
                'so_hoa_don' => $invoice->so_hoa_don,
                'revision' => $currentRevision,
            ];
        }

        if ($session->trang_thai === 'mismatch') {
            return [
                'status' => 'mismatch',
                'ma_hoa_don' => $invoiceId,
                'so_hoa_don' => $invoice->so_hoa_don,
                'ma_tham_chieu' => $session->ma_tham_chieu,
                'so_tien_yeu_cau' => (string) $session->so_tien,
                'so_tien_yeu_cau_hien_thi' => SpaFormat::money($session->so_tien),
                'so_tien_thuc_nhan' => $session->so_tien_thuc_nhan !== null ? (string) $session->so_tien_thuc_nhan : null,
                'so_tien_thuc_nhan_hien_thi' => $session->so_tien_thuc_nhan !== null ? SpaFormat::money($session->so_tien_thuc_nhan) : null,
                'noi_dung_nhan' => $session->noi_dung_nhan,
                'message' => 'Giao dịch nhận được không khớp số tiền hoặc trạng thái hóa đơn hiện tại. Vui lòng kiểm tra sao kê và tạo lại mã VietQR.',
                'revision' => $currentRevision,
            ];
        }

        if ($session->trang_thai === 'pending') {
            if (!hash_equals($session->invoice_revision, $currentRevision) || (string) $session->so_tien !== (string) $invoice->tong_thanh_toan) {
                return [
                    'status' => 'stale',
                    'ma_hoa_don' => $invoiceId,
                    'so_hoa_don' => $invoice->so_hoa_don,
                    'ma_tham_chieu' => $session->ma_tham_chieu,
                    'message' => 'Hóa đơn đã thay đổi dòng hàng hoặc tổng tiền. Vui lòng tải lại trang và tạo mã VietQR mới.',
                    'revision' => $currentRevision,
                ];
            }

            $now = Domain::now();
            $expiresTime = Time::parse($session->het_han_at, 'UTC');
            if ($expiresTime <= $now) {
                return [
                    'status' => 'expired',
                    'ma_hoa_don' => $invoiceId,
                    'so_hoa_don' => $invoice->so_hoa_don,
                    'ma_tham_chieu' => $session->ma_tham_chieu,
                    'het_han_at' => $session->het_han_at,
                    'het_han_hien_thi' => SpaFormat::time($session->het_han_at),
                    'message' => 'Mã VietQR đã hết hạn. Vui lòng tạo mã mới nếu khách chưa chuyển khoản.',
                    'revision' => $currentRevision,
                ];
            }

            return [
                'status' => 'pending',
                'ma_hoa_don' => $invoiceId,
                'so_hoa_don' => $invoice->so_hoa_don,
                'ma_tham_chieu' => $session->ma_tham_chieu,
                'so_tien' => (string) $session->so_tien,
                'het_han_at' => $session->het_han_at,
                'het_han_iso' => $expiresTime->format(\DateTimeInterface::ATOM),
                'server_now_iso' => $now->format(\DateTimeInterface::ATOM),
                'remaining_seconds' => max(0, $expiresTime->getTimestamp() - $now->getTimestamp()),
                'revision' => $currentRevision,
            ];
        }

        return [
            'status' => $session->trang_thai,
            'ma_hoa_don' => $invoiceId,
            'so_hoa_don' => $invoice->so_hoa_don,
            'ma_tham_chieu' => $session->ma_tham_chieu,
            'het_han_at' => $session->het_han_at,
            'revision' => $currentRevision,
        ];
    }

    /** @return array{0: bool, 1: int, 2: string} */
    public function verifyWebhookAuth(?string $authHeader): array
    {
        $expected = $this->settings()['webhook_api_key'];
        if (trim($expected) === '') {
            return [false, 403, 'Webhook SePay chưa được cấu hình API key.'];
        }
        $header = trim((string) $authHeader);
        if (!preg_match('/^Apikey\s+(.+)$/i', $header, $match)) {
            return [false, 401, 'Thiếu hoặc sai định dạng header Authorization: Apikey.'];
        }
        $provided = trim($match[1]);
        if ($provided === '' || !hash_equals($expected, $provided)) {
            return [false, 401, 'API key webhook SePay không hợp lệ.'];
        }

        return [true, 200, ''];
    }

    public function handleWebhook(array $payload): array
    {
        $cfg = $this->settings();
        $txId = $this->cleanText($payload['id'] ?? '', 64);
        $transferType = strtolower($this->cleanText($payload['transferType'] ?? '', 20));
        $accountNumber = $this->cleanText($payload['accountNumber'] ?? '', 64);
        $content = $this->cleanText($payload['content'] ?? '', 500);
        $referenceCode = $this->cleanText($payload['referenceCode'] ?? '', 100);
        $code = $this->cleanText($payload['code'] ?? '', 100);
        $rawAmount = $payload['transferAmount'] ?? null;

        if ($transferType !== 'in') {
            $this->logSafe('ignored_transfer_type', ['tx_id' => $txId, 'transfer_type' => $transferType]);

            return ['success' => true, 'ignored' => 'transfer_type'];
        }

        if ($cfg['account_number'] !== '') {
            $expectedAcc = $this->normalizeAccount($cfg['account_number']);
            $incomingAcc = $this->normalizeAccount($accountNumber);
            if ($incomingAcc === '' || !hash_equals($expectedAcc, $incomingAcc)) {
                $this->logSafe('ignored_account_mismatch', ['tx_id' => $txId]);

                return ['success' => true, 'ignored' => 'account_mismatch'];
            }
        }

        $candidates = $this->extractReferenceCandidates($cfg['code_prefix'], $code, $content);
        if ($candidates === []) {
            $this->logSafe('ignored_no_reference', ['tx_id' => $txId]);

            return ['success' => true, 'ignored' => 'reference_not_found'];
        }

        return DB::transaction(function () use ($txId, $referenceCode, $content, $rawAmount, $candidates): array {
            Domain::scheduleLock();

            if ($txId !== '') {
                $existingTx = DB::one(
                    'SELECT ma_yeu_cau_vietqr, trang_thai FROM yeu_cau_vietqr WHERE sepay_tx_id = ? LIMIT 1 FOR UPDATE',
                    [$txId]
                );
                if ($existingTx) {
                    return ['success' => true, 'duplicate' => true];
                }
            }

            $lookup = DB::one(
                'SELECT ma_yeu_cau_vietqr, ma_hoa_don FROM yeu_cau_vietqr WHERE ma_tham_chieu IN ('.DB::placeholders($candidates).') ORDER BY ma_yeu_cau_vietqr DESC LIMIT 1',
                $candidates
            );
            if (!$lookup) {
                $this->logSafe('ignored_unknown_reference', ['tx_id' => $txId, 'candidates' => $candidates]);

                return ['success' => true, 'ignored' => 'session_not_found'];
            }

            $invoiceId = (int) $lookup->ma_hoa_don;
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $invoiceId);
            Domain::row('khach_hang', 'ma_khach_hang', $invoice->ma_khach_hang, true);
            $invoice = Domain::row('hoa_don', 'ma_hoa_don', $invoiceId, true);
            $session = Domain::row('yeu_cau_vietqr', 'ma_yeu_cau_vietqr', (int) $lookup->ma_yeu_cau_vietqr, true);

            if ($session->trang_thai === 'paid' || $invoice->trang_thai === 'paid') {
                return ['success' => true, 'already_paid' => true];
            }

            $normalizedAmount = $this->normalizeAmount($rawAmount);
            $lines = DB::all('SELECT * FROM chi_tiet_hoa_don WHERE ma_hoa_don = ? ORDER BY ma_chi_tiet_hoa_don ASC', [$invoiceId]);
            $currentRevision = CheckoutService::revisionFor($invoice, $lines);
            $pendingUsedServices = $this->checkout->usedServices($invoice->ma_khach_hang);
            $creator = DB::one('SELECT * FROM nhan_vien WHERE ma_nhan_vien = ?', [$session->ma_nv_tao]);
            $now = Domain::now();
            $nowStamp = Domain::stamp($now);

            $mismatchReason = null;
            if ($session->trang_thai !== 'pending') {
                $mismatchReason = 'session_status_'.$session->trang_thai;
            } elseif (Time::parse($session->het_han_at, 'UTC') <= $now) {
                $mismatchReason = 'session_expired';
            } elseif ($invoice->trang_thai !== 'draft') {
                $mismatchReason = 'invoice_status_'.$invoice->trang_thai;
            } elseif (count($pendingUsedServices) > 0) {
                $mismatchReason = 'new_used_services_pending';
            } elseif (!hash_equals($session->invoice_revision, $currentRevision)) {
                $mismatchReason = 'invoice_revision_changed';
            } elseif ($normalizedAmount === null || bccomp($normalizedAmount, (string) $session->so_tien, 0) !== 0 || bccomp($normalizedAmount, (string) $invoice->tong_thanh_toan, 0) !== 0) {
                $mismatchReason = 'amount_mismatch';
            } elseif (!$creator || $creator->trang_thai !== 'active' || !in_array($creator->vai_tro, RoleMatrix::DESK, true)) {
                $mismatchReason = 'creator_inactive';
            }

            if ($mismatchReason === null) {
                try {
                    $paid = $this->checkout->pay(
                        $invoiceId,
                        'chuyen_khoan',
                        $session->idempotency_key,
                        true,
                        $creator,
                        $session->invoice_revision
                    );
                    if (!$paid) {
                        $mismatchReason = 'checkout_revision_rejected';
                    }
                } catch (HttpException $e) {
                    $mismatchReason = 'checkout_error:'.$e->getMessage();
                }
            }

            if ($mismatchReason === null) {
                Domain::update('yeu_cau_vietqr', 'ma_yeu_cau_vietqr', (int) $session->ma_yeu_cau_vietqr, [
                    'trang_thai' => 'paid',
                    'sepay_tx_id' => $txId !== '' ? $txId : null,
                    'sepay_reference_code' => $referenceCode !== '' ? $referenceCode : null,
                    'so_tien_thuc_nhan' => $normalizedAmount,
                    'noi_dung_nhan' => $content !== '' ? $content : null,
                    'thanh_toan_at' => $nowStamp,
                ]);
                Domain::audit($creator, 'invoice.vietqr.paid', 'yeu_cau_vietqr', (int) $session->ma_yeu_cau_vietqr, $session, [
                    'trang_thai' => 'paid',
                    'ma_hoa_don' => $invoiceId,
                    'sepay_tx_id' => $txId !== '' ? $txId : null,
                    'sepay_reference_code' => $referenceCode !== '' ? $referenceCode : null,
                    'so_tien_thuc_nhan' => $normalizedAmount,
                ]);

                return ['success' => true, 'status' => 'paid'];
            }

            if ($session->trang_thai !== 'mismatch' && $session->sepay_tx_id === null) {
                Domain::update('yeu_cau_vietqr', 'ma_yeu_cau_vietqr', (int) $session->ma_yeu_cau_vietqr, [
                    'trang_thai' => 'mismatch',
                    'sepay_tx_id' => $txId !== '' ? $txId : null,
                    'sepay_reference_code' => $referenceCode !== '' ? $referenceCode : null,
                    'so_tien_thuc_nhan' => $normalizedAmount,
                    'noi_dung_nhan' => $content !== '' ? $content : null,
                ]);
            }
            Domain::audit($creator ?: null, 'invoice.vietqr.mismatch', 'yeu_cau_vietqr', (int) $session->ma_yeu_cau_vietqr, $session, [
                'trang_thai' => 'mismatch',
                'ma_hoa_don' => $invoiceId,
                'reason' => $mismatchReason,
                'sepay_tx_id' => $txId !== '' ? $txId : null,
                'so_tien_thuc_nhan' => $normalizedAmount,
            ]);
            $this->logSafe('mismatch', [
                'ma_hoa_don' => $invoiceId,
                'ma_tham_chieu' => $session->ma_tham_chieu,
                'reason' => $mismatchReason,
                'tx_id' => $txId,
            ]);

            return ['success' => true, 'status' => 'mismatch', 'reason' => $mismatchReason];
        }, 3);
    }

    private function generateUniqueReference(string $prefix, int $invoiceId): string
    {
        $alphabet = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
        $max = strlen($alphabet) - 1;
        $basePrefix = substr($prefix, 0, max(1, 40 - strlen('HD'.$invoiceId) - 6));

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, $max)];
            }
            $candidate = $basePrefix.'HD'.$invoiceId.$suffix;
            if (DB::scalar('SELECT 1 FROM yeu_cau_vietqr WHERE ma_tham_chieu = ? LIMIT 1', [$candidate]) === null) {
                return $candidate;
            }
        }

        throw new HttpException(500, 'Không tạo được mã tham chiếu VietQR duy nhất.');
    }

    private function extractReferenceCandidates(string $prefix, string $code, string $content): array
    {
        $candidates = [];
        $cleanCode = strtoupper(preg_replace('/[^A-Z0-9]/i', '', $code) ?? '');
        if ($cleanCode !== '' && strlen($cleanCode) <= 40 && str_contains($cleanCode, 'HD')) {
            $candidates[] = $cleanCode;
        }

        $prefixPattern = preg_quote($prefix, '/');
        $pattern = '/(?<![A-Z0-9])'.$prefixPattern.'HD[1-9][0-9]*[A-Z0-9]{6}(?![A-Z0-9])/i';
        foreach ([$code, $content] as $source) {
            if ($source !== '' && preg_match_all($pattern, strtoupper($source), $matches)) {
                foreach ($matches[0] as $found) {
                    $candidates[] = strtoupper($found);
                }
            }
        }

        return array_values(array_unique($candidates));
    }

    private function normalizeAccount(string $account): string
    {
        return strtoupper(preg_replace('/[^A-Z0-9]/i', '', $account) ?? '');
    }

    private function normalizeAmount(mixed $raw): ?string
    {
        if (is_int($raw)) {
            return $raw >= 0 ? (string) $raw : null;
        }
        if (is_float($raw)) {
            if (!is_finite($raw) || $raw < 0 || floor($raw) !== $raw) {
                return null;
            }

            return number_format($raw, 0, '', '');
        }
        if (is_string($raw)) {
            $trimmed = trim($raw);
            if (preg_match('/^(\d+)(?:\.0+)?$/D', $trimmed, $match)) {
                return ltrim($match[1], '0') ?: '0';
            }
        }

        return null;
    }

    private function cleanText(mixed $value, int $maxLen): string
    {
        if (!is_scalar($value)) {
            return '';
        }

        return mb_substr(trim((string) $value), 0, $maxLen);
    }

    private function logSafe(string $event, array $context): void
    {
        $dir = BASE_PATH.'/storage/logs';
        if (!is_dir($dir)) {
            mkdir($dir, 0700, true);
        }
        $line = gmdate('c').' '.request_id().' sepay.'.$event.' '.json_encode($context, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
        file_put_contents($dir.'/sepay.log', $line, FILE_APPEND | LOCK_EX);
    }
}
