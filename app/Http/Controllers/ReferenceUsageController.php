<?php

namespace App\Http\Controllers;

use App\Http\Services\TaicolApiService;
use App\Http\Services\UpdateServiceClient;
use App\ImportUsageLog;
use App\Http\Resources\PersonCollection;
use App\Http\Resources\TaxonNameCollection;
use App\Http\Resources\UsageCollection;
use App\Http\Resources\TmpUsageCollection;
use App\Http\Resources\TaxonNameSimpleSubResource;
use App\Http\Resources\ReferenceCollection;
use App\Http\Utils\CommonNameArray;
use App\Http\Services\ParentTaxonService;
use App\Person;
use App\Rank;
use App\Reference;
use App\ReferenceUsage;
use App\TmpNamespaceUsage;
use App\TaxonName;
use App\Country;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;

class ReferenceUsageController extends Controller
{

    public function __construct(
        private ParentTaxonService $parentService,
    ) {}

    public function index(Request $request, $id)
    {
        $reference = Reference::find($id);

        if (!$reference) {
            return response()->json([], 401);
        }


        $offset = $request->get('offset', 0);
        $length = 100;

        $groupArray = ReferenceUsage::where('reference_id', $id)
                                    ->distinct('group')->pluck('group')->toArray();
        sort($groupArray);
        $groupCount = count($groupArray);
        $groupArray = array_slice($groupArray, $offset, $length);

        $usages = ReferenceUsage::where('reference_id', $id)->whereIn('group', $groupArray)->orderBy('group')->orderBy('order')->get();


        return response([
            'type' => $reference->type,
            'usages' => UsageCollection::collection($usages),
            'group_count'=> $groupCount
        ]);
    }

    public function show($referenceId, $usageId)
    {
        $usage = ReferenceUsage::with([
            'parent',
            'taxonName.nomenclature',
            'taxonName.rank',
            'taxonName.authors',
            'taxonName.exAuthors',
            'taxonName.reference.authors',
            'taxonName.originalTaxonName',
            'taxonName.originalTaxonName.authors',
            'taxonName.originalTaxonName.exAuthors',
            'reference'
        ])
            ->where('reference_id', $referenceId)
            ->where('id', $usageId)
            ->first();

        $accepted = ReferenceUsage::with([
            'parent',
            'taxonName.nomenclature',
            'taxonName.rank',
            'taxonName.authors',
            'taxonName.exAuthors',
            'taxonName.reference.authors',
            'taxonName.originalTaxonName',
            'taxonName.originalTaxonName.authors',
            'taxonName.originalTaxonName.exAuthors',
            'reference'
        ])
            ->where('reference_id', $referenceId)
            ->where('is_indent', false)
            ->where('group', $usage->group)
            ->where('id', '!=', $usage->id)
            ->first();

        $typeName = $typeName = ($usage->properties['type_name'] ?? '') ? TaxonNameCollection::collection([
            TaxonName::with([
                'authors',
                'exAuthors',
                'reference',
                'nomenclature',
                'originalTaxonName.authors',
                'originalTaxonName.exauthors'
            ])->find((int) $usage->properties['type_name'])
        ])[0] : null;

        return response([
            'id' => $usage->id,
            'reference' => $usage->reference,
            'taxon_name' => TaxonNameCollection::collection([$usage->taxonName])[0],
            'parent_taxon_name' => $usage->parent ? TaxonNameCollection::collection([$usage->parent])[0] : null,
            'status' => $usage->status,
            'properties' => $usage->properties,
            'type_name' => $typeName,
            'group' => $usage->group,
            'per_usages' => collect($usage->per_usages)->map(function ($r) {
                $r['target'] = isset($r['reference_id']) ? Reference::with('authors')->find($r['reference_id']) : null;
                return $r;
            }),
            'type_specimens' => collect($usage->type_specimens)->map(function ($t) {
                    $t['collectors'] = PersonCollection::collection(Person::whereIn('id', $t['collector_ids'] ?? [])->get());
                    $t['country'] = isset($t['country_id']) ? Country::find($t['country_id']) : null;
                    $t['lecto_designated_reference'] = isset($t['lecto_designated_reference_id']) ? ReferenceCollection::collection([Reference::find($t['lecto_designated_reference_id'])])->first() : null;
                    return $t;
                }) ?? [],
            'name_remark' => $usage->name_remark,
            'custom_name_remark' => $usage->custom_name_remark,
            // 'accepted_usage' => $acceptedUsage,
            'accepted_usage' => $accepted ? new TaxonNameSimpleSubResource($accepted->taxonName) : null,
        ]);
    }

