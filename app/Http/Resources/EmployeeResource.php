<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class EmployeeResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $referrals = $this->whenLoaded('referrals', function () {
            return $this->referrals->map(function ($referral) {
                $referred = $referral->referredEmployee;

                return [
                    'id' => $referral->id,
                    'type' => $referral->type,
                    'referred_employee_id' => $referral->referred_employee_id,
                    'referral_name' => $referral->referral_name,
                    'referral_contact_number' => $referral->referral_contact_number,
                    'referred_employee' => $referred ? [
                        'id' => $referred->id,
                        'code' => $referred->code,
                        'f_name' => $referred->f_name,
                        'l_name' => $referred->l_name,
                        'm_name' => $referred->m_name,
                    ] : null,
                ];
            });
        });

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'code' => $this->code,
            'f_name' => $this->f_name,
            'l_name' => $this->l_name,
            'm_name' => $this->m_name,
            'sex' => $this->sex,
            'dob' => $this->dob->toDateString(),
            'civil_status' => $this->civil_status,
            'contact_number' => phone($this->contact_number, 'PH')->formatNational(),
            'employment_status' => $this->employment_status,
            'address' => $this->address,
            'signature' => $this->signature,

            // relationship
            'user' => $this->whenLoaded('user', fn () => new UserResource($this->user)),
            'educational_background' => $this->whenLoaded('educationalBackground', fn () => $this->educationalBackground),
            'certificates' => $this->whenLoaded('certificates', $this->certificates),
            'licenses' => $this->whenLoaded('licenses', $this->licenses),
            'referrals' => $referrals,
        ];
    }
}
