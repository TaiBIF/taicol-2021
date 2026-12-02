<?php

namespace App\Http\Controllers;

use App\Http\Services\TaicolApiService;
use App\Http\Requests\TaxonNameRequest;
use App\Http\Resources\PersonCollection;
use App\Http\Resources\ReferenceCollection;
use App\Http\Resources\TaxonNameCollection;
use App\Http\Resources\TaxonNameSelectCollection;
use App\Http\Resources\TaxonNameSimpleSubResource;
use App\Http\Resources\BookCollection;
use App\Http\Resources\TaxonNameResource;
use App\Http\Services\LogService;
use App\Http\Services\LogType;
use App\Http\Services\LogAction;
use App\Http\Services\TaxonNameImportService;
use App\Http\Services\TaxonNameLogService;
use App\Http\Services\TaxonNameService;
use App\Http\Services\ReferenceLogService;
use App\Rank;
use App\Reference;
use App\Book;
use App\ReferenceUsage;
use App\TaxonName;
use App\TypeSpecimen;
use App\Country;
use App\Person;
use App\ImportLog;
use App\Jobs\ImportTaxonNameJob;
use Hamcrest\Type\IsString;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Illuminate\Support\Facades\Log;

class TaxonNameController extends Controller
{
    public function index(Request $request)
    {
        $perPage = 15;

        $strict = (bool) $request->get('strict', false);

        $id = $request->get('id');
    
        if (isset($id)) {

            $query = TaxonName::select('taxon_names.*')->with([
                'authors', 'exAuthors', 'reference', 'reference.authors',
                'nomenclature', 'rank', 'originalTaxonName.authors'
            ])
            ->leftJoin('ranks', 'taxon_names.rank_id', 'ranks.id')
            ->where('taxon_names.id', '=', $id);

            $taxonNames = $query->get();
    
        } else {

            $keyword = trim(strtolower($request->get('keyword', '')));
            $keyword = preg_replace('/[+\-><\(\)~*\"\'@]/', '', $keyword);

            $replace_words = [' subgen. ', ' sect. ', ' subsect. ', ' subsp. ',' nothosubsp.',' var. ',' subvar. ',' nothovar. ',' fo. ',' subf. ',' f.sp. ',' race ',' strip ',' m. ',' ab. ',' × '];
            $keyword_wo_rank = str_replace($replace_words, ' ', $keyword);

            // 沒有關鍵字時（含只輸入符號被濾掉）直接回空結果；MATCH ... AGAINST ('**') 會讓 MySQL 報語法錯誤
            if (trim($keyword) === '' || trim($keyword_wo_rank) === '') {
                return response()->json(['data' => []]);
            }

            // 排序用的比對值一律走 binding，不直接把關鍵字拼進 SQL
            $rankOrderBindings = [
                $keyword, $keyword_wo_rank,
                $keyword . '%', $keyword_wo_rank . '%',
                '% ' . $keyword, '% ' . $keyword_wo_rank,
            ];

            $queryA = TaxonName::selectRaw("'taxon_name' as n, id, name as title, search_name as search_title")
                    ->where('deleted_at', null)
                    ->where('is_publish', 1)
                    ->where(function($query) use ($keyword, $keyword_wo_rank){
                        $query
                        ->whereRaw("MATCH(search_name) AGAINST (? IN BOOLEAN MODE)", ["*$keyword_wo_rank*"])
                        ->orWhereRaw("MATCH(`name`) AGAINST (? IN BOOLEAN MODE)", ["*$keyword*"]);
                    });
            
            if ($request->get('only_plant_genus') == true){
                $queryA->where('rank_id', 30)->where('nomenclature_id', 2);
            }

            // 栽培植物的前綴分類群：ICN 的屬 ~ 種下
            if ($request->get('only_cv_taxon') == true){
                $queryA->whereBetween('rank_id', [Rank::CV_TAXON_RANK_ID_MIN, Rank::CV_TAXON_RANK_ID_MAX])
                    ->where('nomenclature_id', 2);
            }


            
            $query = $queryA->orderByRaw("CASE WHEN LOWER(`title`) = ? OR LOWER(`search_title`) = ?  THEN 0 WHEN LOWER(`title`) LIKE ? OR LOWER(`search_title`) LIKE ? THEN 1 WHEN LOWER(`title`) LIKE ? OR LOWER(`search_title`) LIKE ? THEN 2 ELSE 3 END", $rankOrderBindings);
            
            // 先把搜尋人名的部分拿掉 不確定用途
            // $queryB = Person::selectRaw("'person' as n, id, concat(last_name,', ',first_name,' ',middle_name) as title, concat(last_name,', ',first_name,' ',middle_name) as search_title")
            //     ->whereRaw("MATCH(last_name) AGAINST (? IN BOOLEAN MODE)", ["*$keyword*"])
            //     ->orWhereRaw("MATCH(first_name) AGAINST (? IN BOOLEAN MODE)", ["*$keyword*"])
            //     ->orWhereRaw("MATCH(middle_name) AGAINST (? IN BOOLEAN MODE)", ["*$keyword*"]);


            // $query = $queryA->union($queryB)
            //                 ->orderByRaw("CASE WHEN LOWER(`title`) = '{$keyword}' OR LOWER(`search_title`) = '{$keyword_wo_rank}'  THEN 0 WHEN LOWER(`title`) LIKE '{$keyword}%' OR LOWER(`search_title`) LIKE '{$keyword_wo_rank}%' THEN 1 WHEN LOWER(`title`) LIKE '% {$keyword}' OR LOWER(`search_title`) LIKE '% {$keyword_wo_rank}' THEN 2 ELSE 3 END");
            
        
            if ($keyword === '' && $strict) {
                return response()->json([
                    'total' => 0,
                    'data' => [],
                    'per_page' => $perPage,
                    'current_page' => 0,
                    'last_page' => 0,
                ]);
            }

            if ($request->get('sortby') === 'rank') {
                $query->orderBy('ranks.order', $request->get('direction'));
            }

            if ($request->get('sortby') === 'name') {
                $query->orderBy('taxon_names.name', $request->get('direction'));
            }

            if ($request->get('sortby') === 'publish_year') {
                $query->orderBy('taxon_names.publish_year', $request->get('direction'));
            }


            $taxonNames = 
                TaxonName::select('taxon_names.*')->with([
                    'authors.country', 'exAuthors.country', 'reference',
                    'nomenclature',
                    'rank',
                    'originalTaxonName.authors',
                    'originalTaxonName.exAuthors',
                    'hybridParents',
                ])
                    ->leftJoin('ranks', 'taxon_names.rank_id', 'ranks.id')
                    ->whereIn('taxon_names.id', $query->limit($perPage)->pluck('id'))

                ->orderByRaw(
                    "CASE WHEN LOWER(`name`) = ? OR LOWER(`search_name`) = ?  THEN 0 WHEN LOWER(`name`) LIKE ? OR LOWER(`search_name`) LIKE ? THEN 1 WHEN LOWER(`name`) LIKE ? OR LOWER(`search_name`) LIKE ? THEN 2 ELSE 3 END",
                    $rankOrderBindings
                )
                ->orderBy('taxon_names.name')
                ->limit($perPage)
                ->get();
        }

        return response()->json([
            // 'data' => TaxonNameCollection::collection($taxonNames),
            'data' => TaxonNameSelectCollection::collection($taxonNames),
        ]);
    }