    public function update(Request $request, $id, $usageId)
    {
        // usage 必須屬於此文獻
        $originUsage = ReferenceUsage::where('reference_id', $id)->find($usageId);
        if (!$originUsage) {
            return response()->json(['message' => '找不到此學名使用'], 404);
        }

        $taxonNameId = $request->get('taxon_name_id');

        $status = $request->get('status');

        $request->validate([
            'status' => 'required|string|max:255',
            'name_remark' => 'nullable|string|max:65535',
            'custom_name_remark' => 'nullable|string|max:65535',
            'type_specimens' => 'nullable|array',
            'per_usages' => 'nullable|array',
            'properties' => 'nullable|array',
            'properties.common_names' => 'nullable|array',
            'properties.indications' => 'required_if:status,misapplied,undetermined',
            'parent_taxon_name_id' => function ($attribute, $parentTaxonNameId, $fail) use ($taxonNameId) {
                // validate parent taxon name id
                $taxonName = TaxonName::with(['rank'])->where('id', $taxonNameId)->first();

                $parentTaxonName = TaxonName::with(['rank'])->where('id', $parentTaxonNameId)->first();

                $speciesParentKey = ['genus', 'subgenus', 'section', 'subsection'];

                // 種下階層
                $underSpecies = ['aberration', 'morph', 'stirp', 'race', 'special-form', 'subform', 'form', 'nothovariety', 'subvariety', 'variety', 'nothosubspecies', 'subspecies'];

                if (!$taxonName) {
                    $fail('usage.wrongParent');
                // 栽培植物（品種群 / 品種）
                } else if (Rank::isCultivarKey($taxonName->rank->key)) {
                    if (!$this->parentService->isValidCultivarParent($taxonName, $parentTaxonNameId)) {
                        $fail('usage.wrongParent');
                    }
                } else if ($taxonName->rank->key === 'species' && (!$parentTaxonName || !in_array($parentTaxonName->rank->key, $speciesParentKey))) {
                    $fail('usage.wrongParent');
                // 種下
                } else if (in_array($taxonName->rank->key, $underSpecies) && count($taxonName->properties['species_layers'] ?? []) == 1 && ($taxonName->properties['species_id'] ?? null) != $parentTaxonNameId) {
                    $fail('usage.wrongParent');
                // 種下下
                } else if (in_array($taxonName->rank->key, $underSpecies) && count($taxonName->properties['species_layers'] ?? []) == 2) {
                    $correctParentTaxonNameString = $taxonName->properties['latin_genus'] . ' '  . $taxonName->properties['latin_s1'];
                    $correctParentTaxonNameString .= ' ' . $taxonName->properties['species_layers'][0]['rank_abbreviation'] . ' ' . $taxonName->properties['species_layers'][0]['latin_name'];
                    if (!$parentTaxonName || $parentTaxonName->name != $correctParentTaxonNameString){
                        $fail('usage.wrongParent');
                    }
                } else if ($parentTaxonNameId === $taxonNameId) {
                    $fail('common.selfNotAllowed');
                }
            },
            'type_specimens.*.use' => 'required',
            'type_specimens.*.kind' => 'required|integer',
            'type_specimens.*.collection_year' => 'max:4',
            'type_specimens.*.collection_day' => 'max:2',
            'type_specimens.*.collector_ids' => 'array|exists:persons,id',
            'type_specimens.*.isotypes.*.herbarium' => 'required',
            'per_usages.*.reference_id' => 'required|integer',
            'per_usages.*.show_page' => ['nullable', 'regex:/^[0-9a-zA-Z\-–,]+$/'],
            'properties.is_in_taiwan' => $status === 'accepted' ? 'required' : '',
            'properties.common_names.*.name' => 'required|string',
            'properties.common_names.*.language' => 'required|string',
            
            'properties.additional_fields.*.field_name' => 'required',
            'properties.additional_fields.*.field_value' => 'required',

            'properties.custom_fields.*.field_name_en' => 'required',
            'properties.custom_fields.*.field_value' => 'required',

        ], [
            'min' => 'usage.required',
            'not_in' => 'usage.required',
            'required' => 'usage.required',
            'required_if' => 'usage.required',
            'required_without' => 'usage.required',
            'integer' => 'usage.integer',
            'per_usages.*.show_page.regex' => 'usage.show_page.regex',
            'max' => 'common.max',
            'string' => 'common.invalid',
            'array' => 'common.invalid',
        ]);

        $reference = Reference::find($id);

        if (!$reference) {
            return response()->json(['message' => '找不到此文獻'], 404);
        }

        DB::beginTransaction();

        $reference->touch();

        $usage = $request->all();

        $properties_cols = ['type_name','is_in_taiwan','common_names','is_fossil','is_marine','is_brackish',
        'is_freshwater','is_terristrial','is_endemic','distribution_in_tw','is_new_record',
        'alien_type','alien_status_note','indications','note'];

        $record_cols = ['accepted_taxon_name_id','parent_taxon_name_id','status',
        'custom_name_remark','type_specimens','per_usages','is_indent','is_title'];

        if (isset($usage['properties']['common_names'])){

            $new_common_names = [];
            foreach ($usage['properties']['common_names'] as $name_c){
                
                $name = $name_c['name'];
                
                foreach (array_keys(CommonNameArray::get()) as $cc_key) {
                    $name = str_replace($cc_key,CommonNameArray::get()[$cc_key],$name);
                };

                $new_name_c = Array(
                    "area" =>  $name_c['area'] ?? '',
                    "name" =>  trim(str_replace("\x00", "", $name)),
                    "language" =>  $name_c['language']
                );

                array_push($new_common_names, $new_name_c);
                
            }

            $usage['properties']['common_names'] = $new_common_names;
        }

        $old_value = array();
        foreach ($properties_cols as $properties_col){
            if (array_key_exists($properties_col, $originUsage->properties)){
                $old_value[$properties_col] = $originUsage->properties[$properties_col];
            } else {
                $old_value[$properties_col] = null;
            }
        }
        foreach ($record_cols as $record_col){
            $old_value[$record_col] = $originUsage[$record_col];
        }

        $firstUsage = $reference->usages()->orderBy('group')->orderBy('order')->first();

        if ($firstUsage->id === $originUsage->id && $usage['status'] !== 'accepted') {
            DB::rollBack();
            return response()->json([
                'message' => '第一筆必須為 accepted',
                'errors' => [
                    'status' => ['usage.firstMustBeAccepted'],
                ],
            ], 422);
        }

        try {
            $originUsage->parent_taxon_name_id = $usage['parent_taxon_name_id'] ?? null;
            $originUsage->is_for_publish = false;

            if ($usage['status'] === 'not-accepted' || $usage['status'] === 'misapplied') {
                $originUsage->is_indent = true;
            }

            $originUsage->status = $usage['status'] ?? false;
            $originUsage->type_specimens = $usage['type_specimens'] ?? [];
            $originUsage->name_remark = $usage['name_remark'] ?? '';
            $originUsage->custom_name_remark = $usage['custom_name_remark'] ?? '';
            $originUsage->properties = $usage['properties'] ?? [];
            $originUsage->per_usages = $usage['per_usages'] ?? [];

            $originUsage->save();

            // $usage: request傳送過來的資料
            // $originUsage: 原本的資料

            $new_value = array();
            foreach ($properties_cols as $properties_col){
                if (array_key_exists($properties_col, $originUsage->properties)){
                    $new_value[$properties_col] = $originUsage->properties[$properties_col];
                } else {
                    $new_value[$properties_col] = null;
                }
            }
            foreach ($record_cols as $record_col){
                $new_value[$record_col] = $originUsage[$record_col];
            }

            foreach(array_merge($properties_cols,$record_cols) as $now_c){
                if ($new_value[$now_c] == $old_value[$now_c]){
                    unset($old_value[$now_c]);
                    unset($new_value[$now_c]);
                }
            }

            if (count($old_value)>0){
                $edit_log = new ImportUsageLog();
                $edit_log->reference_usage_id = $originUsage->id;
                $edit_log->action = ImportUsageLog::ACTION_USAGE_UPDATE;
                $edit_log->reference_id = $id;
                $edit_log->taxon_name_id = $originUsage->taxon_name_id;
                $edit_log->user_id = $request->user()->id;
                $edit_log->old_value = json_encode($old_value);
                $edit_log->new_value = json_encode($new_value);
                $edit_log->columns = implode(',', array_map(fn($column) => $this->snakeToCamel($column), array_keys($new_value)));
                $edit_log->save();
            }

            DB::commit();
            return response()->json([
                'data' => $usage
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('[usage] update failed', ['usage_id' => $usageId, 'exception' => $e]);
            return response()->json([
                'message' => 'error'
            ], 500);
        }
    }

    public function updateUsageProperties(Request $request, $id)
    {

        $request->validate([
            'distribution_in_tw' => 'nullable|string|max:65535',
            'alien_type' => 'nullable|string|max:255',
            'alien_status_note' => 'nullable|string|max:65535',
        ], [
            'max' => 'common.max',
            'string' => 'common.invalid',
        ]);

        $reference = Reference::with('usages')->find($id);

        if (!$reference) {
            return response()->json(['message' => '找不到此文獻'], 404);
        }


        DB::beginTransaction();
        try {

            $record_cols = ['is_fossil','is_marine','is_brackish','is_in_taiwan','is_freshwater','is_terrestrial',
                            'is_endemic','distribution_in_tw','is_new_record','alien_type','alien_status_note'];

            foreach ($reference->usages()->get() as $usage) {
                if ($usage->isTitle) {
                    continue;
                }

                // Only accepted names
                if ($usage->status !== 'accepted') {
                    continue;
                }

                // 先紀錄原本的value
                $old_value = array();
                foreach ($record_cols as $record_col){
                    $old_value[$record_col] = $usage->properties[$record_col] ?? null;
                }

                $p = $request->all();

                $new_value = [
                    'is_fossil' => !isset($p['is_fossil']) ? null : (!!$p['is_fossil'] ? 1 : 0),
                    'is_marine' => !isset($p['is_marine']) ? null : (!!$p['is_marine'] ? 1 : 0),
                    'is_brackish' => !isset($p['is_brackish']) ? null : (!!$p['is_brackish'] ? 1 : 0),
                    'is_in_taiwan' => !isset($p['is_in_taiwan']) ? null : (!!$p['is_in_taiwan'] ? 1 : 0),
                    'is_freshwater' => !isset($p['is_freshwater']) ? null : (!!$p['is_freshwater'] ? 1 : 0),
                    'is_terrestrial' => !isset($p['is_terrestrial']) ? null : (!!$p['is_terrestrial'] ? 1 : 0),
                    'is_endemic' => !isset($p['is_endemic']) ? null : (!!$p['is_endemic'] ? 1 : 0),
                    'distribution_in_tw' => $p['distribution_in_tw'] ?? '',
                    'is_new_record' => !isset($p['is_new_record']) ? null : (!!$p['is_new_record'] ? 1 : 0),
                    'alien_type' => $p['alien_type'] ?? '',
                    'alien_status_note' => $p['alien_status_note'] ?? '',
                ];

                $usage->properties = $new_value + $usage->properties;

                foreach ($record_cols as $record_col){
                    if ($new_value[$record_col] == $old_value[$record_col]){
                        unset($new_value[$record_col]);
                        unset($old_value[$record_col]);
                    }
                }

                if (count($old_value)>0){
                    $edit_log = new ImportUsageLog();
                    $edit_log->reference_usage_id = $usage->id;
                    $edit_log->reference_id = $id;
                    $edit_log->taxon_name_id = $usage->taxon_name_id;
                    $edit_log->action = ImportUsageLog::ACTION_USAGE_UPDATE;
                    $edit_log->user_id = $request->user()->id;
                    $edit_log->old_value = json_encode($old_value);
                    $edit_log->new_value = json_encode($new_value);
                    $edit_log->columns = implode(',', array_map(fn($column) => $this->snakeToCamel($column), array_keys($new_value)));
                    $edit_log->save();
                }
                
                $usage->save();
            }
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('[reference usage properties]', ['reference_id' => $id, 'exception' => $e]);
            return response()->json(['message' => '儲存失敗'], 500);
        }

        return response([]);
    }


    public function store(Request $request, $id)
    {
        $usages = $request->all();

        $request->validate([
            '*' => 'array',
            '*.id' => 'nullable|integer',
            // 既有資料可能有空字串，所以只要求欄位存在（程式直接讀這兩個 key）
            '*.status' => 'present|nullable|string|max:255',
            '*.is_indent' => 'present|nullable|boolean',
            '*.is_title' => 'nullable|boolean',
            '*.is_deleted' => 'nullable|boolean',
            '*.taxon_name_id' => 'required_without:*.id|nullable|integer',
            '*.properties' => 'nullable|array',
            '*.per_usages' => 'nullable|array',
            '*.type_specimens' => 'nullable|array',
            '*.name_remark' => 'nullable|string|max:65535',
            '*.custom_name_remark' => 'nullable|string|max:65535',
            '*.type_specimens.*.use' => 'required',
            '*.type_specimens.*.kind' => 'required|integer',
            '*.type_specimens.*.country' => 'required_if:type_specimens.*.kind,1',
            '*.type_specimens.*.specimens.*.herbarium' => 'required_if:type_specimens.*.kind,1',
            '*.type_specimens.*.collection_year' => 'max:4',
            '*.type_specimens.*.collection_day' => 'max:2',
            '*.type_specimens.*.collectors.*.id' => 'exists:persons,id',
            '*.type_specimens.*.collectors' => 'required_if:type_specimens.*.kind,1|array',
            '*.type_specimens.*.isotypes.*.herbarium' => 'required',
        ], [
            'min' => '必填',
            'not_in' => '必填',
            'required' => '必填',
            'required_if' => '必填',
            'required_without' => '必填',
            'present' => '必填',
            'max' => '超過長度上限',
            'string' => '格式不符',
            'array' => '格式不符',
            'boolean' => '格式不符',
            'integer' => '須為數字',
        ]);

        // 新增的 usage 學名必須存在（reference_usages.taxon_name_id 沒有外鍵）
        $newTaxonNameIds = collect($usages)->filter(fn ($u) => empty($u['id']))
            ->pluck('taxon_name_id')->map(fn ($v) => (int) $v)->unique();
        if ($newTaxonNameIds->isNotEmpty()
            && TaxonName::whereIn('id', $newTaxonNameIds)->count() !== $newTaxonNameIds->count()) {
            return response()->json([
                'message' => '學名不存在',
                'errors' => ['taxon_name_id' => ['common.notExists']],
            ], 422);
        }

        // 送來的既有 usage id 必須屬於此文獻
        $usageIds = collect($usages)->pluck('id')->filter()->map(fn ($usageId) => (int) $usageId)->unique();
        if ($usageIds->isNotEmpty()) {
            $ownedCount = ReferenceUsage::where('reference_id', $id)->whereIn('id', $usageIds)->count();
            if ($ownedCount !== $usageIds->count()) {
                return response()->json([
                    'message' => '學名使用不屬於此文獻',
                    'errors' => ['id' => ['usage.notInReference']],
                ], 422);
            }
        }

        $reference = Reference::find($id);

        if (!$reference) {
            return response()->json(['message' => '找不到此文獻'], 404);
        }

        DB::beginTransaction();

        try {
            $reference->touch();

            $group = 0;
            // 組內序號：reference_usages.order 是 tinyint unsigned（上限 255），
            // 不能用整份清單的序號；與 Excel 匯入相同，每組從 0 重新計算
            $orderInGroup = 0;
            foreach ($usages as $index => $usage) {


                if ($index === 0 && $usage['status'] !== 'accepted') {
                    DB::rollBack();
                    return response()->json([
                        'message' => '第一筆必須為 accepted'
                    ], 422);
                }

                $isTitle = (bool) ($usage['is_title'] ?? false);

                if (!$usage['is_indent']) {
                    $group += 1;
                    $orderInGroup = 0;
                } else {
                    $orderInGroup += 1;
                }


                if (isset($usage['id']) && $usage['id']) {

                    $currentUsage = ReferenceUsage::find($usage['id']);

                    $old_value = array(
                        "status" => $currentUsage->status,
                        "is_indent" => $currentUsage->is_indent,
                        "is_title" => $currentUsage->is_title,
                        "accepted_taxon_name_id" => $currentUsage->accepted_taxon_name_id,
                        "indications" => isset($currentUsage->properties['indications']) ? $currentUsage->properties['indications'] : null,
                    );


                    $nowAction = ImportUsageLog::ACTION_USAGE_UPDATE;
                     
                    // update status
                    if ($currentUsage->status !== $usage['status']) {
                        $currentUsage->status = $usage['status'] ?? 'accepted';
                        $usage['properties']['indications'] = [];
                        $currentUsage->properties = $usage['properties'];
                        // $currentUsage->save();
                    }

                    if ($currentUsage && isset($usage['is_deleted']) && (bool) $usage['is_deleted']) {

                        // 先確認是否已存在api_taxon_usages

                        $hasTaxonUsageExists = DB::table('api_taxon_usages')
                            ->where('reference_usage_id', $usage['id'])
                            ->exists();
                        
                        if ($hasTaxonUsageExists){
                            return response()->json([
                                'message' => '本筆學名使用已被收錄，請以「編輯」代替「刪除再新增」'
                            ], 409);
                        }

                        $currentUsage->delete();
                        $edit_log = new ImportUsageLog();
                        $edit_log->reference_usage_id = $usage['id'];
                        $edit_log->taxon_name_id = $currentUsage->taxon_name_id;
                        $edit_log->reference_id = $id;
                        $edit_log->action = ImportUsageLog::ACTION_USAGE_DELETE;
                        $edit_log->user_id = $request->user()->id;
                        $edit_log->save();
                        continue; // 這邊就會跳出loop
                    }
                } else {

                    $nowAction = ImportUsageLog::ACTION_USAGE_ADD;
                    $currentUsage = new ReferenceUsage();
                    $currentUsage->reference_id = $id;

                    $currentUsage->is_for_publish = false;
                    $currentUsage->status = $usage['status'] ?? 'accepted';
                    $currentUsage->type_specimens = $usage['type_specimens'] ?? [];
                    $currentUsage->name_remark = $usage['name_remark'] ?? '';
                    $currentUsage->custom_name_remark = $usage['custom_name_remark'] ?? '';
                    $currentUsage->properties = $usage['properties'] ?? [];
                    $currentUsage->per_usages = $usage['per_usages'] ?? [];
                    $currentUsage->taxon_name_id = (int) $usage['taxon_name_id'];

                    // 自動帶入上階層
                    $currentUsage->parent_taxon_name_id = $this->parentService->resolveOne(
                        $currentUsage->taxon_name_id,
                        $usage['parent_taxon_name_id'] ?? null
                    );

                    
                }

                $currentUsage->accepted_taxon_name_id = $currentUsage->status === 'accepted' ? $currentUsage->taxon_name_id : $previousUsageId ?? null;

                $currentUsage->group = $group;
                $currentUsage->order = $orderInGroup;

                $currentUsage->is_title = $isTitle;
                $currentUsage->is_indent = (bool) $usage['is_indent'];
                $currentUsage->save();


                if ($currentUsage->status === 'accepted') {
                    $previousUsageId = $currentUsage->taxon_name_id;
                }


                $edit_log = new ImportUsageLog();
                $edit_log->reference_usage_id = $currentUsage->id;
                $edit_log->taxon_name_id = $currentUsage->taxon_name_id;
                $edit_log->reference_id = $id;
                $edit_log->action = $nowAction;
                $edit_log->user_id = $request->user()->id;

                // 因為會for loop全部的 所以這邊還是要判斷有沒有更新
                
                // $columnChanges = [];
                if ($nowAction == ImportUsageLog::ACTION_USAGE_UPDATE){
                    
                    $new_value = array();
                    
                    foreach (['status','is_indent','is_title','accepted_taxon_name_id'] as $now_c){
                        
                        if ($currentUsage[$now_c] != $old_value[$now_c]){
                            $new_value[$now_c] = $currentUsage[$now_c];
                        } else {
                            unset($old_value[$now_c]);
                        }
                    }

                    if (isset($currentUsage['properties']['indications'])){
                        if ($currentUsage['properties']['indications'] !== $old_value['indications']){
                            $new_value['indications'] = $currentUsage['indications'];
                        } else {
                            unset($old_value['indications']);
                        }
                    } else if (!isset($old_value['indications'])){
                        unset($old_value['indications']);
                    } 

                    if (count($old_value)>0){
                        $edit_log->old_value = json_encode($old_value);
                        $edit_log->new_value = json_encode($new_value);    
                        $edit_log->columns = implode(',', array_map(fn($column) => $this->snakeToCamel($column), array_keys($new_value)));
                    } else {
                        // 沒有修改的不存編輯紀錄
                        continue;
                    }
                }

                $edit_log->save();


            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('[reference usage store]', ['reference_id' => $id, 'exception' => $e]);
            return response()->json(['message' => '儲存失敗'], 500);
        }

        return response([]);
    }


    public function updateCommonName(Request $request)
    {

        $request->validate([
            'taxon_name_id' => 'required|integer|exists:taxon_names,id',
            'properties' => 'nullable|array',
            'properties.common_names' => 'nullable|array',
            'properties.common_names.*.name' => 'required|string',
            'properties.common_names.*.language' => 'required|string',
            'properties.common_names.*.area' => 'nullable|string',
        ], [
            'required' => 'usage.required',
            'integer' => 'usage.integer',
            'exists' => 'common.notExists',
            'string' => 'common.invalid',
            'array' => 'common.invalid',
        ]);

        $usage = $request->all();

        // 整理common_names
        if (isset($usage['properties']['common_names'])){

            $new_common_names = [];
            foreach ($usage['properties']['common_names'] as $name_c){
                
                $name = $name_c['name'];
                
                foreach (array_keys(CommonNameArray::get()) as $cc_key) {
                    $name = str_replace($cc_key,CommonNameArray::get()[$cc_key],$name);
                };

                $new_name_c = Array(
                    "area" =>  $name_c['area'] ?? '',
                    "name" =>  trim(str_replace("\x00", "", $name)),
                    "language" =>  $name_c['language']
                );

                array_push($new_common_names, $new_name_c);
                
            }

            $usage['properties']['common_names'] = $new_common_names;
        }

        // 加上需要的欄位

        $usage['properties']['is_in_taiwan'] = null;

        DB::beginTransaction();

        try {
            $currentUsage = new ReferenceUsage();
            $currentUsage->reference_id = 95; # common name backbone
            $currentUsage->is_for_publish = false;
            $currentUsage->is_title = false;
            $currentUsage->is_indent = false;
            $currentUsage->status = 'accepted';
            $currentUsage->taxon_name_id = (int) $usage['taxon_name_id'];
            $currentUsage->accepted_taxon_name_id = (int) $usage['taxon_name_id'];
            $currentUsage->group = 1;
            $currentUsage->order = 1;
            $currentUsage->name_remark = '';
            $currentUsage->custom_name_remark = '';
            $currentUsage->per_usages = [];
            $currentUsage->type_specimens = [];

            // 自動帶入上階層 
            $currentUsage->parent_taxon_name_id = $this->parentService->resolveOne(
                $currentUsage->taxon_name_id
            );

            $currentUsage->properties = $usage['properties'];
            $currentUsage->save();

            // 編輯 log
            $edit_log = new ImportUsageLog();
            $edit_log->reference_usage_id = $currentUsage->id;
            $edit_log->action = ImportUsageLog::ACTION_COMMON_NAME_UPDATE;
            $edit_log->reference_id = $currentUsage->reference_id;
            $edit_log->taxon_name_id = $currentUsage->taxon_name_id;
            $edit_log->user_id = $request->user()->id;
            $edit_log->save();

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            Log::error('[common name] save failed', ['taxon_name_id' => $usage['taxon_name_id'], 'exception' => $e]);
            return response()->json([
                'message' => 'error'
            ], 500);
        }

        return response()->json([
            'data' => $usage
        ]);
    }


    public function getUncheckedUsage(Request $request) {

        // 0 是填充值：有 reference_usage_id 時，從 reference_usages 補上 taxon_name_id / accepted_taxon_name_id / reference_id
        $taxonNameId    = 'COALESCE(NULLIF(c.taxon_name_id, 0), ru.taxon_name_id)';
        $acceptedNameId = 'COALESCE(NULLIF(c.accepted_taxon_name_id, 0), ru.accepted_taxon_name_id)';
        $referenceId    = 'COALESCE(NULLIF(c.reference_id, 0), ru.reference_id)';

        $rows = DB::table('api_usage_check as c')
            ->leftJoin('reference_usages as ru', 'ru.id', '=', 'c.reference_usage_id')
            ->leftJoin('taxon_names as tn', 'tn.id', '=', DB::raw($taxonNameId))
            ->leftJoin('taxon_names as atn', 'atn.id', '=', DB::raw($acceptedNameId))
            ->where('c.is_checked', 0)
            ->where('c.error_type', '!=', 11)
            ->select(
                'c.*',
                // 同名欄位放在 c.* 之後，會覆蓋原本的 0
                DB::raw("{$taxonNameId} as taxon_name_id"),
                DB::raw("{$acceptedNameId} as accepted_taxon_name_id"),
                DB::raw("{$referenceId} as reference_id"),
                'tn.name as name',
                'atn.name as accepted_name',
                'ru.group as group'
            )
            ->get();
        $lastUpdated = DB::table('api_usage_check')->where('error_type','=',11)->max('updated_at');

        // 同一次檢查的所有列 updated_at 都等於 type 11 的時間；比它早的就是這次已不再檢出（修好了但還沒勾）
        foreach ($rows as $row) {
            $row->is_stale = $lastUpdated && $row->updated_at && $row->updated_at < $lastUpdated ? 1 : 0;
        }

        return response()->json([
            'usages' => $rows,
            'last_updated' => $lastUpdated
        ]);
    }

    
    public function updateUsageCheck(Request $request) {

        // 有設定更新服務：排入 usage_check job，前端輪詢 /update-service/jobs/{id}
        if (UpdateServiceClient::enabled()) {
            try {
                $res = UpdateServiceClient::createJob('usage_check', $request->user()->id);
            } catch (\Throwable $e) {
                Log::error("[Update Service] POST /jobs usage_check failed: {$e->getMessage()}");
                return response()->json(['message' => 'fail']);
            }
            if ($res->status() === 202) {
                return response()->json(['message' => 'queued', 'job_id' => $res->json('id')]);
            }
            if ($res->status() === 409) {
                $active = $res->json('job') ?? [];
                return response()->json([
                    'message' => 'busy',
                    'job_id' => $active['id'] ?? null,
                    'job' => $active['job'] ?? null,
                ]);
            }
            Log::error('[Update Service] POST /jobs usage_check ' . $res->status() . ' ' . $res->body());
            return response()->json(['message' => 'fail']);
        }

        $url = TaicolApiService::url('/update_check_usage');

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_TIMEOUT, 300);
        $result = curl_exec($curl);

        $jsonResult = json_decode($result, true);


        // TaiCOL API 沒回應或格式不對時 $jsonResult 會是 null
        if (($jsonResult['status']['code'] ?? null) == 200){
            return response()->json([
                'message' => 'done'
            ]);
        } else {

            Log::info($jsonResult);

            return response()->json([
                'message' => 'fail'
            ]);

        }

    }

    public function updateUsageChecked(Request $request) {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'integer',
        ]);

        DB::table('api_usage_check')
            ->whereIn('id', $request->get('ids'))
            ->update(['is_checked' => 1]);

        return response()->json(['message' => 'done']);
    }

