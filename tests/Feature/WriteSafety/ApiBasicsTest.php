<?php

namespace Tests\Feature\WriteSafety;

use Laravel\Sanctum\Sanctum;

/** S1：強制 JSON、寫入頻率限制、token 有效期限 */
class ApiBasicsTest extends WriteSafetyTestCase
{
    public function test_validation_error_without_accept_header_returns_json_422(): void
    {
        $user = $this->makeSTestUser();
        $namespace = $this->makeNamespace($user);
        Sanctum::actingAs($user);

        // 不用 putJson：模擬 curl 沒帶 Accept
        $this->put("/api/namespaces/{$namespace->id}", [])
            ->assertStatus(422)
            ->assertHeader('Content-Type', 'application/json')
            ->assertJsonValidationErrors('title');
    }

    public function test_unauthenticated_write_without_accept_header_returns_json_401(): void
    {
        $this->post('/api/persons', [])
            ->assertStatus(401)
            ->assertHeader('Content-Type', 'application/json');
    }

    public function test_write_requests_are_throttled_but_reads_are_not(): void
    {
        config(['app.api_write_rate_limit' => 3]);

        $user = $this->makeSTestUser();
        $namespace = $this->makeNamespace($user);
        Sanctum::actingAs($user);

        for ($i = 1; $i <= 3; $i++) {
            $this->putJson("/api/namespaces/{$namespace->id}", ['title' => "S-{$i}"])->assertOk();
        }

        $this->putJson("/api/namespaces/{$namespace->id}", ['title' => 'S-4'])->assertStatus(429);

        // 讀取不計入寫入次數
        $this->getJson('/api/namespaces')->assertOk();
    }

    public function test_write_limit_is_per_user(): void
    {
        config(['app.api_write_rate_limit' => 1]);

        $alice = $this->makeSTestUser();
        $bob = $this->makeSTestUser();
        $aliceNs = $this->makeNamespace($alice);
        $bobNs = $this->makeNamespace($bob);

        Sanctum::actingAs($alice);
        $this->putJson("/api/namespaces/{$aliceNs->id}", ['title' => 'S-a'])->assertOk();
        $this->putJson("/api/namespaces/{$aliceNs->id}", ['title' => 'S-a2'])->assertStatus(429);

        Sanctum::actingAs($bob);
        $this->putJson("/api/namespaces/{$bobNs->id}", ['title' => 'S-b'])->assertOk();
    }

    public function test_expired_token_returns_401(): void
    {
        $user = $this->makeSTestUser();
        $token = $user->createToken('S-test');
        $token->accessToken->forceFill(['created_at' => now()->subMinutes(config('sanctum.expiration') + 1)])->save();

        $this->withHeader('Authorization', "Bearer {$token->plainTextToken}")
            ->getJson('/api/user')
            ->assertStatus(401);
    }

    public function test_fresh_token_is_accepted(): void
    {
        $user = $this->makeSTestUser();
        $token = $user->createToken('S-test');

        $this->withHeader('Authorization', "Bearer {$token->plainTextToken}")
            ->getJson('/api/user')
            ->assertOk();
    }

    public function test_token_expiration_defaults_to_7_days(): void
    {
        $this->assertSame(10080, config('sanctum.expiration'));
    }
}
