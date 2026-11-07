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
     * Only the period and cutoff time are editable — the interest start date
     * and interest rate are locked when the batch is created.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'cutoff_time' => ['nullable', 'date_format:H:i'],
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
        ];
    }
}