    public function higherTaxa(Request $request) {

        $keyword = $request->get('keyword');

        // 預設包含栽培豢養 & 不僅限台灣物種
        $url = config('services.taicol.root') . "/get_autocomplete_taxon_by_solr?from=nametool&with_cultured=on&keyword=" . urlencode($keyword);
        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_TIMEOUT, 120);
        $result = curl_exec($curl);
        $jsonResult = json_decode($result, true);

        return response()->json($jsonResult);

    }

    public function references(Request $request) {

        $request->validate([
            'method' => 'required|in:1,3',
            'higherTaxa' => 'nullable|array',
        ]);

        $method = $request->get('method');
        $onlyInTaiwan = $request->get('onlyInTaiwan');
        $excludeCultured = $request->get('excludeCultured');
        $county = $request->get('county');
        $municipality = $request->get('municipality');
        $higherTaxa = $request->get('higherTaxa');
        $bioGroup = $request->get('bioGroup');

        if (isset($higherTaxa))
            $higherTaxa = implode(",", $higherTaxa); 

        // method == 1 -> higherTaxa 串接 TaiCOL API

        if ( $method == 1)
            $url = TaicolApiService::url('/get_taxon_by_higher') . '?' . http_build_query([
                'only_in_taiwan' => $onlyInTaiwan,
                'exclude_cultured' => $excludeCultured,
                'higher_taxa' => $higherTaxa,
            ]);

        // method == 3 > Region 串接 TBIA API

        else if ( $method == 3)
            $url = "https://tbiadata.tw/get_taxon_by_region?only_in_taiwan=" . $onlyInTaiwan . '&exclude_cultured=' . $excludeCultured . '&county=' . urlencode($county) . '&municipality=' . urlencode($municipality) . '&bioGroup=' . urlencode($bioGroup) ;

        $curl = curl_init();
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($curl, CURLOPT_TIMEOUT, 120);
        $result = curl_exec($curl);
        $jsonResult = json_decode($result, true);

        // 外部服務沒回應或回傳的不是 JSON 陣列
        if (!is_array($jsonResult)) {
            return response()->json([
                'message' => '外部名錄服務暫時無法回應，請稍後再試。',
            ], 502);
        }

        if (count($jsonResult) > 0) {

            // 這邊要取得對應的usage 並回傳reference object 供使用者在前端選擇要哪些

            $references = Reference::whereIn('id', function ($query) use ($jsonResult) {
                $query->selectRaw('distinct reference_id')
                    ->from('api_taxon_usages')
                    ->whereIn('taxon_id', $jsonResult)
                    ->where('is_deleted', 0);
            })
            ->where('is_publish', 1)
            ->get();

            $hasBackbone = $references->contains(function ($item) {
                return $item->type === Reference::TYPE_BACKBONE || $item->type === Reference::TYPE_SUPER_BACKBONE;
            });
            
            $references = $references->filter(function ($item) {
                return $item->type !== Reference::TYPE_BACKBONE && $item->type !== Reference::TYPE_SUPER_BACKBONE;
            });

            $references = ReferenceCollection::collection($references);
        } else {
            $references = [];
            $hasBackbone = false;
        }


        return response()->json([
            'data' => $references,
            'hasBackbone' => $hasBackbone,
            'taxonIds' => $jsonResult,
        ]);

    }


    // 按下產生名錄之後
    public function usages(Request $request) {

        $tmp_checklist_id = null;

        $method = $request->post('method');
        $onlyInTaiwan = $request->post('only_in_taiwan');
        $excludeCultured = $request->post('exclude_cultured');
        $taxonIds = $request->post('taxon_ids');
        $classificationView = $request->post('classification_view');
        $completeness = $request->post('completeness');
        $usageReferences = $request->post('usage_references');

        // 如果是使用較高分類群納入 不應該加這個參數才對 不然會只有回傳高階層的那個taxon

        // 取得要納入的文獻list
        $references = $request->post('references',[]);

        if (count($references)> 0){

            $hasBackbone = in_array("0", $references, false); // 第三個參數 true 代表用嚴格比對（型別也要一樣）

            $result = array_filter(
                array_map('intval', $references),
                function ($value) {
                    return $value !== 0;
                }
            );

            $result = array_values($result);

            // 如果有選擇backbone的話 要把backbone加上去
            if ($hasBackbone == true){
                $backbones = Reference::whereIn('type', [Reference::TYPE_BACKBONE, Reference::TYPE_SUPER_BACKBONE])->pluck('id')->toArray();
                array_push($result, ...$backbones);
            }

            // 1 & 2 取得taxonIDs之後也要搜尋reference_usages表
            // method == 3 -> 搜尋reference_usages表
            $usageQuery = ReferenceUsage::select('reference_usages.reference_id','reference_usages.group')->whereIn('reference_usages.reference_id', $result);

            $usages = [];
            if ($method==2){

                // 文獻
                // 先取得對應的所有分類群

                $usageQuery->where('reference_usages.status','accepted');

                if ($onlyInTaiwan=='yes'){

                    $speciesOrder = Rank::where('key', 'species')->value('order');

                    $usageQuery
                        ->join('taxon_names', 'taxon_names.id', '=', 'reference_usages.taxon_name_id')
                        ->join('ranks', 'ranks.id', '=', 'taxon_names.rank_id') // 加入 ranks 表
                        ->where(function ($query) use ($speciesOrder) { // 用 use 傳入變數
                            $query->where(function ($subQuery) use ($speciesOrder) {
                                $subQuery->where('ranks.order', '>=', $speciesOrder)
                                        ->where('reference_usages.properties->is_in_taiwan', '!=', 0);
                            })->orWhere('ranks.order', '<', $speciesOrder);
                        });

                }

                if ($excludeCultured=='yes')
                $usageQuery->where(function ($query) {
                    $query->where(DB::raw('json_unquote(json_extract(reference_usages.properties, "$.\"alien_type\""))'), '!=', 'cultured')
                        ->orWhere(DB::raw('json_extract(reference_usages.properties, "$.\"alien_type\"")'), null);
                });
            
            } else {

                // 如果是method = 1 or 3的時候 (地區 & 較高分類群)

                // 取得taxon_id對應的taxon_name_id

                $usageQuery->whereIn('reference_usages.taxon_name_id', function ($query) use ($taxonIds, $excludeCultured, $onlyInTaiwan) {
                    $query->select('taxon_name_id')
                        ->from('api_taxon_usages')
                        ->join('api_taxon', 'api_taxon_usages.taxon_id', '=', 'api_taxon.taxon_id')
                        ->whereIn('api_taxon_usages.taxon_id', $taxonIds)
                        ->where('api_taxon_usages.is_deleted', 0);
                    
                    // 排除栽培豢養
                    if ($excludeCultured == 'yes') { 
                        $query->where('api_taxon.is_cultured', 0);
                    }
                    
                    // 只限台灣
                    if ($onlyInTaiwan == 'yes') {
                        $query->where('api_taxon.is_in_taiwan', 1);
                    }

                    $query->distinct();
                });

            }

            $usages = $usageQuery->get();

            // 當 classificationView 為 taicol 時，用 taxon_ids 數量判斷；其他情況用 usages 數量
            $isTaicol = $classificationView == 'taicol';
            $count = $isTaicol ? count($taxonIds) : count($usages);

            if ($count > 3000) {

                $message = $isTaicol
                    ? '篩選分類群超過3000筆Taxon ID的限制，請縮小分類群的範圍，如欲建立更多分類群，請分批建立。'
                    : '篩選分類群超過3000筆學名使用的限制，請縮小分類群的範圍，如欲建立更多分類群，請分批建立。';

                return response()->json([
                    'data' => $tmp_checklist_id,
                    'message' => $message,
                ]);
            } else if (count($usages)>0){
 
                // 彙整usage 並顯示簡易異名表 -> 串接TaiCOL API
                
                // API URL -> 要判斷在哪裡 不然會出錯

                $usage_url = TaicolApiService::url('/generate_checklist');

                $postData = [
                    'only_in_taiwan' => $onlyInTaiwan,
                    'exclude_cultured' => $excludeCultured,
                    'usages' => $usages,
                    'references' => $references,
                    'classification_view' => $classificationView,
                    'completeness' => $completeness,
                    'usage_references' => $usageReferences,
                ];

                // 當 classificationView 為 taicol 時，額外傳送 taxon_ids
                if ($classificationView == 'taicol') {
                    $postData['taxon_ids'] = $taxonIds;
                }

                // 從這邊取得tmp_checklist_id 回傳給前端
                // 前端再根據之前寫過的load usages 顯示出usage

                $resp = TaicolApiService::client(30)->asJson()->post($usage_url, $postData)->json() ?? [];
                $tmp_checklist_id = $resp['tmp_checklist_id'] ?? null;

                // 即使 HTTP 200 但沒拿到 tmp_checklist_id 也視為錯誤
                if ($tmp_checklist_id === null) {
                    return response()->json([
                        'data' => null,
                        'message' => '發生錯誤',
                    ]);
                }

            }
        }

        return response()->json([
            'data' => $tmp_checklist_id,
        ]);
    }


    public function tmpUsages(Request $request)
    {

        $tmp_checklist_id = $request->get('tmp_checklist_id');
        $offset = intval($request->get('offset', 0));

        $length = 100;

        $groupArray = TmpNamespaceUsage::where('tmp_checklist_id', $tmp_checklist_id)
                                    ->distinct('group')->pluck('group')->toArray();

        sort($groupArray);
        $groupCount = count($groupArray);
        $groupArray = array_slice($groupArray, $offset, $length);


        $usages = TmpNamespaceUsage::with([
            'taxonName.nomenclature',
            'taxonName.reference',
            'taxonName.rank',
            'taxonName.authors',
            'taxonName.exAuthors',
            'taxonName.reference.authors',
            'taxonName.originalTaxonName',
            'taxonName.originalTaxonName.authors',
            'taxonName.originalTaxonName.exAuthors',
        ])
            // ->where('is_for_publish', 0)
            ->where('tmp_checklist_id', $tmp_checklist_id)
            ->whereIn('group', $groupArray)
            ->orderBy('group')
            ->orderBy('order')
            ->get();

        return response()->json([
            'data' => $usages->groupBy('group')->map(function ($group) {
                return $group->map(function ($usage) {
                    return TmpUsageCollection::collection([$usage])->first();
                });
            }),
            'group_count'=> $groupCount
        ]);
    }


    private function snakeToCamel($input): string
    {
        return lcfirst(str_replace(' ', '', ucwords(str_replace('_', ' ', $input))));
    }

}