    public function simpleIndex(Request $request)
    {
        $perPage = 30;

        $keyword = trim(strtolower($request->get('keyword', '')));
        if (!$keyword) {
            return response()->json([
                'total' => 0,
                'data' => [],
                'per_page' => $perPage,
                'current_page' => 0,
                'last_page' => 0,
            ]);
        }

        $taxonNames = TaxonName::select('taxon_names.*')->with([
            'authors', 'exAuthors', 'nomenclature', 'rank', 'originalTaxonName.authors'
        ])
            ->leftJoin('ranks', 'taxon_names.rank_id', 'ranks.id')
            ->where('taxon_names.is_publish', '=', 1)
            ->whereRaw('LOWER(`name`) like ? ', ['%' . $keyword . '%'])
            ->orWhereHas('authors', function (Builder $query) use ($keyword) {
                $query->whereRaw('LOWER(`last_name`) like ? ', ['%' . $keyword . '%'])
                    ->orWhereRaw('LOWER(`first_name`) like ? ', ['%' . $keyword . '%'])
                    ->orWhereRaw('LOWER(`middle_name`) like ? ', ['%' . $keyword . '%'])
                    ->orWhereRaw('LOWER(`abbreviation_name`) like ? ', ['%' . $keyword . '%']);
            })
            ->orderByDesc('id')
            ->paginate($perPage);

        return response()->json([
            'total' => $taxonNames->total(),
            'data' => TaxonNameCollection::collection($taxonNames->items()),
            'per_page' => $taxonNames->perPage(),
            'current_page' => $taxonNames->currentPage(),
            'last_page' => $taxonNames->lastPage(),
        ]);
    }

    public function show($id)
    {
        $taxonName = TaxonName::with([
            'authors', 'exAuthors', 'reference', 'usages', 'nomenclature', 'rank'
        ])->where('is_publish','=',1)->find($id);

        if (!$taxonName) {
            return response([
                'message' => 'Not Found.'
            ], 404);
        }

        // 同模
        $homotypicCount = (boolean) TaxonName::where('id', '!=', $taxonName->id)
            ->where('object_group', $taxonName->object_group)
            ->where('object_group', '!=' , null)
            ->where('is_publish','=',1)
            ->count();

        // 同名
        $homonymsCount = (boolean) TaxonName::where('id', '!=', $taxonName->id)
            ->where('name', $taxonName->name)
            ->where('is_publish','=',1)
            ->count();

        // 是否有「有效學名」
        $hasAcceptedUsages = (boolean) ReferenceUsage::where('status', 'not-accepted')
            ->where('taxon_name_id', $id)
            ->where('is_indent', 1)
            ->leftJoin('references', 'references.id', '=', 'reference_usages.reference_id')
            ->where('references.type', '!=', Reference::TYPE_BACKBONE)
            ->where('references.type', '!=', Reference::TYPE_SUPER_BACKBONE)
            ->count();

        // 異名數量
        $u = ReferenceUsage::where('status', 'accepted')
            ->where('taxon_name_id', $id)
            ->where('is_indent', 0)
            ->leftJoin('references', 'references.id', '=', 'reference_usages.reference_id')
            ->where('references.type', '!=', Reference::TYPE_BACKBONE)
            ->where('references.type', '!=', Reference::TYPE_SUPER_BACKBONE)
            ->get();

        if ($u->count() == 0) {
            $synonymsCount = 0;
        } else {
            $synonymsQuery = ReferenceUsage::query();
            $synonymsQuery->where(function ($query) use ($u) {
                foreach ($u as $uu) {
                    $query->orWhere(function ($q) use ($uu) {
                        $q->where('reference_usages.reference_id', $uu->reference_id)
                            ->where('group', $uu->group)
                            ->where('status', 'not-accepted')
                            ->where('is_indent', 1);
                    });
                }
            });
            $synonymsCount = $synonymsQuery->count();
        }

        // 俗名顯示
        $commonNames = ReferenceUsage::query()
            ->select('reference_id', 'reference_usages.properties', 'references.publish_year',  'references.type')
            ->where('status', 'accepted')
            ->where('taxon_name_id', $id)
            ->leftJoin('references', 'references.id', '=', 'reference_usages.reference_id')
            ->whereJsonLength('reference_usages.properties->common_names', '>', 0)
            ->orderBy('references.publish_year', 'desc')
            ->get();

        $referenceCount = ReferenceUsage::query()
            // ->from(DB::raw('(SELECT reference_usages.*, references.type FROM reference_usages left join `references` on reference_usages.reference_id = references.id) t'))
            ->select('reference_usages.*', 'references.type')
            ->leftJoin('references', 'references.id', '=', 'reference_usages.reference_id')
            ->where('reference_usages.taxon_name_id', $id)
            ->where('references.type', '!=', Reference::TYPE_BACKBONE)
            ->where('references.type', '!=', Reference::TYPE_SUPER_BACKBONE)
            ->count();

        $subTaxonNameCount = ReferenceUsage::where('parent_taxon_name_id', $taxonName->id)
            ->orderBy('created_at', 'desc')
            ->count();

        return response()->json([
            'taxon_name' => new TaxonNameResource($taxonName),
            'common_name' => $commonNames->sortByDesc('publish_year')->map(function ($names) {
                return collect($names->properties['common_names'])
                    ->filter(function ($name) {
                        return $name['language'] == 'zh-tw';
                    });
            })
                ->flatten(1)
                ->first(),
            'tabs' => [
                // 同名
                [
                    'key' => 'homonym',
                    'display' => (boolean) $homonymsCount > 0,
                ],
                // 同模式學名
                [
                    'key' => 'homotypic',
                    'display' => (boolean) $homotypicCount > 0,
                ],
                // 有效學名
                [
                    'key' => 'accepted',
                    'display' => $hasAcceptedUsages,
                ],

                // 異名
                [
                    'key' => 'synonym',
                    'display' => (boolean) $synonymsCount > 0,
                ],

                // 引用文獻
                [
                    'key' => 'in-reference',
                    'display' => (boolean) $referenceCount > 0,
                ],
                [
                    'key' => 'sub-taxon-name',
                    'display' => (boolean) $subTaxonNameCount > 0,
                ],
                [
                    'key' => 'common-name',
                    'display' => (boolean) !! $commonNames->filter(function ($n) {
                        if ($n->type !== Reference::TYPE_SUPER_BACKBONE && $n->type !== Reference::TYPE_BACKBONE )
                        return true;
                    })->count(),
                ],
            ]
        ]);
    }

