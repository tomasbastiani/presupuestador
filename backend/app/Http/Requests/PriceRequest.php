<?php

namespace App\Http\Requests;

use App\Models\Price;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PriceRequest extends FormRequest
{
    public function rules(): array
    {
        $table = $this->input('priceable_type') === 'labor_task' ? 'labor_tasks' : 'materials';

        return [
            'priceable_type' => ['required', Rule::in(array_keys(Price::TYPES))],
            'priceable_id' => ['required', 'integer', Rule::exists($table, 'id')->where('company_id', CompanyContext::id())],
            'price' => ['required', 'numeric', 'gt:0', 'max:999999999999'],
            'valid_from' => ['required', 'date'],
        ];
    }
}
