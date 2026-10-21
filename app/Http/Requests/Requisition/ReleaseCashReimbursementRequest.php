<?php

namespace App\Http\Requests\Requisition;

use App\Models\CashReimbursementRequest;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReleaseCashReimbursementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'actual_reimbursed_amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999.99'],
            'paid_at' => ['required', 'date'],
            'actual_payment_method' => ['required', Rule::in(['cash', 'cheque', 'bank_transfer', 'online'])],
            'payment_reference_number' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'actual_reimbursed_amount.required' => 'The actual reimbursed amount is required.',
            'paid_at.required' => 'The payment date is required.',
            'actual_payment_method.in' => 'The selected payment method is invalid.',
        ];
    }

    /**
     * The amount reimbursed may never exceed the amount that was requested.
     * Reimbursing less is allowed — the employee keeps the difference.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $amount = $this->input('actual_reimbursed_amount');

            if (! is_numeric($amount)) {
                return;
            }

            $reimbursement = $this->route('id');

            if (! $reimbursement instanceof CashReimbursementRequest) {
                $reimbursement = CashReimbursementRequest::find($reimbursement);
            }

            if (! $reimbursement) {
                return;
            }

            $requested = (float) $reimbursement->reimbursement_amount;

            if (round((float) $amount, 2) <= round($requested, 2)) {
                return;
            }

            $v->errors()->add(
                'actual_reimbursed_amount',
                'The actual reimbursed amount cannot exceed the requested amount of ₱'.number_format($requested, 2).'.'
            );
        });
    }
}
