<?php

namespace App\Support;

/** Resolved commission rule returned by CommissionResolver. */
final readonly class CommissionRule
{
    public function __construct(
        public string $type,
        public string $value,
        public ?int $categoryId = null,
        public ?int $laundryId = null,
    ) {}

    public function amountOn(Money $base): Money
    {
        return $this->type === 'percent'
            ? $base->percent($this->value)
            : Money::of($this->value);
    }
}
