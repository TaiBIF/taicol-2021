<?php

namespace App\Http\Requests;

use App\Nomenclature;
use App\Rank;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TaxonNameRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        $rank = Rank::find($this->get('rank_id'));
        $nomenclature = Nomenclature::find($this->get('nomenclature_id'));

        // 物種階層
        $speciesRank = Rank::where('key', 'species')->first();
        $hybridParents = $this->get('hybrid_parents', []);
        $hybridParents = is_array($hybridParents) ? array_filter($hybridParents) : [];
        $id = $this->get('id');

        // 栽培植物（品種群 / 品種）
        $isCultivar = $rank && Rank::isCultivarKey($rank->key);

        return [
            'nomenclature_id' => 'required|integer|exists:nomenclatures,id',
            'rank_id' => 'required|integer|exists:ranks,id',
            'authors' => 'nullable|array|exists:persons,id',
            'authors.*' => 'integer',
            'ex_authors' => 'nullable|array|exists:persons,id',
            'ex_authors.*' => 'integer',
            // 長度上限依正式站 taxon_names 欄位設定，超過會被 DB 拒絕而回 500
            'name' => 'nullable|string|max:255',
            'formatted_authors' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:65535',
            'is_publish' => 'nullable|boolean',
            'kingdom_taxon_name_id' => 'nullable|integer|exists:taxon_names,id',
            'usage' => 'nullable|array',
            'usage.reference_id' => 'nullable|integer|exists:references,id',
            'hybrid_parents_id' => 'nullable|array',
            'is_hybrid_formula' => 'boolean|',
            'original_taxon_name_id' => [
                'nullable',
                'exists:taxon_names,id',
                function ($attribute, $value, $fail) use ($id) {
                    if ($id === $value) {
                        $fail('common.selfNotAllowed');
                    }
                },
            ],
            'genus_taxon_name_id' => [
                Rule::requiredIf(
                    $rank && $nomenclature && in_array($rank->id, [31, 32, 33]) && $nomenclature->group === 'plant'
                ),
            ],
            'cv_taxon_name_id' => [
                Rule::requiredIf($isCultivar),
                'nullable',
                function ($attribute, $value, $fail) use ($id, $isCultivar) {
                    if (!$isCultivar || !$value) return;
                    if ($id && (int) $id === (int) $value) {
                        $fail('common.selfNotAllowed');
                        return;
                    }
                    $cvTaxonName = \App\TaxonName::whereNull('deleted_at')->find($value);
                    if (!$cvTaxonName
                        || $cvTaxonName->nomenclature_id != 2
                        || $cvTaxonName->rank_id < Rank::CV_TAXON_RANK_ID_MIN
                        || $cvTaxonName->rank_id > Rank::CV_TAXON_RANK_ID_MAX) {
                        $fail('taxonName.wrongCvTaxon');
                    }
                },
            ],
            'cv_name' => [
                Rule::requiredIf($isCultivar),
                'nullable',
                'string',
                'max:255',
            ],
            'replacement_name' => [
                'nullable',
                'exists:taxon_names,id',
                function ($attribute, $value, $fail) use ($id) {
                    if ($id === $value) {
                        $fail('common.selfNotAllowed');
                    }
                },
            ],
            'spelling_variation' => [
                'nullable',
                'exists:taxon_names,id',
                function ($attribute, $value, $fail) use ($id) {
                    if ($id === $value) {
                        $fail('common.selfNotAllowed');
                    }
                },
            ],
            'hybrid_parents_id.0' => [
                Rule::requiredIf($rank && $rank->key === 'hybrid-formula'),
                Rule::requiredIf(count($hybridParents) === 1),
                function ($attribute, $value, $fail) use ($id, $hybridParents) {
                    if ($id === $value) {
                        $fail('common.selfNotAllowed');
                    }
                },
                'nullable',
                'exists:taxon_names,id'
            ],
            'hybrid_parents_id.1' => [
                Rule::requiredIf($rank && $rank->key === 'hybrid-formula'),
                Rule::requiredIf(count($hybridParents) === 1),
                function ($attribute, $value, $fail) use ($id, $hybridParents) {
                    if ($id === $value) {
                        $fail('common.selfNotAllowed');
                    }
                },
                'nullable',
                'exists:taxon_names,id'
            ],
            'latin_name' => [
                Rule::requiredIf(function () use ($rank, $speciesRank, $isCultivar) {
                    if ($isCultivar) return false;
                    return $rank && $rank->order < $speciesRank->order;
                }),
                'nullable',
                'string',
                'max:255',
            ],
            'latin_genus' => [
                Rule::requiredIf(function () use ($nomenclature, $rank, $speciesRank) {
                    if ($nomenclature?->group === 'virus') return false;
                    return $rank && $rank->order == $speciesRank->order;
                }),
                'nullable',
                'string',
                'max:255',
            ],
            'latin_s1' => [
                Rule::requiredIf(function () use ($nomenclature, $rank, $speciesRank) {
                    if ($nomenclature?->group === 'virus') return false;
                    return $rank && $rank->order == $speciesRank->order;
                }),
                'nullable',
                'string',
                'max:255',
            ],
            'species_id' => [
                Rule::requiredIf(function () use ($rank, $speciesRank, $isCultivar) {
                    if ($isCultivar) return false;
                    return $rank && $rank->order > $speciesRank->order
                        && $rank->key != 'hybrid-formula';
                }),
                'exists:taxon_names,id'
            ],
            'species_layers' => 'array',
            'species_layers.*.latin_name' => 'required|string|max:255',
            'species_layers.*.rank_abbreviation' => 'required|exists:ranks,abbreviation',
            'type_specimens' => 'array',
            'type_specimens.*.use' => 'required',
            'type_specimens.*.kind' => 'required|integer',
            'type_specimens.*.collection_year' => 'max:4',
            'type_specimens.*.collection_day' => 'max:2',
            'type_specimens.*.collectors' => 'array',
            'type_specimens.*.collectors.*.id' => 'exists:persons,id',
            'type_specimens.*.isotypes.*.herbarium' => 'required',
            'publish_year' => 'nullable|integer|regex:/^[1-2][0-9]{3}$/',
            'initial_year' => 'nullable|integer|regex:/^[1-2][0-9]{3}$/',
            'is_approved_list' => 'nullable|boolean',

            'usage.show_page' => [
                'nullable',
                'regex:/^[0-9a-zA-Z\-–,]+$/',
            ],
        ];
    }

    public function attributes()
    {
        return [
            'reference_name' => '文獻',
            'usage.show_page' => '學名出現頁碼',
        ];
    }

    public function messages()
    {
        return [
            'min' => 'taxonName.min',
            'integer' => 'taxonName.integer',
            'usage.show_page.regex' => 'taxonName.show_page.regex',
            'not_in' => 'taxonName.not_in',
            'required' => 'taxonName.required',
            'required_if' => 'taxonName.required_if',
            'required_without' => 'taxonName.required_without',
            'max' => 'common.max',
            'string' => 'common.invalid',
            'array' => 'common.invalid',
            'boolean' => 'common.invalid',
            'exists' => 'common.notExists',
            'regex' => 'common.invalid',
        ];
    }
}
