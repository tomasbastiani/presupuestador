<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CompanyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        // multipart/form-data envía booleanos como texto
        foreach (['prices_include_iva', 'remove_logo'] as $key) {
            if ($this->has($key)) {
                $this->merge([$key => filter_var($this->input($key), FILTER_VALIDATE_BOOLEAN)]);
            }
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'cuit' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:190'],
            'primary_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'default_margin_pct' => ['sometimes', 'numeric', 'min:0', 'max:1000'],
            'iva_pct' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'prices_include_iva' => ['sometimes', 'boolean'],
            'quote_validity_days' => ['sometimes', 'integer', 'min:1', 'max:365'],
            'stale_price_days' => ['sometimes', 'integer', 'min:1', 'max:3650'],
            'work_hours_per_day' => ['sometimes', 'numeric', 'min:1', 'max:24'],
            'quote_number_prefix' => ['sometimes', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'payment_terms_text' => ['nullable', 'string', 'max:5000'],
            'general_conditions_text' => ['nullable', 'string', 'max:10000'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
            'remove_logo' => ['sometimes', 'boolean'],
        ];
    }
}
