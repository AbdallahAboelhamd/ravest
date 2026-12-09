<?php

namespace Tests\Feature\Core;

use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Tests\TestCase;

/**
 * Regression tests for proxy trust: X-Forwarded-For must be ignored unless
 * the immediate peer is listed in TRUSTED_PROXIES — otherwise any client
 * can spoof XFF and bypass every IP-based throttle (red-team/deploy risk).
 */
class TrustedProxyTest extends TestCase
{
    private function proxiedRequest(): Request
    {
        return Request::create('/api/v1/config', 'GET', [], [], [], [
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '203.0.113.9',
        ]);
    }

    private function runTrustProxies(Request $request): void
    {
        app(TrustProxies::class)->handle($request, fn () => response('ok'));
    }

    public function test_xff_is_ignored_when_no_proxies_are_trusted(): void
    {
        config()->set('trustedproxy.proxies', '');

        $request = $this->proxiedRequest();
        $this->runTrustProxies($request);

        $this->assertSame('10.0.0.1', $request->ip());
    }

    public function test_xff_is_honored_for_a_configured_proxy(): void
    {
        config()->set('trustedproxy.proxies', '10.0.0.1');

        $request = $this->proxiedRequest();
        $this->runTrustProxies($request);

        $this->assertSame('203.0.113.9', $request->ip());
    }

    public function test_xff_from_an_untrusted_proxy_is_ignored(): void
    {
        // The connecting IP is not in the trusted list — XFF must be ignored
        // even though *some* proxies are configured.
        config()->set('trustedproxy.proxies', '10.0.0.2');

        $request = $this->proxiedRequest();
        $this->runTrustProxies($request);

        $this->assertSame('10.0.0.1', $request->ip());
    }
}