    public function info($id)
    {
        $taxonName = TaxonName::with([
            'authors', 'exAuthors', 'reference', 'usages', 'nomenclature', 'rank'
        ])->find($id);

        if (!$taxonName || $id != (int) $id) {
            return response([
                'message' => 'Not Found.'
            ], 404);
        }

        return response()->json([
            'data' => new TaxonNameResource($taxonName)
        ]);
    }

    public function usage_info($id)
    {
        $taxonName = TaxonName::with([
            'authors', 'exAuthors', 'reference', 'usages', 'nomenclature', 'rank'
        ])->find($id);

        if (!$taxonName || $id != (int) $id) {
            return response([
                'message' => 'Not Found.'
            ], 404);
        }

        return response()->json([
            'data' => new TaxonNameResource($taxonName)
        ]);
    }

    public function parents($id)
    {
        $currentTaxonNameId = $id;

        $taxonNameIds = [];

        while ($currentTaxonNameId != null) {
            $currentTaxonName = DB::table('accepted_usages')
                ->select('taxon_name_id', 'parent_taxon_name_id')
                ->where('taxon_name_id', $currentTaxonNameId)
                ->first();

            if ($currentTaxonName && $currentTaxonName->parent_taxon_name_id) {
                $taxonNameIds[] = $currentTaxonName->parent_taxon_name_id;
            }

            $currentTaxonNameId = $currentTaxonName ? $currentTaxonName->parent_taxon_name_id : null;
        }

        $parents = TaxonName::with('authors', 'exauthors', 'originalTaxonName.authors', 'originalTaxonName.exauthors')
            ->whereIn('id', $taxonNameIds)
            ->get();

        return response()->json([
            'data' => $parents->map(function ($p) {
                $usage = ReferenceUsage::select('reference_usages.*', 'references.publish_year')
                    ->leftJoin('references', 'reference_usages.reference_id', '=', 'references.id')
                    ->where('reference_usages.properties->common_names', 'like', '%zh-tw%')
                    ->where('taxon_name_id', $p->id)
                    ->where('status', 'accepted')
                    ->orderBy('references.publish_year', 'desc')
                    ->orderBy('updated_at', 'desc')
                    ->first();

                $commonName = $usage ? collect($usage->properties['common_names'])->where('language', 'zh-tw')->first()['name'] : '';
                $speciesLayer = isset($p->properties['species_layers']) ? $p->properties['species_layers'] : [];

                return [
                    'id' => $p->id,
                    'nomenclature' => $p->nomenclature,
                    'rank' => $p->rank,
                    'name' => $p->name,
                    'original_taxon_name' => $p->originalTaxonName ? TaxonNameCollection::collection([$p->originalTaxonName])[0] : null,
                    'authors' => PersonCollection::collection($p->authors),
                    'ex_authors' => PersonCollection::collection($p->exAuthors),
                    'publish_year' => $p->publish_year,
                    'properties' => $p->properties,
                    'common_name_tw' => $commonName,
                    'species_layers' => collect($speciesLayer)->map(function ($s) {
                        return [
                            'rank' => Rank::where('abbreviation', ($s['rank_abbreviation']))->first(),
                            'latin_name' => $s['latin_name']
                        ];
                    }),
                ];
            })->sortBy(function ($parent) {
                return $parent['rank']->order;
            })->values(),
        ]);
    }

