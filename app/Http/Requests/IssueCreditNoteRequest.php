<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Http\Requests\Concerns\TenantRules;
use Illuminate\Foundation\Http\FormRequest;

final class IssueCreditNoteRequest extends FormRequest
{
    use TenantRules;

    public function authorize(): bool
    {
        return $this->user()->can('transact', $this->route('invoice'));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Minor units, tax-inclusive. Cannot exceed the balance due. */
            'amount' => ['required', 'integer', 'min:1'],
            'currency' => ['nullable', ...$this->currencyRule()],
            'reason' => ['required', 'string', 'max:255'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
