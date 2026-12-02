<?php

namespace App\Http\Requests\Quotes;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuoteUpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'nullable', 'string', 'max:200'],
            'customer_id' => ['sometimes', 'nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', CompanyContext::id())],
            'margin_pct' => ['sometimes', 'numeric', 'min:0', 'max:1000'],
            'iva_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'price_date' => ['sometimes', 'date'],
            'valid_until' => ['sometimes', 'nullable', 'date'],
            'technical_notes' => ['sometimes', 'nullable', 'string', 'max:10000'],
            'pdf_detail_level' => ['sometimes', Rule::in(['summary', 'detailed'])],
        ];
    }
}
