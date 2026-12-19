<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\TenantRules;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;

/** Used for both create (POST) and update (PATCH/PUT). */
final class ProductRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product instanceof Product
            ? $this->user()->can('update', $product)
            : $this->user()->can('create', Product::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $required = $this->isMethod('POST') ? 'required' : 'sometimes';

        return [
            'name' => [$required, 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            /** Unit price in minor units, e.g. 12500 = 125.00. */
            'unit_price' => [$required, 'integer', 'min:0'],
            'currency' => [$required, ...$this->currencyRule()],
            /** Tax rate in basis points, e.g. 2000 = 20%. */
            'tax_rate_bp' => ['sometimes', 'integer', 'between:0,10000'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();
        if (isset($data['currency'])) {
            $data['currency'] = strtoupper($data['currency']);
        }

        return $data;
    }
}
