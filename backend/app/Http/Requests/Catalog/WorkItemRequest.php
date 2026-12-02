<?php

namespace App\Http\Requests\Catalog;

use App\Models\Trade;
use App\Services\Calculation\WorkItemDefinition;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkItemRequest extends FormRequest
{
    public function rules(): array
    {
        $id = $this->route('work_item')?->id;

        return [
            'trade_id' => ['required', Rule::exists('trades', 'id')->where('company_id', CompanyContext::id())],
            'code' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9_.-]+$/', Rule::unique('work_items', 'code')->where('company_id', CompanyContext::id())->ignore($id)],
            'name' => ['required', 'string', 'max:150'],
            'description_template' => ['nullable', 'string', 'max:500'],
            'measure_unit' => ['required', 'string', 'max:10'],
            'quantity_formula' => ['required', 'string', 'max:500'],
            'parameters' => ['present', 'array'],
            'parameters.*.name' => ['required', 'string', 'max:40'],
            'parameters.*.label' => ['required', 'string', 'max:80'],
            'parameters.*.type' => ['nullable', 'string'],
            'parameters.*.unit' => ['nullable', 'string', 'max:10'],
            'parameters.*.default' => ['nullable'],
            'parameters.*.required' => ['nullable', 'boolean'],
            'parameters.*.min' => ['nullable', 'numeric'],
            'parameters.*.max' => ['nullable', 'numeric'],
            'parameters.*.options' => ['nullable', 'array'],
            'parameters.*.derived' => ['nullable', 'string', 'max:500'],
            // Pistas para el intérprete sin IA (opcionales)
            'parameters.*.keywords' => ['nullable', 'array'],
            'parameters.*.keywords.*' => ['string', 'max:60'],
            'parameters.*.covered_area_factor' => ['nullable'],
            'parameters.*.silent_default' => ['nullable', 'boolean'],
            'keywords' => ['nullable', 'array'],
            'keywords.*' => ['string', 'max:60'],
            'is_active' => ['boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $trade = Trade::find($this->input('trade_id'));
            $errors = app(WorkItemDefinition::class)->validate($this->input('parameters', []), (string) $this->input('quantity_formula'), $trade);
            foreach ($errors as $field => $message) {
                $v->errors()->add($field, $message);
            }
        });
    }
}
