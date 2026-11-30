<?php

namespace Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

class MoneyTest extends TestCase
{
    public function test_of_normalizes_to_two_decimals(): void
    {
        $this->assertSame('12.50', Money::of('12.5')->toString());
        $this->assertSame('12.56', Money::of('12.555')->toString()); // half-up
        $this->assertSame('0.00', Money::of('0')->toString());
        $this->assertSame('-5.25', Money::of('-5.254')->toString());
    }

    public function test_arithmetic(): void
    {
        $a = Money::of('10.00');
        $b = Money::of('2.50');

        $this->assertSame('12.50', $a->add($b)->toString());
        $this->assertSame('7.50', $a->sub($b)->toString());
        $this->assertSame('25.00', $a->mul('2.5')->toString());
        $this->assertSame('1.50', $a->percent('15')->toString());
    }

    public function test_comparisons(): void
    {
        $this->assertTrue(Money::of('5')->isNegative() === false);
        $this->assertTrue(Money::of('-1')->isNegative());
        $this->assertTrue(Money::of('0')->isZero());
        $this->assertTrue(Money::of('10')->greaterThan(Money::of('9.99')));
        $this->assertTrue(Money::of('5')->equals(Money::of('5.00')));
    }

    public function test_rejects_invalid(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        Money::of('abc');
    }
}
