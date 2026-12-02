<?php

namespace Tests\Feature\WriteSafety;

use App\ImportLog;
use App\MyNamespace;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;

/** S2：名錄與名錄 usage 是個人資料，只有擁有者可以讀寫 */
class NamespaceOwnershipTest extends WriteSafetyTestCase
{
    /** 所有以名錄 id 為路徑的 API；{ns} = 名錄 id、{u} = usage id */
    private const ENDPOINTS = [
        ['GET', '/api/namespaces/{ns}'],
        ['PUT', '/api/namespaces/{ns}'],
        ['DELETE', '/api/namespaces/{ns}'],
        ['GET', '/api/namespaces/{ns}/usages'],
        ['POST', '/api/namespaces/{ns}/usages'],
        ['GET', '/api/namespaces/{ns}/names'],
        ['POST', '/api/namespaces/{ns}/import/nameandusage'],
        ['POST', '/api/namespaces/{ns}/clear'],
        ['GET', '/api/namespaces/{ns}/usages/{u}'],
        ['PUT', '/api/namespaces/{ns}/usages/{u}'],
        ['PUT', '/api/namespaces/{ns}/usages-properties'],
        ['POST', '/api/import/namespaces/{ns}/usages'],
        ['GET', '/api/export/namespaces/{ns}/usages'],
    ];

    private function uri(string $template, int $namespaceId, int $usageId = 0): string
    {
        return str_replace(['{ns}', '{u}'], [$namespaceId, $usageId], $template);
    }

    public function test_other_users_namespace_returns_403_on_every_endpoint(): void
    {
        $owner = $this->makeSTestUser();
        $namespace = $this->makeNamespace($owner, 'S-owner');
        $usageId = $this->makeNamespaceUsage($namespace->id);

        Sanctum::actingAs($this->makeSTestUser());

        foreach (self::ENDPOINTS as [$method, $template]) {
            $uri = $this->uri($template, $namespace->id, $usageId);
            $this->assertSame(403, $this->json($method, $uri, ['title' => 'S-hacked'])->status(), "{$method} {$uri}");
        }

        // 資料沒有被改動
        $this->assertDatabaseHas('my_namespaces', ['id' => $namespace->id, 'title' => 'S-owner', 'deleted_at' => null]);
        $this->assertDatabaseHas('my_namespace_usages', ['id' => $usageId]);
    }

    public function test_missing_namespace_returns_404_on_every_endpoint(): void
    {
        Sanctum::actingAs($this->makeSTestUser());
        $missingId = (int) MyNamespace::withTrashed()->max('id') + 1000;

        foreach (self::ENDPOINTS as [$method, $template]) {
            $uri = $this->uri($template, $missingId, 1);
            $this->assertSame(404, $this->json($method, $uri)->status(), "{$method} {$uri}");
        }
    }

    public function test_unauthenticated_returns_401_on_every_endpoint(): void
    {
        $namespace = $this->makeNamespace($this->makeSTestUser());

        foreach (self::ENDPOINTS as [$method, $template]) {
            $uri = $this->uri($template, $namespace->id, 1);
            $this->assertSame(401, $this->json($method, $uri)->status(), "{$method} {$uri}");
        }
    }

    public function test_owner_can_rename_and_delete(): void
    {
        $owner = $this->makeSTestUser();
        $namespace = $this->makeNamespace($owner);
        Sanctum::actingAs($owner);

        $this->putJson("/api/namespaces/{$namespace->id}", ['title' => 'S-renamed'])->assertOk();
        $this->assertDatabaseHas('my_namespaces', ['id' => $namespace->id, 'title' => 'S-renamed']);

        $this->deleteJson("/api/namespaces/{$namespace->id}")->assertOk();
        $this->assertSoftDeleted('my_namespaces', ['id' => $namespace->id]);
    }

    public function test_owner_can_read_own_namespace(): void
    {
        $owner = $this->makeSTestUser();
        $namespace = $this->makeNamespace($owner);
        Sanctum::actingAs($owner);

        $this->getJson("/api/namespaces/{$namespace->id}")->assertOk();
        $this->getJson("/api/namespaces/{$namespace->id}/usages")->assertOk();
    }

