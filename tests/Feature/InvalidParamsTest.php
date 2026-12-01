<?php

namespace Tests\Feature;

use App\Person;
use Illuminate\Foundation\Testing\DatabaseTransactions;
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
        $person = Person::factory()->create();

        // 只測一種：三個 *LogCollection 在同一個 namespace 各自定義 const actionMap，
        // 同一個 PHP 行程載入第二個時會報「already defined」（正式環境每個請求只載入一個，不受影響）
        $this->getJson("/api/edit-logs?log_type=person&log_id={$person->id}&offset=0")
            ->assertOk()
            ->assertJsonStructure(['editLogs', 'logMore', 'logOffset']);
    }

    public function test_selected_references_validates_method(): void
    {
        // method 1／3 會呼叫外部服務，這裡只測參數驗證
        $this->getJson('/api/selected-references')->assertStatus(422)->assertJsonValidationErrors('method');
        $this->getJson('/api/selected-references?method=2')->assertStatus(422)->assertJsonValidationErrors('method');
        $this->getJson('/api/selected-references?method=1&higherTaxa=abc')->assertStatus(422)->assertJsonValidationErrors('higherTaxa');
    }
}
