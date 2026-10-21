<?php

namespace App\Http\Requests\Requisition;

use App\Models\CashDisbursementRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReleaseCashDisbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'actual_disbursed_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'disbursed_at' => ['required', 'date'],
            'actual_payment_method' => ['required', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'reference_number' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'actual_disbursed_amount.required' => 'The actual disbursed amount is required.',
            'disbursed_at.required' => 'The disbursement date is required.',
            'actual_payment_method.in' => 'The selected payment method is invalid.',
        ];
    }

    /**
     * The amount disbursed may never exceed the amount that was requested.
     * Disbursing less is allowed — the employee keeps the difference.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $amount = $this->input('actual_disbursed_amount');

            if (! is_numeric($amount)) {
                return;
            }

            $disbursement = $this->route('id');

            if (! $disbursement instanceof CashDisbursementRequest) {
                $disbursement = CashDisbursementRequest::find($disbursement);
            }

            if (! $disbursement) {
                return;
            }

            $requested = (float) $disbursement->requested_amount;

            if (round((float) $amount, 2) <= round($requested, 2)) {
                return;
            }

            $v->errors()->add(
                'actual_disbursed_amount',
                'The actual disbursed amount cannot exceed the requested amount of ₱'.number_format($requested, 2).'.'
            );
        });
    }
}
