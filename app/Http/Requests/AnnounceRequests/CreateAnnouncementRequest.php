<?php

namespace App\Http\Requests\AnnounceRequests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CreateAnnouncementRequest extends FormRequest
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
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'type' => ['required', 'in:general,special_offer,update,event'],
            'publish_date' => ['required', 'date'],
            'expiry_date' => ['required', 'date', 'after_or_equal:publish_date'],
            'status' => ['sometimes', 'in:draft,active,archived'],
            'is_global' => ['sometimes', 'boolean'],
            'is_pinned' => ['sometimes', 'boolean'],

            'role_ids' => [
                'sometimes',
                'array',
                function ($attribute, $value, $fail) {
                    // If not global, roles are required
                    if (! $this->boolean('is_global') && empty($value)) {
                        $fail('At least one role must be selected when the announcement is not global.');
                    }
                },
            ],
            'role_ids.*' => ['exists:roles,id'],
        ];
    }
}
