<?php

namespace Tests\Feature\Core;

use App\Models\Setting;
use App\Support\Money;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_returns_default_for_missing_key(): void
    {
        $this->assertSame('fallback', Settings::get('missing.key', 'fallback'));
        $this->assertNull(Settings::get('missing.key'));
    }

    public function test_typed_getters_cast_values(): void
    {
        Setting::create(['key' => 't.num', 'value' => 3.5, 'type' => 'number']);
        Setting::create(['key' => 't.flag', 'value' => true, 'type' => 'boolean']);
        Setting::create(['key' => 't.txt', 'value' => 'hello', 'type' => 'string']);
        Setting::create(['key' => 't.doc', 'value' => ['a' => 1], 'type' => 'json']);

        $this->assertSame(3.5, Settings::get('t.num'));
        $this->assertTrue(Settings::bool('t.flag'));
        $this->assertSame('hello', Settings::string('t.txt'));
        $this->assertSame(['a' => 1], Settings::get('t.doc'));
        $this->assertInstanceOf(Money::class, Settings::money('t.num'));
        $this->assertSame('3.50', Settings::money('t.num')->toString());
    }

    public function test_saving_a_setting_invalidates_cache(): void
    {
        Setting::create(['key' => 't.cached', 'value' => 'first', 'type' => 'string']);

        $this->assertSame('first', Settings::get('t.cached'));

        Setting::where('key', 't.cached')->first()->update(['value' => 'second']);

        $this->assertSame('second', Settings::get('t.cached'));
    }

    public function test_deleting_a_setting_invalidates_cache(): void
    {
        Setting::create(['key' => 't.gone', 'value' => 'x', 'type' => 'string']);
        Settings::get('t.gone');

        Setting::where('key', 't.gone')->first()->delete();

        $this->assertNull(Settings::get('t.gone'));
    }

    public function test_cast_value_per_type(): void
    {
        $num = new Setting(['type' => 'number', 'value' => '2.50']);
        $this->assertSame(2.5, $num->castValue());

        $bool = new Setting(['type' => 'boolean', 'value' => true]);
        $this->assertTrue($bool->castValue());

        $str = new Setting(['type' => 'string', 'value' => 42]);
        $this->assertSame('42', $str->castValue());
    }
}
