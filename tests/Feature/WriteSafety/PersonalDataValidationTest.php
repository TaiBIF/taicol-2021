<?php

namespace Tests\Feature\WriteSafety;

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;

/**
 * S3b：名錄、名錄 usage、清單匯入、我的最愛、使用者的寫入驗證。
 */
class PersonalDataValidationTest extends WriteSafetyTestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->makeSTestUser();
        Sanctum::actingAs($this->owner);
    }

    // ── 名錄 ──────────────────────────────────────────

    public function test_namespace_title_and_type_are_checked(): void
    {
        $this->postJson('/api/namespaces', ['title' => str_repeat('a', 256)])
            ->assertStatus(422)->assertJsonValidationErrors('title');
        $this->postJson('/api/namespaces', ['title' => 'S-test', 'type' => 5])
            ->assertStatus(422)->assertJsonValidationErrors('type');
    }

    public function test_namespace_without_type_defaults_to_taxonomic_research(): void
    {
        // 以前 type 送 null 會寫進 NOT NULL 欄位而 500
        $this->postJson('/api/namespaces', ['title' => 'S-no-type', 'type' => null])->assertOk();
        $this->assertDatabaseHas('my_namespaces', ['title' => 'S-no-type', 'type' => 0, 'user_id' => $this->owner->id]);
    }

    public function test_import_to_missing_reference_returns_404(): void
    {
        $namespace = $this->makeNamespace($this->owner);

        $this->postJson('/api/namespaces/import/2000000001', ['ids' => [$namespace->id]])->assertStatus(404);
        $this->assertDatabaseHas('my_namespaces', ['id' => $namespace->id, 'reference_id' => null]);
    }

    // ── 名錄 usage ────────────────────────────────────

    public function test_namespace_usage_store_requires_basic_fields_per_row(): void
    {
        $namespace = $this->makeNamespace($this->owner);

        $this->postJson("/api/namespaces/{$namespace->id}/usages", [['status' => 'accepted']])
            ->assertStatus(422)->assertJsonValidationErrors(['0.is_indent', '0.taxon_name_id']);
    }

    public function test_namespace_usage_store_rejects_missing_taxon_name(): void
    {
        $namespace = $this->makeNamespace($this->owner);

        $this->postJson("/api/namespaces/{$namespace->id}/usages", [[
            'status' => 'accepted',
            'is_indent' => false,
            'taxon_name_id' => 2000000001,
        ]])->assertStatus(422)->assertJsonValidationErrors('taxon_name_id');
    }

    public function test_namespace_usage_update_checks_types(): void
    {
        $namespace = $this->makeNamespace($this->owner);
        $usageId = $this->makeNamespaceUsage($namespace->id);

        $this->putJson("/api/namespaces/{$namespace->id}/usages/{$usageId}", [
            'status' => ['accepted'],
            'properties' => 'x',
            'per_usages' => [['reference_id' => 'abc']],
        ])->assertStatus(422)->assertJsonValidationErrors(['status', 'properties', 'per_usages.0.reference_id']);
    }

    public function test_namespace_usage_properties_checks_types(): void
    {
        $namespace = $this->makeNamespace($this->owner);

        $this->putJson("/api/namespaces/{$namespace->id}/usages-properties", ['alien_type' => ['x']])
            ->assertStatus(422)->assertJsonValidationErrors('alien_type');
        $this->putJson("/api/namespaces/{$namespace->id}/usages-properties", ['is_endemic' => true])
            ->assertOk();
    }

    // ── 清單匯入（產生名錄）───────────────────────────

    public function test_import_checklist_checks_fields(): void
    {
        $this->postJson('/api/import/checklist/usages', ['title' => 'S-test', 'references' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors(['tmp_checklist_id', 'references']);
    }

    public function test_clear_checklist_without_id_is_a_no_op(): void
    {
        // 關閉產生名錄視窗時前端可能還沒有 id，不應跳錯誤
        $this->postJson('/api/clear/checklist/usages', [])->assertOk();
        $this->postJson('/api/clear/checklist/usages', ['tmp_checklist_id' => 'x'])->assertStatus(422);
    }

    // ── 我的最愛 ──────────────────────────────────────

    public function test_favorite_folder_and_item_inputs_are_checked(): void
    {
        $this->postJson('/api/favorite-folders', ['title' => str_repeat('a', 256)])
            ->assertStatus(422)->assertJsonValidationErrors('title');

        $folder = $this->makeFolder($this->owner);
        $this->postJson("/api/favorite-folders/{$folder->id}/items", ['type' => 9, 'id' => 'x'])
            ->assertStatus(422)->assertJsonValidationErrors(['type', 'id']);
    }

    // ── 使用者 ────────────────────────────────────────

    private function registration(array $override = []): array
    {
        return array_merge([
            'name' => 'S-test',
            'email' => 's-test-' . uniqid() . '@example.com',
            'password' => 'secret-123',
            'password_confirm' => 'secret-123',
            'biology_departments' => ['animalia'],
        ], $override);
    }

    public function test_public_registration_cannot_choose_admin_role(): void
    {
        Mail::fake();
        $data = $this->registration(['role' => User::ROLE_ADMIN]);

        // 登入狀態不影響：一般帳號註冊也一樣
        $this->postJson('/api/users', $data)->assertOk();
        $this->assertDatabaseHas('users', ['email' => $data['email'], 'role_id' => User::ROLE_GENERAL, 'status' => User::STATUS_WAITING]);
    }

    public function test_admin_can_create_admin_user(): void
    {
        Mail::fake();
        $admin = User::factory()->create(['role_id' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $data = $this->registration(['role' => User::ROLE_ADMIN]);

        $this->postJson('/api/users', $data)->assertOk();
        $this->assertDatabaseHas('users', ['email' => $data['email'], 'role_id' => User::ROLE_ADMIN]);
    }

    public function test_registration_departments_must_be_array(): void
    {
        $this->postJson('/api/users', $this->registration(['biology_departments' => 'animalia']))
            ->assertStatus(422)->assertJsonValidationErrors('biology_departments');
    }

    public function test_user_namespace_lookup_requires_biota_token(): void
    {
        config(['services.biota.token' => 'S-biota-token']);
        $namespace = $this->makeNamespace($this->owner);
        $email = urlencode($this->owner->email);

        $this->getJson("/api/user/namespace?email={$email}")->assertStatus(403);
        $this->getJson("/api/user/namespace?email={$email}&token=wrong")->assertStatus(403);
        $this->getJson("/api/user/namespace?email={$email}&token=S-biota-token")
            ->assertOk()->assertJsonPath('namespaces', [$namespace->id]);
    }

    public function test_user_namespace_lookup_is_closed_without_configured_token(): void
    {
        config(['services.biota.token' => '']);

        $this->getJson('/api/user/namespace?email=a@example.com&token=')->assertStatus(403);
    }

    public function test_admin_status_update_checks_user_and_value(): void
    {
        $admin = User::factory()->create(['role_id' => User::ROLE_ADMIN]);
        Sanctum::actingAs($admin);
        $missingId = (int) DB::table('users')->max('id') + 1000;

        $this->putJson("/api/users/{$missingId}/status", ['status' => 1])->assertStatus(404);
        $this->putJson("/api/users/{$this->owner->id}/status", ['status' => 9])
            ->assertStatus(422)->assertJsonValidationErrors('status');
    }
}
