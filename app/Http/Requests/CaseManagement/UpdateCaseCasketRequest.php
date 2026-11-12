<?php

namespace App\Http\Requests\CaseManagement;

use App\Models\Casket;
use App\Models\FuneralCase;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Replacement of the casket linked to a pending funeral case.
 *
 * The action only exists to unblock a case whose casket has run out of
 * stock: the case may not be approved until it points at a casket that
 * still has stock, so the casket is swapped instead of replenished.
 */
class UpdateCaseCasketRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'casket_id' => [
                'required',
                'integer',
                'exists:caskets,id',
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            /** @var FuneralCase|null $funeralCase */
            $funeralCase = $this->route('funeralCase');

            if (! $funeralCase) {
                return;
            }

            if ($funeralCase->status !== 'pending') {
                $v->errors()->add(
                    'casket_id',
                    'Only pending cases can have their casket updated.'
                );

                return;
            }

            $clientPackage = $funeralCase->clientPackage()
                ->with(['casket', 'servicePackage.casket'])
                ->first();

            $currentCasket = $clientPackage?->casket
                ?? $clientPackage?->servicePackage?->casket;

            if (! $currentCasket) {
                $v->errors()->add(
                    'casket_id',
                    'This case has no casket linked to it.'
                );

                return;
            }

            if ((float) $currentCasket->stock >= 1) {
                $v->errors()->add(
                    'casket_id',
                    'The casket linked to this case still has stock and cannot be replaced here.'
                );

                return;
            }

            $newCasket = Casket::find($this->input('casket_id'));

            if (! $newCasket) {
                return;
            }

            if ((int) $newCasket->id === (int) $currentCasket->id) {
                $v->errors()->add(
                    'casket_id',
                    'The selected casket is already linked to this case.'
                );

                return;
            }

            if ((float) $newCasket->stock < 1) {
                $v->errors()->add(
                    'casket_id',
                    'The selected casket is out of stock. Pick a casket that has stock available.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'casket_id.required' => 'Please select a replacement casket.',
            'casket_id.integer' => 'The selected casket is invalid.',
            'casket_id.exists' => 'The selected casket does not exist.',
        ];
    }
}
