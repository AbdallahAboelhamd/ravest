<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Immutable money value object. Currency is always SAR.
 * Uses bcmath — never float. Rounds half-up to 2 decimals.
 */
final readonly class Money
{
    public const string CURRENCY = 'SAR';

    private function __construct(
        public string $amount,
    ) {
        if (! preg_match('/^-?\d+(\.\d{1,2})?$/', $amount)) {
            throw new InvalidArgumentException("Invalid money amount: {$amount}");
        }
    }

    public static function of(string|int|float $amount): self
    {
        $raw = (string) $amount;
        if (! preg_match('/^-?\d+(\.\d+)?$/', $raw)) {
            throw new InvalidArgumentException("Invalid money amount: {$raw}");
        }

        return new self(self::normalize($raw));
    }

    public static function zero(): self
    {
        return new self('0.00');
    }

    public function add(self $other): self
    {
        return new self(self::normalize(bcadd($this->amount, $other->amount, 2)));
    }

    public function sub(self $other): self
    {
        return new self(self::normalize(bcsub($this->amount, $other->amount, 2)));
    }

    public function mul(string $factor): self
    {
        return new self(self::normalize(bcmul($this->amount, $factor, 4)));
    }

    public function percent(string $percent): self
    {
        return $this->mul(bcdiv($percent, '100', 6));
    }

    public function isNegative(): bool
    {
        return bccomp($this->amount, '0', 2) < 0;
    }

    public function isZero(): bool
    {
        return bccomp($this->amount, '0', 2) === 0;
    }

    public function equals(self $other): bool
    {
        return bccomp($this->amount, $other->amount, 2) === 0;
    }

    public function greaterThan(self $other): bool
    {
        return bccomp($this->amount, $other->amount, 2) > 0;
    }

    public function toString(): string
    {
        return $this->amount;
    }

    public function __toString(): string
    {
        return $this->amount;
    }

    private static function normalize(string $value): string
    {
        $negative = str_starts_with($value, '-');
        $abs = ltrim($value, '-');

        // half-up to 2 decimals: add half a cent, then truncate at scale 2
        $adjusted = bcadd($abs, '0.005', 4);
        $rounded = bcdiv($adjusted, '1', 2);

        [$int, $frac] = array_pad(explode('.', $rounded), 2, '0');
        $result = $int.'.'.str_pad(substr($frac, 0, 2), 2, '0');

        return ($negative && bccomp($result, '0.00', 2) !== 0) ? '-'.$result : $result;
    }
}
