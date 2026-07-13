<?php

namespace App\Http\Requests\Authentication;

use App\Enums\TokenType;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdatePasswordRequest extends FormRequest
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
            'token' => ['required', 'string'],
            'token_type' => ['required', Rule::enum(TokenType::class)],
            'password' => ['required', Password::min(6)->numbers()->symbols(), 'confirmed'],
        ];
    }
}
