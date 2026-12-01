<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * auth.admin 群組：一般帳號 403、管理員可用
 */
class AdminAccessTest extends TestCase
{
    use DatabaseTransactions;

    /** 管理員限定的 API（GET 不會改資料；POST 只驗證權限，請求在進 controller 前就被擋） */
    public static function adminOnlyRoutes(): array
    {
        return [
            'user list' => ['GET', '/api/users'],
            'user detail' => ['GET', '/api/users/1'],
            'update user status' => ['PUT', '/api/users/1/status'],
            'import persons' => ['POST', '/api/import/persons'],
            'import references' => ['POST', '/api/import/references'],
            'import taxon names' => ['POST', '/api/import/taxon-names'],
            'unchecked usages' => ['GET', '/api/get-unchecked-usage'],
            'update usage checked' => ['POST', '/api/update-usage-checked'],
            'update service status' => ['GET', '/api/update-service/status'],
            'start update job' => ['POST', '/api/update-service/jobs'],
            'taxon issues' => ['GET', '/api/taxon-issues'],
            'update taxon issues' => ['POST', '/api/taxon-issues/update'],
        ];
    }

    /** @dataProvider adminOnlyRoutes */
    #[DataProvider('adminOnlyRoutes')]
    public function test_general_user_is_forbidden(string $method, string $uri): void
    {
        Sanctum::actingAs($this->makeUser());

        $this->json($method, $uri)->assertForbidden();
    }

    /** @dataProvider adminOnlyRoutes */
    #[DataProvider('adminOnlyRoutes')]
    public function test_guest_is_unauthorized(string $method, string $uri): void
    {
        $this->json($method, $uri)->assertUnauthorized();
    }

    public function test_admin_can_list_users(): void
    {
        $admin = $this->makeAdmin();
        Sanctum::actingAs($admin);

        $this->getJson('/api/users')->assertOk();
        $this->getJson("/api/users/{$admin->id}")
            ->assertOk()
            ->assertJsonPath('data.email', $admin->email);
    }
}
