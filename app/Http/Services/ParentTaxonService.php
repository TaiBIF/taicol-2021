<?php

namespace App\Http\Services;

use App\Rank;
use App\TaxonName;
use Illuminate\Support\Facades\DB;

class ParentTaxonService
{
    // 種的上階層只能是屬～屬的亞階層
    const SPECIES_PARENT_KEYS = ['genus', 'subgenus', 'section', 'subsection'];

    // 種下階層（種下、種下下… 用 properties.species_layers 的層數區分）
    const UNDER_SPECIES_KEYS = [
        'aberration', 'morph', 'stirp', 'race', 'special-form', 'subform', 'form',
        'nothovariety', 'subvariety', 'variety', 'nothosubspecies', 'subspecies',
    ];

    // parentError() 回傳的錯誤 key → 中文（Excel 匯入錯誤檔用；介面用前端 validation.js 的翻譯）
    const PARENT_ERROR_MESSAGES = [
        'usage.wrongParent' => '請選擇正確上階層',
        'usage.parentSelf' => '上階層不能為自己',
        'usage.parentRankNotHigher' => '上階層的階層必須高於本身',
        'usage.speciesParentRank' => '種的上階層只能是屬、亞屬、節或亞節',
        'usage.infraspeciesParent' => '種下的上階層必須是所屬的種',
        'usage.infraspeciesParentLayer' => '種下下的上階層必須是上一層的種下',
        'usage.cultivarParent' => '品種群／品種的上階層必須是前綴分類群（品種也可為相同前綴的品種群）',
    ];

    /** @var \Illuminate\Support\Collection|null rank id => Rank（同一個 request / Job 只查一次） */
    private $ranksById = null;

    private function rankOf(?TaxonName $taxonName): ?Rank
    {
        if (!$taxonName || !$taxonName->rank_id) {
            return null;
        }
        if ($this->ranksById === null) {
            $this->ranksById = Rank::select('id', 'key', 'order')->get()->keyBy('id');
        }
        return $this->ranksById[$taxonName->rank_id] ?? null;
    }

    /**
     * 上階層是否合理；合理回 null，否則回錯誤 key（見 PARENT_ERROR_MESSAGES）
     * 介面單筆儲存與 Excel 匯入共用。$parent 為 null 表示未設定上階層。
     */
    public function parentError(TaxonName $taxonName, ?TaxonName $parent): ?string
    {
        $rank = $this->rankOf($taxonName);
        if (!$rank) {
            return 'usage.wrongParent';
        }

        if ($parent && (int) $parent->id === (int) $taxonName->id) {
            return 'usage.parentSelf';
        }

        // 栽培植物（品種群 / 品種）
        if (Rank::isCultivarKey($rank->key)) {
            return $this->isValidCultivarParent($taxonName, $parent->id ?? null) ? null : 'usage.cultivarParent';
        }

        $properties = $taxonName->properties ?? [];
        $layers = $properties['species_layers'] ?? [];

        // 種：上階層必填，只能是屬～亞節
        if ($rank->key === Rank::KEY_SPECIES) {
            $parentRank = $this->rankOf($parent);
            return ($parentRank && in_array($parentRank->key, self::SPECIES_PARENT_KEYS, true))
                ? null : 'usage.speciesParentRank';
        }

        // 種下：上階層必須是所屬的種（properties.species_id）
        if (in_array($rank->key, self::UNDER_SPECIES_KEYS, true) && count($layers) === 1) {
            $speciesId = (int) ($properties['species_id'] ?? 0);
            if (!$speciesId && !$parent) {
                return null; // 舊資料沒有 species_id 且未設上階層：沿用原本介面的行為，不擋
            }
            return ($parent && $speciesId === (int) $parent->id) ? null : 'usage.infraspeciesParent';
        }

        // 種下下（含以下）：上階層必須是少最後一層的那個種下
        if (in_array($rank->key, self::UNDER_SPECIES_KEYS, true) && count($layers) >= 2) {
            return $this->isUpperLayer($taxonName, $parent) ? null : 'usage.infraspeciesParentLayer';
        }

        // 其他（屬以上等）：有設定時，上階層的階層要比本身高（ranks.order 小的較高）
        if ($parent) {
            $parentRank = $this->rankOf($parent);
            if (!$parentRank || ($parentRank->order !== null && $rank->order !== null
                    && (int) $parentRank->order >= (int) $rank->order)) {
                return 'usage.parentRankNotHigher';
            }
        }

        return null;
    }