    public function homonyms(Request $request, $id)
    {
        $taxonName = TaxonName::find($id);

        $homonymsQuery = TaxonName::select([
            'taxon_names.*',
            'references.publish_year as reference_publish_year',
        ])->with([
            'authors',
            'exAuthors',
            'reference',
            'nomenclature', 'rank',
            'originalTaxonName.authors',
            'originalTaxonName.exauthors'
        ])
            ->leftJoin('references', 'references.id', 'taxon_names.reference_id')
            ->where('taxon_names.id', '!=', $taxonName->id)
            ->where('taxon_names.is_publish', '=', 1)
            ->where('name', $taxonName->name);

        $direction = $request->get('direction');
        if (!$direction) {
            $homonymsQuery->orderBy('taxon_names.name');
        } else {
            if ($request->get('sortby') === 'publish_year') {
                $homonymsQuery->orderBy('references.publish_year', $direction);
            }

            if ($request->get('sortby') === 'taxon_name') {
                $homonymsQuery->orderBy('taxon_names.name', $direction);
            }
        }

        $homonyms = $homonymsQuery->paginate();

        return response()->json([
            'total' => $homonyms->total(),
            'data' => TaxonNameCollection::collection($homonyms->items()),
            'per_page' => $homonyms->perPage(),
            'current_page' => $homonyms->currentPage(),
            'last_page' => $homonyms->lastPage(),
        ]);
    }

    public function homotypic(Request $request, $id)
    {

        $taxonName = TaxonName::find($id);

        $homotypicQuery = TaxonName::select([
            'taxon_names.*',
            'references.publish_year as reference_publish_year',
            ])->with([
                'authors',
                'exAuthors',
                'reference',
                'nomenclature', 'rank',
                'originalTaxonName.authors',
                'originalTaxonName.exauthors'
            ])
            ->leftJoin('references', 'references.id', 'taxon_names.reference_id')
            ->where('taxon_names.id', '!=', $taxonName->id)
            ->where('taxon_names.is_publish', '=', 1)
            ->where('taxon_names.object_group', '=', $taxonName->object_group);

        $direction = $request->get('direction');

        if (!$direction) {
            $homotypicQuery->orderBy('taxon_names.name');
        } else {
            if ($request->get('sortby') === 'publish_year') {
                $homotypicQuery->orderBy('references.publish_year', $direction);
            }

            if ($request->get('sortby') === 'taxon_name') {
                $homotypicQuery->orderBy('taxon_names.name', $direction);
            }
        }
        
        $homotypic = $homotypicQuery->paginate();

        return response()->json([
            'total' => $homotypic->total(),
            'data' => TaxonNameSimpleSubResource::collection($homotypic->items()),
            'per_page' => $homotypic->perPage(),
            'current_page' => $homotypic->currentPage(),
            'last_page' => $homotypic->lastPage(),
        ]);
    }

    public function accepted(Request $request, $id)
    {
        $u = ReferenceUsage::where('status', 'not-accepted')
            ->where('taxon_name_id', $id)
            ->leftJoin('references', 'references.id', '=', 'reference_usages.reference_id')
            ->where('references.type', '!=', Reference::TYPE_BACKBONE)
            ->where('references.type', '!=', Reference::TYPE_SUPER_BACKBONE)
            ->get();

        if ($u->count() === 0) {
            return response()->json([
                'total' => 0,
                'data' => [],
            ]);
        }

        $acceptedUsagesQuery = ReferenceUsage::with([
            'reference',
            'taxonName.nomenclature',
            'taxonName.rank',
            'taxonName.authors',
            'taxonName.exAuthors',
            'taxonName.reference.authors',
            'taxonName.originalTaxonName',
            'taxonName.originalTaxonName.authors',
            'taxonName.originalTaxonName.exAuthors',
        ])
            ->select([
                'reference_usages.*',
                'references.publish_year as reference_publish_year',
                'taxon_names.name as taxon_name_name',
            ])
            ->leftJoin('taxon_names', 'taxon_names.id', 'reference_usages.taxon_name_id')
            ->leftJoin('references', 'references.id', 'reference_usages.reference_id');

        $acceptedUsagesQuery->where(function ($query) use ($u) {
            foreach ($u as $uu) {
                $query->orWhere(function ($q) use ($uu) {
                    $q->where('reference_usages.reference_id', $uu->reference_id)
                        ->where('group', $uu->group)
                        ->where('status', 'accepted');
                });
            }
        });

        $direction = $request->get('direction');
        if (!$direction) {
            $acceptedUsagesQuery->orderBy('taxon_name_name')
                ->orderBy('reference_publish_year');
        } else {
            if ($request->get('sortby') === 'publish_year') {
                $acceptedUsagesQuery->orderBy('reference_publish_year', $direction);
            }

            if ($request->get('sortby') === 'taxon_name') {
                $acceptedUsagesQuery->orderBy('taxon_name_name', $direction);
            }
        }

        $acceptedUsages = $acceptedUsagesQuery->paginate();

        return response()->json([
            'total' => $acceptedUsages->total(),
            'data' => $acceptedUsages->map(function ($usage) {
                $u = [
                    'show_page' => $usage->showPage,
                    'figure' => $usage->figure,
                    'reference' => $usage->reference,
                    'status' => $usage->status,
                    'properties' => $usage->properties,
                ];
                $u['taxon_name'] = TaxonNameCollection::collection([$usage->taxonName])[0];
                return $u;
            }),
            'per_page' => $acceptedUsages->perPage(),
            'current_page' => $acceptedUsages->currentPage(),
            'last_page' => $acceptedUsages->lastPage(),
        ]);
    }

