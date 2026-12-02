<?php

namespace App\Http\Requests\Catalog;

use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TradeRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('trade')?->id;

        return [
            'code' => ['required', 'string', 'max:50', 'regex:/^[a-z0-9_.-]+$/', Rule::unique('trades', 'code')->where('company_id', CompanyContext::id())->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'sequence' => ['required', 'integer', 'min:0', 'max:1000'],
            'default_crew_size' => ['required', 'integer', 'min:1', 'max:50'],
            'constants' => ['nullable', 'array'],
            'constants.*' => ['nullable'],
            'is_active' => ['boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            foreach (array_keys($this->input('constants') ?? []) as $key) {
                if (! preg_match('/^[a-z_][a-z0-9_]*$/', (string) $key)) {
                    $v->errors()->add('constants', "Nombre de constante inválido: \"{$key}\".");
                }
            }
        });
    }
}
