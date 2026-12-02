<?php

namespace Tests\Feature\WriteSafety;

use App\FavoriteFolder;
use App\MyNamespace;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 並行項目 S（API 寫入安全）測試的共用設定。
 * 只在 make test 的測試 DB（nametool_test）執行；在 dev 分支直接跑 phpunit 會略過，不會寫進開發 DB。
 * 學名、文獻不建真資料：建 usage 時暫時關閉外鍵檢查，資料都在 transaction 內、測試後回滾。
 */
abstract class WriteSafetyTestCase extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDatabaseName() !== 'nametool_test') {
            $this->markTestSkipped('只在測試 DB（make test）執行');
        }
    }

    protected function tearDown(): void
    {
        if (isset($this->app)) {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        parent::tearDown();
    }

    protected function makeSTestUser(): User
    {
        return User::factory()->create(['role_id' => User::ROLE_GENERAL]);
    }

    protected function makeNamespace(User $owner, string $title = 'S-test'): MyNamespace
    {
        $namespace = new MyNamespace();
        $namespace->title = $title;
        $namespace->type = MyNamespace::TYPE_TAXONOMIC_RESEARCH;
        $namespace->user_id = $owner->id;
        $namespace->save();

        return $namespace;
    }

    protected function makeFolder(User $owner, string $title = 'S-folder'): FavoriteFolder
    {
        $folder = new FavoriteFolder();
        $folder->title = $title;
        $folder->user_id = $owner->id;
        $folder->save();

        return $folder;
    }

    /** 名錄 usage（欄位同 importChecklist 的批次寫入）；taxon_name_id 不需真的存在 */
    protected function makeNamespaceUsage(int $namespaceId, int $group = 1, int $order = 0): int
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        return DB::table('my_namespace_usages')->insertGetId([
            'namespace_id' => $namespaceId,
            'taxon_name_id' => 999999001,
            'parent_taxon_name_id' => null,
            'status' => 'accepted',
            'type_specimens' => '[]',
            'properties' => '{}',
            'per_usages' => '[]',
            'name_remark' => '',
            'custom_name_remark' => '',
            'group' => $group,
            'order' => $order,
            'is_title' => 0,
            'is_indent' => 0,
            'is_for_publish' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** 文獻 usage（欄位同 MyNamespaceController@import 的寫入）；文獻與學名不需真的存在 */
    protected function makeReferenceUsage(int $referenceId, int $group = 1, int $order = 0): int
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        return DB::table('reference_usages')->insertGetId([
            'reference_id' => $referenceId,
            'taxon_name_id' => 999999001,
            'parent_taxon_name_id' => null,
            'accepted_taxon_name_id' => 999999001,
            'status' => 'accepted',
            'type_specimens' => '[]',
            'properties' => '{}',
            'per_usages' => '[]',
            'name_remark' => '',
            'custom_name_remark' => '',
            'group' => $group,
            'order' => $order,
            'is_title' => 0,
            'is_indent' => 0,
            'is_for_publish' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