    public function synonyms(Request $request, $id)
    {
        $u = ReferenceUsage::where('status', 'accepted')
            ->where('taxon_name_id', $id)
            ->where('is_indent', 0)
            ->get();

        if ($u->count() === 0) {
            return response()->json([
                'total' => 0,
                'data' => [],
            ]);
        }

        $synonymsQuery = ReferenceUsage::with([
            'reference',
            'taxonName.nomenclature',
            'taxonName.rank',
            'taxonName.authors',
            'taxonName.exAuthors',
            'taxonName.reference.authors',
            'taxonName.originalTaxonName',
            'taxonName.originalTaxonName.authors',
            'taxonName.originalTaxonName.exAuthors',
        ])
            ->select([
                'reference_usages.*',
                'references.publish_year as reference_publish_year',
                'taxon_names.name as taxon_name_name',
            ])
            ->leftJoin('taxon_names', 'taxon_names.id', 'reference_usages.taxon_name_id')
            ->leftJoin('references', 'references.id', 'reference_usages.reference_id');

        $synonymsQuery->where(function ($query) use ($u) {
            foreach ($u as $uu) {
                $query->orWhere(function ($q) use ($uu) {
                    $q->where('reference_usages.reference_id', $uu->reference_id)
                        ->where('group', $uu->group)
                        ->where('status', 'not-accepted')
                        ->where('is_indent', 1);
                });
            }
        });

        $direction = $request->get('direction');
        if (!$direction) {
            $synonymsQuery->orderBy('taxon_name_name')
                ->orderBy('reference_publish_year');
        } else {
            if ($request->get('sortby') === 'publish_year') {
                $synonymsQuery->orderBy('reference_publish_year', $direction);
            }

            if ($request->get('sortby') === 'taxon_name') {
                $synonymsQuery->orderBy('taxon_name_name', $direction);
            }
        }

        $synonyms = $synonymsQuery
                    ->where('references.type', '!=', Reference::TYPE_BACKBONE)
                    ->where('references.type', '!=', Reference::TYPE_SUPER_BACKBONE)
                    ->paginate(50);

        $result = $synonyms->map(function ($usage) {
            return [
                'status' => $usage->status,
                'indications' => $usage->properties['indications'] ?? [],
                'taxon_name' => $usage->taxonName ? TaxonNameCollection::collection([$usage->taxonName])[0] : null,
                'reference' => $usage->reference,
            ];
        });
        return response()->json([
            'total' => $synonyms->total(),
            'data' => $result,
            'per_page' => $synonyms->perPage(),
            'current_page' => $synonyms->currentPage(),
            'last_page' => $synonyms->lastPage(),
        ]);
    }

    public function references(Request $request, $id)
    {
        $referenceQuery = ReferenceUsage::select(DB::raw('reference_usages.*'))
            ->with(['reference.authors', 'taxonName.rank', 'taxonName.nomenclature'])
            ->from(DB::raw('(SELECT * FROM reference_usages ORDER BY created_at DESC) reference_usages'))
            ->leftjoin('references', 'references.id', 'reference_usages.reference_id')
            ->where('taxon_name_id', $id)
            ->where('references.type', '!=', Reference::TYPE_BACKBONE)
            ->where('references.type', '!=', Reference::TYPE_SUPER_BACKBONE)
            ->where('is_title', false);

        $direction = $request->get('direction');
        if (!$direction) {
            $referenceQuery->orderBy('references.publish_year');
        } else {
            if ($request->get('sortby') === 'publish_year') {
                $referenceQuery->orderBy('references.publish_year', $direction);
            }
        }

        $reference = $referenceQuery->paginate();

        return response()->json([
            'total' => $reference->total(),
            'data' => $reference->items(),
            'per_page' => $reference->perPage(),
            'current_page' => $reference->currentPage(),
            'last_page' => $reference->lastPage(),
        ]);
    }

    public function per_usages(Request $request, $id)
    {
        $new_reference_array = array();
        $already_ids = array();

        // 1. 相同的taxon_name_id reference_usages 的 per_usages
        // 這邊要加上show_page
        $referenceIds2 = ReferenceUsage::select('per_usages')
            ->where('taxon_name_id', $id)
            ->whereRaw('JSON_EXTRACT(per_usages, "$[*].reference_id")'.  "!= 'null'")
            ->pluck('per_usages');
        
        foreach($referenceIds2 as $referenceIds22){
            foreach($referenceIds22 as $per_usage){

                if  (!in_array($per_usage['reference_id'], $already_ids)){

                    $reference = Reference::with(['authors'])->where('id', $per_usage['reference_id'])->first();

                    $now_a = [
                        'show_page' => $per_usage['show_page'],
                        'id' => $reference['id'],
                        'type' => $reference['type'],
                        'title' => $reference['title'],
                        'subtitle' => $reference['subtitle'],
                        'publish_year' => (int)$reference['publish_year'],
                        'language' => $reference['language'],
                        'properties' => $reference['properties'],
                        'book' => $reference['book'] ? BookCollection::collection([$reference['book']])[0] : [],
                        'note' => $reference['note'],
                        'authors' => PersonCollection::collection($reference['authors']),
                        'is_publish' => $reference['is_publish'],        

                    ];

                    array_push($already_ids, $per_usage['reference_id']);
                    array_push($new_reference_array, $now_a);
                }
            }

        }

        // 2. 相同的taxon_name_id reference_usages 的 reference_id
        $referenceIds = Reference::with(['authors'])
        ->select('reference_usages.reference_id', 'references.*')
        ->distinct() // 排除重複
        ->leftjoin('reference_usages', 'references.id', 'reference_usages.reference_id')
        ->where('reference_usages.taxon_name_id', $id)
        ->where('reference_usages.status', 'accepted')
        ->where('references.type', '!=', Reference::TYPE_BACKBONE)
        ->where('references.type', '!=', Reference::TYPE_SUPER_BACKBONE)
        ->where('reference_usages.is_title', false)
        ->orderBy('references.publish_year', 'ASC')
        ->get()
        ->map(function($reference) {
            return [
                'id' => $reference['id'],
                'type' => $reference['type'],
                'title' => $reference['title'],
                'subtitle' => $reference['subtitle'],
                'publish_year' => (int)$reference['publish_year'],
                'language' => $reference['language'],
                'properties' => $reference['properties'],
                'book' => $reference['book'] ? BookCollection::collection([$reference['book']])[0] : [],
                'note' => $reference['note'],
                'authors' => PersonCollection::collection($reference['authors']),
                'is_publish' => $reference['is_publish'],        
            ];
        });
    
        foreach($referenceIds as $reference){
            if (!in_array($reference['id'], $already_ids)){
                array_push($already_ids, $reference['id']);
                array_push($new_reference_array, $reference);
            }
        }

        array_multisort(array_column($new_reference_array, 'publish_year'), SORT_ASC, $new_reference_array);

        return response()->json([
            'data' => $new_reference_array,
        ]);
    }

