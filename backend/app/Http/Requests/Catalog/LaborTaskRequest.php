<?php

namespace App\Http\Requests\Catalog;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LaborTaskRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('labor_task')?->id;

        return [
            'trade_id' => ['required', Rule::exists('trades', 'id')->where('company_id', CompanyContext::id())],
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_.-]+$/', Rule::unique('labor_tasks', 'code')->where('company_id', CompanyContext::id())->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'unit' => ['required', 'string', 'max:10'],
            'hours_per_unit' => ['required', 'numeric', 'min:0'],
            'is_active' => ['boolean'],
            'price' => ['nullable', 'numeric', 'gt:0'],
            'valid_from' => ['nullable', 'date'],
        ];
    }
}
