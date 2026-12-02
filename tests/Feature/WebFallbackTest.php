<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * routes/web.php 的前端 fallback：API 路徑寫錯要回 404，不能回首頁 HTML
 */
class WebFallbackTest extends TestCase
{
    public function test_unknown_api_path_returns_404(): void
    {
        $this->get('/api/this-route-does-not-exist')->assertNotFound();
        $this->getJson('/api/taxon-names/1/no-such-action')->assertNotFound();
    }

    public function test_frontend_deep_link_returns_index(): void
    {
        $this->get('/')->assertOk()->assertSee('id="app"', false);
        $this->get('/references/123/usages')->assertOk()->assertSee('id="app"', false);
    }
}
