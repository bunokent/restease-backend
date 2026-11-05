<?php

namespace App\Http\Requests\Purchasing;

use App\Models\PaymentBatch;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentBatchRequest extends FormRequest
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
     * The period, cutoff time and billing terms are editable together.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'cutoff_time' => ['nullable', 'date_format:H:i'],
            'due_date' => ['nullable', 'date', 'after_or_equal:end_date'],
            'late_rate_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /**
     * Reject date ranges that overlap another batch for the same supplier.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $batch = PaymentBatch::find($this->route('id'));

            if (! $batch) {
                return;
            }

            $startDate = $this->input('start_date');
            $endDate = $this->input('end_date');

            if (! $startDate || ! $endDate) {
                return;
            }

            $conflict = PaymentBatch::where('supplier_id', $batch->supplier_id)
                ->where('id', '!=', $batch->id)
                ->where('start_date', '<=', $endDate)
                ->where('end_date', '>=', $startDate)
                ->exists();

            if ($conflict) {
                $validator->errors()->add(
                    'start_date',
                    'This date range conflicts with an existing payment batch for this supplier.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'start_date.required' => 'The start date is required.',
            'start_date.date' => 'The start date must be a valid date.',
            'end_date.required' => 'The end date is required.',
            'end_date.date' => 'The end date must be a valid date.',
            'end_date.after_or_equal' => 'The end date must not be before the start date.',
            'cutoff_time.date_format' => 'The cutoff time must be a valid time.',
            'due_date.date' => 'The payment due date must be a valid date.',
            'due_date.after_or_equal' => "The due date cannot be earlier than the batch period's end date.",
            'late_rate_percent.numeric' => 'The late interest rate must be a valid number.',
            'late_rate_percent.min' => 'The late interest rate cannot be negative.',
            'late_rate_percent.max' => 'The late interest rate cannot exceed 100%.',
        ];
    }
}
