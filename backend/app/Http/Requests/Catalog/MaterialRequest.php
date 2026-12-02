<?php

namespace App\Http\Requests\Catalog;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MaterialRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('material')?->id;

        return [
            'trade_id' => ['nullable', Rule::exists('trades', 'id')->where('company_id', CompanyContext::id())],
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_.-]+$/', Rule::unique('materials', 'code')->where('company_id', CompanyContext::id())->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:10'],
            'pack_size' => ['required', 'numeric', 'gt:0'],
            'pack_label' => ['nullable', 'string', 'max:80'],
            'is_active' => ['boolean'],
            'price' => ['nullable', 'numeric', 'gt:0'],
            'valid_from' => ['nullable', 'date'],
        ];
    }
}
