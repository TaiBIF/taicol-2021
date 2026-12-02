<?php

namespace App\Http\Services;

use App\Rank;
use App\TaxonName;

/**
 * ICN 屬以下、種以上的階層（subgen. / sect. / subsect.）：
 * 新增學名頁會存「屬」（properties.genus_taxon_name_id）與自己的名稱（properties.latin_name），
 * 匯入與批次新增學名原本把整個學名當成 latin_name、也沒有連到屬，這裡把兩者補齊。
 */
class InfragenericName
{
    public const NOMENCLATURE_ICN = 2;

    // rank key => 學名中的縮寫
    public const RANKS = [
        'subgenus' => 'subgen.',
        'section' => 'sect.',
        'subsection' => 'subsect.',
    ];

    public static function applies($nomenclatureId, ?string $rankKey): bool
    {
        return (int) $nomenclatureId === self::NOMENCLATURE_ICN && isset(self::RANKS[(string) $rankKey]);
    }

    /**
     * @return array{genus_taxon_name_id: int, latin_name: string}
     * @throws \InvalidArgumentException 格式不符或找不到屬時，訊息可直接給使用者看
     */
    public static function resolve($nomenclatureId, string $rankKey, string $name): array
    {
        $abbreviation = self::RANKS[$rankKey];
        $pattern = '/^(\S+)\s+' . preg_quote($abbreviation, '/') . '\s+(\S+)$/u';

        if (!preg_match($pattern, trim($name), $m)) {
            throw new \InvalidArgumentException("{$rankKey} 的學名須為「屬名 {$abbreviation} 名稱」，例如 Acacia {$abbreviation} Aculeiferum");
        }

        [, $genusName, $epithet] = $m;

        $genusRankId = Rank::where('key', Rank::KEY_GENUS)->value('id');
        $genus = TaxonName::where('nomenclature_id', (int) $nomenclatureId)
            ->where('rank_id', $genusRankId)
            ->where('name', $genusName)
            ->orderByDesc('is_publish')
            ->orderBy('id')
            ->first();

        if (!$genus) {
            throw new \InvalidArgumentException("找不到屬 {$genusName}，請先建立屬的學名");
        }

        return [
            'genus_taxon_name_id' => $genus->id,
            'latin_name' => $epithet,
        ];
    }
}
