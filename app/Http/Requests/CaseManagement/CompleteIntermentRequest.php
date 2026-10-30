<?php

namespace App\Http\Requests\CaseManagement;

use Illuminate\Foundation\Http\FormRequest;

class CompleteIntermentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'completion_notes' => ['nullable', 'string', 'max:1000'],
            'completion_photo' => ['nullable', 'file', 'image', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'completion_notes.max' => 'Completion notes must not exceed 1000 characters.',
            'completion_photo.image' => 'The completion photo must be an image.',
            'completion_photo.max' => 'The completion photo must not exceed 5 MB.',
        ];
    }
}