    /** $parent 的屬名、種小名相同，且 species_layers 等於 $taxonName 去掉最後一層 */
    private function isUpperLayer(TaxonName $taxonName, ?TaxonName $parent): bool
    {
        if (!$parent) {
            return false;
        }
        $p = $taxonName->properties ?? [];
        $pp = $parent->properties ?? [];
        $layers = $p['species_layers'] ?? [];
        $parentLayers = $pp['species_layers'] ?? [];

        if (($pp['latin_genus'] ?? null) !== ($p['latin_genus'] ?? null)
            || ($pp['latin_s1'] ?? null) !== ($p['latin_s1'] ?? null)
            || count($parentLayers) !== count($layers) - 1) {
            return false;
        }
        foreach ($parentLayers as $i => $layer) {
            if (($layer['latin_name'] ?? null) !== ($layers[$i]['latin_name'] ?? null)) {
                return false;
            }
        }
        return true;
    }

    /**
     * 栽培植物（品種群 / 品種）的上階層限制
     * - 品種群：cv_taxon_name_id
     * - 品種：cv_taxon_name_id，或相同 cv_taxon_name_id 的品種群
     * 未填上階層則不檢查
     */
    public function isValidCultivarParent(TaxonName $taxonName, $parentTaxonNameId): bool
    {
        if (!$parentTaxonNameId) {
            return true;
        }

        $cvTaxonNameId = (int) ($taxonName->properties['cv_taxon_name_id'] ?? 0);

        if ((int) $parentTaxonNameId === $cvTaxonNameId) {
            return true;
        }

        if ($taxonName->rank && $taxonName->rank->key === Rank::KEY_CULTIVAR) {
            $parent = TaxonName::with('rank')->find($parentTaxonNameId);

            return $parent
                && $parent->rank
                && $parent->rank->key === Rank::KEY_CULTIVAR_GROUP
                && (int) ($parent->properties['cv_taxon_name_id'] ?? 0) === $cvTaxonNameId;
        }

        return false;
    }

    /**
     * 解析單一 taxon_name 的 parent
     */
    public function resolveOne(int $taxonNameId, ?int $userProvided = null): ?int
    {
        if ($userProvided) {
            return $userProvided;
        }

        $parent = $this->findFromReferenceUsages([$taxonNameId])[$taxonNameId] ?? null;
        if ($parent) {
            return $parent;
        }

        $nowName = TaxonName::find($taxonNameId);
        if (!$nowName || $nowName->nomenclature_id == 4) {
            return null;
        }

        return $this->fallbackByProperties($nowName);
    }

    /**
     * 批次解析多個 taxon_name 的 parent
     *
     * @param array $taxonNameIds
     * @param array $userProvidedMap [taxonNameId => parentId] 使用者已指定的對應
     * @return array [taxonNameId => parentId|null]
     */
    public function resolveMany(array $taxonNameIds, array $userProvidedMap = []): array
    {
        $taxonNameIds = array_values(array_unique(array_map('intval', $taxonNameIds)));
        $result = [];
        $needResolve = [];

        foreach ($taxonNameIds as $id) {
            if (!empty($userProvidedMap[$id])) {
                $result[$id] = $userProvidedMap[$id];
            } else {
                $needResolve[] = $id;
            }
        }

        if (empty($needResolve)) {
            return $result;
        }

        // 第一步：從 reference_usages 排序撈
        $fromUsages = $this->findFromReferenceUsages($needResolve);
        $stillNeedFallback = [];
        foreach ($needResolve as $id) {
            if (!empty($fromUsages[$id])) {
                $result[$id] = $fromUsages[$id];
            } else {
                $stillNeedFallback[] = $id;
            }
        }

        // 第二步：剩下的用 properties fallback
        if (!empty($stillNeedFallback)) {
            $fallback = $this->fallbackByPropertiesBatch($stillNeedFallback);
            foreach ($stillNeedFallback as $id) {
                $result[$id] = $fallback[$id] ?? null;
            }
        }

        return $result;
    }

