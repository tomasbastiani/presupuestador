<?php

namespace App\Http\Controllers\Api\Catalog;

use App\Http\Controllers\Controller;
use App\Models\Trade;
use App\Models\WorkItem;
use App\Services\Calculation\WorkItemDefinition;
use App\Services\Formula\FormulaEvaluator;
use Illuminate\Http\Request;

class FormulaController extends Controller
{
    /**
     * Valida sintaxis y variables de una expresión. Las variables permitidas salen de
     * la partida (work_item_id), del rubro (trade_id) y/o de una lista explícita (names).
     */
    public function validateFormula(Request $request, FormulaEvaluator $evaluator, WorkItemDefinition $definition)
    {
        $data = $request->validate([
            'expression' => ['required', 'string', 'max:500'],
            'work_item_id' => ['nullable', 'integer'],
            'trade_id' => ['nullable', 'integer'],
            'names' => ['nullable', 'array'],
            'names.*' => ['string'],
        ]);

        $names = $data['names'] ?? [];
        if (! empty($data['work_item_id'])) {
            $wi = WorkItem::with('trade')->findOrFail($data['work_item_id']);
            $names = array_merge($names, $definition->ruleNames($wi));
        }
        if (! empty($data['trade_id'])) {
            $trade = Trade::findOrFail($data['trade_id']);
            $names = array_merge($names, array_keys($trade->constants ?? []));
        }

        return array_merge($evaluator->validate($data['expression'], array_values(array_unique($names))), [
            'allowed_variables' => array_values(array_unique($names)),
            'allowed_functions' => FormulaEvaluator::FUNCTIONS,
        ]);
    }
}