    public function subTaxonNames(Request $request, $id)
    {
        $currentTaxonName = TaxonName::find($id);

        $taxonNameIds = ReferenceUsage::where('parent_taxon_name_id', $id)
            ->orderBy('reference_usages.created_at', 'desc')
            ->pluck('taxon_name_id');

        $needSubQueryIds = TaxonName::select('taxon_names.*')
            ->leftJoin('references', 'references.id', 'taxon_names.reference_id')
            ->leftJoin('ranks', 'ranks.id', 'taxon_names.rank_id')
            ->whereIn('taxon_names.id', $taxonNameIds)
            ->where('ranks.sub_group', $currentTaxonName->rank->id)
            ->get()
            ->pluck('id');

        $subTaxonNameIds = ReferenceUsage::whereIn('parent_taxon_name_id', $needSubQueryIds)
            ->orderBy('reference_usages.created_at', 'desc')
            ->pluck('taxon_name_id');

        $allIds = $taxonNameIds->merge($subTaxonNameIds);

        $taxonNamesQuery = TaxonName::query()
            ->select('taxon_names.*')
            ->selectRaw('IF(references.publish_year is null, taxon_names.publish_year, references.publish_year) as year')
            ->with([
                'authors',
                'exAuthors',
                'reference',
                'nomenclature', 'rank',
                'originalTaxonName.authors',
                'originalTaxonName.exauthors',
                'usages' => function ($query) {
                    $query->select(['reference_usages.*', 'references.publish_year', 'references.id'])
                        ->where('status', 'accepted')
                        ->leftJoin('references', 'references.id', '=', 'reference_usages.reference_id')
                        ->where('reference_usages.properties->common_names', 'like', '%zh-tw%')
                        ->orderBy('references.publish_year');
                },
            ])
            ->leftJoin('references', 'references.id', 'taxon_names.reference_id')
            ->whereIn('taxon_names.id', $allIds);

        $direction = $request->get('direction');
        if (!$direction) {
            $taxonNamesQuery->orderBy('name');
        } else {
            if ($request->get('sortby') === 'publish_year') {
                $taxonNamesQuery->orderBy('year', $direction);
            }

            if ($request->get('sortby') === 'taxon_name') {
                $taxonNamesQuery->orderBy('name', $direction);
            }

            if ($request->get('sortby') === 'rank') {
                $taxonNamesQuery->orderBy('rank_id', $direction);
            }
        }

        $allSubNames = $taxonNamesQuery->paginate(50);

        return response()->json([
            'total' => $allSubNames->total(),
            'data' => TaxonNameCollection::collection($allSubNames->items()),
            'per_page' => $allSubNames->perPage(),
            'current_page' => $allSubNames->currentPage(),
            'last_page' => $allSubNames->lastPage(),
        ]);
    }

    public function commonNames(Request $request, $id)
    {
        $usagesQuery = ReferenceUsage::query()
            ->select(['reference_usages.properties->common_names as common_names', 'reference_usages.taxon_name_id', 'reference_usages.id', 'references.publish_year', 'references.id as reference_id'])
            ->where('status', 'accepted')
            ->where('taxon_name_id', $id)
            ->leftJoin('references', 'references.id', '=', 'reference_usages.reference_id')
            ->where('references.type', '!=', Reference::TYPE_BACKBONE)
            ->where('references.type', '!=', Reference::TYPE_SUPER_BACKBONE)
            ->whereJsonLength('reference_usages.properties->common_names', '>', 0);

        $direction = $request->get('direction');
        if (!$direction) {
            $usagesQuery->orderBy('references.publish_year', 'desc');
        } else {
            if ($request->get('sortby') === 'publish_year') {
                $usagesQuery->orderBy('references.publish_year', $direction);
            }
        }

        $usages = $usagesQuery->get();

        $references = Reference::with(['authors'])
            ->whereIn('id', $usages->pluck('reference_id'))
            ->get()
            ->keyBy('id');

        $names = collect([]);

        $usages->each(function ($usage) use ($names, $references) {
            collect(json_decode($usage->common_names))
                ->each(function ($n) use ($names, $usage, $references) {
                    $names->push([
                        'name' => $n->name,
                        'area' => $n->area,
                        'language' => $n->language,
                        'publish_year' => $usage->publish_year,
                        'reference' => ReferenceCollection::collection([$references[$usage->reference_id]])->first()
                    ]);
                });
        });

        if ($request->get('sortby') === 'language') {
            $names = $direction === 'desc' ? $names->sortByDesc('language')->values()->all() : $names->sortBy('language')->values()->all();
        }

        return response()->json([
            'data' => $names,
        ]);
    }

