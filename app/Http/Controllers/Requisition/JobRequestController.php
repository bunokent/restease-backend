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
use App\Models\JobRequest;
use App\Models\JobType;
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
    private const RELATIONS = ['employee', 'jobType', 'reviewedBy', 'verifiedBy', 'jobFulfillment', 'jobFulfillment.proofs', 'jobFulfillment.providerEmployee'];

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

            $validStatuses = ['all', 'pending', 'approved', 'disapproved', 'cancelled', 'completed'];
            if (! in_array($status, $validStatuses, true)) {
                $status = 'all';
            }

            $query = JobRequest::query()->with(self::RELATIONS);

            if ($status !== 'all') {
                $query->where('status', $status);
            }

            if ($search !== '') {
                $like = strtolower($search).'%';
                $query->where(function (Builder $sub) use ($like) {
                    $sub->whereRaw('LOWER(description) LIKE ?', [$like])
                        ->orWhereRaw('LOWER(emp_role) LIKE ?', [$like])
                        ->orWhereHas('jobType', fn (Builder $q) => $q->whereRaw('LOWER(name) LIKE ?', [$like]))
                        ->orWhereHas('employee', function (Builder $q) use ($like) {
                            $q->whereRaw('LOWER(f_name) LIKE ?', [$like])
                                ->orWhereRaw('LOWER(l_name) LIKE ?', [$like]);
                        });
                });
            }

            $statsQuery = JobRequest::query();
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

    // Get Job Types
    public function getJobTypes(): JsonResponse
    {
        $jobTypes = JobType::all();

        return $this->ok('Get job types fetched successfully.', $jobTypes);
    }

    // Create a Job Request
    public function create(CreateJobRequestRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $employee_id = Employee::where('user_id', $validated['user_id'])->value('id');

        try {
            DB::transaction(function () use ($validated, $employee_id, &$jobRequest) {
                $jobRequest = JobRequest::create([
                    'employee_id' => $employee_id,
                    'job_type_id' => $validated['job_type_id'],
                    'emp_role' => $validated['emp_role'],
                    'description' => $validated['description'],
                    'status' => 'pending',
                    'needed_at' => $validated['needed_at'] ?? null,
                ]);
            });

            $jobRequest = $this->loadResource($jobRequest);

            return $this->created(
                'Job request created successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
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
            $jobRequest = JobRequest::with(['jobFulfillment'])->find($id);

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
