<?php

namespace Tests\Feature;

use App\Http\Services\ParentTaxonService;
use App\Rank;
use App\TaxonName;
use Tests\TestCase;

/**
 * 上階層限制（ParentTaxonService::parentError）：介面單筆儲存與「匯入分類群」共用
 * 只用未存檔的 TaxonName，不寫 DB；階層高低取測試 DB 的 ranks（正式站對照表）
 */
class ParentTaxonRuleTest extends TestCase
{
    private ParentTaxonService $service;
    private int $nextId = 900000001;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ParentTaxonService();
    }

    private function makeName(string $rankKey, array $properties = []): TaxonName
    {
        $rankId = Rank::where('key', $rankKey)->value('id');
        $this->assertNotNull($rankId, "ranks 沒有 {$rankKey}");

        $t = new TaxonName();
        $t->id = $this->nextId++;
        $t->rank_id = $rankId;
        $t->nomenclature_id = 1;
        $t->properties = $properties;
        return $t;
    }

    private function layer(string $latin, string $abbr = 'subsp.'): array
    {
        return ['latin_name' => $latin, 'rank_abbreviation' => $abbr];
    }

    public function test_ranks_order_is_strictly_increasing_downward(): void
    {
        $keys = ['kingdom', 'phylum', 'class', 'order', 'family', 'genus', 'species'];
        $orders = array_map(fn ($k) => Rank::where('key', $k)->value('order'), $keys);
        $sorted = $orders;
        sort($sorted);
        $this->assertSame($sorted, $orders, 'ranks.order 應由高階層到低階層遞增');
        $this->assertSame(count($orders), count(array_unique($orders)));
    }

    public function test_self_is_not_allowed(): void
    {
        $family = $this->makeName('family');
        $this->assertSame('usage.parentSelf', $this->service->parentError($family, $family));
    }

    public function test_higher_taxa_parent_must_be_higher_rank(): void
    {
        $family = $this->makeName('family');
        $this->assertNull($this->service->parentError($family, $this->makeName('order')));
        $this->assertNull($this->service->parentError($family, null));
        $this->assertSame('usage.parentRankNotHigher', $this->service->parentError($family, $this->makeName('family')));
        $this->assertSame('usage.parentRankNotHigher', $this->service->parentError($family, $this->makeName('genus')));
        $this->assertSame('usage.parentRankNotHigher', $this->service->parentError($this->makeName('genus'), $this->makeName('species')));
    }

    public function test_species_parent_must_be_genus_to_subsection(): void
    {
        $species = $this->makeName('species');
        foreach (ParentTaxonService::SPECIES_PARENT_KEYS as $key) {
            $this->assertNull($this->service->parentError($species, $this->makeName($key)), $key);
        }
        $this->assertSame('usage.speciesParentRank', $this->service->parentError($species, $this->makeName('family')));
        $this->assertSame('usage.speciesParentRank', $this->service->parentError($species, $this->makeName('species')));
        $this->assertSame('usage.speciesParentRank', $this->service->parentError($species, null));
    }

    public function test_infraspecies_parent_must_be_its_species(): void
    {
        $species = $this->makeName('species', ['latin_genus' => 'Aus', 'latin_s1' => 'bus']);
        $sub = $this->makeName('subspecies', [
            'latin_genus' => 'Aus', 'latin_s1' => 'bus', 'species_id' => $species->id,
            'species_layers' => [$this->layer('cus')],
        ]);

        $this->assertNull($this->service->parentError($sub, $species));
        $this->assertSame('usage.infraspeciesParent', $this->service->parentError($sub, $this->makeName('species')));
        $this->assertSame('usage.infraspeciesParent', $this->service->parentError($sub, $this->makeName('genus')));
        $this->assertSame('usage.infraspeciesParent', $this->service->parentError($sub, null));
    }

    public function test_lower_infraspecies_parent_must_be_one_layer_up(): void
    {
        $base = ['latin_genus' => 'Aus', 'latin_s1' => 'bus'];
        $sub = $this->makeName('subspecies', $base + ['species_layers' => [$this->layer('cus')]]);
        $sub->name = 'Aus bus subsp. cus';
        $var = $this->makeName('variety', $base + ['species_layers' => [$this->layer('cus'), $this->layer('dus', 'var.')]]);
        $var->name = 'Aus bus subsp. cus var. dus';
        $form = $this->makeName('form', $base + ['species_layers' => [
            $this->layer('cus'), $this->layer('dus', 'var.'), $this->layer('eus', 'f.'),
        ]]);

        // 2 層：與原本介面相同，比對「屬名 種小名 縮寫 名稱」
        $this->assertNull($this->service->parentError($var, $sub));
        // 3 層：同規則延伸
        $this->assertNull($this->service->parentError($form, $var));

        $otherSub = $this->makeName('subspecies', $base + ['species_layers' => [$this->layer('xus')]]);
        $otherSub->name = 'Aus bus subsp. xus';
        $sameLatinOtherRank = $this->makeName('variety', $base + ['species_layers' => [$this->layer('cus', 'var.')]]);
        $sameLatinOtherRank->name = 'Aus bus var. cus';
        $species = $this->makeName('species', $base);
        $species->name = 'Aus bus';

        $this->assertSame('usage.infraspeciesParentLayer', $this->service->parentError($var, $otherSub));
        $this->assertSame('usage.infraspeciesParentLayer', $this->service->parentError($var, $sameLatinOtherRank));
        $this->assertSame('usage.infraspeciesParentLayer', $this->service->parentError($form, $sub));
        $this->assertSame('usage.infraspeciesParentLayer', $this->service->parentError($var, $species));
        $this->assertSame('usage.infraspeciesParentLayer', $this->service->parentError($var, null));
    }

    public function test_every_error_key_has_message(): void
    {
        foreach (['usage.parentSelf', 'usage.parentRankNotHigher', 'usage.speciesParentRank',
                     'usage.infraspeciesParent', 'usage.infraspeciesParentLayer', 'usage.cultivarParent',
                     'usage.wrongParent'] as $key) {
            $this->assertArrayHasKey($key, ParentTaxonService::PARENT_ERROR_MESSAGES);
        }
    }
}