    /**
     * 從 reference_usages 撈各 taxon 的最佳 parent（一次撈多筆）
     */
    private function findFromReferenceUsages(array $taxonNameIds): array
    {
        if (empty($taxonNameIds)) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($taxonNameIds), '?'));

        $sql = "
            SELECT taxon_name_id, parent_taxon_name_id FROM (
                SELECT
                    ru.taxon_name_id,
                    ru.parent_taxon_name_id,
                    ROW_NUMBER() OVER (
                        PARTITION BY ru.taxon_name_id
                        ORDER BY
                            CASE r.type WHEN 6 THEN 1 WHEN 1 THEN 2 WHEN 2 THEN 2 WHEN 3 THEN 2 WHEN 5 THEN 3 WHEN 4 THEN 4 ELSE 5 END ASC,
                            r.publish_year DESC,
                            CASE ru.status WHEN 'accepted' THEN 1 WHEN 'not-accepted' THEN 2 WHEN 'misapplied' THEN 3 ELSE 4 END ASC
                    ) AS rn
                FROM reference_usages ru
                JOIN `references` r ON ru.reference_id = r.id
                WHERE ru.taxon_name_id IN ($placeholders)
            ) t
            WHERE rn = 1
        ";

        $rows = DB::select($sql, $taxonNameIds);
        $map = [];
        foreach ($rows as $row) {
            if (!empty($row->parent_taxon_name_id)) {
                $map[(int) $row->taxon_name_id] = (int) $row->parent_taxon_name_id;
            }
        }
        return $map;
    }

    /**
     * 單筆 fallback：靠 properties 找
     */
    private function fallbackByProperties(TaxonName $nowName): ?int
    {
        // 栽培植物（品種群 / 品種）：預設為前綴分類群
        if (!empty($nowName->properties['cv_taxon_name_id'])) {
            return (int) $nowName->properties['cv_taxon_name_id'];
        }

        $nomenclatureId = $nowName->nomenclature_id;
        $speciesLayer = $nowName->properties['species_layers'] ?? [];

        if (count($speciesLayer) == 1) {
            return $nowName->properties['species_id'] ?? null;
        }

        $parentNameString = $this->buildParentNameString($nowName, $speciesLayer);
        if (!$parentNameString) {
            return null;
        }

        // limit(2) 是為了區分「唯一」和「多筆同名」
        $candidates = TaxonName::where('name', $parentNameString)
            ->where('nomenclature_id', $nomenclatureId)
            ->limit(2)
            ->pluck('id');

        return $candidates->count() === 1 ? (int) $candidates->first() : null;
    }

    /**
     * 批次 fallback：靠 properties 找
     */
    private function fallbackByPropertiesBatch(array $taxonNameIds): array
    {
        $names = TaxonName::whereIn('id', $taxonNameIds)->get()->keyBy('id');

        $result = [];
        $nameLookupNeeded = [];           // [taxonNameId => ['name'=>..., 'nomenclature_id'=>...]]
        $pendingByNomenclature = [];      // [nomenclatureId => [names]]

        foreach ($taxonNameIds as $id) {
            $nowName = $names[$id] ?? null;
            if (!$nowName || $nowName->nomenclature_id == 4) {
                $result[$id] = null;
                continue;
            }

            // 栽培植物（品種群 / 品種）：預設為前綴分類群
            if (!empty($nowName->properties['cv_taxon_name_id'])) {
                $result[$id] = (int) $nowName->properties['cv_taxon_name_id'];
                continue;
            }

            $speciesLayer = $nowName->properties['species_layers'] ?? [];

            if (count($speciesLayer) == 1) {
                $result[$id] = $nowName->properties['species_id'] ?? null;
                continue;
            }

            $parentNameString = $this->buildParentNameString($nowName, $speciesLayer);
            if ($parentNameString) {
                $nameLookupNeeded[$id] = [
                    'name' => $parentNameString,
                    'nomenclature_id' => $nowName->nomenclature_id,
                ];
                $pendingByNomenclature[$nowName->nomenclature_id][] = $parentNameString;
            } else {
                $result[$id] = null;
            }
        }

        // 批次撈名稱比對結果，順便 group 起來判斷重複
        $nameMap = []; // ["nomenclature|name" => ['count'=>n, 'id'=>x]]
        foreach ($pendingByNomenclature as $nomenclatureId => $namesList) {
            $rows = DB::table('taxon_names')
                ->select('name', DB::raw('COUNT(*) as cnt'), DB::raw('MIN(id) as id'))
                ->whereIn('name', array_values(array_unique($namesList)))
                ->where('nomenclature_id', $nomenclatureId)
                ->groupBy('name')
                ->get();

            foreach ($rows as $row) {
                $nameMap[$nomenclatureId . '|' . $row->name] = [
                    'count' => (int) $row->cnt,
                    'id' => (int) $row->id,
                ];
            }
        }

        // 只有 count == 1 才採用
        foreach ($nameLookupNeeded as $id => $info) {
            $key = $info['nomenclature_id'] . '|' . $info['name'];
            $hit = $nameMap[$key] ?? null;
            $result[$id] = ($hit && $hit['count'] === 1) ? $hit['id'] : null;
        }

        return $result;
    }

    /**
     * 組出種下下 / 種的 parent 名稱字串
     */
    private function buildParentNameString(TaxonName $nowName, array $speciesLayer): ?string
    {
        if (count($speciesLayer) == 2) {
            return $nowName->properties['latin_genus'] . ' ' . $nowName->properties['latin_s1']
                . ' ' . $speciesLayer[0]['rank_abbreviation'] . ' ' . $speciesLayer[0]['latin_name'];
        }
        if ($nowName->rank_id == 34) {
            return $nowName->properties['latin_genus'];
        }
        return null;
    }
}