<?php

namespace App\Http\Requests\AnnounceRequests;

use App\Models\Announcement;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UpdateAnnouncementRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true; // Adjust based on your auth logic
    }

    /**
     * Seed the stored publish date on partial updates so the
     * "after_or_equal:publish_date" rule on expiry_date can be evaluated.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('publish_date') || ! $id = $this->route('id')) {
            return;
        }

        $publishDate = Announcement::whereKey($id)->value('publish_date');

        if ($publishDate) {
            $this->merge([
                'publish_date' => $publishDate instanceof \DateTimeInterface
                    ? $publishDate->format('Y-m-d H:i:s')
                    : (string) $publishDate,
            ]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'max:255'],
            'content' => ['sometimes', 'string'],
            'type' => ['sometimes', 'in:general,special_offer,update,event'],
            'publish_date' => ['sometimes', 'date'],
            'expiry_date' => ['sometimes', 'date', 'after_or_equal:publish_date'],
            'status' => ['sometimes', 'in:draft,active,archived'],
            'is_global' => ['sometimes', 'boolean'],
            'is_pinned' => ['sometimes', 'boolean'],
            'role_ids' => ['sometimes', 'array'],
            'role_ids.*' => ['exists:roles,id'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'title.string' => 'The title must be a valid string.',
            'title.max' => 'The title cannot exceed 255 characters.',
            'type.in' => 'The selected type is invalid.',
            'expiry_date.after_or_equal' => 'The expiry date must be on or after the publish date.',
            'status.in' => 'The selected status is invalid.',
            'is_global.boolean' => 'The is_global field must be true or false.',
            'is_pinned.boolean' => 'The is_pinned field must be true or false.',
            'role_ids.*.exists' => 'One or more selected roles do not exist.',
        ];
    }
}
