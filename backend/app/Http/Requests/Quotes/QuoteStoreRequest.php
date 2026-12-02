<?php

namespace App\Http\Requests\Quotes;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuoteStoreRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', CompanyContext::id())],
            'title' => ['nullable', 'string', 'max:200'],
        ];
    }
}
