<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInternmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Admin-only edit of a case's internment details. The date may be in the
     * past — an ongoing wake often needs its already-happened schedule
     * corrected — so unlike case creation there is no `after_or_equal:today`.
     */
    public function rules(): array
    {
        return [
            'interment_date' => ['nullable', 'date'],
            'interment_time' => ['nullable', 'date_format:H:i'],
            'interment_place' => ['nullable', 'string', 'max:255'],
            'interment_type' => ['required', 'in:burial,cremation'],
            'address' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'interment_type.required' => 'The interment type is required.',
            'interment_type.in' => 'The interment type must be either burial or cremation.',

            'interment_date.date' => 'The interment date must be a valid date.',

            'interment_time.date_format' => 'The interment time must be in 24-hour format (e.g. 14:30).',

            'interment_place.string' => 'The interment place must be a valid text.',
            'interment_place.max' => 'The interment place must not exceed 255 characters.',
        ];
    }
}
