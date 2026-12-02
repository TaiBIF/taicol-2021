<?php

namespace Tests\Feature\WriteSafety;

use Laravel\Sanctum\Sanctum;

/** S2：文獻 usage 必須屬於路徑上的文獻；我的最愛資料夾只有擁有者可改 */
class SharedDataScopeTest extends WriteSafetyTestCase
{
    // 不需真的存在的文獻 id（建 usage 時關閉外鍵檢查）
    private const REF_A = 2000000001;
    private const REF_B = 2000000002;

    public function test_reference_usage_update_requires_usage_of_that_reference(): void
    {
        $usageOfB = $this->makeReferenceUsage(self::REF_B);
        Sanctum::actingAs($this->makeSTestUser());

        // usage 屬於 B，路徑用 A → 404，不會改到
        $this->putJson('/api/references/' . self::REF_A . "/usages-edit/{$usageOfB}", ['status' => 'not-accepted'])
            ->assertStatus(404);
        $this->assertDatabaseHas('reference_usages', ['id' => $usageOfB, 'status' => 'accepted']);

        // 路徑正確時通過歸屬檢查，接著才是資料驗證（送空資料 → 422）
        $this->putJson('/api/references/' . self::REF_B . "/usages-edit/{$usageOfB}", [])
            ->assertStatus(422);
    }

    public function test_reference_usage_store_rejects_usage_ids_from_other_reference(): void
    {
        $usageOfB = $this->makeReferenceUsage(self::REF_B);
        Sanctum::actingAs($this->makeSTestUser());

        $this->postJson('/api/reference/' . self::REF_A . '/usages-edit', [[
            'id' => $usageOfB,
            'status' => 'accepted',
            'is_title' => false,
            'is_indent' => false,
            'is_deleted' => true,
            'taxon_name_id' => 999999001,
        ]])->assertStatus(422)->assertJsonValidationErrors('id');

        $this->assertDatabaseHas('reference_usages', ['id' => $usageOfB, 'reference_id' => self::REF_B, 'deleted_at' => null]);
    }

    public function test_reference_usage_store_on_missing_reference_returns_404(): void
    {
        Sanctum::actingAs($this->makeSTestUser());

        $this->postJson('/api/reference/' . self::REF_A . '/usages-edit', [])->assertStatus(404);
    }

    public function test_other_users_folder_cannot_be_renamed(): void
    {
        $folder = $this->makeFolder($this->makeSTestUser(), 'S-folder');
        Sanctum::actingAs($this->makeSTestUser());

        $this->putJson("/api/favorite-folders/{$folder->id}", ['title' => 'S-hacked'])->assertStatus(403);
        $this->assertDatabaseHas('favorite_folders', ['id' => $folder->id, 'title' => 'S-folder']);
    }

    public function test_missing_folder_returns_404(): void
    {
        Sanctum::actingAs($this->makeSTestUser());

        $this->putJson('/api/favorite-folders/2000000001', ['title' => 'S-x'])->assertStatus(404);
    }

    public function test_owner_can_rename_folder(): void
    {
        $owner = $this->makeSTestUser();
        $folder = $this->makeFolder($owner);
        Sanctum::actingAs($owner);

        $this->putJson("/api/favorite-folders/{$folder->id}", ['title' => 'S-renamed'])->assertOk();
        $this->assertDatabaseHas('favorite_folders', ['id' => $folder->id, 'title' => 'S-renamed']);
    }

    public function test_other_users_folder_items_are_hidden(): void
    {
        $folder = $this->makeFolder($this->makeSTestUser());
        Sanctum::actingAs($this->makeSTestUser());

        $this->getJson("/api/favorite-folders/{$folder->id}/items")->assertStatus(404);
        $this->postJson("/api/favorite-folders/{$folder->id}/items", ['type' => 1, 'id' => 1])->assertStatus(404);
        $this->deleteJson("/api/favorite-folders/{$folder->id}/items/1", ['type' => 1, 'id' => 1])->assertStatus(404);
    }

    public function test_unimplemented_resource_routes_are_removed(): void
    {
        $owner = $this->makeSTestUser();
        $folder = $this->makeFolder($owner);
        Sanctum::actingAs($owner);

        // 以前會進到不存在的 controller 方法而回 500
        $this->deleteJson("/api/favorite-folders/{$folder->id}")->assertStatus(405);
        $this->getJson('/api/namespaces/create')->assertStatus(404);
    }
}
