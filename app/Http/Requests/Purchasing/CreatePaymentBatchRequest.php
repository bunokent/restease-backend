<?php

namespace App\Http\Requests\Purchasing;

use App\Models\PaymentBatch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreatePaymentBatchRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'uuid', 'exists:suppliers,id'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            // Late-interest terms are optional. When the custodian opts into
            // charging interest, both fields become required as a pair.
            'interest_start_date' => ['nullable', 'required_with:late_rate_percent', 'date', 'after_or_equal:end_date'],
            'late_rate_percent' => ['nullable', 'required_with:interest_start_date', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * Reject date ranges that overlap an existing batch for the same supplier.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $supplierId = $this->input('supplier_id');
            $startDate = $this->input('start_date');
            $endDate = $this->input('end_date');

            if (! $supplierId || ! $startDate || ! $endDate) {
                return;
            }

            $conflict = PaymentBatch::where('supplier_id', $supplierId)
                ->where('start_date', '<=', $endDate)
                ->where('end_date', '>=', $startDate)
                ->exists();

            if ($conflict) {
                $validator->errors()->add(
                    'start_date',
                    'This date range conflicts with an existing payment batch for the selected supplier.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'supplier_id.required' => 'The supplier is required.',
            'supplier_id.exists' => 'The selected supplier does not exist.',
            'start_date.required' => 'The start date is required.',
            'start_date.date' => 'The start date must be a valid date.',
            'end_date.required' => 'The end date is required.',
            'end_date.date' => 'The end date must be a valid date.',
            'end_date.after_or_equal' => 'The end date must not be before the start date.',
            'interest_start_date.required_with' => 'The interest start date is required when a late interest rate is set.',
            'interest_start_date.date' => 'The interest start date must be a valid date.',
            'interest_start_date.after_or_equal' => 'The interest start date must not be before the cutoff date.',
            'late_rate_percent.required_with' => 'The late interest rate is required when an interest start date is set.',
            'late_rate_percent.numeric' => 'The late interest rate must be a valid number.',
            'late_rate_percent.min' => 'The late interest rate cannot be negative.',
            'late_rate_percent.max' => 'The late interest rate cannot exceed 100%.',
        ];
    }
}
