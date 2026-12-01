<?php

namespace Tests\Feature;

use App\ImportUsageLog;
use App\Log;
use App\Person;
use App\Reference;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * 缺參數或參數不合法時回 422／空結果，不回 500（12/1 在 dev 修正）
 */
class InvalidParamsTest extends TestCase
{
    use DatabaseTransactions;

    public function test_taxon_names_without_keyword_returns_empty(): void
    {
        $this->getJson('/api/taxon-names')->assertOk()->assertExactJson(['data' => []]);
        $this->getJson('/api/taxon-names?keyword=')->assertOk()->assertExactJson(['data' => []]);
        // 只有會被濾掉的符號
        $this->getJson('/api/taxon-names?keyword=' . urlencode('+-*()'))->assertOk()->assertExactJson(['data' => []]);
    }

    public function test_taxon_names_keyword_is_not_interpolated_into_sql(): void
    {
        $this->getJson('/api/taxon-names?keyword=' . urlencode('abc\\'))->assertOk()->assertJsonStructure(['data']);
        $this->getJson('/api/taxon-names?keyword=' . urlencode('a%b_c'))->assertOk()->assertJsonStructure(['data']);
    }

    public function test_edit_logs_validates_params(): void
    {
        $this->getJson('/api/edit-logs')->assertStatus(422)->assertJsonValidationErrors('log_type');
        $this->getJson('/api/edit-logs?log_type=unknown&log_id=1')->assertStatus(422)->assertJsonValidationErrors('log_type');
        $this->getJson('/api/edit-logs?log_type=person&log_id=abc')->assertStatus(422)->assertJsonValidationErrors('log_id');
    }

    public function test_edit_logs_with_valid_params(): void
    {
        $user = $this->makeUser();
        $person = Person::factory()->create();
        $reference = Reference::factory()->create();

        // 一般編輯紀錄（EditLogCollection）
        DB::table('logs')->insert([
            'type' => 3, 'action' => Log::ACTION_UPDATE, 'columns' => 'last_name',
            'user_id' => $user->id, 'model_id' => $person->id, 'created_at' => now(),
        ]);

        // 學名使用紀錄（UsageLogCollection）
        DB::table('import_usage_logs')->insert([
            'reference_id' => $reference->id, 'action' => ImportUsageLog::ACTION_USAGE_ADD,
            'user_id' => $user->id, 'columns' => 'status', 'created_at' => now(),
        ]);

        // 三種 Collection 在同一個請求週期內都會被載入（原本 namespace 層級的 const actionMap 會重複定義）
        $this->getJson("/api/edit-logs?log_type=person&log_id={$person->id}&offset=0")
            ->assertOk()
            ->assertJsonPath('editLogs.0.action', 'update')
            ->assertJsonPath('editLogs.0.by', $user->name);

        $this->getJson("/api/edit-logs?log_type=usage&log_id={$reference->id}&offset=0")
            ->assertOk()
            ->assertJsonPath('editLogs.0.action', 'add');

        foreach (['reference', 'taxonname', 'commonname'] as $type) {
            $this->getJson("/api/edit-logs?log_type={$type}&log_id={$reference->id}&offset=0")
                ->assertOk()
                ->assertJsonStructure(['editLogs', 'logMore', 'logOffset']);
        }

        // 確保 CommonNameEditLogCollection 也被載入過
        $this->assertTrue(class_exists(\App\Http\Resources\CommonNameEditLogCollection::class));
    }

    public function test_selected_references_validates_method(): void
    {
        // method 1／3 會呼叫外部服務，這裡只測參數驗證
        $this->getJson('/api/selected-references')->assertStatus(422)->assertJsonValidationErrors('method');
        $this->getJson('/api/selected-references?method=2')->assertStatus(422)->assertJsonValidationErrors('method');
        $this->getJson('/api/selected-references?method=1&higherTaxa=abc')->assertStatus(422)->assertJsonValidationErrors('higherTaxa');
    }
}
