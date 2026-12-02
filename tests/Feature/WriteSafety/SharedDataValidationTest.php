<?php

namespace Tests\Feature\WriteSafety;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

/**
 * S3a：共用資料（人名、文獻、學名、文獻 usage、俗名）寫入時，資料錯誤回 422，不回 500。
 * 不測完整的新增流程（E2E 已涵蓋），只測驗證規則與修正過的 500。
 */
class SharedDataValidationTest extends WriteSafetyTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs($this->makeSTestUser());
    }

    private function makePerson(): int
    {
        return DB::table('persons')->insertGetId([
            'last_name' => 'S-test',
            'first_name' => 'Person',
            'original_full_name' => 'S-test Person',
            'other_names' => '',
            'year_birth' => '',
            'year_publication' => '',
            'biology_departments' => 'animalia',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function validPerson(array $override = []): array
    {
        return array_merge([
            'last_name' => 'S-test',
            'first_name' => 'Valid',
            'original_full_name' => 'S-test Valid',
            'biology_departments' => ['animalia'],
            'has_checked_duplicates' => true,
        ], $override);
    }

    private function validReference(array $override = []): array
    {
        return array_merge([
            'type' => 1,
            'authors' => [$this->makePerson()],
            'publish_year' => '2020',
            'title' => 'S-test reference',
            'subtitle' => 'S-test, 2020',
            'language' => 'en-us',
            'properties' => ['book_title' => 'S-test journal', 'volume' => '1', 'pages_range' => '1-2'],
            'is_publish' => true,
            'has_checked_duplicates' => true,
        ], $override);
    }

    // ── 人名 ──────────────────────────────────────────

    public function test_person_biology_departments_must_be_array_of_strings(): void
    {
        $this->postJson('/api/persons', $this->validPerson(['biology_departments' => 'plantae']))
            ->assertStatus(422)->assertJsonValidationErrors('biology_departments');

        $this->postJson('/api/persons', $this->validPerson(['biology_departments' => [['plantae']]]))
            ->assertStatus(422)->assertJsonValidationErrors('biology_departments.0');
    }

    public function test_person_fields_respect_column_length(): void
    {
        $this->postJson('/api/persons', $this->validPerson([
            'last_name' => str_repeat('a', 31),
            'biological_group' => str_repeat('b', 101),
        ]))->assertStatus(422)->assertJsonValidationErrors(['last_name', 'biological_group']);
    }

    public function test_person_country_must_exist(): void
    {
        $this->postJson('/api/persons', $this->validPerson(['country_numeric_code' => 9999]))
            ->assertStatus(422)->assertJsonValidationErrors('country_numeric_code');
    }

    public function test_valid_person_is_created(): void
    {
        $this->postJson('/api/persons', $this->validPerson())->assertOk();
        $this->assertDatabaseHas('persons', ['last_name' => 'S-test', 'first_name' => 'Valid']);
    }

    public function test_person_update_succeeds_even_if_taicol_sync_fails(): void
    {
        // 同步 TaiCOL 失敗只寫 log（每日更新會補上），不讓已存好的資料回 500
        Http::fake(['*' => Http::response(['status' => 'token error'], 401)]);
        $personId = $this->makePerson();

        $this->putJson("/api/persons/{$personId}", $this->validPerson(['first_name' => 'Synced']))->assertOk();
        $this->assertDatabaseHas('persons', ['id' => $personId, 'first_name' => 'Synced']);
        Http::assertSentCount(2);
    }

    // ── 文獻 ──────────────────────────────────────────

    public function test_reference_type_must_be_creatable(): void
    {
        $this->postJson('/api/references', $this->validReference(['type' => 4]))
            ->assertStatus(422)->assertJsonValidationErrors('type');
    }

    public function test_reference_publish_year_must_be_exactly_four_digits(): void
    {
        $this->postJson('/api/references', $this->validReference(['publish_year' => '20201']))
            ->assertStatus(422)->assertJsonValidationErrors('publish_year');
    }

    public function test_reference_image_must_be_a_data_uri(): void
    {
        // 檔案路徑或網址不能當成封面（會被 file_get_contents 讀取）
        foreach (['/etc/passwd', 'http://example.com/a.png', 'data:text/plain;base64,aGVsbG8='] as $image) {
            $this->postJson('/api/references', $this->validReference(['image' => $image]))
                ->assertStatus(422)->assertJsonValidationErrors('image');
        }
    }

    public function test_reference_authors_must_be_ids_and_properties_an_array(): void
    {
        $this->postJson('/api/references', $this->validReference(['authors' => ['abc']]))
            ->assertStatus(422)->assertJsonValidationErrors('authors.0');

        $this->postJson('/api/references', $this->validReference(['properties' => 'x']))
            ->assertStatus(422)->assertJsonValidationErrors('properties');
    }

    public function test_update_missing_reference_returns_404(): void
    {
        $this->putJson('/api/references/2000000001', $this->validReference())->assertStatus(404);
    }

    // ── 學名 ──────────────────────────────────────────

    public function test_taxon_name_empty_payload_returns_422(): void
    {
        // 以前 rank 不存在時在驗證規則內就 500
        $this->postJson('/api/taxon-names', [])
            ->assertStatus(422)->assertJsonValidationErrors(['nomenclature_id', 'rank_id']);
    }

    public function test_taxon_name_basic_types_are_checked(): void
    {
        $this->postJson('/api/taxon-names', [
            'nomenclature_id' => 1,
            'rank_id' => 1,
            'publish_year' => 12345,
            'name' => str_repeat('a', 256),
            'authors' => 'x',
            'hybrid_parents' => 'x',
            'usage' => ['reference_id' => 2000000001],
        ])->assertStatus(422)->assertJsonValidationErrors(['publish_year', 'name', 'authors', 'usage.reference_id']);
    }

    public function test_taxon_name_update_with_non_numeric_id_returns_404(): void
    {
        // 驗證通過後才會進到 controller，所以送一份最小可通過的資料（rank 1 在種以上，只需 latin_name）
        $this->putJson('/api/taxon-names/abc', [
            'nomenclature_id' => 1,
            'rank_id' => 1,
            'name' => 'Stest',
            'latin_name' => 'Stest',
        ])->assertStatus(404);
    }

    public function test_unimplemented_reference_and_taxon_routes_are_removed(): void
    {
        $this->deleteJson('/api/references/1')->assertStatus(405);
        $this->deleteJson('/api/taxon-names/1')->assertStatus(405);
    }

    // ── 文獻 usage、俗名 ──────────────────────────────

    public function test_reference_usage_update_checks_types(): void
    {
        $usageId = $this->makeReferenceUsage(2000000001);

        $this->putJson("/api/references/2000000001/usages-edit/{$usageId}", [
            'status' => ['accepted'],
            'properties' => 'x',
            'per_usages' => [['reference_id' => 'abc']],
        ])->assertStatus(422)->assertJsonValidationErrors(['status', 'properties', 'per_usages.0.reference_id']);
    }

    public function test_reference_usage_store_requires_basic_fields_per_row(): void
    {
        // 以前缺 is_indent 會 500
        $this->postJson('/api/reference/2000000001/usages-edit', [['status' => 'accepted']])
            ->assertStatus(422)->assertJsonValidationErrors(['0.is_indent', '0.taxon_name_id']);
    }

    public function test_reference_usage_store_rejects_missing_taxon_name(): void
    {
        $this->postJson('/api/reference/2000000001/usages-edit', [[
            'status' => 'accepted',
            'is_indent' => false,
            'taxon_name_id' => 2000000001,
        ]])->assertStatus(422)->assertJsonValidationErrors('taxon_name_id');
    }

    public function test_reference_usage_properties_checks_types_and_missing_reference(): void
    {
        $this->putJson('/api/reference/2000000001/usages-properties', ['alien_type' => ['x']])
            ->assertStatus(422)->assertJsonValidationErrors('alien_type');

        $this->putJson('/api/reference/2000000001/usages-properties', ['is_endemic' => true])
            ->assertStatus(404);
    }

    public function test_common_name_requires_existing_taxon_name(): void
    {
        $this->postJson('/api/common-name', [
            'taxon_name_id' => 2000000001,
            'properties' => ['common_names' => [['name' => 'S-test', 'language' => 'zh-tw']]],
        ])->assertStatus(422)->assertJsonValidationErrors('taxon_name_id');

        $this->postJson('/api/common-name', [
            'taxon_name_id' => 1,
            'properties' => ['common_names' => [['name' => ['x'], 'language' => 'zh-tw']]],
        ])->assertStatus(422)->assertJsonValidationErrors('properties.common_names.0.name');
    }
}
