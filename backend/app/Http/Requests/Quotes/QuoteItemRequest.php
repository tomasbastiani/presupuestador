<?php

namespace App\Http\Requests\Quotes;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuoteItemRequest extends FormRequest
{
    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'work_item_id' => [$creating ? 'required_without:description' : 'prohibited', 'nullable', 'integer',
                Rule::exists('work_items', 'id')->where('company_id', CompanyContext::id())->where('is_active', true)],
            'parameters' => ['nullable', 'array'],
            'description' => [$creating ? 'required_without:work_item_id' : 'sometimes', 'nullable', 'string', 'max:1000'],
            'quantity' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'unit' => ['sometimes', 'nullable', 'string', 'max:10'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ];
    }
}
