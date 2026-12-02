<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PersonRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     * 長度上限依正式站 persons 欄位（varchar）設定，超過會被 DB 拒絕而回 500。
     *
     * @return array
     */
    public function rules()
    {
        $departments = $this->get('biology_departments', []);

        return [
            'last_name' => 'required|string|max:30',
            'first_name' => 'required|string|max:30',
            'middle_name' => 'nullable|string|max:80',
            'year_of_birth' => 'nullable|digits:4|integer|min:1100',
            'year_of_death' => 'nullable|digits:4|integer|min:1100',
            'year_of_publication' => 'nullable|string|max:30',
            'biology_departments' => 'required|array',
            // 不限定選項值，避免舊資料有其他寫法時無法再編輯；合併後須放得進 varchar(255)
            'biology_departments.*' => 'string|max:30',
            'original_full_name' => 'required|string|max:255',
            'other_names' => 'nullable|string|max:255',
            'abbreviation_name' => [
                Rule::requiredIf(is_array($departments) && in_array('plantae', $departments, true)),
                'nullable',
                'string',
                'max:30',
            ],
            'country_numeric_code' => 'nullable|integer|exists:countries,numeric_code',
            'biological_group' => 'nullable|string|max:100',
        ];
    }

    public function messages()
    {
        return [
            'required' => 'person.required',
            'min' => 'person.min',
            'digits' => 'person.digits',
            'integer' => 'person.integer',
            'max' => 'common.max',
            'string' => 'common.invalid',
            'array' => 'common.invalid',
            'exists' => 'common.notExists',
        ];
    }
}
