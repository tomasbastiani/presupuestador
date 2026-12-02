<?php

namespace App\Http\Requests\Quotes;

use App\Models\QuoteLine;
use Illuminate\Foundation\Http\FormRequest;

class OverrideLineRequest extends FormRequest
{
    public function rules(): array
    {
        /** @var QuoteLine $line */
        $line = $this->route('quoteLine');
        $isOther = $line?->kind === QuoteLine::OTHER;

        return [
            'packs' => ['nullable', 'numeric', 'min:0'],
            'quantity' => ['nullable', 'numeric', 'min:0'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string', 'max:255'],
            'override_reason' => [$isOther ? 'nullable' : 'required', 'nullable', 'string', 'max:255'],
        ];
    }

    public function attributes(): array
    {
        return ['override_reason' => 'motivo', 'unit_price' => 'precio unitario', 'packs' => 'presentaciones', 'quantity' => 'cantidad'];
    }
}
