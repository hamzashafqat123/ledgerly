<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\TenantRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordPaymentRequest extends FormRequest
{
    use TenantRules;

    public const array METHODS = ['bank_transfer', 'card', 'cash', 'cheque', 'other'];

    public function authorize(): bool
    {
        return $this->user()->can('transact', $this->route('invoice'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Minor units, e.g. 50000 = 500.00. Cannot exceed the balance due. */
            'amount' => ['required', 'integer', 'min:1'],
            /** Must match the invoice currency if given. */
            'currency' => ['nullable', ...$this->currencyRule()],
            'paid_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'method' => ['nullable', Rule::in(self::METHODS)],
            'reference' => ['nullable', 'string', 'max:255'],
        ];
    }
}
