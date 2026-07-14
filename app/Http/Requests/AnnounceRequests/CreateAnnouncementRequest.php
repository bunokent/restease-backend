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
            'content' => ['required','string'],
            'type' => ['required', 'string', 'in:general,special_offer,update,event,'],
            'publish_date' => ['required', 'date_format:Y-m-d H:i:s'],
            'expiry_date' => ['required', 'date_format:Y-m-d H:i:s', 'after:publish_date'],
            'status' => ['required', 'string', 'in:draft,active,archived'],
            'is_pinned' => ['required', 'boolean'],
            
        ];
    }
}
