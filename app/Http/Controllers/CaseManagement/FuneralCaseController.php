<?php

namespace App\Http\Controllers\CaseManagement;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Actions\UpdateCasketStock;
use App\Enums\CasketInventoryLogType;
use App\Enums\ItemType;
use App\Enums\RoleName;
use App\Enums\TokenType;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\PlanManagement\ClientPlanController;
use App\Http\Controllers\ResourceManagement\ChapelController;
use App\Http\Requests\CaseManagement\ApproveCasePaymentRequest;
use App\Http\Requests\CaseManagement\CreateFuneralCaseRequest;
use App\Http\Requests\CaseManagement\UpdateCaseCasketRequest;
use App\Http\Requests\CaseManagement\UpdateDeceasedProfileRequest;
use App\Http\Requests\CaseManagement\UpdateIntermentRequest;
use App\Http\Resources\FuneralCaseResource;
use App\Http\Resources\WakeScheduleResource;
use App\Models\Beneficiary;
use App\Models\BodyRetrievalRecord;
use App\Models\Casket;
use App\Models\Chapel;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\DeceasedProfile;
use App\Models\FuneralCase;
use App\Models\FuneralCaseEquipmentDispatch;
use App\Models\ItemDetail;
use App\Models\Notification;
use App\Models\Role;
use App\Models\ServicePackage;
use App\Models\SystemSetting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class FuneralCaseController extends ApiController
{
    /**
     * The relations of a body-retrieval record that the case payloads expose.
     *
     * `driver` and `createdBy` sit below the retrieval record, so they need
     * their own chain — loading `bodyRetrievalRecord` alone leaves them out
     * of the response and the case detail view renders empty fields.
     */
    private const BODY_RETRIEVAL_RELATIONS = [
        'bodyRetrievalRecord.driver',
        'bodyRetrievalRecord.createdBy',
    ];

    public function index(Request $request): JsonResponse
    {
        try {
            $search = $request->query('search', '');
            $status = $request->query('status', 'all');

            $query = FuneralCase::with([
                'deceasedProfile.client',
                ...self::BODY_RETRIEVAL_RELATIONS,
                'clientPackage.servicePackage.inclusions',
                'clientPackage.servicePackage.casket',
                'clientPackage.casket',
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

            // Filter cases by the client package availed for them — used by
            // the Cremation job request case picker.
            if ($request->filled('service_package_id')) {
                $packageId = $request->query('service_package_id');
                $query->whereHas('clientPackage', function ($packageQuery) use ($packageId) {
                    $packageQuery->where('service_package_id', $packageId);
                });
            }

            // Only cases that can still take on a job request (the cremation
            // picker lists ongoing cases without a linked request).
            if ($request->boolean('without_job_request')) {
                $query->whereNull('job_request_id');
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
     * The full case payload behind the wake schedule detail view.
     */
    private function caseResource(FuneralCase $funeralCase): FuneralCaseResource
    {
        $funeralCase->load([
            'deceasedProfile.client',
            ...self::BODY_RETRIEVAL_RELATIONS,
            'chapel',
            'clientPackage.servicePackage.inclusions',
            'clientPackage.servicePackage.casket',
            'clientPackage.casket',
            'clientPackage.clientPackageDetails.beneficiary',
            'clientPackage.clientPackageDetails.paymentInvoices',
            'intermentAssignment.driver',
            'intermentAssignment.vehicle',
            'intermentAssignments.driver',
            'intermentAssignments.vehicle',
        ]);

        return new FuneralCaseResource($funeralCase);
    }

    /**
     * Admin-only edit of a case's wake start date and Interment details,
     * reachable from the wake schedule detail view.
     */
    public function updateInterment(
        UpdateIntermentRequest $request,
        FuneralCase $funeralCase,
    ): JsonResponse {
        try {
            $data = $request->validated();

            // When the wake start date or interment date changes, an existing
            // chapel booking may no longer fit the new span — clear it, just
            // like the interment assignment is cleared below.
            $datesChanged = (
                array_key_exists('wake_start_date', $data)
                && $data['wake_start_date'] !== $funeralCase->wake_start_date
            ) || (
                array_key_exists('interment_date', $data)
                && $data['interment_date'] !== $funeralCase->interment_date
            );

            if ($datesChanged && $funeralCase->chapel_id
                && empty($data['chapel_id'] ?? null)) {
                $data['chapel_id'] = null;
                // Drop the chapel-derived address so it doesn't stick around stale.
                unset($data['address']);
            }

            // The dialog marks the address optional; a blanked address means
            // "leave the stored value alone" — clearing the field should not
            // wipe the wake location a previous booking stored.
            if (array_key_exists('address', $data)
                && $data['address'] === null) {
                unset($data['address']);
            }

            $chapel = null;

            if (! empty($data['chapel_id'])) {
                $chapel = Chapel::findOrFail($data['chapel_id']);
            }

            // The reservation spans the wake start date through the
            // interment date. Fall back to the dates already stored when the
            // request only changes the chapel.
            $start = $data['wake_start_date'] ?? $funeralCase->wake_start_date;
            $end = $data['interment_date'] ?? $funeralCase->interment_date;

            if ($chapel) {
                if (! $start || ! $end) {
                    throw ValidationException::withMessages([
                        'chapel_id' => 'Set both the wake start date and the interment date before assigning a chapel.',
                    ]);
                }

                ChapelController::assertBookable(
                    $chapel,
                    Carbon::parse($start)->toDateString(),
                    Carbon::parse($end)->toDateString(),
                    $funeralCase->id,
                );

                // A chapel booking defines the wake location.
                $data['address'] = $chapel->address;
            } elseif (array_key_exists('chapel_id', $data)) {
                $data['chapel_id'] = null;
            }

            // When the interment date or time changes, the existing interment
            // assignment (driver + vehicle) is no longer valid — clear it.
            if ($funeralCase->intermentAssignment
                && (
                    (array_key_exists('interment_date', $data)
                        && $data['interment_date'] !== $funeralCase->interment_date)
                    || (array_key_exists('interment_time', $data)
                        && $data['interment_time'] !== $funeralCase->interment_time)
                )) {
                $funeralCase->intermentAssignment()->delete();
            }

            $funeralCase->update($data);

            return $this->ok(
                'Interment details updated successfully.',
                $this->caseResource($funeralCase->refresh())
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to update Interment details: '.$e->getMessage());
        }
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
                'chapel',
                'clientPackage.servicePackage',
                'intermentAssignment.driver',
                'intermentAssignment.vehicle',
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

            // Unscheduled cases (no interment date) first, then upcoming
            // interments by date. Newest-created-first breaks ties.
            $query->orderByRaw('interment_date IS NOT NULL, interment_date ASC, created_at DESC');

            $cases = $query->paginate(10);

            $paginator = $cases->toArray();
            $paginator['data'] = WakeScheduleResource::collection($cases->items())->resolve();

            return $this->ok('Wake schedule fetched successfully.', $paginator);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch wake schedule: '.$e->getMessage());
        }
    }

    /**
     * Wake schedule history: completed funeral cases with their completion
     * photo (if the interment was completed with a photo). Admin and
     * frontdesk only — property custodian works the live board view-only.
     */
    public function scheduleHistory(Request $request): JsonResponse
    {
        try {
            $search = $request->query('search', '');

            $query = FuneralCase::with([
                'deceasedProfile.client',
                'chapel',
                'clientPackage.servicePackage',
                'intermentAssignment.driver',
                'intermentAssignment.vehicle',
            ]);

            // History only lists completed cases.
            $query->where('status', 'completed');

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

            // Newest completions first.
            $query->orderByDesc('interment_date')->orderByDesc('created_at');

            $cases = $query->paginate(10);

            $paginator = $cases->toArray();
            $paginator['data'] = WakeScheduleResource::collection($cases->items())->resolve();

            return $this->ok('Wake schedule history fetched successfully.', $paginator);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch wake schedule history: '.$e->getMessage());
        }
    }

    public function store(CreateFuneralCaseRequest $request, Client $client): JsonResponse
    {
        return $this->handleStore($request, $client);
    }

    /**
     * Files a funeral case.
     *
     * The case may be filed from a recorded body retrieval — the retrieval
     * owns the deceased profile — or straight from the details of the
     * deceased. The client may be an existing one (with an existing package
     * or a package created inline) or a brand-new one.
     */
    public function handleStore(
        CreateFuneralCaseRequest $request,
        ?Client $client = null): JsonResponse
    {
        $data = $request->validated();

        // The deceased may be the client / plan holder themselves.
        $isPlanHolder = (bool) ($data['is_plan_holder'] ?? false);

        try {
            $funeralCase = DB::transaction(function () use ($data, $isPlanHolder, &$client) {

                /* ----------------------------------------------------------
                 * 0. Body retrieval record — the source of the deceased.
                 *    Optional: without one the deceased is described by the
                 *    request itself.
                 * ---------------------------------------------------------- */
                [$record, $deceasedProfile] = $this->resolveBodyRetrieval($data);

                /* ----------------------------------------------------------
                 * 1. Resolve client — existing OR create inline
                 * ---------------------------------------------------------- */
                if (! empty($data['new_client'])) {
                    $client = $this->createInlineClient($data['new_client'], $isPlanHolder);
                }

                if (! $client) {
                    throw ValidationException::withMessages([
                        'client' => 'A client is required to create a funeral case.',
                    ]);
                }

                /* ----------------------------------------------------------
                 * 2. Resolve the package — existing OR create inline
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
                 * 2b. Casket upgrade — the package's casket may be swapped
                 *     for a more expensive one while the case is filed.
                 * ---------------------------------------------------------- */
                if (! empty($data['casket_id']) && empty($data['new_package'])) {
                    $this->applyCasketUpgrade($clientPackage, (int) $data['casket_id']);
                }

                /* ----------------------------------------------------------
                 * 3. Resolve the beneficiary — optional, but it has to
                 *    belong to the package the case is filed on.
                 * ---------------------------------------------------------- */
                $beneficiary = null;

                if (! empty($data['beneficiary_id'])) {
                    $beneficiary = Beneficiary::where('id', $data['beneficiary_id'])
                        ->whereHas('clientPackageDetail', function ($q) use ($clientPackage) {
                            $q->where('client_package_id', $clientPackage->id);
                        })
                        ->first();

                    if (! $beneficiary) {
                        throw ValidationException::withMessages([
                            'beneficiary_id' => 'The selected beneficiary does not belong to the selected client package.',
                        ]);
                    }
                }

                /* ----------------------------------------------------------
                 * 4. The deceased on the retrieval record has to be the
                 *    person the case is linked to. Checked against the
                 *    record as it was filed — the corrections below are
                 *    data fixes, not a change of person.
                 * ---------------------------------------------------------- */
                if ($record) {
                    $this->assertDeceasedMatchesLinkedPerson(
                        $deceasedProfile,
                        $client,
                        $beneficiary,
                        $isPlanHolder,
                    );
                }

                /* ----------------------------------------------------------
                 * 5. Deceased profile — the one from the retrieval record,
                 *    with the corrections made while filing the case, or a
                 *    fresh one built from the request.
                 * ---------------------------------------------------------- */
                if ($deceasedProfile) {
                    $this->attachDeceasedProfile($deceasedProfile, $client, $data);
                } else {
                    $deceasedProfile = $this->createDeceasedProfile($data, $client);
                }

                /* ----------------------------------------------------------
                 * 6. Funeral case
                 * ---------------------------------------------------------- */
                $funeralCase = FuneralCase::create([
                    'deceased_profile_id' => $deceasedProfile->id,
                    'body_retrieval_record_id' => $record?->id,
                    'client_package_id' => $clientPackage->id,
                    'case_number' => 'FC-'.Str::upper(Str::random(8)),
                    'address' => $data['address'] ?? null,
                    'interment_date' => $data['interment_date'] ?? null,
                    'interment_time' => $data['interment_time'] ?? null,
                    'interment_place' => $data['interment_place'] ?? null,
                    'interment_type' => $data['interment_type'] ?? null,
                    'status' => 'pending',
                ]);

                /* ----------------------------------------------------------
                 * 7. Update Client Package Detail and Beneficiary Statuses
                 * ---------------------------------------------------------- */
                if (empty($data['new_package'])) {
                    $clientPackage->update(['status' => 'subject_for_approval']);
                    $clientPackage->clientPackageDetails()
                        ->update(['service_status' => 'ongoing']);

                    // The chosen beneficiary is the one who died.
                    if ($beneficiary) {
                        $beneficiary->update(['status' => 'deceased']);
                    }
                }

                /* ----------------------------------------------------------
                 * 8. Case B: the plan holder themselves is the deceased.
                 *    The plan holder status becomes "deceased" whichever way
                 *    the case was linked (existing or new client/package).
                 * ---------------------------------------------------------- */
                if ($isPlanHolder) {
                    $client->update(['status' => 'deceased']);
                }

                $funeralCase->load([
                    'deceasedProfile.client',
                    ...self::BODY_RETRIEVAL_RELATIONS,
                    'clientPackage.casket',
                    'clientPackage.servicePackage',
                ]);

                return $funeralCase;
            });

            return $this->created(
                'Funeral case created successfully.',
                new FuneralCaseResource($funeralCase),
            );
        } catch (ValidationException $e) {
            // Field level failures are reported through the standard
            // validation envelope instead of a generic error.
            throw $e;
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to create funeral case: '.$e->getMessage());
        }
    }

    private function resolveBodyRetrieval(array $data): array
    {
        if (empty($data['body_retrieval_record_id'])) {
            return [null, null];
        }

        $record = BodyRetrievalRecord::with('deceasedProfile')->find($data['body_retrieval_record_id']);

        if (! $record || ! $record->deceasedProfile) {
            throw ValidationException::withMessages([
                'body_retrieval_record_id' => 'The selected body retrieval record has no deceased profile.',
            ]);
        }

        if ($record->funeralCase()->exists()) {
            throw ValidationException::withMessages([
                'body_retrieval_record_id' => 'This body retrieval record has already been used to file a funeral case.',
            ]);
        }

        return [$record, $record->deceasedProfile];
    }

    private function createInlineClient(array $newClient, bool $isPlanHolder = false): Client
    {
        $user = null;

        // A client that is the deceased themselves never gets a portal
        // account — there is nobody left to sign in.
        if (! $isPlanHolder && ! empty($newClient['email'])) {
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
            'status' => $isPlanHolder ? 'deceased' : 'active',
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
     * Helper — upgrade the casket carried by an existing package.
     *
     * The service package price already includes its casket, so the
     * upgraded casket replaces that value: the old casket's price comes
     * off each detail total and the new casket's price goes on.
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

    /* ================================================================
     * Helper — resolve the body retrieval record behind the case
     *
     * The record is optional. Without one there is no deceased profile
     * yet — it is built from the request instead.
     * ================================================================ */

    private function createInlinePackage(Client $client, array $newPackage): ClientPackage
    {
        $servicePackage = ServicePackage::findOrFail($newPackage['service_package_id']);

        $totalAmount = $servicePackage->price * 1;   // qty is always 1

        $clientPackage = ClientPackage::create([
            'client_id' => $client->id,
            'service_package_id' => $servicePackage->id,
            'includes_cremation' => $servicePackage->includes_cremation,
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
     * Helper — link the deceased profile to the client and apply the
     * corrections made while filing the case.
     * ================================================================ */

    private function applyCasketUpgrade(ClientPackage $clientPackage, int $casketId): void
    {
        $clientPackage->loadMissing([
            'casket',
            'servicePackage.casket',
            'clientPackageDetails',
        ]);

        $newCasket = Casket::findOrFail($casketId);

        $currentCasket = $clientPackage->casket ?? $clientPackage->servicePackage?->casket;
        $currentPrice = (float) ($currentCasket?->price ?? 0);
        $newPrice = (float) $newCasket->price;

        if ($newPrice <= $currentPrice) {
            throw ValidationException::withMessages([
                'casket_id' => 'The upgraded casket must be more expensive than the casket included in the package.',
            ]);
        }

        $clientPackage->update(['casket_id' => $newCasket->id]);

        $packagePrice = (float) ($clientPackage->servicePackage?->price ?? 0);

        foreach ($clientPackage->clientPackageDetails as $detail) {
            // total = service package price − old casket value + upgraded casket value
            $newTotal = $packagePrice - $currentPrice + $newPrice;

            ClientPlanController::applyDetailTotal($detail, $newTotal);
        }
    }

    /* ================================================================
     * Helper — build the deceased profile for a case that was filed
     * without a body retrieval record.
     * ================================================================ */

    private function assertDeceasedMatchesLinkedPerson(
        DeceasedProfile $profile,
        Client $client,
        ?Beneficiary $beneficiary,
        bool $isPlanHolder
    ): void {
        $deceased = [
            'f_name' => $profile->f_name,
            'l_name' => $profile->l_name,
            'dob' => $profile->dob,
        ];

        // A beneficiary was chosen — they have to be the deceased.
        if ($beneficiary) {
            [$l_name, $f_name] = $this->parseFullName($beneficiary->name);

            $matches = $this->isSamePerson($deceased, [
                'f_name' => $f_name,
                'l_name' => $l_name,
                'dob' => $beneficiary->beneficiary_birthdate,
            ]);

            if (! $matches) {
                throw ValidationException::withMessages([
                    'beneficiary_id' => 'The selected beneficiary does not match the deceased on the body retrieval record.',
                ]);
            }
        }

        // The client is only the deceased when they are marked as the plan
        // holder. Otherwise, the client merely owns the package and may be
        // somebody else — filing a case for their beneficiary is normal.
        if ($isPlanHolder) {
            $matches = $this->isSamePerson($deceased, [
                'f_name' => $client->f_name,
                'l_name' => $client->l_name,
                'dob' => $client->dob,
            ]);

            if (! $matches) {
                throw ValidationException::withMessages([
                    'client' => 'The client is marked as the plan holder but does not match the deceased on the body retrieval record.',
                ]);
            }
        }
    }

    /* ================================================================
     * Helper — the informant and the contact number fall back to the
     * client when they are not known.
     * ================================================================ */

    private function isSamePerson(array $a, array $b): bool
    {
        if (! $this->sameName($a['f_name'] ?? null, $b['f_name'] ?? null)) {
            return false;
        }

        if (! $this->sameName($a['l_name'] ?? null, $b['l_name'] ?? null)) {
            return false;
        }

        $dobA = $this->normalizeDate($a['dob'] ?? null);
        $dobB = $this->normalizeDate($b['dob'] ?? null);

        if ($dobA && $dobB) {
            return $dobA === $dobB;
        }

        return true;
    }

    /* ================================================================
     * Helper — the deceased on the retrieval record has to be the person
     * the case is linked to.
     *
     * A case may be linked to a beneficiary of the package or to the client
     * as the plan holder. Whoever is linked has to be the deceased on the
     * record — otherwise the death would be filed against the wrong person.
     * A client that is neither is just the owner of the package, so it may
     * be somebody else entirely.
     * ================================================================ */

    private function sameName(?string $a, ?string $b): bool
    {
        $a = $this->normalizeName($a);
        $b = $this->normalizeName($b);

        return $a !== '' && $a === $b;
    }

    /* ================================================================
     * Helper — are both identities the same person?
     *
     * The first and last names have to line up. When both sides carry a
     * date of birth it has to line up as well. The middle name is not
     * compared — it is regularly missing on one of the two sides.
     * ================================================================ */

    private function normalizeName(?string $value): string
    {
        return mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', (string) $value)));
    }

    private function normalizeDate(mixed $value): ?string
    {
        if (empty($value)) {
            return null;
        }

        try {
            return Carbon::parse($value)->toDateString();
        } catch (Throwable) {
            return null;
        }
    }

    private function attachDeceasedProfile(
        DeceasedProfile $profile,
        Client $client,
        array $data
    ): void {
        // A profile belongs to a single client — it may not be re-pointed
        // at somebody else once it has been filed.
        if ($profile->client_id && $profile->client_id !== $client->id) {
            throw ValidationException::withMessages([
                'body_retrieval_record_id' => 'This deceased profile is already linked to another client.',
            ]);
        }

        $overrides = Arr::only($data, [
            'f_name',
            'l_name',
            'm_name',
            'sex',
            'dob',
            'place_of_death',
            'civil_status',
            'religion',
            'nationality',
            'occupation',
            'name_of_father',
            'mother_maid_name',
            'informant_name',
            'relationship',
            'phone_number',
        ]);

        // Only the values that were actually sent are applied — an empty
        // field means "keep what the retrieval recorded".
        $profile->fill(array_filter(
            $overrides,
            fn ($value) => $value !== null && $value !== ''
        ));

        $profile->client_id = $client->id;

        $this->fillContactFallbacks($profile, $client);

        $profile->save();
    }

    private function fillContactFallbacks(DeceasedProfile $profile, Client $client): void
    {
        // The retrieval could not capture an informant — the client is the
        // one arranging the funeral, so fall back to their details.
        if (empty($profile->informant_name)) {
            $profile->informant_name = trim(($client->f_name ?? '').' '.($client->l_name ?? '')) ?: null;
        }

        if (empty($profile->phone_number)) {
            $profile->phone_number = $client->contact_number ?? null;
        }
    }

    private function createDeceasedProfile(array $data, Client $client): DeceasedProfile
    {
        $profile = DeceasedProfile::create([
            'client_id' => $client->id,
            'f_name' => $data['f_name'],
            'l_name' => $data['l_name'],
            'm_name' => $data['m_name'] ?? null,
            'sex' => $data['sex'],
            'dob' => $data['dob'] ?? null,
            'place_of_death' => $data['place_of_death'] ?? null,
            'civil_status' => $data['civil_status'] ?? null,
            'religion' => $data['religion'] ?? null,
            'nationality' => $data['nationality'] ?? null,
            'occupation' => $data['occupation'] ?? null,
            'name_of_father' => $data['name_of_father'] ?? null,
            'mother_maid_name' => $data['mother_maid_name'] ?? null,
            'informant_name' => $data['informant_name'] ?? null,
            'relationship' => $data['relationship'] ?? null,
            'phone_number' => $data['phone_number'] ?? null,
        ]);

        $this->fillContactFallbacks($profile, $client);

        $profile->save();

        return $profile;
    }

    /* ================================================================
     * Helper — create a one-time-payment package inline
     * ================================================================ */

    public function storeWithNewClient(CreateFuneralCaseRequest $request): JsonResponse
    {
        return $this->handleStore($request, null);
    }

    /* ================================================================
     * Helper — create a client inline from the new_client payload
     * ================================================================ */

    public function approve(ApproveCasePaymentRequest $request, FuneralCase $funeralCase): JsonResponse
    {
        $data = $request->validated();

        if ($funeralCase->status !== 'pending') {
            return $this->dump('Only pending cases can be approved.');
        }

        try {
            DB::transaction(function () use ($funeralCase, $data) {
                /* ----------------------------------------------------------
                 * 0. Cremation-expense gate — a cremation case whose
                 *    package does not include cremation must have a
                 *    cremation additional expense recorded before it can
                 *    be approved.
                 * ---------------------------------------------------------- */
                $funeralCase->assertCremationExpenseSatisfied();

                /* ----------------------------------------------------------
                 * 1. Approve the case
                 * ---------------------------------------------------------- */
                $funeralCase->update(['status' => 'ongoing', 'notes' => $data['notes']]);

                $funeralCase->clientPackage?->update(['status' => 'used']);

                // Deduct casket stock when the package is marked as used.
                $clientPackage = $funeralCase->clientPackage;
                if ($clientPackage) {
                    $clientPackage->load(['casket', 'servicePackage.casket']);
                    $casket = $clientPackage->casket ?? $clientPackage->servicePackage->casket;
                    if ($casket) {
                        if ((float) $casket->stock < 1) {
                            throw ValidationException::withMessages([
                                'casket' => 'Casket "'.$casket->getNameAttribute().'" is out of stock ('.(float) $casket->stock.' remaining). Cannot approve case.',
                            ]);
                        }
                        app(UpdateCasketStock::class)->execute(
                            casket: $casket,
                            stockChange: -1,
                            logType: CasketInventoryLogType::Usage,
                            note: 'Deducted for approved case '.$funeralCase->case_number,
                        );
                    }
                }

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
                 * 3. Settle every outstanding invoice for this detail.
                 *    Case approval pays off the whole plan, so the pending /
                 *    overdue installments already on record must be marked
                 *    paid as well — otherwise the package reports "fully
                 *    paid" while still showing overdue invoices.
                 * ---------------------------------------------------------- */
                $totalPaid = (float) $detail->paymentInvoices()->sum('amount_paid');
                $remainingBalance = max(0, (float) $detail->total_amount - $totalPaid);

                if ($remainingBalance > 0) {
                    $outstandingInvoices = $detail->paymentInvoices()
                        ->whereIn('status', ['pending', 'overdue'])
                        ->orderBy('installment_number')
                        ->lockForUpdate()
                        ->get();

                    $amountRemaining = $remainingBalance;

                    foreach ($outstandingInvoices as $invoice) {
                        $stillDue = (float) $invoice->amount_due - (float) $invoice->amount_paid;
                        if ($stillDue <= 0) {
                            continue;
                        }

                        $apply = min($amountRemaining, $stillDue);

                        $invoice->amount_paid = (float) $invoice->amount_paid + $apply;
                        $invoice->payment_method = $data['payment_method'];
                        $invoice->notes = $data['notes'] ?? $invoice->notes;

                        // GCash / Bank Transfer / Check
                        $invoice->account_name = $data['account_name'] ?? null;

                        // GCash / Bank Transfer / Card
                        $invoice->reference_number = $data['reference_number'] ?? null;

                        // Bank Transfer / Check
                        $invoice->bank_name = $data['bank_name'] ?? null;

                        // Card
                        $invoice->card_type = $data['card_type'] ?? null;

                        // Check
                        $invoice->check_number = $data['check_number'] ?? null;
                        $invoice->check_date = $data['check_date'] ?? null;

                        if ($invoice->amount_paid >= $invoice->amount_due) {
                            $invoice->status = 'paid';
                            $invoice->paid_at = now();
                        }

                        $invoice->save();
                        $amountRemaining -= $apply;
                    }

                    // If the schedule does not fully cover the plan total (rounding
                    // or a short schedule), bank the remainder on a final paid invoice.
                    if ($amountRemaining > 0.009) {
                        $installmentNumber =
                            (int) $detail->paymentInvoices()->max('installment_number') + 1;

                        $detail->paymentInvoices()->create([
                            'inv_number' => 'INV-'.strtoupper(Str::random(8)),
                            'installment_number' => $installmentNumber,
                            'amount_due' => $amountRemaining,
                            'amount_paid' => $amountRemaining,
                            'status' => 'paid',
                            'payment_method' => $data['payment_method'],
                            'account_name' => $data['account_name'] ?? null,
                            'reference_number' => $data['reference_number'] ?? null,
                            'bank_name' => $data['bank_name'] ?? null,
                            'card_type' => $data['card_type'] ?? null,
                            'check_number' => $data['check_number'] ?? null,
                            'check_date' => $data['check_date'] ?? null,
                            'notes' => $data['notes'] ?? null,
                            'paid_at' => now(),
                        ]);
                    }
                }

                // The plan is paid off — clear any overdue tracking recorded by
                // the overdue monitor so the package no longer looks overdue.
                $detail->consecutive_overdue_months = 0;
                $detail->save();

                /* ----------------------------------------------------------
                 * 4. Update Payment Status
                 * ---------------------------------------------------------- */
                ClientPlanController::updatePaymentStatus($detail);
            });

            // Auto-create pending equipment dispatch requests for burial cases
            // AFTER the transaction so a failure here doesn't block approval.
            if ($funeralCase->interment_type !== 'cremation') {
                try {
                    $this->autoCreateEquipmentDispatchRequest($funeralCase);
                    $this->notifyPendingEquipmentRequest($funeralCase);
                } catch (Throwable $e) {
                    // Non-fatal: log and continue — case is still approved.
                    Log::warning('Failed to auto-create equipment dispatch request: '.$e->getMessage());
                }
            }

            return $this->ok(
                'Case approved and payment processed successfully.',
                new FuneralCaseResource(
                    $funeralCase->fresh()->load([
                        'deceasedProfile.client',
                        ...self::BODY_RETRIEVAL_RELATIONS,
                        'clientPackage.servicePackage.inclusions',
                        'clientPackage.servicePackage.casket',
                        'clientPackage.casket',
                        'clientPackage.clientPackageDetails.beneficiaries',
                        'clientPackage.clientPackageDetails.paymentInvoices',
                    ])
                )
            );
        } catch (ValidationException $e) {
            return $this->unprocessableEntity($e->errors());
        } catch (Throwable $e) {
            return $this->dump('Failed to approve case: '.$e->getMessage());
        }
    }

    /**
     * Admin-only replacement of the casket linked to a pending case.
     *
     * Only reachable while the linked casket is out of stock — approving
     * the case deducts one piece, so it is blocked until the casket can
     * actually be delivered. The package keeps its price: this is a stock
     * fix, not a paid casket upgrade.
     */
    public function updateCasket(
        UpdateCaseCasketRequest $request,
        FuneralCase $funeralCase
    ): JsonResponse {
        $data = $request->validated();

        try {
            DB::transaction(function () use ($funeralCase, $data) {
                $clientPackage = $funeralCase->clientPackage()->lockForUpdate()->firstOrFail();
                $clientPackage->update(['casket_id' => $data['casket_id']]);
            });

            return $this->ok(
                'Case casket updated successfully.',
                $this->caseResource($funeralCase->refresh())
            );
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to update case casket: '.$e->getMessage());
        }
    }

    /* ================================================================
     * Helper — parse "l_name, f_name, m_name" into separate parts
     * ================================================================ */

    public function get(string $caseId): JsonResponse
    {
        $case = FuneralCase::findOrFail($caseId);

        return $this->ok('Funeral case fetched successfully.', $this->caseResource($case));
    }

    /**
     * Auto-create pending equipment dispatch requests for a newly approved
     * burial case. The admin-configured predefined list supplies both the
     * items and their requested quantities; when the list is empty or invalid
     * we fall back to every standard wake item at quantity one.
     *
     * Stock is NOT deducted here — only when the custodian approves the
     * request.
     */
    private function autoCreateEquipmentDispatchRequest(FuneralCase $funeralCase): void
    {
        $predefinedQuantities = [];
        $predefined = SystemSetting::get('predefined_dispatch_items');

        if (is_string($predefined) && $predefined !== '') {
            $decoded = json_decode($predefined, true);

            if (is_array($decoded)) {
                foreach ($decoded as $row) {
                    if (! is_array($row)) {
                        continue;
                    }

                    $itemDetailId = $row['item_detail_id'] ?? null;
                    $quantity = (float) ($row['quantity'] ?? 1);

                    if (is_string($itemDetailId) && $quantity > 0) {
                        $predefinedQuantities[$itemDetailId] = $quantity;
                    }
                }
            }
        }

        $query = ItemDetail::with('item')
            ->whereHas('item', function ($query) {
                $query->where('type', ItemType::Standard->value)
                    ->where('is_wake_item', true);
            });

        if ($predefinedQuantities !== []) {
            $query->whereIn('id', array_keys($predefinedQuantities));
        }

        foreach ($query->get() as $itemDetail) {
            // firstOrCreate keeps this safe if approval is ever retried and
            // avoids colliding with the case + item unique index.
            FuneralCaseEquipmentDispatch::firstOrCreate(
                [
                    'funeral_case_id' => $funeralCase->id,
                    'item_detail_id' => $itemDetail->id,
                ],
                [
                    'quantity' => $predefinedQuantities[$itemDetail->id] ?? 1,
                    'status' => FuneralCaseEquipmentDispatch::STATUS_PENDING,
                    'dispatched_by' => null,
                    'dispatched_at' => null,
                    'client_request_id' => null,
                ]
            );
        }
    }

    /**
     * Notify all property custodians that a new pending equipment dispatch
     * request has been created for an approved case.
     */
    private function notifyPendingEquipmentRequest(FuneralCase $funeralCase): void
    {
        $hasPendingRequests = $funeralCase->equipmentDispatches()
            ->where('status', FuneralCaseEquipmentDispatch::STATUS_PENDING)
            ->exists();

        if (! $hasPendingRequests) {
            return;
        }

        $custodians = User::query()
            ->whereHas('roles', function ($query) {
                $query->where('name', RoleName::PropertyCustodian->value);
            })
            ->get();

        foreach ($custodians as $custodian) {
            Notification::create([
                'user_id' => $custodian->id,
                'type' => 'equipment_dispatch_requested',
                'title' => 'Equipment Dispatch Request',
                'message' => "A new wake equipment dispatch request is ready for review for case {$funeralCase->case_number}.",
                'link' => '/pc/dispatch-requests',
                'is_read' => false,
            ]);
        }
    }
}
