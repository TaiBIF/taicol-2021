<?php

namespace App\Http\Requests;

use App\Rules\isBase64Image;
use Illuminate\Foundation\Http\FormRequest;

class ReferenceRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array
     */
    public function rules()
    {
        // 長度上限依正式站 references / books 欄位設定，超過會被 DB 拒絕而回 500
        return [
            // 4、6 是 backbone，沒有對應的 properties 類別，不能從表單建立
            'type' => 'required|Integer|in:1,2,3,5',
            'authors' => 'required|array|min:1|exists:persons,id',
            'authors.*' => 'integer',
            'image' => ['nullable', new isBase64Image],
            'publish_year' => 'required|regex:/^[1-2][0-9]{3}$/',
            'title' => 'nullable|string|max:1000',
            // subtitle 由前端依作者、年份等自動組成，超過 255 字由 ReferenceService 截斷
            'subtitle' => 'nullable|string',
            'language' => 'nullable|string|max:8',
            'note' => 'nullable|string|max:65535',
            'is_publish' => 'nullable|boolean',
            'book_id' => 'nullable|integer',
            'properties' => 'required|array',
            'properties.book_title_abbreviation' => 'nullable|string|max:255',
            'properties.check_list_type' => 'required_if:type,5|nullable|Integer|not_in:0',
            'properties.volume' => 'required_if:type,1|nullable|regex:/^[0-9a-zA-Z]+/',
            'properties.book_title' => 'required_if:type,1|required_if:type,2|required_if:type,5|required_if:type,3|nullable|string|max:255',
            'properties.pages_range' => 'nullable|regex:/^[0-9a-zA-Z\-–,]+$/u',
            'properties.edition' => 'nullable',
            'properties.chapter' => 'nullable|regex:/^[0-9a-zA-Z]+/',
            'properties.url' => 'nullable|url',
        ];
    }

    public function messages()
    {
        return [
            'min' => 'reference.min', //'必填',
            'not_in' => 'reference.not_in', //'必填',
            'required' => 'reference.required', //'必填',
            'required_if' => 'reference.required_if', //'必填',
            'integer' => 'reference.integer', //'須為數字',
            'properties.volume.regex' => 'reference.properties.volume.regex', //'只允許「數字」、「英文」',
            'properties.chapter.regex' => 'reference.properties.chapter.regex', //'只允許「數字」、「英文」',
            'properties.pages_range.regex' => 'reference.properties.pages_range.regex', //'只允許「數字」、「英文」、「–」、「,」',
            'regex' => 'reference.regex', //'格式不符',
            'image' => 'reference.image', //'格式不符 (jpg, jpeg, png)'
            'authors.exists' => 'reference.authors.exists', //'作者不存在,
            'properties.url.url' => 'reference.properties.url', //'網址格式不符',
            'type.in' => 'reference.not_in',
            'max' => 'common.max',
            'string' => 'common.invalid',
            'array' => 'common.invalid',
            'boolean' => 'common.invalid',
        ];
    }
}
