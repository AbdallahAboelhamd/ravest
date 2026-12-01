<?php

namespace Tests\Unit;

use App\Support\SettingsRegistry;
use Tests\TestCase;

class SettingsRegistryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Registry is static — register a known test key fresh each run.
        SettingsRegistry::register([
            'test.fee' => ['type' => 'number', 'min' => 0, 'max' => 100, 'unit' => 'SAR', 'is_public' => true],
            'test.flag' => ['type' => 'boolean'],
        ], 'test');
    }

    public function test_rejects_unknown_key(): void
    {
        $this->assertNotNull(SettingsRegistry::validate('no.such.key', 5));
        $this->assertFalse(SettingsRegistry::isKnown('no.such.key'));
    }

    public function test_rejects_non_numeric_for_number_type(): void
    {
        $this->assertNotNull(SettingsRegistry::validate('test.fee', 'abc'));
    }

    public function test_rejects_out_of_bounds(): void
    {
        $this->assertNotNull(SettingsRegistry::validate('test.fee', -1));
        $this->assertNotNull(SettingsRegistry::validate('test.fee', 101));
        $this->assertNull(SettingsRegistry::validate('test.fee', 50));
    }

    public function test_rejects_non_boolean_for_boolean_type(): void
    {
        $this->assertNotNull(SettingsRegistry::validate('test.flag', 'yes'));
        $this->assertNull(SettingsRegistry::validate('test.flag', true));
    }

    public function test_public_keys_only_returns_public(): void
    {
        $public = SettingsRegistry::publicKeys();

        $this->assertContains('test.fee', $public);
        $this->assertNotContains('test.flag', $public);
    }
}
