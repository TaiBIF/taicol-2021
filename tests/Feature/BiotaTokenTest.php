<?php

namespace Tests\Feature;

use App\MyNamespace;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * 生物誌 API（GET /api/biota）：token 由 config('services.biota.token') 讀取（Phase 0-7）
 */
class BiotaTokenTest extends TestCase
{
    use DatabaseTransactions;

    private const TOKEN = 'phpunit-biota-token';

    private function makeNamespace(): MyNamespace
    {
        $namespace = new MyNamespace();
        $namespace->user_id = $this->makeUser()->id;
        $namespace->title = 'Phpunit biota namespace';
        $namespace->type = 0;
        $namespace->save();

        return $namespace;
    }

    public function test_token_not_configured_rejects_everything(): void
    {
        config(['services.biota.token' => null]);

        $this->getJson('/api/biota?namespace_id=1')->assertForbidden();
        $this->getJson('/api/biota?namespace_id=1&token=')->assertForbidden();
    }

    public function test_wrong_or_missing_token_is_rejected(): void
    {
        config(['services.biota.token' => self::TOKEN]);

        $this->getJson('/api/biota?namespace_id=1')->assertForbidden();
        $this->getJson('/api/biota?namespace_id=1&token=wrong')->assertForbidden();
    }

    public function test_correct_token_returns_namespace(): void
    {
        config(['services.biota.token' => self::TOKEN]);
        $namespace = $this->makeNamespace();

        $this->getJson("/api/biota?namespace_id={$namespace->id}&token=" . self::TOKEN)
            ->assertOk()
            ->assertJsonPath('title', 'Phpunit biota namespace')
            ->assertJsonStructure(['title', 'author', 'updated_at', 'literatures']);
    }

    public function test_unknown_namespace_returns_404(): void
    {
        config(['services.biota.token' => self::TOKEN]);

        $this->getJson('/api/biota?namespace_id=999999999&token=' . self::TOKEN)->assertNotFound();
        $this->getJson('/api/biota?token=' . self::TOKEN)->assertNotFound();
    }
}
