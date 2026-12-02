<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * TrustProxies：經 Traefik（私有網段）轉送時，https 與來源 IP 要正確
 * B1 改用 Laravel 內建 TrustProxies 後要維持相同行為
 */
class ProxyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // 測試專用路由（只存在於這個測試的 app instance）；放在 api/ 底下，避開前端 fallback 路由
        Route::get('/api/__test/request-info', function () {
            return [
                'secure' => request()->secure(),
                'ip' => request()->ip(),
                'url' => url('/x'),
            ];
        });
    }

    private function viaProxy(string $proxyIp)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $proxyIp])
            ->withHeaders([
                'X-Forwarded-For' => '203.0.113.9',
                'X-Forwarded-Proto' => 'https',
                'X-Forwarded-Host' => 'forwarded-host.test',
                'X-Forwarded-Port' => '443',
            ])
            ->getJson('http://localhost/api/__test/request-info'); // 明確用 http，避免沿用 APP_URL 的 https
    }

    public function test_trusted_proxy_headers_are_applied(): void
    {
        // Traefik 在 docker 網路內，來源是 172.16.0.0/12
        $this->viaProxy('172.18.0.5')
            ->assertOk()
            ->assertJson([
                'secure' => true,
                'ip' => '203.0.113.9',
                'url' => 'https://forwarded-host.test/x',
            ]);
    }

    public function test_untrusted_source_headers_are_ignored(): void
    {
        $this->viaProxy('198.51.100.20')
            ->assertOk()
            ->assertJson([
                'secure' => false,
                'ip' => '198.51.100.20',
            ]);
    }
}
