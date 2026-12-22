<?php


namespace App\Http\Services;


use App\MyNamespaceUsage;
use App\Nomenclature;
use App\Rank;
use App\TaxonName;
use App\Reference;
use App\Exceptions\ImportRowException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use App\Http\Utils\CommonNameArray;

class UsageImportService
{
    private $duplicateRows = []; // 與資料庫比對 unique key 重複
    private $repeatRows = [];    // 檔案內部重複
    private $errorRows = [];
    private $validRows = [];
    private $warningRows = [];

    const UNMATCHED_MSG = '查無此 Taxon';
    private array $unmatchedNames = [];

    // 批次新增學名頁「選擇其他學名」的對應（見 setSelectedNames）
    private array $selectedByKey = [];        // unmatched key => taxon_name_id
    private array $selectedByNameLegacy = []; // 舊資料沒有 key 時：name => taxon_name_id
    private array $selectedByName = [];       // name => taxon_name_id（供 parent 對應；同名對到不同學名時為 null）

    private Worksheet $sheet;
    private int $namespaceId;

    private array $columnMap = [];        // 欄名 => 數字索引（1 起算）
    private array $resolved = [];         // 列號 => 驗證階段解析結果，save 重用
    private int $baseGroup = 0;           // 該 namespace 現有最後一個 group
    private int $groupCursor = 0;
    private int $orderCursor = 0;

    private array $needDefaultParent = []; // 列號 => taxon_name_id（parant_taxon 留空、非標題列）

    private Collection $nomenclatures;    // key: name
    private Collection $rankMap;          // key: key
    private ParentTaxonService $parentService;

    /** @var callable|null  function(string $phase, int $done) */
    public $onProgress = null;

    private function reportProgress(string $phase, int $done): void
    {
        if (is_callable($this->onProgress)) {
            ($this->onProgress)($phase, $done);
        }
    }

    private $statusMapping = [
        'accepted',
        'not-accepted',
        'misapplied',
        'undetermined',
    ];

    private $alienTypeMapping = [
        'native',
        'naturalized',
        'invasive',
        'cultured',
    ];

    private $kingdomMapping = [
        'Plantae',
        'Animalia',
        'Chromista',
    ];

    private $languageMapping = [
        '英文' => 'en-us',
        '繁體中文' => 'zh-tw',
        '日文' => 'jp-jp',
        '簡體中文' => 'zh-cn',
        '德文' => 'de-de',
        '法文' => 'fr-fr',
        '拉丁文' => 'lat',
        '其他' => 'others',
    ];

    private const UNDER_SPECIES_KEYS = [
        'aberration', 'morph', 'stirp', 'race', 'special-form', 'subform', 'form',
        'nothovariety', 'subvariety', 'variety', 'nothosubspecies', 'subspecies',
    ];

    public function __construct(Worksheet $sheet, int $namespaceId)
    {
        $this->sheet = $sheet;
        $this->namespaceId = $namespaceId;
        $this->parentService = app(ParentTaxonService::class);
    }

    /**
     * 設定批次新增學名頁「選擇其他學名」的結果
     * @param array $selectedNames [['key' => ?string, 'name' => string, 'taxon_name_id' => int], ...]
     */
    public function setSelectedNames(array $selectedNames): void
    {
        foreach ($selectedNames as $item) {
            $id = (int) ($item['taxon_name_id'] ?? 0);
            $name = $item['name'] ?? null;
            if (!$id || !$name) {
                continue;
            }
            if (!empty($item['key'])) {
                $this->selectedByKey[$item['key']] = $id;
            } else {
                $this->selectedByNameLegacy[$name] = $id;
            }
            $this->selectedByName[$name] = (array_key_exists($name, $this->selectedByName)
                && $this->selectedByName[$name] !== $id) ? null : $id;
        }
    }

    // ---- 讀取工具：一律用欄名 ----

