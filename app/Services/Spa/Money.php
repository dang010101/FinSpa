<?php

namespace App\Services\Spa;

final class Money
{
    public static function amount(string|int $value): int
    {
        $value = (string) $value;
        Domain::require((bool) preg_match('/^\d+$/D', $value) && bccomp($value, '999999999999999', 0) <= 0, 'Số tiền vượt giới hạn cho phép.', 422);

        return (int) $value;
    }

    public static function multiply(int|string $price, int $quantity): int
    {
        return self::amount(bcmul((string) $price, (string) $quantity, 0));
    }

    public static function sum(array $values): int
    {
        return self::amount(array_reduce($values, fn ($s, $v) => bcadd($s, (string) $v, 0), '0'));
    }

    /** Phân bổ giảm theo phần dư lớn nhất; hòa thì ID dòng nhỏ nhận trước, không dùng float. */
    public static function allocate(array $lines, int $percent, ?int $cap = null): array
    {
        Domain::require($percent >= 0 && $percent <= 100, 'Phần trăm giảm không hợp lệ.', 422);
        $total = self::sum(array_values($lines));
        $discount = (int) bcdiv(bcadd(bcmul((string) $total, (string) $percent, 0), '50', 0), '100', 0);
        if ($cap !== null) {
            $discount = min($discount, self::amount($cap));
        }
        $allocated = [];
        $remainders = [];
        foreach ($lines as $id => $amount) {
            $product = bcmul((string) $amount, (string) $discount, 0);
            $allocated[$id] = $total ? (int) bcdiv($product, (string) $total, 0) : 0;
            $remainders[$id] = $total ? bcmod($product, (string) $total, 0) : '0';
        }
        $ids = array_keys($lines);
        usort($ids, fn ($a, $b) => -bccomp($remainders[$a], $remainders[$b], 0) ?: ($a <=> $b));
        $left = $discount - array_sum($allocated);
        foreach ($ids as $id) {
            if ($left-- > 0) {
                $allocated[$id]++;
            }
        }

        return ['total' => $total, 'discount' => $discount, 'payable' => $total - $discount, 'lines' => $allocated];
    }
}
