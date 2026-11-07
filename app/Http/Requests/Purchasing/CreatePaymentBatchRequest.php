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
            'cutoff_time' => ['nullable', 'date_format:H:i'],
            // Billing terms captured when the period is created.
            'interest_start_date' => ['required', 'date', 'after_or_equal:end_date'],
            'late_rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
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
            'cutoff_time.date_format' => 'The cutoff time must be a valid time.',
            'interest_start_date.required' => 'The interest start date is required.',
            'interest_start_date.date' => 'The interest start date must be a valid date.',
            'interest_start_date.after_or_equal' => 'The interest start date must not be before the cutoff date.',
            'late_rate_percent.required' => 'The late interest rate is required.',
            'late_rate_percent.numeric' => 'The late interest rate must be a valid number.',
            'late_rate_percent.min' => 'The late interest rate cannot be negative.',
            'late_rate_percent.max' => 'The late interest rate cannot exceed 100%.',
        ];
    }
}