    public function update($id, TaxonNameRequest $request)
    {
        $taxonName = ctype_digit((string) $id) ? TaxonName::find((int) $id) : null;

        if (!$taxonName) {
            return response()->json(['message' => '找不到此學名'], 404);
        }
        $id = (int) $id;

        $taxonNameLogService = new TaxonNameLogService();
        $taxonNameLogService->initOriginData($taxonName);

        $nomenclatureId = $request->get('nomenclature_id');
        $rankId = $request->get('rank_id');
        $authorIds = $request->get('authors') ?? [];
        $exAuthorIds = $request->get('ex_authors') ?? [];
        $usage = $request->get('usage') ?? [];
        $referenceId = $usage['reference_id'] ?? null;
        $name = trim(preg_replace('!\s+!', ' ', str_replace("\n", '', $request->get('name') ?? '')));

        $service = new TaxonNameService($taxonName);

        if ($existId = $service->hasTaxonNameExist($nomenclatureId, $rankId, $name, $referenceId, $authorIds, true)) {
            return response()->json([
                'message' => 'TaxonName exist',
                'errors' => [
                    'same_id' => $existId,
                ],
            ])->setStatusCode(409);
        } else if ($existId = $service->hasTaxonNameExist($nomenclatureId, $rankId, $name, $referenceId, $authorIds, false)){
            return response()->json([
                'message' => 'TaxonName draft exist',
                'errors' => [
                    'same_id' => $existId,
                ],
            ])->setStatusCode(409);
        }

        // 檢查是否有 name 相同的疑似重複資料(排除自己)
        if (!$request->boolean('has_checked_duplicates')) {
            $duplicates = TaxonName::with([
                    'authors', 'exAuthors', 'reference', 'reference.authors',
                    'nomenclature', 'rank', 'originalTaxonName.authors',
                ])
                ->whereNull('deleted_at')
                ->where('name', $name)
                ->where('id', '!=', $id)
                ->get();

            if ($duplicates->isNotEmpty()) {
                return response()->json([
                    'message' => 'TaxonName possibly duplicates',
                    'data' => TaxonNameSelectCollection::collection($duplicates),
                ])->setStatusCode(409);
            }
        }

        if (isset($referenceId) &&  $request->get('is_publish', true)){

            
            if (Reference::where('id',$referenceId)->where('is_publish',false)->count() >0){
                $publishingReference = Reference::find($referenceId);
                $publishingReference->is_publish = true;
                $publishingReference->save();

                // 如果文獻一起被發佈了 要加上update log
                $referenceLogService = new ReferenceLogService();
                $referenceLogService->initOriginData($publishingReference);
                $referenceLogService->write(LogType::REFERENCE, $publishingReference->id, LogAction::UPDATE, ['is_publish']);

            } else {
                $publishingReference = Reference::find($referenceId);
            }

            if (isset($publishingReference->book_id)){

                $publishingBook = Book::find($publishingReference->book_id);
                $publishingBook->is_publish = true;
                $publishingBook->save();
        
            }
        }

        $taxonName = $service->saveAll([
            'nomenclature_id' => $nomenclatureId,
            'rank_id' => $rankId,
            'name' => $name,
            'formatted_authors' => $request->get('formatted_authors'),
            'original_taxon_name_id' => $request->get('original_taxon_name_id'),
            'genus_taxon_name_id' => $request->get('genus_taxon_name_id'),
            'cv_taxon_name_id' => $request->get('cv_taxon_name_id'),
            'cv_name' => $request->get('cv_name'),
            'type_specimens' => $request->get('type_specimens'),
            'publish_year' => $request->get('publish_year'),
            'note' => $request->get('note'),
            'is_hybrid' => $request->get('is_hybrid'),
            'hybrid_parents_id' => $request->get('hybrid_parents_id'),
            'latin_genus' => $request->get('latin_genus'),
            'latin_name' => $request->get('latin_name'),
            'latin_s1' => $request->get('latin_s1'),
            'reference_name' => $request->get('reference_name'),
            'authors_name' => $request->get('authors_name'),
            'species_id' => $request->get('species_id'),
            'species_layers' => $request->get('species_layers'),
            'replacement_name' => $request->get('replacement_name'),
            'spelling_variation' => $request->get('spelling_variation'),
            'type_name' => $request->get('type_name'),
            'usage' => $referenceId ? $request->get('usage') : [],

            // ICNP
            'is_approved_list' => $request->get('is_approved_list', false),
            'initial_year' => $request->get('initial_year'),

            // ICNP
            'genome_composition' => $request->get('genome_composition'),
            'host' => $request->get('host'),

            'is_publish' => $request->get('is_publish'),
            'kingdom_taxon_name_id' => $request->get('kingdom_taxon_name_id'),

            'from_import' => false,
        ],
            $authorIds,
            $exAuthorIds,
            $usage
        );

        $taxonNameLogService->saveUpdateLog($taxonName, $authorIds, $exAuthorIds);

        if ($nomenclatureId != 4) {
            $service->getAndUpdateObjectGroups();
        }

        if ($rankId == 47) {
            TaicolApiService::updateName(['hybrid_name_id' => $id], silent: true);
        } else {
            TaicolApiService::updateName(['name_id' => $id], silent: true);
        }

        return response([
            'id' => $taxonName->id,
            'isPublish' => $request->get('is_publish', true)
        ]);
    }

