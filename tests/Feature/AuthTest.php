<?php

namespace Tests\Feature;

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * 登入（Sanctum API token）、/api/user、登出
 * UserFactory 的密碼是 "password"
 */
class AuthTest extends TestCase
{
    use DatabaseTransactions;

    private function login(User $user, string $password = 'password')
    {
        return $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => $password,
            'device' => 'phpunit',
        ]);
    }

    /** 同一個測試內連續送請求時，清掉已解析的使用者，模擬下一個獨立請求 */
    private function freshRequest(): void
    {
        $this->app['auth']->forgetGuards();
    }

    public function test_login_returns_token_and_user_endpoint_works(): void
    {
        $user = $this->makeUser();

        $token = $this->login($user)->assertOk()->json('tk');
        $this->assertNotEmpty($token);

        $this->withToken($token)->getJson('/api/user')
            ->assertOk()
            ->assertExactJson(['name' => $user->name, 'role_id' => User::ROLE_GENERAL, 'id' => $user->id]);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = $this->makeUser();

        $this->login($user, 'wrong-password')
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');
    }

    public function test_account_not_enabled_cannot_login(): void
    {
        $user = $this->makeUser(User::ROLE_GENERAL, User::STATUS_WAITING);

        $this->login($user)->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_login_requires_fields(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password', 'device']);
    }

    public function test_guest_gets_401(): void
    {
        $this->getJson('/api/user')->assertUnauthorized();
        $this->postJson('/api/persons', [])->assertUnauthorized();
    }

    public function test_disabled_account_with_existing_token_gets_401(): void
    {
        $user = $this->makeUser();
        $token = $this->login($user)->json('tk');

        $user->status = User::STATUS_DISABLE;
        $user->save();
        $this->freshRequest();

        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_logout_revokes_token(): void
    {
        $user = $this->makeUser();
        $token = $this->login($user)->json('tk');

        $this->withToken($token)->postJson('/api/logout')->assertOk();
        $this->assertSame(0, $user->tokens()->count());

        $this->freshRequest();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }
}
