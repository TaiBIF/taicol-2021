<?php

namespace Tests\Feature;

use App\Person;
use App\Reference;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * 不需登入的 GET API：回 200 且主要欄位存在
 * 參數照前端實際呼叫的方式帶（少帶參數時部分 API 會 500，屬並行項目 S 的範圍）
 */
class PublicApiTest extends TestCase
{
    use DatabaseTransactions;

    public function test_lookup_tables(): void
    {
        $ranks = $this->getJson('/api/ranks')->assertOk()->json();
        $this->assertCount(57, $ranks);
        $this->assertEqualsCanonicalizing(
            ['key', 'abbreviation', 'display', 'order'],
            array_keys($ranks[0])
        );
        $keys = array_column($ranks, 'key');
        $this->assertContains('species', $keys);
        $this->assertContains('cultivar-group', $keys);

        $nomenclatures = collect($this->getJson('/api/nomenclatures')->assertOk()->json())->keyBy('name');
        $this->assertSame(['ICZN', 'ICN', 'ICNP', 'ICVCN', 'ICNCP'], $nomenclatures->keys()->all());
        $this->assertNotEmpty($nomenclatures['ICZN']['ranks']);
        $this->assertArrayHasKey('kingdoms', $nomenclatures['ICZN']);

        $this->getJson('/api/countries?keyword=taiwan')
            ->assertOk()
            ->assertJsonFragment(['numeric_code' => 158]);
    }

    public function test_search_endpoints(): void
    {
        $this->getJson('/api/search?keyword=abc')->assertOk()->assertJsonStructure(['data']);

        foreach (['/api/search-references', '/api/search-taxon-names', '/api/search-persons'] as $url) {
            $this->getJson($url . '?keyword=abc')
                ->assertOk()
                ->assertJsonStructure(['total', 'data', 'per_page', 'current_page', 'last_page']);
        }

        $this->getJson('/api/taxon-names?keyword=abc')->assertOk()->assertJsonStructure(['data']);
        $this->getJson('/api/simple-taxon-names?keyword=abc')->assertOk()->assertJsonStructure(['total', 'data']);
        $this->getJson('/api/citations')->assertOk()->assertJsonStructure(['total', 'data']);
    }

    public function test_reference_endpoints(): void
    {
        $reference = Reference::factory()->create();

        $this->getJson('/api/references?keyword=')
            ->assertOk()
            ->assertJsonStructure(['total', 'data', 'per_page', 'current_page', 'last_page']);

        $this->getJson("/api/references/{$reference->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $reference->id)
            ->assertJsonStructure(['data' => ['id', 'type', 'title', 'subtitle', 'publish_year']]);

        $this->getJson("/api/references/{$reference->id}/usages")
            ->assertOk()
            ->assertJsonStructure(['data', 'group_count']);
    }

    public function test_person_endpoints(): void
    {
        $person = Person::factory()->create();

        $this->getJson("/api/persons/{$person->id}")
            ->assertOk()
            ->assertJsonPath('id', $person->id)
            ->assertJsonStructure(['id', 'full_name', 'last_name', 'first_name']);

        $this->getJson("/api/persons/{$person->id}/references")->assertOk();
    }

    public function test_namespace_list_requires_biota_token(): void
    {
        // 12/2 起需帶 BIOTA_TOKEN（並行項目 S3b），細項見 WriteSafety\PersonalDataValidationTest
        $this->getJson('/api/user/namespace')->assertStatus(403);
    }
}