    public function test_usage_must_belong_to_namespace_in_path(): void
    {
        $owner = $this->makeSTestUser();
        $mine = $this->makeNamespace($owner);
        $other = $this->makeNamespace($this->makeSTestUser());
        $otherUsageId = $this->makeNamespaceUsage($other->id);
        Sanctum::actingAs($owner);

        // 路徑用自己的名錄、usage 用別人的
        $this->getJson("/api/namespaces/{$mine->id}/usages/{$otherUsageId}")->assertStatus(404);
        $this->putJson("/api/namespaces/{$mine->id}/usages/{$otherUsageId}", ['status' => 'not-accepted'])
            ->assertStatus(404);

        $this->assertDatabaseHas('my_namespace_usages', ['id' => $otherUsageId, 'status' => 'accepted']);
    }

    public function test_store_rejects_usage_ids_from_other_namespace(): void
    {
        $owner = $this->makeSTestUser();
        $mine = $this->makeNamespace($owner);
        $other = $this->makeNamespace($this->makeSTestUser());
        $otherUsageId = $this->makeNamespaceUsage($other->id);
        Sanctum::actingAs($owner);

        $this->postJson("/api/namespaces/{$mine->id}/usages", [[
            'id' => $otherUsageId,
            'status' => 'accepted',
            'is_title' => false,
            'is_indent' => false,
            'is_deleted' => true,
            'taxon_name_id' => 999999001,
        ]])->assertStatus(422)->assertJsonValidationErrors('id');

        // 別人的 usage 沒有被刪除或搬走
        $this->assertDatabaseHas('my_namespace_usages', ['id' => $otherUsageId, 'namespace_id' => $other->id]);
    }

    public function test_clear_by_other_user_keeps_usages(): void
    {
        $owner = $this->makeSTestUser();
        $namespace = $this->makeNamespace($owner);
        $this->makeNamespaceUsage($namespace->id, 1, 0);
        $this->makeNamespaceUsage($namespace->id, 2, 1);
        Sanctum::actingAs($this->makeSTestUser());

        $this->postJson("/api/namespaces/{$namespace->id}/clear")->assertStatus(403);

        $this->assertSame(2, DB::table('my_namespace_usages')->where('namespace_id', $namespace->id)->count());
    }

    public function test_import_to_reference_requires_own_namespaces(): void
    {
        $owner = $this->makeSTestUser();
        $mine = $this->makeNamespace($owner);
        $other = $this->makeNamespace($this->makeSTestUser());
        Sanctum::actingAs($owner);

        $this->postJson('/api/namespaces/import/1', ['ids' => [$mine->id, $other->id]])->assertStatus(403);
        $this->postJson('/api/namespaces/import/1', [])->assertStatus(422)->assertJsonValidationErrors('ids');

        // 綁定文獻沒有寫進別人的名錄
        $this->assertDatabaseHas('my_namespaces', ['id' => $other->id, 'reference_id' => null]);
    }

    public function test_import_log_must_belong_to_namespace_in_path(): void
    {
        $owner = $this->makeSTestUser();
        $nsA = $this->makeNamespace($owner, 'S-A');
        $nsB = $this->makeNamespace($owner, 'S-B');
        $log = ImportLog::create([
            'type' => 'namespace_usage',
            'status' => 'awaiting_names',
            'user_id' => $owner->id,
            'file_path' => 'imports/s-test.xlsx',
            'original_filename' => 's-test.xlsx',
            'context' => ['namespace_id' => $nsA->id, 'unmatched_names' => []],
        ]);
        Sanctum::actingAs($owner);

        // 同一個人的匯入紀錄，但路徑是另一個名錄
        $this->getJson("/api/namespaces/{$nsB->id}/names?import_log_id={$log->id}")->assertStatus(404);
        $this->postJson("/api/namespaces/{$nsB->id}/import/nameandusage?import_log_id={$log->id}", [])->assertStatus(404);

        // 路徑正確時可以讀
        $this->getJson("/api/namespaces/{$nsA->id}/names?import_log_id={$log->id}")->assertOk();
        $this->assertSame('awaiting_names', $log->fresh()->status);
    }
}
