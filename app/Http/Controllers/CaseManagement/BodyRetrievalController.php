<?php

declare(strict_types=1);

namespace App\Http\Controllers\CaseManagement;

use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\CaseManagement\AssignEmbalmerRequest;
use App\Http\Requests\CaseManagement\StoreBodyRetrievalRequest;
use App\Http\Requests\CaseManagement\UpdateBodyRetrievalRequest;
use App\Http\Resources\BodyRetrievalResource;
use App\Http\Resources\DeceasedProfileResource;
use App\Models\BodyRetrievalRecord;
use App\Models\DeceasedProfile;
use App\Models\Employee;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class BodyRetrievalController extends ApiController
{
    /**
     * List body retrieval records with the associated deceased profile.
     */
    public function index(Request $request): JsonResponse
    {
        try {
            $search = trim((string) $request->query('search', ''));

            $query = BodyRetrievalRecord::with([
                'deceasedProfile',
                'driver',
                'createdBy',
                'funeralCase',
            ]);

            if ($search !== '') {
                $term = strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereHas('deceasedProfile', function ($sub) use ($term) {
                        $sub->whereRaw('LOWER(f_name) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(l_name) LIKE ?', [$term]);
                    })->orWhereRaw('LOWER(hospital_or_morgue) LIKE ?', [$term]);
                });
            }

            $query->orderByDesc('arrived_at')->orderByDesc('created_at');

            $records = $query->paginate(10);

            $stats = [
                'total' => BodyRetrievalRecord::count(),
                // Profiles behind a funeral case that still await a retrieval.
                'pending_profiles' => DeceasedProfile::query()
                    ->whereHas('funeralCases')
                    ->whereDoesntHave('bodyRetrievals')
                    ->count(),
            ];

            $paginator = $records->toArray();
            $paginator['data'] = BodyRetrievalResource::collection($records->items())->resolve();
            $paginator['stats'] = $stats;

            return $this->ok('Body retrieval records fetched successfully.', $paginator);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch body retrieval records: '.$e->getMessage());
        }
    }

    /**
     * Retrieval records that are still free to file a funeral case from.
     *
     * A retrieval record backs at most one case, so the records already
     * used by a case are left out of this list.
     */
    public function available(Request $request): JsonResponse
    {
        try {
            $search = trim((string) $request->query('search', ''));

            $query = BodyRetrievalRecord::with([
                'deceasedProfile',
                'driver',
            ])->whereDoesntHave('funeralCase');

            if ($search !== '') {
                $term = strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereHas('deceasedProfile', function ($sub) use ($term) {
                        $sub->whereRaw('LOWER(f_name) LIKE ?', [$term])
                            ->orWhereRaw('LOWER(l_name) LIKE ?', [$term]);
                    })->orWhereRaw('LOWER(hospital_or_morgue) LIKE ?', [$term]);
                });
            }

            $records = $query
                ->orderByDesc('arrived_at')
                ->orderByDesc('created_at')
                ->limit(50)
                ->get();

            return $this->ok('Available body retrieval records fetched successfully.', [
                'body_retrievals' => BodyRetrievalResource::collection($records)->resolve(),
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch available body retrieval records: '.$e->getMessage());
        }
    }

    /**
     * Employees holding the driver role, for the retrieval form select.
     */
    public function drivers(): JsonResponse
    {
        try {
            $drivers = Employee::query()
                ->whereHas('user.roles', function ($query) {
                    $query->where('name', RoleName::Driver->value);
                })
                ->orderBy('f_name')
                ->get(['id', 'f_name', 'l_name', 'contact_number'])
                ->map(fn ($employee) => [
                    'id' => $employee->id,
                    'name' => trim($employee->f_name.' '.$employee->l_name),
                    'contact_number' => $employee->contact_number,
                ]);

            return $this->ok('Drivers fetched successfully.', $drivers);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch drivers: '.$e->getMessage());
        }
    }

    /**
     * Employees holding the embalmer role, for the embalmer-assignment select.
     */
    public function embalmers(): JsonResponse
    {
        try {
            $embalmers = Employee::query()
                ->whereHas('user.roles', function ($query) {
                    $query->where('name', RoleName::Embalmer->value);
                })
                ->orderBy('f_name')
                ->get(['id', 'f_name', 'l_name', 'contact_number'])
                ->map(fn ($employee) => [
                    'id' => $employee->id,
                    'name' => trim($employee->f_name.' '.$employee->l_name),
                    'contact_number' => $employee->contact_number,
                ]);

            return $this->ok('Embalmers fetched successfully.', $embalmers);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch embalmers: '.$e->getMessage());
        }
    }

    /**
     * Assign (or re-assign) an embalmer to the deceased profile behind this
     * body retrieval record. Re-assignment is blocked once embalming is
     * marked completed.
     */
    public function assignEmbalmer(AssignEmbalmerRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        try {
            $profile = DeceasedProfile::with('embalmer')->find($id);

            if (! $profile) {
                return $this->notFound('Deceased profile not found.');
            }

            if ($profile->embalming_status === 'completed') {
                return $this->unprocessableEntity([
                    'errors' => [
                        'embalmer_id' => [
                            'Cannot re-assign embalmer: embalming for this deceased is already completed.',
                        ],
                    ],
                ]);
            }

            $profile->update([
                'embalmer_id' => $data['embalmer_id'] ?? null,
                'embalming_status' => 'pending',
            ]);

            $profile->load('embalmer');

            /* Notify the assigned embalmer via in-app notification. */
            if ($data['embalmer_id']) {
                $embalmer = Employee::with('user')->find($data['embalmer_id']);
                if ($embalmer?->user) {
                    Notification::create([
                        'user_id' => $embalmer->user->id,
                        'type' => 'embalmer_assigned',
                        'title' => 'New Deceased Assigned',
                        'message' => "You have been assigned to embalm {$profile->f_name} {$profile->l_name}.",
                        'link' => '/embalmer/assigned-deceased',
                        'is_read' => false,
                    ]);
                }
            }

            return $this->ok(
                'Embalmer assigned successfully.',
                new DeceasedProfileResource($profile)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to assign embalmer: '.$e->getMessage());
        }
    }

    /**
     * List all deceased profiles with their current embalmer assignment.
     * Used by the admin embalmer-assignment page so staff can assign or
     * re-assign an embalmer to any deceased profile.
     */
    public function deceasedProfilesForAssignment(Request $request): JsonResponse
    {
        try {
            $search = trim((string) $request->query('search', ''));
            $status = trim((string) $request->query('status', ''));
            $embalmerId = trim((string) $request->query('embalmer_id', ''));
            $sort = trim((string) $request->query('sort', 'l_name'));
            $direction = trim((string) $request->query('direction', 'asc'));
            $perPage = (int) $request->query('per_page', 10);

            $allowedSorts = ['f_name', 'l_name', 'embalming_status', 'completed_at', 'embalmer_id', 'arrived_at'];
            if (! in_array($sort, $allowedSorts, true)) {
                $sort = 'l_name';
            }
            $direction = in_array(strtolower($direction), ['asc', 'desc'], true) ? $direction : 'asc';

            $query = DeceasedProfile::with(['embalmer', 'bodyRetrievals']);

            if ($sort === 'arrived_at') {
                $query->withMax('bodyRetrievals', 'arrived_at')
                    ->orderBy('body_retrievals_max_arrived_at', $direction);
            } elseif ($sort === 'embalmer_id') {
                $query->join('employees', 'deceased_profiles.embalmer_id', '=', 'employees.id')
                    ->select('deceased_profiles.*')
                    ->orderBy('employees.f_name', $direction)
                    ->orderBy('employees.l_name', $direction);
            } else {
                $query->orderBy($sort, $direction);
            }

            if ($search !== '') {
                $term = '%'.strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(deceased_profiles.f_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(deceased_profiles.l_name) LIKE ?', [$term])
                        ->orWhereRaw("LOWER(COALESCE(deceased_profiles.m_name, '')) LIKE ?", [$term]);
                });
            }

            if ($status !== '' && in_array($status, ['pending', 'completed'])) {
                $query->where('embalming_status', $status);
            }

            if ($embalmerId !== '') {
                $query->where('embalmer_id', $embalmerId);
            }

            $profiles = $query->paginate($perPage);

            $paginator = $profiles->toArray();
            $paginator['data'] = DeceasedProfileResource::collection($profiles->items())->resolve();

            return $this->ok(
                'Deceased profiles for embalmer assignment fetched successfully.',
                $paginator
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch deceased profiles: '.$e->getMessage());
        }
    }

    /**
     * Deceased profiles that can still receive a body retrieval record:
     * they already sit behind a funeral case and have no retrieval yet.
     *
     * Used by the retrieval form to link a retrieval to an existing
     * profile instead of creating a duplicate one.
     */
    public function availableProfiles(Request $request): JsonResponse
    {
        try {
            $search = trim((string) $request->query('search', ''));

            $query = DeceasedProfile::query()
                ->whereHas('funeralCases')
                ->whereDoesntHave('bodyRetrievals');

            if ($search !== '') {
                // Contains-match so typing a surname fragment while the
                // picker lists "Last, First" still finds the profile.
                $term = '%'.strtolower($search).'%';
                $query->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(f_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(l_name) LIKE ?', [$term])
                        ->orWhereRaw("LOWER(COALESCE(m_name, '')) LIKE ?", [$term]);
                });
            }

            $profiles = $query
                ->with(['funeralCases' => fn ($cases) => $cases->orderByDesc('created_at')])
                ->orderByRaw('LOWER(l_name) ASC')
                ->orderByRaw('LOWER(f_name) ASC')
                ->limit(50)
                ->get();

            $data = $profiles->map(function (DeceasedProfile $profile) {
                $case = $profile->funeralCases->first();

                return [
                    'id' => $profile->id,
                    'f_name' => $profile->f_name,
                    'l_name' => $profile->l_name,
                    'm_name' => $profile->m_name,
                    'sex' => $profile->sex,
                    'dob' => $profile->dob,
                    'place_of_death' => $profile->place_of_death,
                    'case_id' => $case?->id,
                    'case_number' => $case?->case_number,
                    'case_status' => $case?->status,
                    'case_count' => $profile->funeralCases->count(),
                ];
            })->values();

            return $this->ok('Deceased profiles available for retrieval fetched successfully.', $data);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch available deceased profiles: '.$e->getMessage());
        }
    }

    /**
     * Soft duplicate probe — same deceased name (and optional arrival date).
     */
    public function checkDuplicate(Request $request): JsonResponse
    {
        try {
            $fName = trim((string) $request->query('f_name', ''));
            $lName = trim((string) $request->query('l_name', ''));
            $arrivedAt = $request->query('arrived_at');

            if ($fName === '' && $lName === '') {
                return $this->ok('No duplicate check performed.', [
                    'duplicate' => false,
                    'matches' => [],
                ]);
            }

            $query = BodyRetrievalRecord::with(['deceasedProfile', 'driver'])
                ->whereHas('deceasedProfile', function ($q) use ($fName, $lName) {
                    if ($fName !== '') {
                        $q->whereRaw('LOWER(f_name) = ?', [strtolower($fName)]);
                    }
                    if ($lName !== '') {
                        $q->whereRaw('LOWER(l_name) = ?', [strtolower($lName)]);
                    }
                });

            if (! empty($arrivedAt)) {
                $query->whereDate('arrived_at', date('Y-m-d', strtotime((string) $arrivedAt)));
            }

            $matches = $query->orderByDesc('created_at')->limit(5)->get();

            return $this->ok('Duplicate check completed.', [
                'duplicate' => $matches->isNotEmpty(),
                'matches' => BodyRetrievalResource::collection($matches)->resolve(),
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to check duplicate: '.$e->getMessage());
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $record = BodyRetrievalRecord::with([
                'deceasedProfile',
                'driver',
                'createdBy',
            ])->find($id);

            if (! $record) {
                return $this->notFound('Body retrieval record not found.');
            }

            return $this->ok(
                'Body retrieval record fetched successfully.',
                new BodyRetrievalResource($record)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch body retrieval record: '.$e->getMessage());
        }
    }

    /**
     * Record a retrieval.
     *
     * Two paths:
     *  - a brand new deceased profile is created from the submitted details;
     *  - when `deceased_profile_id` is given, the retrieval is linked to an
     *    existing profile that already sits behind a funeral case; the
     *    profile's latest case is pointed at the new retrieval record so the
     *    link is recorded on both sides.
     *
     * No service-package processing happens here.
     */
    public function store(StoreBodyRetrievalRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $record = DB::transaction(function () use ($data, $request) {
                $profile = $this->resolveDeceasedProfile($data);

                $certificatePath = null;
                if ($request->hasFile('death_certificate')) {
                    $certificatePath = $request->file('death_certificate')
                        ->store('death_certificates', 'local');
                }

                $received = (bool) ($data['death_certificate_received'] ?? false);

                $record = BodyRetrievalRecord::create([
                    'deceased_profile_id' => $profile->id,
                    'hospital_or_morgue' => $data['hospital_or_morgue'] ?? null,
                    'driver_id' => $data['driver_id'] ?? null,
                    'retrieved_at' => $data['retrieved_at'] ?? null,
                    'arrived_at' => $data['arrived_at'] ?? null,
                    'death_certificate_path' => $certificatePath,
                    'death_certificate_received' => $received,
                    'death_certificate_received_at' => $received ? now() : null,
                    'created_by' => Auth::user()?->employee?->id,
                    'notes' => $data['notes'] ?? null,
                ]);

                $record->load(['deceasedProfile', 'driver', 'createdBy']);

                /* When the retrieval is linked to an existing deceased profile
                 * that already sits behind a funeral case, point that case at
                 * the new retrieval record so the link is explicit on the case
                 * side too (funeral_cases.body_retrieval_record_id). */
                if (! empty($data['deceased_profile_id'])) {
                    $case = $profile->funeralCases()->orderByDesc('created_at')->first();
                    if ($case && $case->body_retrieval_record_id === null) {
                        $case->update(['body_retrieval_record_id' => $record->id]);
                    }
                }

                /* Assign the embalmer to the deceased profile when one was
                 * selected. Embalming starts in `pending` status and can be
                 * re-assigned until the embalmer marks it `completed`. */
                if (! empty($data['embalmer_id'])) {
                    $profile->update([
                        'embalmer_id' => $data['embalmer_id'],
                        'embalming_status' => 'pending',
                    ]);
                }

                return $record;
            });

            /* Notify admin and frontdesk users after the transaction commits so the
             * notification never breaks body retrieval creation. */
            DB::afterCommit(function () use ($record) {
                $deceased = $record->deceasedProfile;
                $name = $deceased ? "{$deceased->f_name} {$deceased->l_name}" : 'a deceased profile';

                $users = User::whereIn('active_role', ['admin', 'frontdesk'])->get();

                foreach ($users as $user) {
                    Notification::create([
                        'user_id' => $user->id,
                        'type' => 'retrieval_logged',
                        'title' => 'New Body Retrieval Recorded',
                        'message' => "A retrieval has been logged for {$name}.",
                        'link' => '/frontdesk/body-retrievals',
                        'is_read' => false,
                    ]);
                }
            });

            return $this->created(
                'Body retrieval recorded successfully.',
                new BodyRetrievalResource($record)
            );
        } catch (CustomValidationException $e) {
            return $this->unprocessableEntity([
                'errors' => [
                    $e->getField() => [$e->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Resolve the deceased profile the retrieval points at.
     *
     * Without `deceased_profile_id` a new profile is created from the
     * submitted details. With it, the existing profile is reused — it must
     * already sit behind a funeral case and must not have a retrieval yet.
     *
     * @throws CustomValidationException
     */
    private function resolveDeceasedProfile(array $data): DeceasedProfile
    {
        $profileId = $data['deceased_profile_id'] ?? null;

        if (empty($profileId)) {
            return DeceasedProfile::create([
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
        }

        /** @var DeceasedProfile|null $profile */
        $profile = DeceasedProfile::with('funeralCases')
            ->lockForUpdate()
            ->find($profileId);

        if (! $profile) {
            throw new CustomValidationException(
                'deceased_profile_id',
                'The selected deceased profile no longer exists.'
            );
        }

        if ($profile->funeralCases->isEmpty()) {
            throw new CustomValidationException(
                'deceased_profile_id',
                'Only deceased profiles with a funeral case can be linked to a body retrieval.'
            );
        }

        if ($profile->bodyRetrievals()->exists()) {
            throw new CustomValidationException(
                'deceased_profile_id',
                'This deceased profile already has a body retrieval record.'
            );
        }

        return $profile;
    }

    /**
     * Update an existing retrieval: edits both the deceased profile and the
     * body retrieval details. Client linking is deliberately not supported
     * here — link client logic has been removed from body retrieval.
     */
    public function update(UpdateBodyRetrievalRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        try {
            $record = BodyRetrievalRecord::with('deceasedProfile')->find($id);

            if (! $record || ! $record->deceasedProfile) {
                return $this->notFound('Body retrieval record not found.');
            }

            DB::transaction(function () use ($record, $data) {
                /* ---------- Deceased profile ---------- */
                $profileUpdate = [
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
                ];

                // Embalmer assignment on update: blocked once embalming is completed.
                if (array_key_exists('embalmer_id', $data)) {
                    if ($record->deceasedProfile->embalming_status === 'completed') {
                        throw new CustomValidationException(
                            'embalmer_id',
                            'Cannot re-assign embalmer: embalming for this deceased is already completed.'
                        );
                    }
                    $profileUpdate['embalmer_id'] = $data['embalmer_id'];
                    // (Re)starting embalming resets to pending when an embalmer is (re)assigned.
                    $profileUpdate['embalming_status'] = 'pending';
                }

                $record->deceasedProfile->update($profileUpdate);

                /* ---------- Retrieval details ---------- */
                $received = (bool) ($data['death_certificate_received']
                    ?? $record->death_certificate_received);

                $record->update([
                    'hospital_or_morgue' => $data['hospital_or_morgue'],
                    'driver_id' => $data['driver_id'],
                    'retrieved_at' => $data['retrieved_at'],
                    'arrived_at' => $data['arrived_at'],
                    'notes' => $data['notes'] ?? null,
                    'death_certificate_received' => $received,
                    'death_certificate_received_at' => $received
                        ? ($record->death_certificate_received_at ?? now())
                        : null,
                ]);
            });

            $record->load(['deceasedProfile', 'driver', 'createdBy']);

            return $this->ok(
                'Body retrieval updated successfully.',
                new BodyRetrievalResource($record)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to update body retrieval record: '.$e->getMessage());
        }
    }

    /**
     * Stream the death certificate from the private disk.
     */
    public function downloadCertificate(string $id): BinaryFileResponse|JsonResponse
    {
        $record = BodyRetrievalRecord::find($id);

        if (! $record) {
            return $this->notFound('Body retrieval record not found.');
        }

        if (! $record->death_certificate_path || ! Storage::disk('local')->exists($record->death_certificate_path)) {
            return $this->notFound('Death certificate not found.');
        }

        return response()->file(Storage::disk('local')->path($record->death_certificate_path));
    }

    /**
     * Explicitly confirm the death certificate has been received.
     */
    public function markCertificateReceived(string $id): JsonResponse
    {
        try {
            $record = BodyRetrievalRecord::find($id);

            if (! $record) {
                return $this->notFound('Body retrieval record not found.');
            }

            $record->update([
                'death_certificate_received' => true,
                'death_certificate_received_at' => now(),
            ]);

            $record->load(['deceasedProfile', 'driver', 'createdBy']);

            return $this->ok(
                'Death certificate marked as received.',
                new BodyRetrievalResource($record)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to update certificate status: '.$e->getMessage());
        }
    }

    /**
     * Upload or replace the death certificate for an existing record.
     * Lets staff attach the certificate later if it was not available at
     * the time the retrieval was recorded.
     */
    public function uploadCertificate(Request $request, string $id): JsonResponse
    {
        $request->validate([
            'death_certificate' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:2048'],
        ], [
            'death_certificate.required' => 'Please choose a death certificate file to upload.',
            'death_certificate.mimes' => 'The death certificate must be a PDF, JPG, JPEG, or PNG file.',
            'death_certificate.max' => 'The death certificate must not be larger than 2 MB.',
            'death_certificate.file' => 'The death certificate could not be uploaded. Please try again.',
        ]);

        try {
            $record = BodyRetrievalRecord::find($id);

            if (! $record) {
                return $this->notFound('Body retrieval record not found.');
            }

            $path = $request->file('death_certificate')
                ->store('death_certificates', 'local');

            // Remove the previously stored file, if any.
            if (
                $record->death_certificate_path
                && Storage::disk('local')->exists($record->death_certificate_path)
            ) {
                Storage::disk('local')->delete($record->death_certificate_path);
            }

            $record->update([
                'death_certificate_path' => $path,
                'death_certificate_received' => true,
                'death_certificate_received_at' => now(),
            ]);

            $record->load(['deceasedProfile', 'driver', 'createdBy']);

            return $this->ok(
                'Death certificate uploaded successfully.',
                new BodyRetrievalResource($record)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to upload death certificate: '.$e->getMessage());
        }
    }
}
