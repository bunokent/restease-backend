<?php

namespace App\Http\Requests\Requisition;

use App\Models\CashAdvanceRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReleaseCashAdvanceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'actual_released_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'released_at' => ['required', 'date'],
            'actual_payment_method' => ['required', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'actual_released_amount.required' => 'The actual released amount is required.',
            'released_at.required' => 'The release date is required.',
            'actual_payment_method.in' => 'The selected payment method is invalid.',
        ];
    }

    /**
     * The amount released may never exceed the amount that was requested.
     * Releasing less is allowed — the employee receives the difference.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $amount = $this->input('actual_released_amount');

            if (! is_numeric($amount)) {
                return;
            }

            $advance = $this->route('id');

            if (! $advance instanceof CashAdvanceRequest) {
                $advance = CashAdvanceRequest::find($advance);
            }

            if (! $advance) {
                return;
            }

            $requested = (float) $advance->advance_amount;

            if (round((float) $amount, 2) <= round($requested, 2)) {
                return;
            }

            $v->errors()->add(
                'actual_released_amount',
                'The actual released amount cannot exceed the requested amount of ₱'.number_format($requested, 2).'.'
            );
        });
    }
}
