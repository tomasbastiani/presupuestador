<?php

namespace App\Http\Requests\Catalog;

use App\Services\Calculation\WorkItemDefinition;
use App\Services\Formula\FormulaEvaluator;
use App\Support\CompanyContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RuleRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in(['material', 'labor'])],
            'material_id' => ['nullable', 'required_if:kind,material', Rule::exists('materials', 'id')->where('company_id', CompanyContext::id())],
            'labor_task_id' => ['nullable', 'required_if:kind,labor', Rule::exists('labor_tasks', 'id')->where('company_id', CompanyContext::id())],
            'formula' => ['required', 'string', 'max:500'],
            'waste_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'condition' => ['nullable', 'string', 'max:500'],
            'explanation_template' => ['nullable', 'string', 'max:255'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($v) {
            $workItem = $this->route('work_item');
            $names = app(WorkItemDefinition::class)->ruleNames($workItem->loadMissing('trade'));
            $evaluator = app(FormulaEvaluator::class);
            foreach (['formula', 'condition'] as $field) {
                $expr = $this->input($field);
                if ($expr) {
                    $check = $evaluator->validate($expr, $names);
                    if (! $check['valid']) {
                        $v->errors()->add($field, $check['error']);
                    }
                }
            }
        });
    }

    public function validatedData(): array
    {
        $data = $this->validated();
        if ($data['kind'] === 'material') {
            $data['labor_task_id'] = null;
        } else {
            $data['material_id'] = null;
        }
        $data['waste_pct'] = $data['waste_pct'] ?? 0;
        $data['sort_order'] = $data['sort_order'] ?? 0;

        return $data;
    }
}