    private function buildColumnMap(): void
    {
        $highestColumnIndex = Coordinate::columnIndexFromString($this->sheet->getHighestColumn());
        for ($col = 1; $col <= $highestColumnIndex; $col++) {
            $header = $this->sheet->getCellByColumnAndRow($col, 1)->getValue();
            $header = trim((string) $header);
            if ($header !== '') {
                $this->columnMap[$header] = $col;
            }
        }
    }

    /** 依欄名讀取；欄位不存在回 null（交由後續邏輯以空值處理） */
    private function cell(int $row, string $columnName)
    {
        $index = $this->columnMap[$columnName] ?? null;
        if ($index === null) {
            return null;
        }
        return $this->sheet->getCellByColumnAndRow($index, $row)->getValue();
    }

    /**
     * 是否欄位：與介面一致存成 int 或 null；不在允許值內記錯誤
     * 一般欄位 1 / 0 / 留空；is_in_taiwan 另有 2 = 未知（UsageAdditionalInfoForm）
     */
    private function parseFlag(int $row, string $field, $value, array $allowed = ['1', '0']): ?int
    {
        if (!isset($value) || trim((string) $value) === '') {
            return null;
        }
        $v = trim((string) $value);
        if (in_array($v, $allowed, true)) {
            return (int) $v;
        }
        $this->addError($row, $field . ' 只能填 ' . implode('、', $allowed) . ' 或留空');
        return null;
    }

    // ---- 驗證階段（唯讀，逐列收集全部錯誤） ----

    public function validate(): int
    {
        $this->buildColumnMap();

        $this->nomenclatures = Nomenclature::select('id', 'name')->get()->keyBy('name');
        $this->rankMap = Rank::select('id', 'key', 'abbreviation')->get()->keyBy('key');

        $lastGroupUsage = MyNamespaceUsage::where('namespace_id', $this->namespaceId)
            ->orderBy('group', 'desc')
            ->first();
        $this->baseGroup = $lastGroupUsage->group ?? 0;
        $this->groupCursor = $this->baseGroup;
        $this->orderCursor = 0;

        $highest = $this->sheet->getHighestRow();
        $done = 0;
        for ($row = 2; $row <= $highest; $row++) {
            try {
                $this->validateRow($row);
            } catch (ImportRowException $e) {
                // 該列第一個錯誤已記錄，繼續下一列
            }
            $done++;
            if ($done % 100 === 0) {
                $this->reportProgress('validating', $done);
            }
        }
        $this->reportProgress('validating', $done);

        $this->fillDefaultParents();

        return count($this->errorRows);
    }

    /**
     * parant_taxon 留空的列，沿用介面的預設上階層邏輯（ParentTaxonService）一次批次帶入
     */
    private function fillDefaultParents(): void
    {
        if (empty($this->needDefaultParent)) {
            return;
        }
        $parentMap = $this->parentService->resolveMany(array_values($this->needDefaultParent));
        foreach ($this->needDefaultParent as $row => $taxonNameId) {
            if (isset($this->resolved[$row])) {
                $this->resolved[$row]['parent_taxon_name_id'] = $parentMap[(int) $taxonNameId] ?? null;
            }
        }
    }

