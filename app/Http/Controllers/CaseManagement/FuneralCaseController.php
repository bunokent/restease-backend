<?php

namespace App\Http\Controllers\CaseManagement;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Enums\RoleName;
use App\Enums\TokenType;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\PlanManagement\ClientPlanController;
use App\Http\Requests\CaseManagement\ApproveCasePaymentRequest;
use App\Http\Requests\CaseManagement\CreateFuneralCaseRequest;
use App\Http\Requests\CaseManagement\UpdateDeceasedProfileRequest;
use App\Http\Requests\CaseManagement\UpdateInternmentRequest;
use App\Http\Resources\FuneralCaseResource;
use App\Http\Resources\WakeScheduleResource;
use App\Models\Beneficiary;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\DeceasedProfile;
use App\Models\FuneralCase;
use App\Models\Role;
use App\Models\ServicePackage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class FuneralCaseController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        try {
            $search = $request->query('search', '');
            $status = $request->query('status', 'all');

            $query = FuneralCase::with([
                'deceasedProfile.client',
                'clientPackage.servicePackage.inclusions',
                'clientPackage.servicePackage.casket',
                'clientPackage.clientPackageDetails.beneficiary',
                'clientPackage.clientPackageDetails.paymentInvoices',
            ]);

            if (! empty($search)) {
                $term = strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(case_number) LIKE ?', [$term])
                        ->orWhereHas('deceasedProfile', function ($sub) use ($term) {
                            $sub->whereRaw('LOWER(f_name) LIKE ?', [$term])
                                ->orWhereRaw('LOWER(l_name) LIKE ?', [$term]);
                        })
                        ->orWhereRaw('LOWER(interment_place) LIKE ?', [$term]);
                });
            }

            if ($status !== 'all' && ! empty($status)) {
                $query->where('status', $status);
            }

            $query->orderByDesc('created_at');

            $cases = $query->paginate(10);

            $activeRole = Auth::user()->employee->user->active_role;
            $role = $activeRole == RoleName::Admin->value ? 'admin' : 'frontdesk';

            $cases->setPath(config('app.frontend_url').'/'.$role.'/cases');

            // Paginator payload with resources in `data`
            $paginator = $cases->toArray();
            $paginator['data'] = FuneralCaseResource::collection($cases->items())->resolve();

            // Optional stats (same pattern as clients)
            $stats = FuneralCase::selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
            SUM(CASE WHEN status = 'ongoing'   THEN 1 ELSE 0 END) as ongoing,
            SUM(CASE WHEN status = 'pending'   THEN 1 ELSE 0 END) as pending
        ")->first();

            $paginator['stats'] = [
                'total' => (int) ($stats->total ?? 0),
                'completed' => (int) ($stats->completed ?? 0),
                'ongoing' => (int) ($stats->ongoing ?? 0),
                'pending' => (int) ($stats->pending ?? 0),
            ];

            return $this->ok('Funeral cases fetched successfully.', $paginator);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch cases: '.$e->getMessage());
        }
    }

    public function get(string $caseId): JsonResponse
    {
        $case = FuneralCase::findOrFail($caseId);

        return $this->ok('Funeral case fetched successfully.', $this->caseResource($case));
    }

    /**
     * Admin-only edit of the deceased profile (including the informant block)
     * behind a case, reachable from the wake schedule detail view.
     */
    public function updateDeceasedProfile(
        UpdateDeceasedProfileRequest $request,
        FuneralCase $funeralCase): JsonResponse
    {
        try {
            DB::transaction(function () use ($request, $funeralCase) {
                $profile = $funeralCase->deceasedProfile()->lockForUpdate()->firstOrFail();
                $profile->update($request->validated());
            });

            return $this->ok(
                'Deceased profile updated successfully.',
                $this->caseResource($funeralCase->refresh())
            );
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to update deceased profile: '.$e->getMessage());
        }
    }

    /**
     * Admin-only edit of a case's wake start date and internment details,
     * reachable from the wake schedule detail view.
     */
    public function updateInternment(
        UpdateInternmentRequest $request,
        FuneralCase $funeralCase,
    ): JsonResponse {
        try {
            $data = $request->validated();

            // The dialog marks the address optional; the column is NOT NULL,
            // so a blanked address means "leave the stored value alone".
            if (array_key_exists('address', $data)
                && $data['address'] === null) {
                unset($data['address']);
            }

            $funeralCase->update($data);

            return $this->ok(
                'Internment details updated successfully.',
                $this->caseResource($funeralCase->refresh())
            );
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to update internment details: '.$e->getMessage());
        }
    }

    /**
     * The full case payload behind the wake schedule detail view.
     */
    private function caseResource(FuneralCase $funeralCase): FuneralCaseResource
    {
        $funeralCase->load([
            'deceasedProfile.client',
            'clientPackage.servicePackage.inclusions',
            'clientPackage.servicePackage.casket',
            'clientPackage.clientPackageDetails.beneficiary',
            'clientPackage.clientPackageDetails.paymentInvoices',
        ]);

        return new FuneralCaseResource($funeralCase);
    }

    /**
     * The wake schedule board: the six columns the admin physically works
     * from, read straight out of `funeral_cases` (no wake table).
     */
    public function scheduleBoard(Request $request): JsonResponse
    {
        try {
            $search = $request->query('search', '');

            $query = FuneralCase::with([
                'deceasedProfile.client',
                'clientPackage.servicePackage',
            ]);

            // The board only lists wakes that are currently in progress —
            // pending and completed cases stay off it.
            $query->where('status', 'ongoing');

            if (! empty($search)) {
                $term = strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(case_number) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(interment_place) LIKE ?', [$term])
                        ->orWhereHas('deceasedProfile', function ($sub) use ($term) {
                            $sub->whereRaw('LOWER(f_name) LIKE ?', [$term])
                                ->orWhereRaw('LOWER(l_name) LIKE ?', [$term]);
                        });
                });
            }

            // Postgres orders ASC NULLS LAST, so dated wakes come first and
            // unscheduled cases sink to the bottom.
            $query->orderBy('interment_date')->orderByDesc('created_at');

            $cases = $query->paginate(10);

            $paginator = $cases->toArray();
            $paginator['data'] = WakeScheduleResource::collection($cases->items())->resolve();

            return $this->ok('Wake schedule fetched successfully.', $paginator);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch wake schedule: '.$e->getMessage());
        }
    }

    public function store(CreateFuneralCaseRequest $request, Client $client): JsonResponse
    {
        return $this->handleStore($request, $client);
    }

    public function storeWithNewClient(CreateFuneralCaseRequest $request): JsonResponse
    {
        return $this->handleStore($request, null);
    }

    public function handleStore(
        CreateFuneralCaseRequest $request,
        ?Client $client = null): JsonResponse
    {
        $data = $request->validated();

        try {
            $funeralCase = DB::transaction(function () use ($data, &$client) {

                /* ----------------------------------------------------------
                 * 0. Resolve client — existing OR create inline
                 * ---------------------------------------------------------- */
                if (! empty($data['new_client'])) {
                    $client = $this->createInlineClient($data['new_client']);
                }

                if (! $client) {
                    return $this->dump('A client is required to create a funeral case.');
                }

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
                    'address' => $data['address'] ?? $client->address,
                    'interment_date' => $data['interment_date'] ?? null,
                    'interment_time' => $data['interment_time'],
                    'interment_place' => $data['interment_place'] ?? null,
                    'interment_type' => $data['interment_type'],
                    'status' => 'pending',
                ]);

                /* ----------------------------------------------------------
                 * 4. Update Client Package Detail and Beneficiary Statuses
                 * ---------------------------------------------------------- */
                if (empty($data['new_package'])) {
                    $clientPackage->update(['status' => 'subject_for_approval']);
                    $clientPackage->clientPackageDetails()
                        ->update(['service_status' => 'ongoing']);

                    // Case A: a real beneficiary was chosen
                    if (! empty($data['beneficiary_id'])) {
                        $updated = Beneficiary::where('id', $data['beneficiary_id'])
                            ->whereHas('clientPackageDetail', function ($q) use ($clientPackage) {
                                $q->where('client_package_id', $clientPackage->id);
                            })
                            ->update(['status' => 'deceased']);

                        if ($updated === 0) {
                            return $this->dump('Beneficiary does not belong to the selected client package.');
                        }
                    }

                    // Case B: the plan holder themselves is the deceased
                    if (! empty($data['is_plan_holder'])) {
                        $client->update(['status' => 'deceased']);
                    }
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

    public function approve(ApproveCasePaymentRequest $request, FuneralCase $funeralCase): JsonResponse
    {
        $data = $request->validated();

        if ($funeralCase->status !== 'pending') {
            return $this->dump('Only pending cases can be approved.');
        }

        try {
            DB::transaction(function () use ($funeralCase, $data) {
                /* ----------------------------------------------------------
                 * 1. Approve the case
                 * ---------------------------------------------------------- */
                $funeralCase->update(['status' => 'ongoing', 'notes' => $data['notes']]);

                $funeralCase->clientPackage?->update(['status' => 'used']);

                /* ----------------------------------------------------------
                 * 2. Fetch the package detail (assumes one detail per package)
                 * ---------------------------------------------------------- */
                $detail = $funeralCase->clientPackage
                    ?->clientPackageDetails()
                    ->firstOrFail();

                if (! $detail) {
                    $this->dump('No client package detail found for this case.');
                }

                /* ----------------------------------------------------------
                 * 3. Create the invoice
                 * ---------------------------------------------------------- */
                $installmentNumber = $detail->paymentInvoices()->count() + 1;

                $invoice = $detail->paymentInvoices()->create([
                    'inv_number' => 'INV-'.strtoupper(Str::random(8)),
                    'installment_number' => $installmentNumber,
                    'amount_due' => $detail->payment_amount ?? $detail->total_amount,
                    'amount_paid' => 0,
                    'status' => 'pending',
                    'notes' => $data['notes'] ?? null,
                ]);

                // Calculate Remaining Balance
                $totalPaid = $detail->paymentInvoices()->sum('amount_paid');
                $remainingBalance = max(0, $detail->total_amount - $totalPaid);

                /* ----------------------------------------------------------
                 * 4. Process the payment immediately
                 * ---------------------------------------------------------- */
                $invoice->update([
                    'amount_paid' => $remainingBalance,
                    'status' => 'paid',
                    'payment_method' => $data['payment_method'],
                    'paid_at' => now(),
                    'notes' => $data['notes'] ?? $invoice->notes,

                    // GCash / Bank Transfer / Check
                    'account_name' => $data['account_name'] ?? null,

                    // GCash / Bank Transfer / Card
                    'reference_number' => $data['reference_number'] ?? null,

                    // Bank Transfer / Check
                    'bank_name' => $data['bank_name'] ?? null,

                    // Card
                    'card_type' => $data['card_type'] ?? null,

                    // Check
                    'check_number' => $data['check_number'] ?? null,
                    'check_date' => $data['check_date'] ?? null,
                ]);

                /* ----------------------------------------------------------
                 * 5. Update Payment Status
                 * ---------------------------------------------------------- */
                ClientPlanController::updatePaymentStatus($detail);
            });

            return $this->ok(
                'Case approved and payment processed successfully.',
                new FuneralCaseResource(
                    $funeralCase->fresh()->load([
                        'deceasedProfile.client',
                        'clientPackage.servicePackage.inclusions',
                        'clientPackage.servicePackage.casket',
                        'clientPackage.clientPackageDetails.beneficiaries',
                        'clientPackage.clientPackageDetails.paymentInvoices',
                    ])
                )
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to approve case: '.$e->getMessage());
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
            'status' => 'subject_for_approval',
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

    /* ================================================================
     * Helper — create a client inline from the new_client payload
     * ================================================================ */
    private function createInlineClient(array $newClient): Client
    {
        $user = null;

        // Create user account for client portal (if email provided)
        if (! empty($newClient['email'])) {
            $tmpPass = Str::random(64);

            $user = User::create([
                'email' => $newClient['email'],
                'password' => Hash::make($tmpPass),
            ]);

            // Attach the "client" role
            $clientRole = Role::where('name', RoleName::Client->value)->first();

            if ($clientRole) {
                $user->roles()->attach($clientRole->id);
            }
        }

        // Parse "l_name, f_name, m_name" format into separate fields
        [$l_name, $f_name, $m_name] = $this->parseFullName($newClient['name']);

        // Create client
        $client = Client::create([
            'user_id' => $user->id ?? null,
            'f_name' => $f_name,
            'l_name' => $l_name,
            'm_name' => $m_name,
            'sex' => $newClient['sex'],
            'dob' => $newClient['dob'],
            'address' => $newClient['address'],
            'contact_number' => $newClient['contact_number'],
            'email' => $newClient['email'] ?? null,
            'civil_status' => $newClient['civil_status'],
            'status' => 'active',
        ]);

        // Send setup/verification email to client
        if ($user) {
            $token = app(GenerateToken::class)->execute($user, TokenType::Setup->value);
            app(SendVerificationEmail::class)->execute(
                $user,
                $token,
                [RoleName::Client->value],
                $client->f_name
            );
        }

        return $client;
    }

    /* ================================================================
     * Helper — parse "l_name, f_name, m_name" into separate parts
     * ================================================================ */
    private function parseFullName(string $name): array
    {
        // Expected format: "l_name, f_name, m_name"
        // Examples:
        //   "Dela Cruz, Juan, Santos"   => ['Dela Cruz', 'Juan', 'Santos']
        //   "Dela Cruz, Juan"           => ['Dela Cruz', 'Juan', null]
        //   "Dela Cruz, Juan, "         => ['Dela Cruz', 'Juan', null]

        $parts = array_map('trim', explode(',', $name));

        $l_name = $parts[0] ?? null;
        $f_name = $parts[1] ?? null;
        $m_name = ! empty($parts[2]) ? $parts[2] : null;

        return [$l_name, $f_name, $m_name];
    }
}