    public function store(TaxonNameRequest $request)
    {
        $service = (new TaxonNameService(new TaxonName()));

        $nomenclatureId = $request->get('nomenclature_id');
        $rankId = $request->get('rank_id');
        $authorIds = $request->get('authors') ?? [];
        $usage = $request->get('usage') ?? [];
        $referenceId = $usage['reference_id'] ?? null;
        $name = trim(preg_replace('!\s+!', ' ', str_replace("\n", '', $request->get('name') ?? '')));

        if ($service->hasTaxonNameExist($nomenclatureId, $rankId, $name, $referenceId, $authorIds, true)) {
            return response([
                'message' => 'TaxonName exist'
            ])->setStatusCode(409);

        } else if ($service->hasTaxonNameExist($nomenclatureId, $rankId, $name, $referenceId, $authorIds, false)){
            return response([
                'message' => 'TaxonName draft exist'
            ])->setStatusCode(409);
        }

        if (!$request->boolean('has_checked_duplicates')) {
            $duplicates = TaxonName::with([
                    'authors', 'exAuthors', 'reference', 'reference.authors',
                    'nomenclature', 'rank', 'originalTaxonName.authors',
                ])
                ->whereNull('deleted_at')
                ->where('name', $name)
                ->get();

            if ($duplicates->isNotEmpty()) {
                return response()->json([
                    'message' => 'TaxonName possibly duplicates',
                    'data' => TaxonNameSelectCollection::collection($duplicates),
                ])->setStatusCode(409);
            }
        }

        if (isset($referenceId) &&  $request->get('is_publish', true)){

            $publishingReference = Reference::find($referenceId);
            $publishingReference->is_publish = true;
            $publishingReference->save();

            if (isset($publishingReference->book_id)){
                $publishingBook = Book::find($publishingReference->book_id);
                $publishingBook->is_publish = true;
                $publishingBook->save();
            }
        }

        $taxonName = $service->saveAll([
            'nomenclature_id' => $nomenclatureId,
            'rank_id' => $rankId,
            'name' => $name,
            'formatted_authors' => $request->get('formatted_authors'),
            'original_taxon_name_id' => $request->get('original_taxon_name_id'),
            'genus_taxon_name_id' => $request->get('genus_taxon_name_id'),
            'cv_taxon_name_id' => $request->get('cv_taxon_name_id'),
            'cv_name' => $request->get('cv_name'),
            'type_specimens' => $request->get('type_specimens'),
            'publish_year' => $request->get('publish_year'),
            'note' => $request->get('note'),
            'is_hybrid' => $request->get('is_hybrid'),
            'hybrid_parents_id' => $request->get('hybrid_parents_id'),
            'latin_genus' => trim(str_replace("\x00", "", $request->get('latin_genus'))),
            'latin_name' => trim(str_replace("\x00", "", $request->get('latin_name'))),
            'latin_s1' => trim(str_replace("\x00", "", $request->get('latin_s1'))),
            'reference_name' => $request->get('reference_name'),
            'authors_name' => $request->get('authors_name'),
            'species_id' => $request->get('species_id'),
            'species_layers' => $request->get('species_layers'),
            'replacement_name' => $request->get('replacement_name'),
            'spelling_variation' => $request->get('spelling_variation'),
            'type_name' => $request->get('type_name'),
            'usage' => $request->get('usage'),

            // ICNP
            'is_approved_list' => $request->get('is_approved_list', false),
            'initial_year' => $request->get('initial_year'),

            // ICNP
            'genome_composition' => $request->get('genome_composition'),
            'host' => $request->get('host'),
            'is_publish' => $request->get('is_publish'),
            'kingdom_taxon_name_id' => $request->get('kingdom_taxon_name_id'),

            'from_import' => false,
        ],
            $authorIds,
            $request->get('ex_authors') ?? [],
            $usage,
        );

        $service->saveToMyFavoriteItem();
        $logService = new LogService();
        $logService->writeCreateLog(LogType::TAXON_NAME, $taxonName->id);

        if ($nomenclatureId != 4) {
            $service->getAndUpdateObjectGroups();
        }

        if ($rankId == 47) {
            TaicolApiService::updateName(['hybrid_name_id' => $taxonName->id], silent: true);
        } else {
            TaicolApiService::updateName(['name_id' => $taxonName->id], silent: true);
        }

        return response(TaxonNameCollection::collection([$taxonName])[0]);
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => 'required|file|max:1000|mimes:xls,xlsx',
        ], [
            'max' => '超過上傳限制 1MB',
            'required' => '必填',
            'mimes' => '檔案類型必須為 :values'
        ]);

        $userId = $request->user()->id;

        // 擋重複：同 user 同 type 已有進行中任務（避免 queue 層疊加）
        $inProgress = ImportLog::where('user_id', $userId)
            ->where('type', 'taxon_name')
            ->whereIn('status', ['pending', 'processing'])
            ->exists();

        if ($inProgress) {
            return response()->json([
                'message' => '您已有一筆學名匯入正在處理中，請待其完成後再上傳。',
            ])->setStatusCode(409);
        }

        $file = $request->file('file');
        $path = $file->store('imports');

        $log = ImportLog::create([
            'type' => 'taxon_name',
            'status' => 'pending',
            'user_id' => $userId,
            'file_path' => $path,
            'original_filename' => $file->getClientOriginalName(),
        ]);

        ImportTaxonNameJob::dispatch($log->id);

        return response()->json([
            'message' => 'accepted',
            'log_id' => $log->id,
        ])->setStatusCode(202);
    }

    public function typeSpecimens($id)
    {
        $usage = TaxonName::find($id);
        
        return response(
          collect($usage->type_specimens)->map(function ($t) {
                    if (array_key_exists('collectors', $t)){
                        $t['collectors'] = PersonCollection::collection(Person::whereIn('id',array_column($t['collectors'], 'id'))->get());
                    }
                    $t['country'] = isset($t['country_id']) ? Country::find($t['country_id']) : null;
                    $t['lecto_designated_reference'] = isset($t['lecto_designated_reference_id']) ? ReferenceCollection::collection([Reference::find($t['lecto_designated_reference_id'])])->first() : null;
                    return $t;
                }) ?? [],
        );
    }

}
