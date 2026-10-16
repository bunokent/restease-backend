<?php

namespace App\Http\Requests\CaseManagement;

/**
 * Validation for editing an existing body retrieval record.
 *
 * Mirrors the create rules for the deceased profile and retrieval details,
 * minus the certificate file — link client logic has been removed from body
 * retrieval, and certificate files are managed through the dedicated
 * certificate endpoints.
 */
class UpdateBodyRetrievalRequest extends StoreBodyRetrievalRequest
{
    public function rules(): array
    {
        $rules = parent::rules();

        unset($rules['death_certificate']);

        return $rules;
    }

    public function messages(): array
    {
        return collect(parent::messages())
            ->except([
                'death_certificate.mimes',
                'death_certificate.max',
                'death_certificate.file',
            ])
            ->all();
    }
}
