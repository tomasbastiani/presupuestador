<?php

namespace App\Http\Requests\Quotes;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class InterpretRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'text' => ['nullable', 'required_without:file', 'string', 'max:20000'],
            'file' => ['nullable', 'required_without:text', 'file', 'mimes:pdf', 'max:10240'],
            'customer_id' => ['nullable', 'integer', Rule::exists('customers', 'id')->where('company_id', CompanyContext::id())],
            'title' => ['nullable', 'string', 'max:200'],
        ];
    }

    public function attributes(): array
    {
        return ['text' => 'pedido', 'file' => 'PDF'];
    }
}
