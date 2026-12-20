<?php
namespace App\Support;

/** Các phép ngày giờ trên DateTimeImmutable; dữ liệu luôn lưu UTC. */
class Time extends \DateTimeImmutable
{
    private static ?self $testNow = null;
    public static function parse(mixed $value, string $zone = 'UTC'): static
    {
        if ($value instanceof \DateTimeInterface) return new static($value->format('Y-m-d H:i:s.uP'));
        return new static((string) $value, new \DateTimeZone($zone));
    }
    public static function now(string $zone = 'UTC'): static
    {
        return self::$testNow ? static::parse(self::$testNow)->setTimezone($zone) : new static('now', new \DateTimeZone($zone));
    }
    public static function setTestNow(?self $value=null): void
    {
        $test=defined('FINSPA_TESTING')&&FINSPA_TESTING&&(PHP_SAPI==='cli'||defined('FINSPA_TEST_HTTP'));
        $demo=defined('FINSPA_DEMO')&&FINSPA_DEMO&&PHP_SAPI==='cli';
        if(!$test&&!$demo)throw new \LogicException('Đồng hồ giả chỉ dành cho kiểm thử cô lập hoặc lệnh demo CLI.');
        self::$testNow = $value;
    }
    public function setTimezone(\DateTimeZone|string $timezone): static { return parent::setTimezone(is_string($timezone) ? new \DateTimeZone($timezone) : $timezone); }
    public function utc(): static { return $this->setTimezone('UTC'); }
    public function lt(\DateTimeInterface $v): bool { return $this < $v; }
    public function addHour(): static { return $this->addHours(1); }
    public function addMinute(): static { return $this->addMinutes(1); }
    public function subMinute(): static { return $this->addMinutes(-1); }
    public function subSecond(): static { return $this->addSeconds(-1); }
    public function addSecond(): static { return $this->addSeconds(1); }
    public function addSeconds(int $n): static { return $this->modify("$n seconds"); }
    public function subHours(int $n): static { return $this->addHours(-$n); }
    public function addMinutes(int $n): static { return $this->modify("$n minutes"); }
    public function addHours(int $n): static { return $this->modify("$n hours"); }
    public function addDays(int $n): static { return $this->modify("$n days"); }
    public function addDay(): static { return $this->addDays(1); }
    public function addMonth(): static { return $this->addMonthsNoOverflow(1); }
    public function gt(\DateTimeInterface $v): bool { return $this > $v; }
    public function gte(\DateTimeInterface $v): bool { return $this >= $v; }
    public function subDay(): static { return $this->addDays(-1); }
    public function subDays(int $n): static { return $this->addDays(-$n); }
    public function subMinutes(int $n): static { return $this->addMinutes(-$n); }
    public function addYears(int $n): static { return $this->modify("$n years"); }
    public function addMonthsNoOverflow(int $n): static
    {
        $day = (int)$this->format('j');
        $month = $this->setDate((int)$this->format('Y'), (int)$this->format('n'), 1)->modify("$n months");
        return $month->setDate((int)$month->format('Y'), (int)$month->format('n'), min($day, (int)$month->format('t')));
    }
    public function startOfDay(): static { return $this->setTime(0, 0); }
    public function endOfDay(): static { return $this->setTime(23, 59, 59, 999999); }
    public function startOfMonth(): static { return $this->setDate((int)$this->format('Y'), (int)$this->format('n'), 1)->startOfDay(); }
    public function toDateString(): string { return $this->format('Y-m-d'); }
    public function min(\DateTimeInterface $other): static { return $this <= $other ? $this : static::parse($other); }
    public function max(\DateTimeInterface $other): static { return $this >= $other ? $this : static::parse($other); }
    public function __get(string $name): int { return (int)$this->format(['minute'=>'i','second'=>'s','year'=>'Y','hour'=>'G','day'=>'j','month'=>'n'][$name] ?? throw new \LogicException('Thuộc tính thời gian không hợp lệ.')); }
    public function __toString(): string { return $this->format('Y-m-d H:i:s'); }
}
