<?php

namespace App\Http\Controllers\CaseManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\CaseManagement\CreateFuneralCaseRequest;
use App\Http\Resources\FuneralCaseResource;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\DeceasedProfile;
use App\Models\FuneralCase;
use App\Models\ServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class FuneralCaseController extends ApiController
{
    public function index(): JsonResponse
    {
        $cases = FuneralCase::with([
            'deceasedProfile.client',
            'clientPackage.servicePackage.inclusions',
            'clientPackage.servicePackage.casket',
            'clientPackage.clientPackageDetails.beneficiaries',
            'clientPackage.clientPackageDetails.paymentInvoices',
        ])->get();

        return $this->ok('Funeral cases fetched successfully.',
            FuneralCaseResource::collection($cases)
        );
    }

    public function get(string $caseId): JsonResponse
    {
        $case = FuneralCase::with([
            'deceasedProfile.client',
            'clientPackage.servicePackage.inclusions',
            'clientPackage.servicePackage.casket',
            'clientPackage.clientPackageDetails.beneficiaries',
            'clientPackage.clientPackageDetails.paymentInvoices',
        ])->findOrFail($caseId);

        return $this->ok('Funeral case fetched successfully.',
            new FuneralCaseResource($case)
        );
    }

    public function store(CreateFuneralCaseRequest $request, Client $client): JsonResponse
    {
        $data = $request->validated();

        try {
            $funeralCase = DB::transaction(function () use ($data, $client) {

                /* ----------------------------------------------------------
                 * 1. Resolve the package — existing OR create inline
                 * ---------------------------------------------------------- */
                if (! empty($data['new_package'])) {
                    $clientPackage = $this->createInlinePackage(
                        $client,
                        $data['new_package'],
                    );
                } else {
                    $clientPackage = ClientPackage::where('id', $data['client_package_id'])
                        ->where('client_id', $client->id)
                        ->firstOrFail();
                }

                /* ----------------------------------------------------------
                 * 2. Deceased profile
                 * ---------------------------------------------------------- */
                $deceasedProfile = DeceasedProfile::create([
                    'client_id' => $client->id,
                    'f_name' => $data['f_name'],
                    'l_name' => $data['l_name'],
                    'm_name' => $data['m_name'] ?? null,
                    'sex' => $data['sex'],
                    'dob' => $data['dob'],
                    'place_of_death' => $data['place_of_death'] ?? null,
                    'civil_status' => $data['civil_status'] ?? null,
                    'religion' => $data['religion'] ?? null,
                    'nationality' => $data['nationality'] ?? null,
                    'occupation' => $data['occupation'] ?? null,
                    'name_of_father' => $data['name_of_father'] ?? null,
                    'mother_maid_name' => $data['mother_maid_name'] ?? null,
                    'informant_name' => trim(($client->f_name ?? '').' '.($client->l_name ?? '')) ?: 'Unknown',
                    'relationship' => $data['relationship'] ?? null,
                    'phone_number' => $client->contact_number ?? '',
                ]);

                /* ----------------------------------------------------------
                 * 3. Funeral case
                 * ---------------------------------------------------------- */
                $funeralCase = FuneralCase::create([
                    'deceased_profile_id' => $deceasedProfile->id,
                    'client_package_id' => $clientPackage->id,
                    'case_number' => 'FC-'.Str::upper(Str::random(8)),
                    'interment_date' => $data['interment_date'] ?? null,
                    'interment_time' => $data['interment_time'],
                    'interment_place' => $data['interment_place'] ?? null,
                    'interment_type' => $data['interment_type'],
                    'status' => 'pending',
                ]);

                /* ----------------------------------------------------------
                 * 4. Update Client Package Detail Status
                 * ---------------------------------------------------------- */
                if (empty($data['new_package'])) {
                    $clientPackage->update(['status' => 'subject_for_approval']);
                    $clientPackage->clientPackageDetails()
                        ->update(['service_status' => 'ongoing']);
                }

                $funeralCase->load([
                    'deceasedProfile.client',
                    'clientPackage.servicePackage',
                ]);

                return $funeralCase;
            });

            return $this->created(
                'Funeral case created successfully.',
                new FuneralCaseResource($funeralCase),
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /* ================================================================
     * Helper — create a one-time-payment package inline
     * ================================================================ */
    private function createInlinePackage(Client $client, array $newPackage): ClientPackage
    {
        $servicePackage = ServicePackage::findOrFail($newPackage['service_package_id']);

        $totalAmount = $servicePackage->price * 1;   // qty is always 1

        $clientPackage = ClientPackage::create([
            'client_id' => $client->id,
            'service_package_id' => $servicePackage->id,
            'quantity' => 1,
            'status' => 'ready_for_use',
        ]);

        ClientPackageDetail::create([
            'client_package_id' => $clientPackage->id,
            'installment_term' => null,
            'total_amount' => $totalAmount,
            'payment_amount' => $totalAmount,   // one-time
            'payment_frequency' => 'one_time_payment',
            'payment_status' => 'pending',
            'service_status' => 'ongoing',
            'service_start_date' => $newPackage['service_start_date'],
            'service_end_date' => null,
            'payment_start_date' => $newPackage['service_start_date'],
            'payment_end_date' => $newPackage['service_start_date'],
        ]);

        return $clientPackage;
    }
}
