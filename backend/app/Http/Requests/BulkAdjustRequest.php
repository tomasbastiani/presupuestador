<?php

namespace App\Http\Requests;

use App\Models\Price;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class BulkAdjustRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'percent' => ['required', 'numeric', 'min:-90', 'max:1000', 'not_in:0'],
            'trade_id' => ['nullable', 'integer', Rule::exists('trades', 'id')->where('company_id', CompanyContext::id())],
            'priceable_type' => ['nullable', Rule::in(array_keys(Price::TYPES))],
            'valid_from' => ['required', 'date'],
            'preview' => ['nullable', 'boolean'],
        ];
    }
}
