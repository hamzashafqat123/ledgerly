<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Money\Quantity;
use App\Http\Requests\Concerns\TenantRules;
use App\Models\Invoice;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Create (POST) or update (PATCH) a draft invoice. Sending "lines" on update replaces all lines.
 */
final class InvoiceRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        $invoice = $this->route('invoice');

        return $invoice instanceof Invoice
            ? $this->user()->can('update', $invoice)
            : $this->user()->can('create', Invoice::class);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('POST');

        return [
            'customer_id' => [$creating ? 'required' : 'sometimes', 'integer', $this->existsInTenant('customers')],
            /** ISO 4217 code. Defaults to the customer's currency. */
            'currency' => ['nullable', ...$this->currencyRule()],
            'issue_date' => ['nullable', 'date_format:Y-m-d'],
            'due_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => [$creating ? 'required' : 'sometimes', 'array', 'min:1', 'max:100'],
            'lines.*.product_id' => ['nullable', 'integer', $this->existsInTenant('products')],
            'lines.*.description' => ['required_without:lines.*.product_id', 'nullable', 'string', 'max:255'],
            /** Decimal string with up to 3 places, e.g. "1.5". */
            'lines.*.quantity' => ['required', 'regex:'.Quantity::PATTERN, 'not_in:0,0.0,0.00,0.000'],
            /** Minor units. Defaults to the product's price. */
            'lines.*.unit_price' => ['required_without:lines.*.product_id', 'nullable', 'integer', 'min:0'],
            /** Basis points: 1000 = 10%. */
            'lines.*.discount_bp' => ['nullable', 'integer', 'between:0,10000'],
            /** Basis points: 2000 = 20%. Defaults to the product's rate. */
            'lines.*.tax_rate_bp' => ['nullable', 'integer', 'between:0,10000'],
        ];
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        $data = $this->validated();
        if (isset($data['lines'])) {
            $data['lines'] = array_map(function (array $line): array {
                $line['quantity'] = (string) $line['quantity'];

                return array_filter($line, fn ($v) => $v !== null);
            }, $data['lines']);
        }

        return $data;
    }
}
