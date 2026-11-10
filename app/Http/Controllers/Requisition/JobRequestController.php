<?php

namespace App\Http\Controllers\Requisition;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Requisition\ApproveJobRequestRequest;
use App\Http\Requests\Requisition\CreateJobRequestRequest;
use App\Http\Requests\Requisition\RejectJobRequestRequest;
use App\Http\Requests\Requisition\ReturnJobRequestRequest;
use App\Http\Requests\Requisition\UpdateJobRequestRequest;
use App\Http\Resources\JobRequestResource;
use App\Models\Employee;
use App\Models\FuneralCase;
use App\Models\JobFulfillment;
use App\Models\JobRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class JobRequestController extends ApiController
{
    /** Relations always eager-loaded for the job request payload. */
    private const RELATIONS = [
        'employee',
        'reviewedBy',
        'verifiedBy',
        'jobFulfillment',
        'jobFulfillment.proofs',
        'jobFulfillment.providerEmployee',
        // Cremation requests are linked to a case; other job types simply
        // return `funeral_case: null`.
        'funeralCase.deceasedProfile.client',
        'funeralCase.clientPackage.servicePackage',
    ];

    private function loadResource(JobRequest $jobRequest): JobRequest
    {
        return $jobRequest->load(self::RELATIONS);
    }

    private function currentEmployee(): ?Employee
    {
        return Auth::user()?->employee;
    }

    // Display all Job Requests
    public function index(string $id): JsonResponse
    {
        try {
            $employee_id = Employee::where('user_id', $id)->value('id');

            $emp_role = User::where('id', $id)->value('active_role');

            if (! $employee_id) {
                return $this->notFound('Employee not found for this user.');
            }

            $jobRequests = JobRequest::with(self::RELATIONS)
                ->where('employee_id', $employee_id)
                ->where('emp_role', $emp_role)
                ->get();

            return $this->ok(
                'Job requests fetched successfully.',
                JobRequestResource::collection($jobRequests)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Admin processing queue: every job request across all employees,
     * with optional status/search filters plus aggregate stats.
     */
    public function all(Request $request): JsonResponse
    {
        try {
            $status = (string) $request->query('status', 'all');
            $search = trim((string) $request->query('search', ''));
            // Used by the Cremation Records queue to list `job_type=Cremation`
            // requests only. An empty value lists every job type.
            $jobType = trim((string) $request->query('job_type', ''));

            $validStatuses = ['all', 'pending', 'approved', 'disapproved', 'cancelled', 'completed'];
            if (! in_array($status, $validStatuses, true)) {
                $status = 'all';
            }

            $query = JobRequest::query()->with(self::RELATIONS);

            if ($jobType !== '') {
                $query->where('job_type', $jobType);
            }

            if ($status !== 'all') {
                $query->where('status', $status);
            }

            if ($search !== '') {
                $like = strtolower($search).'%';
                $query->where(function (Builder $sub) use ($like) {
                    $sub->whereRaw('LOWER(description) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(emp_role) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(job_type) LIKE ?', [$like])
                        ->orWhereHas('employee', function (Builder $q) use ($like) {
                            $q->whereRaw('LOWER(f_name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(l_name) LIKE ?', [$like]);
                        })
                        ->orWhereHas('funeralCase', function (Builder $case) use ($like) {
                            $case->whereRaw('LOWER(case_number) LIKE ?', [$like])
                                ->orWhereHas('deceasedProfile', function (Builder $profile) use ($like) {
                                    $profile->whereRaw('LOWER(f_name) LIKE ?', [$like])
                                        ->orWhereRaw('LOWER(l_name) LIKE ?', [$like]);
                                });
                        });
                });
            }

            // "Date requested" range filters used by the cremation queue.
            if ($request->filled('date_from')) {
                $query->whereDate('created_at', '>=', (string) $request->query('date_from'));
            }

            if ($request->filled('date_to')) {
                $query->whereDate('created_at', '<=', (string) $request->query('date_to'));
            }

            $statsQuery = JobRequest::query();
            if ($jobType !== '') {
                $statsQuery->where('job_type', $jobType);
            }

            $stats = [
                'total' => (clone $statsQuery)->count(),
                'pending' => (clone $statsQuery)->where('status', 'pending')->count(),
                'approved' => (clone $statsQuery)->where('status', 'approved')->count(),
                'disapproved' => (clone $statsQuery)->where('status', 'disapproved')->count(),
                'in_progress' => (clone $statsQuery)->where('status', 'in_progress')->count(),
                'pending_verification' => (clone $statsQuery)->where('status', 'pending_verification')->count(),
                'completed' => (clone $statsQuery)->where('status', 'completed')->count(),
                'cancelled' => (clone $statsQuery)->where('status', 'cancelled')->count(),
            ];

            $perPage = max(1, min((int) $request->query('per_page', 10), 100));

            $paginator = $query->orderByDesc('created_at')
                ->paginate($perPage)
                ->through(fn (JobRequest $model) => (new JobRequestResource($model))->resolve());
            $paginator->setPath($request->url());

            return $this->ok('Job requests fetched successfully.', [
                ...$paginator->toArray(),
                'requests' => $paginator->items(),
                'stats' => $stats,
            ]);
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Admin: fetch a single job request (with its fulfillment record and
     * completion proofs) for the detail page.
     */
    public function show(string $id): JsonResponse
    {
        try {
            $jobRequest = JobRequest::find($id);

            if (! $jobRequest) {
                return $this->notFound('Job request not found.');
            }

            $jobRequest = $this->loadResource($jobRequest);

            return $this->ok('Job request fetched successfully.', new JobRequestResource($jobRequest));
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Create a Job Request. Employees and admins use the same endpoint; a
     * "Cremation" request also links (and marks) the selected funeral case.
     */
    public function create(CreateJobRequestRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $employee_id = Employee::where('user_id', $validated['user_id'])->value('id');

        if (! $employee_id) {
            return $this->badRequest('No employee record is linked to this account.');
        }

        $funeralCase = null;
        if (! empty($validated['funeral_case_id'])) {
            $funeralCase = FuneralCase::find($validated['funeral_case_id']);

            if (! $funeralCase) {
                return $this->notFound('Funeral case not found.');
            }

            // Only one active cremation request may exist per case.
            if ($this->hasActiveCremationRequest($funeralCase)) {
                return $this->badRequest('This case already has an active cremation job request.');
            }
        }

        $fulfillmentData = $validated['fulfillment'] ?? null;

        try {
            DB::transaction(function () use ($validated, $employee_id, $funeralCase, $fulfillmentData, &$jobRequest) {
                $jobRequest = JobRequest::create([
                    'employee_id' => $employee_id,
                    'job_type' => $validated['job_type'],
                    'emp_role' => $validated['emp_role'],
                    'description' => $validated['description'],
                    // Recording the fulfillment up front starts the request as
                    // ongoing; otherwise it waits in the admin queue.
                    'status' => $fulfillmentData ? 'in_progress' : 'pending',
                    'needed_at' => $validated['needed_at'] ?? null,
                ]);

                if ($fulfillmentData) {
                    $fulfillment = new JobFulfillment;
                    $fulfillment->fill($fulfillmentData);
                    // One description: the fulfillment record shares the
                    // request's description instead of carrying its own.
                    $fulfillment->service_description = $validated['description'];
                    // The agreed cost is the total cost — not a separate
                    // input, so the two are always kept in sync.
                    $fulfillment->estimated_cost = $fulfillmentData['total_cost'];
                    $fulfillment->quantity = $fulfillmentData['quantity'] ?? 1;
                    $fulfillment->job_request_id = $jobRequest->id;
                    $fulfillment->fulfillment_number = JobFulfillment::generateFulfillmentNumber();
                    $fulfillment->applyProvider($fulfillmentData);
                    $fulfillment->status = JobFulfillment::STATUS_IN_PROGRESS;
                    $fulfillment->created_by = $employee_id;
                    $fulfillment->save();
                }

                if ($funeralCase) {
                    // Linking the case also records it as a cremation case.
                    $funeralCase->update([
                        'job_request_id' => $jobRequest->id,
                        'interment_type' => 'cremation',
                    ]);
                }
            });

            $jobRequest = $this->loadResource($jobRequest);

            return $this->created(
                'Job request created successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable) {
            return $this->internalServerError('Failed to create the job request.');
        }
    }

    /**
     * True when a case is already linked to a cremation request that is still
     * being processed (pending, approved, in progress or for verification).
     */
    private function hasActiveCremationRequest(FuneralCase $funeralCase): bool
    {
        $linked = $funeralCase->jobRequest;

        return $linked !== null
            && strcasecmp((string) $linked->job_type, 'Cremation') === 0
            && in_array($linked->status, ['pending', 'approved', 'in_progress', 'pending_verification'], true);
    }

    // Update Job Request
    public function update(UpdateJobRequestRequest $request, string $id): JsonResponse
    {
        try {
            $jobRequest = JobRequest::find($id);

            if (! $jobRequest) {
                return $this->notFound('Job request not found.');
            }

            $validated = $request->validated();

            DB::transaction(function () use ($jobRequest, $validated) {
                $jobRequest->update($validated);
            });

            $jobRequest = $this->loadResource($jobRequest->refresh());

            return $this->ok(
                'Job request updated successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        try {
            $employee = $this->currentEmployee();
            $jobRequest = JobRequest::with(['jobFulfillment', 'funeralCase'])->find($id);

            if (! $jobRequest) {
                return $this->notFound('Job request not found.');
            }

            if ($employee && $jobRequest->employee_id !== $employee->id) {
                // Allow admin? But this is employee cancel per route? Skip admin check here.
            }

            if (in_array($jobRequest->status, ['completed'], true)) {
                return $this->badRequest('Completed requests cannot be cancelled.');
            }

            DB::transaction(function () use ($jobRequest) {
                $jobRequest->update(['status' => 'cancelled']);

                if ($jobRequest->jobFulfillment && $jobRequest->jobFulfillment->isActive()) {
                    $jobRequest->jobFulfillment->update(['status' => 'cancelled']);
                }

                // A cancelled cremation request is no longer the case's
                // operational record. Unlink it so the case can be selected
                // again when a new cremation record is raised.
                if ($jobRequest->funeralCase && $jobRequest->funeralCase->job_request_id === $jobRequest->id) {
                    $jobRequest->funeralCase->update(['job_request_id' => null]);
                }
            });

            $jobRequest = $this->loadResource($jobRequest->refresh());

            return $this->ok('Job request cancelled successfully.', new JobRequestResource($jobRequest));
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Admin: approve a pending job request.
     */
    public function approve(ApproveJobRequestRequest $request, string $id): JsonResponse
    {
        try {
            $jobRequest = JobRequest::find($id);

            if (! $jobRequest) {
                return $this->notFound('Job request not found.');
            }

            if ($jobRequest->status !== 'pending') {
                return $this->badRequest('Only pending job requests can be approved.');
            }

            $data = $request->validated();

            DB::transaction(function () use ($jobRequest, $data) {
                $jobRequest->update([
                    'status' => 'approved',
                    'reviewed_by' => $this->currentEmployee()?->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => null,
                    'remarks' => $data['remarks'] ?? $jobRequest->remarks,
                ]);
            });

            $jobRequest = $this->loadResource($jobRequest->refresh());

            return $this->ok(
                'Job request approved successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Admin: disapprove a pending job request with a reason.
     */
    public function reject(RejectJobRequestRequest $request, string $id): JsonResponse
    {
        try {
            $jobRequest = JobRequest::find($id);

            if (! $jobRequest) {
                return $this->notFound('Job request not found.');
            }

            if ($jobRequest->status !== 'pending') {
                return $this->badRequest('Only pending job requests can be disapproved.');
            }

            $data = $request->validated();

            DB::transaction(function () use ($jobRequest, $data) {
                $jobRequest->update([
                    'status' => 'disapproved',
                    'reviewed_by' => $this->currentEmployee()?->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => $data['rejection_reason'],
                ]);
            });

            $jobRequest = $this->loadResource($jobRequest->refresh());

            return $this->ok(
                'Job request disapproved successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Admin: verify the submitted completion proof and mark the job request
     * as completed.
     */
    public function verify(Request $request, string $id): JsonResponse
    {
        try {
            $employee = $this->currentEmployee();
            $jobRequest = JobRequest::with(['jobFulfillment.proofs'])->find($id);

            if (! $jobRequest) {
                return $this->notFound('Job request not found.');
            }

            if ($jobRequest->status !== 'pending_verification') {
                return $this->badRequest('Only pending-verification job requests can be verified.');
            }

            $fulfillment = $jobRequest->jobFulfillment;
            if (! $fulfillment || $fulfillment->proofs->isEmpty()) {
                return $this->badRequest('Completion proof is required before final completion.');
            }

            DB::transaction(function () use ($jobRequest, $fulfillment, $employee) {
                $jobRequest->update([
                    'status' => 'completed',
                    'verified_by' => $employee?->id,
                    'verified_at' => now(),
                ]);

                $fulfillment->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);
            });

            $jobRequest = $this->loadResource($jobRequest->refresh());

            return $this->ok(
                'Job request verified and completed successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Admin: mark a request created together with its fulfillment record as
     * done — no proof submission or verification step. Completing a cremation
     * request also completes the linked funeral case.
     */
    public function complete(string $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $jobRequest = JobRequest::with(['jobFulfillment', 'funeralCase'])->find($id);

        if (! $jobRequest) {
            return $this->notFound('Job request not found.');
        }

        if (! in_array($jobRequest->status, ['approved', 'in_progress'], true)) {
            return $this->badRequest('Only ongoing job requests can be marked as done.');
        }

        DB::transaction(function () use ($jobRequest, $employee) {
            // Cremation-expense gate: completing a cremation request also
            // completes its case, so the expense must be recorded first.
            $jobRequest->funeralCase?->assertCremationExpenseSatisfied();

            $jobRequest->update([
                'status' => 'completed',
                'verified_by' => $employee?->id,
                'verified_at' => now(),
            ]);

            $jobRequest->jobFulfillment?->update([
                'status' => JobFulfillment::STATUS_COMPLETED,
                'completed_at' => now(),
            ]);

            // Marking a cremation request done completes its case as well.
            $jobRequest->funeralCase?->update(['status' => 'completed']);
        });

        $jobRequest = $this->loadResource($jobRequest->refresh());

        return $this->ok(
            'Job request marked as done.',
            new JobRequestResource($jobRequest)
        );
    }

    /**
     * Admin: return a pending-verification submission to the employee for
     * correction.
     */
    public function returnForCorrection(ReturnJobRequestRequest $request, string $id): JsonResponse
    {
        try {
            $jobRequest = JobRequest::with(['jobFulfillment'])->find($id);

            if (! $jobRequest) {
                return $this->notFound('Job request not found.');
            }

            if ($jobRequest->status !== 'pending_verification') {
                return $this->badRequest('Only pending-verification submissions can be returned for correction.');
            }

            $data = $request->validated();

            DB::transaction(function () use ($jobRequest, $data) {
                $jobRequest->update([
                    'status' => 'in_progress',
                    'correction_reason' => $data['correction_reason'],
                ]);

                if ($jobRequest->jobFulfillment) {
                    $jobRequest->jobFulfillment->update([
                        'status' => 'in_progress',
                    ]);
                }
            });

            $jobRequest = $this->loadResource($jobRequest->refresh());

            return $this->ok(
                'Job request returned to employee for correction.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }
}