    private function validateRow(int $row): void
    {
        $nomenclature = $this->cell($row, 'nomenclature');
        $rank = $this->cell($row, 'rank');
        $name = $this->cell($row, 'name');
        $authorsString = $this->cell($row, 'authors');
        $parentTaxonNameString = $this->cell($row, 'parant_taxon');
        $status = $this->cell($row, 'usage_status');
        $commonNamesStrings = $this->cell($row, 'common_name');

        $isInTaiwan = $this->cell($row, 'is_in_taiwan');
        $distributionTw = $this->cell($row, 'distribution_in_tw');
        $isEndemic = $this->cell($row, 'is_endemic');
        $alienType = $this->cell($row, 'alien_type');
        $isFossil = $this->cell($row, 'is_fossil');
        $isTerrestrial = $this->cell($row, 'is_terrestrial');
        $isFreshwater = $this->cell($row, 'is_freshwater');
        $isBrackish = $this->cell($row, 'is_brackish');
        $isMarine = $this->cell($row, 'is_marine');
        $alienStatusNote = $this->cell($row, 'alien_status_note');
        $isNewRecord = $this->cell($row, 'is_new_record');
        $note = $this->cell($row, 'note');

        $isIndent = (bool) $this->cell($row, 'is_indent');
        $isTitle = (bool) $this->cell($row, 'is_title');

        // 是否欄位統一轉 int|null，非允許值記錯誤（is_in_taiwan 另允許 2 = 未知）
        $isInTaiwan = $this->parseFlag($row, 'is_in_taiwan', $isInTaiwan, ['1', '0', '2']);
        $isEndemic = $this->parseFlag($row, 'is_endemic', $isEndemic);
        $isFossil = $this->parseFlag($row, 'is_fossil', $isFossil);
        $isTerrestrial = $this->parseFlag($row, 'is_terrestrial', $isTerrestrial);
        $isFreshwater = $this->parseFlag($row, 'is_freshwater', $isFreshwater);
        $isBrackish = $this->parseFlag($row, 'is_brackish', $isBrackish);
        $isMarine = $this->parseFlag($row, 'is_marine', $isMarine);
        $isNewRecord = $this->parseFlag($row, 'is_new_record', $isNewRecord);

        // 與介面一致：accepted 必填 is_in_taiwan（標題列不存 properties，不檢查）
        if (!$isTitle && $status === 'accepted' && $isInTaiwan === null && !$this->hasFieldError($row, 'is_in_taiwan')) {
            $this->addError($row, 'is_in_taiwan 未填寫（地位為 accepted 時必填）');
        }

        // --- 基本欄位檢查 ---
        if (!$nomenclature) {
            $this->addError($row, 'nomenclature 未填寫');
        }
        if (!$rank) {
            $this->addError($row, 'rank 未填寫');
        }
        if (!$name) {
            $this->addError($row, 'name 未填寫');
        }
        if ($status && !in_array($status, $this->statusMapping)) {
            $this->addError($row, 'usage_status 錯誤');
        }
        if ($alienType && !in_array($alienType, $this->alienTypeMapping)) {
            $this->addError($row, 'alien_type 錯誤');
        }
        $commonNameFormatMatch = !!preg_match('/(.*)\((.*),(.*)\)/', (string) $commonNamesStrings, $cnMatch);
        if ($commonNamesStrings && !$commonNameFormatMatch) {
            $this->addError($row, 'common_name 錯誤');
        }
        if ($commonNamesStrings && $commonNameFormatMatch && !isset($this->languageMapping[$cnMatch[2]])) {
            $this->addError($row, 'common_name language 錯誤');
        }

        // --- usage_references ---
        $perUsages = [];
        $usageReferences = $this->cell($row, 'usage_references');
        if (isset($usageReferences)) {
            foreach (explode('|', $usageReferences) as $usageReference) {
                $usageReference = array_map('trim', str_getcsv($usageReference));

                if (count($usageReference) == 4) {
                    if (ctype_digit($usageReference[0]) && Reference::where('id', (int) $usageReference[0])->exists()) {
                        $now_usage = [];
                        // str_getcsv 切出來都是字串，與介面一致存成 int
                        $now_usage['reference_id'] = (int) $usageReference[0];

                        if ($usageReference[1] !== '') {
                            $now_usage['show_page'] = $usageReference[1];
                        }
                        if ($usageReference[2] !== '') {
                            $now_usage['figure'] = $usageReference[2];
                        }
                        if ($usageReference[3] === 'true') {
                            $now_usage['pro_parte'] = true;
                            $now_usage['pro_parte_type'] = 'pro parte';
                        }

                        $perUsages[] = $now_usage;
                    } else {
                        $this->addError($row, 'usage_references提供之文獻ID查無文獻');
                    }
                }
            }
        }

        // --- indications ---
        $indications = $this->cell($row, 'indications');
        if (isset($indications)) {
            $indications = explode('|', $indications);
            $validIndications = json_decode(file_get_contents(resource_path('json/indications.json')), true);
            $validIndications = collect($validIndications)->pluck('abbreviation')->all();
            $checkedIndications = array_values(array_intersect($indications, $validIndications));
            $absent = array_values(array_diff($indications, $validIndications));

            if (count($absent) > 0) {
                $this->addError($row, '不合法的標註: ' . implode(',', $absent));
            }
        } else {
            $checkedIndications = [];
        }

        // --- additional_fields ---
        $additionalFields = [];
        foreach (['description', 'diagnosis', 'distribution', 'etymology', 'habitat', 'substrata', 'measurements', 'coloration', 'other_examined_material'] as $add) {
            $val = $this->cell($row, $add);
            if (isset($val)) {
                $fieldName = $add === 'other_examined_material' ? 'otherExaminedMaterial' : $add;
                $additionalFields[] = [
                    'field_value' => (string) $val,
                    'field_name' => $fieldName,
                ];
            }
        }

        // --- custom_fields ---
        $customFields = [];
        foreach (['custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'custom_field5'] as $cus) {
            $val = $this->cell($row, $cus);
            if (isset($val)) {
                $parts = explode(':', $val, 2);
                $firstPart = $parts[0];
                $secondPart = $parts[1] ?? '';

                if (isset($firstPart) && isset($secondPart)) {
                    $customFields[] = [
                        'field_name_en' => $firstPart,
                        'field_value' => $secondPart,
                    ];
                } else {
                    $this->addError($row, '不正確的' . $cus . '格式');
                }
            }
        }

        // --- 第一筆限制 ---
        if ($row === 2 && ($isIndent === true || $status === 'not-accepted') && $this->baseGroup === 0) {
            $this->addError($row, '第一筆不能是無效名或縮排');
        }

        // --- nomenclature / rank 對照（供解析 taxon 使用，兼作防呆）---
        $nomenclatureId = ($nomenclature && isset($this->nomenclatures[$nomenclature]))
            ? $this->nomenclatures[$nomenclature]->id : null;
        $rankId = ($rank && isset($this->rankMap[$rank]))
            ? $this->rankMap[$rank]->id : null;

        if ($nomenclature && $nomenclatureId === null) {
            $this->addError($row, 'nomenclature 查無對應命名法');
        }
        if ($rank && $rankId === null) {
            $this->addError($row, 'rank 查無對應階層');
        }

        // --- 解析 taxon name ---
        $taxonName = null;
        $selectedKey = ($nomenclatureId ?? '') . '.' . ($rank ?? '') . '.' . $name;
        $selectedId = $name
            ? ($this->selectedByKey[$selectedKey] ?? $this->selectedByNameLegacy[$name] ?? null)
            : null;

        if ($selectedId) {
            // 使用者在批次新增學名頁選擇了其他學名
            $taxonName = TaxonName::find($selectedId);
            if (!$taxonName) {
                $this->addError($row, '選擇的其他學名不存在');
            }
        } else if ($name) {
            $taxonNames = TaxonName::query()->where('name', $name)->get();

            if ($taxonNames->count() > 1 && $nomenclatureId !== null && $rankId !== null) {
                $taxonNamesQuery = TaxonName::query()
                    ->where('nomenclature_id', $nomenclatureId)
                    ->where('rank_id', $rankId)
                    ->where('name', $name);

                if ($authorsString) {
                    $taxonNamesQuery->where('formatted_authors', $authorsString);
                }

                $taxonNames = $taxonNamesQuery->get();
            }

            if ($taxonNames->count() > 1) {
                $this->addError($row, '此 Taxon 有同名，請提供作者名輔助');
            } else if ($taxonNames->count() === 1) {
                $taxonName = $taxonNames->first();
            } else {
                $this->addError($row, self::UNMATCHED_MSG);
                if ($rank === 'hybrid-formula') {
                    // 雜交組合需要指定雜交親本，不提供批次新增 → 不收集，維持在錯誤檔
                    $this->addError($row, '雜交組合無法使用批次新增學名');
                } else if (!$this->collectUnmatched($nomenclatureId, $rank, $name, $authorsString)) {
                    $this->addError($row, '種下下無法使用批次新增學名');
                }
            }
        }

        // --- group / order 遞增 ---
        if (!$isIndent) {
            $this->groupCursor++;
            $this->orderCursor = 0;
        } else {
            $this->orderCursor++;
        }

        // --- 解析 parent taxon ---
        $parentTaxonName = null;
        if ($parentTaxonNameString) {
            $parentTaxonNames = TaxonName::query()->where('name', $parentTaxonNameString)->get();

            if ($parentTaxonNames->count() > 1) {
                if ($nomenclatureId !== null) {
                    $parentTaxonName = TaxonName::query()
                        ->where('nomenclature_id', $nomenclatureId)
                        ->where('name', $parentTaxonNameString)
                        ->first();
                }
                // nomenclatureId 為 null 時無法消歧義，parentTaxonName 維持 null
            } else if ($parentTaxonNames->count() === 1) {
                $parentTaxonName = $parentTaxonNames->first();
            } else if (!empty($this->selectedByName[$parentTaxonNameString])) {
                // parent 是批次新增學名頁中改選其他學名的名字
                $parentTaxonName = TaxonName::find($this->selectedByName[$parentTaxonNameString]);
                if (!$parentTaxonName) {
                    $this->addError($row, '查無此 Parent Taxon');
                }
            } else {
                $this->addError($row, '查無此 Parent Taxon');
            }

            // 上階層限制（與介面相同）；留空自動帶入的不檢查，標題列不存上階層也不檢查
            if ($taxonName && $parentTaxonName && !$isTitle) {
                $parentError = $this->parentService->parentError($taxonName, $parentTaxonName);
                if ($parentError) {
                    $this->addError($row, 'parant_taxon：' . (ParentTaxonService::PARENT_ERROR_MESSAGES[$parentError] ?? $parentError));
                }
            }
        }

        // --- common_names ---
        $commonName = [];
        if (isset($commonNamesStrings)) {
            foreach (explode('|', $commonNamesStrings) as $commonNamesString) {
                $isMatch = preg_match('/(.*)\((.*),(.*)\)/', $commonNamesString, $matches);

                $cName = $matches[1] ?? '';
                foreach (array_keys(CommonNameArray::get()) as $cc_key) {
                    $cName = str_replace($cc_key, CommonNameArray::get()[$cc_key], $cName);
                }

                // 僅在格式與語言皆合法時才建立，避免 undefined index
                if ($isMatch && isset($this->languageMapping[$matches[2]])) {
                    $commonName[] = [
                        'area' => $matches[3] ?? '',
                        'name' => trim(str_replace("\x00", "", $cName)),
                        'language' => $this->languageMapping[$matches[2]],
                    ];
                }
            }
        }

        // --- properties ---
        $properties = [
            'is_fossil' => $isFossil,
            'is_marine' => $isMarine,
            'is_brackish' => $isBrackish,
            'common_names' => !isset($commonName) ? null : ($commonName),
            'note' => !isset($note) ? null : $note,
            'is_in_taiwan' => $isInTaiwan,
            'is_freshwater' => $isFreshwater,
            'is_terrestrial' => $isTerrestrial,
            'additional_fields' => $additionalFields,
            'custom_fields' => $customFields,
            'indications' => $checkedIndications,
        ];

        if ($isInTaiwan === 1) {
            $properties['is_endemic'] = $isEndemic;
            $properties['distribution_in_tw'] = isset($distributionTw) ? (string) $distributionTw : null;
            $properties['is_new_record'] = $isNewRecord;
            $properties['alien_type'] = $alienType;
            $properties['alien_status_note'] = $alienStatusNote;
        }

        // --- 僅在該列無任何錯誤時才快取，save 階段重用 ---
        if (!$this->hasRowError($row)) {
            if (!$parentTaxonNameString && !$isTitle) {
                $this->needDefaultParent[$row] = $taxonName->id;
            }
            $this->resolved[$row] = [
                'taxon_name_id' => $taxonName->id,
                'parent_taxon_name_id' => $parentTaxonName->id ?? null,
                'status' => $status,
                'properties' => $properties,
                'per_usages' => $perUsages,
                'group' => $this->groupCursor,
                'order' => $this->orderCursor,
                'is_title' => $isTitle,
                'is_indent' => $isIndent,
            ];
        }
    }
    // ---- 寫入階段（分批 commit，重用 validate 解析結果）----

    public function save(): int
    {
        $highest = $this->sheet->getHighestRow();
        $batchSize = 200;
        $count = 0;

        for ($start = 2; $start <= $highest; $start += $batchSize) {
            $end = min($start + $batchSize - 1, $highest);

            DB::beginTransaction();
            try {
                for ($row = $start; $row <= $end; $row++) {
                    if (!isset($this->resolved[$row])) {
                        continue;
                    }
                    $this->saveUsage($this->resolved[$row]);
                    $count++;
                }
                DB::commit();
            } catch (\Throwable $e) { // TypeError 等 Error 也要 rollback，否則交易沒關、worker 後續工作都讀不到新資料
                DB::rollBack();
                throw new \Exception($e->getMessage());
            }

            // commit 後回報，輪詢連線讀得到
            $this->reportProgress('saving', $count);
        }

        return $count;
    }

    private function saveUsage(array $r): void
    {
        $usage = new MyNamespaceUsage();
        $usage->namespace_id = $this->namespaceId;
        $usage->taxon_name_id = $r['taxon_name_id'];

        if ($r['is_title']) {
            $usage->parent_taxon_name_id = null;
            $usage->status = '';
            $usage->properties = [];
        } else {
            $usage->parent_taxon_name_id = $r['parent_taxon_name_id'];
            $usage->status = $r['status'];
            $usage->properties = $r['properties'];
        }

        $usage->name_remark = '';
        $usage->custom_name_remark = '';
        $usage->is_indent = $r['is_indent'];
        $usage->is_title = $r['is_title'];
        $usage->order = $r['order'];
        $usage->group = $r['group'];
        $usage->type_specimens = [];
        $usage->per_usages = $r['per_usages'];
        $usage->save();
    }

    public function totalRows(): int
    {
        return max(0, $this->sheet->getHighestRow() - 1);
    }

    private function addError(int $row, string $message): void
    {
        $key = $row - 1;
        if (!isset($this->errorRows[$key])) {
            $this->errorRows[$key] = ['messages' => []];
        }
        $this->errorRows[$key]['messages'][] = $message;
        // 保留舊有 message 欄位（合併所有訊息），維持前端相容
        $this->errorRows[$key]['message'] = implode('；', $this->errorRows[$key]['messages']);
    }

    private function hasFieldError(int $row, string $field): bool
    {
        foreach ($this->errorRows[$row - 1]['messages'] ?? [] as $message) {
            if (strpos($message, $field) === 0) {
                return true;
            }
        }
        return false;
    }

    private function hasRowError(int $row): bool
    {
        return isset($this->errorRows[$row - 1]);
    }

    private function collectUnmatched(?int $nomenclatureId, ?string $rankKey, string $name, ?string $authors): bool
    {
        // 種下下（名字含兩個以上「.」）不提供批次新增 → 不收集，維持在錯誤檔
        if (substr_count($name, '.') >= 2) {
            return false;
        }

        $key = ($nomenclatureId ?? '') . '.' . ($rankKey ?? '') . '.' . $name;
        if (isset($this->unmatchedNames[$key])) {
            return true;
        }

        $parsed = $this->parseScientificName($name, $rankKey);

        $this->unmatchedNames[$key] = [
            'key'              => $key,            // 「選擇其他學名」回傳時用來對回 Excel 列
            'nomenclature'     => $nomenclatureId, // 頁面用 id 對照
            'kingdom'          => null,
            'rank'             => $rankKey,        // 頁面用 key 對照
            'latinName'        => $name,
            'latinGenus'       => $parsed['latin_genus'],
            'latinS1'          => $parsed['latin_s1'],
            's2Rank'           => $parsed['s2_rank'],
            'latinS2'          => $parsed['latin_s2'],
            'formattedAuthors' => $authors ?: null,
            'originalName'     => $name,
            'isHybrid'         => $parsed['is_hybrid'],
        ];

        return true;
    }

    /**
     * 依 name 與 rank 拆解批次新增頁欄位。
     * 回傳 latin_genus / latin_s1 / s2_rank(縮寫) / latin_s2 / is_hybrid。
     * 僅處理「種」與「種下」；其餘階層回傳空值（沿用讓使用者自填的行為）。
     */
    private function parseScientificName(string $name, ?string $rankKey): array
    {
        $result = [
            'latin_genus' => null,
            'latin_s1'    => null,
            's2_rank'     => null,
            'latin_s2'    => null,
            'is_hybrid'   => false,
        ];

        // 前處理：僅辨認 × 符號（不管字母 x），去除後再拆解
        if (mb_strpos($name, '×') !== false) {
            $result['is_hybrid'] = true;
        }
        $clean = trim(preg_replace('/\s+/', ' ', str_replace('×', ' ', $name)));

        $isSpecies      = ($rankKey === Rank::KEY_SPECIES);
        $isUnderSpecies = in_array($rankKey, self::UNDER_SPECIES_KEYS, true);

        if (!$isSpecies && !$isUnderSpecies) {
            return $result; // 屬以上不拆
        }

        // 種下階層縮寫一律由 rank 帶（ICZN 的 subsp. 於 name 省略，仍以此補上）
        if ($isUnderSpecies) {
            $result['s2_rank'] = $this->rankMap[$rankKey]->abbreviation ?? null;
        }

        $rightParenPos = mb_strpos($clean, ')');
        if ($rightParenPos !== false) {
            // 有括號：latin_genus 取到右括號（含），例如 "Agathidium (Agathidium)"
            $result['latin_genus'] = trim(mb_substr($clean, 0, $rightParenPos + 1));
            $rest   = trim(mb_substr($clean, $rightParenPos + 1));
            $tokens = $rest === '' ? [] : preg_split('/\s+/', $rest);
        } else {
            $tokens = preg_split('/\s+/', $clean);
            $result['latin_genus'] = $tokens[0] ?? null;
            $tokens = array_slice($tokens, 1); // 去掉屬名
        }

        if ($isSpecies) {
            $result['latin_s1'] = $tokens ? end($tokens) : null;            // 最後一段
        } else {
            $result['latin_s1'] = $tokens[0] ?? null;                       // 第一段
            $result['latin_s2'] = count($tokens) > 1 ? end($tokens) : null; // 最後一段（中間縮寫略過）
        }

        return $result;
    }

    public function getUnmatchedNames(): array
    {
        return array_values($this->unmatchedNames);
    }

    public function hasUnmatchedNames(): bool
    {
        return !empty($this->unmatchedNames);
    }

    public function getErrorRows()
    {
        return [
            'repeat_rows' => $this->repeatRows,
            'duplicate_rows' => $this->duplicateRows,
            'error_rows' => $this->errorRows,
            'warning_rows' => $this->warningRows,
            'valid_rows' => $this->validRows,
        ];
    }
}