<?php

namespace App\Http\Requests\Requisition;

use Illuminate\Foundation\Http\FormRequest;

class SubmitJobProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'submission_remarks' => ['nullable', 'string', 'max:1000'],
            'proofs' => ['required', 'array', 'min:1'],
            'proofs.*' => ['file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240'],
        ];
    }

    public function messages(): array
    {
        return [
            'proofs.required' => 'At least one completion proof is required.',
            'proofs.min' => 'At least one completion proof is required.',
            'proofs.*.mimes' => 'Only JPG, JPEG, PNG, WEBP, or PDF files are allowed.',
            'proofs.*.max' => 'Each proof file must not exceed 10MB.',
        ];
    }
}
