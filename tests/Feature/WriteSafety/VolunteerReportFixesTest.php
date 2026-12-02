<?php

namespace Tests\Feature\WriteSafety;

use App\Http\Services\TaxonNameAiImportService;
use App\Rank;
use App\TaxonName;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;

/**
 * 志工 11/25 回報的問題：
 * - 名錄匯入文獻、儲存異名表時 order 超過 255（reference_usages.order 為 tinyint unsigned）而 500
 * - 批次新增 subgen. / sect. / subsect. 學名沒有連到屬、latin_name 存成整個學名
 */
class VolunteerReportFixesTest extends WriteSafetyTestCase
{
    private const REF_ID = 2000000101;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    private function makeTaxonName(string $name, string $rankKey = 'species', int $nomenclatureId = 2): int
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        return DB::table('taxon_names')->insertGetId([
            'rank_id' => Rank::where('key', $rankKey)->value('id'),
            'nomenclature_id' => $nomenclatureId,
            'name' => $name,
            'formatted_authors' => '',
            'type_specimens' => '[]',
            // 種的學名需要拆欄（ParentTaxonService 會讀 latin_genus / latin_s1）
            'properties' => json_encode(array_combine(['latin_genus', 'latin_s1'], array_pad(explode(' ', $name, 2), 2, ''))),
            'note' => '',
            'search_name' => $name,
            'is_publish' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeReference(): void
    {
        DB::table('references')->insert([
            'id' => self::REF_ID,
            'type' => 1,
            'title' => 'S-test reference',
            'properties' => '{}',
            'note' => '',
            'is_publish' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_namespace_with_large_order_can_be_imported_into_reference(): void
    {
        $owner = $this->makeSTestUser();
        Sanctum::actingAs($owner);
        $this->makeReference();
        $namespace = $this->makeNamespace($owner);
        $taxonNameId = $this->makeTaxonName('Stestus primus');

        // 以前名錄經批次儲存後 order 是整份清單的序號，可能遠大於 255
        $usageId = $this->makeNamespaceUsage($namespace->id, 1, 300);
        DB::table('my_namespace_usages')->where('id', $usageId)->update(['taxon_name_id' => $taxonNameId]);

        $this->postJson('/api/namespaces/import/' . self::REF_ID, [
            'ids' => [$namespace->id],
            'from_reference_page' => true,
        ])->assertOk();

        $this->assertSame(1, DB::table('reference_usages')->where('reference_id', self::REF_ID)->count());
        $this->assertSame(0, (int) DB::table('reference_usages')->where('reference_id', self::REF_ID)->value('order'));
    }

    public function test_reference_usage_list_with_more_than_255_rows_can_be_saved(): void
    {
        Sanctum::actingAs($this->makeSTestUser());
        $this->makeReference();
        $accepted = $this->makeTaxonName('Stestus secundus');
        $synonym = $this->makeTaxonName('Stestus tertius');

        // 150 組（接受名 + 1 個異名）共 300 列：以前 order 用整份清單序號，第 257 列起超出 tinyint 範圍
        $rows = [];
        for ($i = 0; $i < 150; $i++) {
            $rows[] = ['status' => 'accepted', 'is_indent' => false, 'is_title' => false, 'taxon_name_id' => $accepted,
                'properties' => ['is_in_taiwan' => 1]];
            $rows[] = ['status' => 'not-accepted', 'is_indent' => true, 'is_title' => false, 'taxon_name_id' => $synonym];
        }

        $this->postJson('/api/reference/' . self::REF_ID . '/usages-edit', $rows)->assertOk();

        $this->assertSame(300, DB::table('reference_usages')->where('reference_id', self::REF_ID)->count());
        $this->assertSame(1, (int) DB::table('reference_usages')->where('reference_id', self::REF_ID)->max('order'));
        $this->assertSame(150, (int) DB::table('reference_usages')->where('reference_id', self::REF_ID)->max('group'));
    }

    public function test_reference_usage_order_restarts_in_each_group(): void
    {
        Sanctum::actingAs($this->makeSTestUser());
        $this->makeReference();
        $a = $this->makeTaxonName('Stestus quartus');
        $b = $this->makeTaxonName('Stestus quintus');

        $this->postJson('/api/reference/' . self::REF_ID . '/usages-edit', [
            ['status' => 'accepted', 'is_indent' => false, 'taxon_name_id' => $a, 'properties' => ['is_in_taiwan' => 1]],
            ['status' => 'not-accepted', 'is_indent' => true, 'taxon_name_id' => $b],
            ['status' => 'accepted', 'is_indent' => false, 'taxon_name_id' => $b, 'properties' => ['is_in_taiwan' => 1]],
        ])->assertOk();

        $orders = DB::table('reference_usages')->where('reference_id', self::REF_ID)
            ->orderBy('group')->orderBy('order')->get(['group', 'order'])
            ->map(fn ($r) => [(int) $r->group, (int) $r->order])->all();
        $this->assertSame([[1, 0], [1, 1], [2, 0]], $orders);
    }

    public function test_batch_created_subgenus_links_genus_and_stores_epithet(): void
    {
        Sanctum::actingAs($this->makeSTestUser());
        $genusId = $this->makeTaxonName('Stestacia', 'genus');

        $result = (new TaxonNameAiImportService(['scientific_names' => [[
            'original_name' => 'Stestacia subgen. Aculeiferum',
            'nomenclature' => 2,
            'rank' => 'subgenus',
            'latin_name' => 'Stestacia subgen. Aculeiferum',
        ]]]))->handle();

        $created = TaxonName::find($result['imported_taxon_names'][0]['taxon_name_id']);
        $this->assertSame('Stestacia subgen. Aculeiferum', $created->name);
        $this->assertSame($genusId, (int) $created->properties['genus_taxon_name_id']);
        $this->assertSame('Aculeiferum', $created->properties['latin_name']);
    }

    public function test_batch_created_subgenus_without_existing_genus_is_rejected(): void
    {
        Sanctum::actingAs($this->makeSTestUser());

        $service = new TaxonNameAiImportService(['scientific_names' => [[
            'original_name' => 'Nogenusia sect. Stestia',
            'nomenclature' => 2,
            'rank' => 'section',
            'latin_name' => 'Nogenusia sect. Stestia',
        ]]]);

        try {
            $service->handle();
            $this->fail('應該要擋下找不到屬的學名');
        } catch (\Exception $e) {
            $this->assertStringContainsString('找不到屬 Nogenusia', $e->getMessage());
        }
        $this->assertSame(0, TaxonName::where('name', 'Nogenusia sect. Stestia')->count());
    }
}
