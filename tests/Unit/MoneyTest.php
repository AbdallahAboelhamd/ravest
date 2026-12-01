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

    public function test_bcmath_precision_avoids_float_traps(): void
    {
        // 0.1 + 0.2 = 0.30000000000000004 in float — must be exact here.
        $this->assertSame('0.30', Money::of('0.1')->add(Money::of('0.2'))->toString());
        $this->assertSame('0.30', Money::of(0.1 + 0.2)->toString());
    }

    public function test_negative_zero_normalizes_to_zero(): void
    {
        $this->assertSame('0.00', Money::of('-0.001')->toString());
        $this->assertSame('0.00', Money::of('-0.004')->toString());
        $this->assertSame('-0.01', Money::of('-0.005')->toString());
    }

    public function test_percent_rounds_half_up(): void
    {
        $this->assertSame('15.00', Money::of('99.99')->percent('15')->toString());
        $this->assertSame('0.00', Money::of('1.00')->percent('0')->toString());
    }

    public function test_is_immutable(): void
    {
        $a = Money::of('5.00');
        $a->add(Money::of('5.00'));

        $this->assertSame('5.00', $a->toString());
    }
}
