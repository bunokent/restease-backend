<?php

namespace App\Http\Controllers\Requisition;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Requisition\CreateJobRequestRequest;
use App\Http\Requests\Requisition\UpdateJobRequestRequest;
use App\Http\Resources\JobRequestResource;
use App\Models\Employee;
use App\Models\JobRequest;
use App\Models\JobType;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class JobRequestController extends ApiController
{
    /**
     * Display a listing of the resource.
     */
    public function index(string $id): JsonResponse
    {
        try {
            $employee_id = Employee::where('user_id', $id)->value('id');

            if (! $employee_id) {
                return $this->notFound('Employee not found for this user.');
            }

            $jobRequests = JobRequest::with(['employee', 'jobType'])
                ->where('employee_id', $employee_id)
                ->get(); // Use get() to get multiple records

            return $this->ok(
                'Job requests fetched successfully.',
                JobRequestResource::collection($jobRequests)
            );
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

    /**
     * Store a newly created resource in storage.
     */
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
                    'urgency' => $validated['urgency'] ?? null,
                ]);
            });

            $jobRequest->load(['employee', 'jobType']);

            return $this->created(
                'Job request created successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Update the specified resource in storage.
     */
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

            $jobRequest->load(['employee', 'jobType']);

            return $this->ok(
                'Job request updated successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    /**
     * Update the status of a job request.
     */
    public function cancel(string $id): JsonResponse
    {
        try {
            $jobRequest = JobRequest::find($id);

            if (! $jobRequest) {
                return $this->notFound('Job request not found.');
            }

            DB::transaction(function () use ($jobRequest) {
                $jobRequest->update(['status' => 'cancelled']);
            });

            $jobRequest->load(['employee', 'jobType']);

            return $this->ok(
                'Job request status cancelled successfully.',
                new JobRequestResource($jobRequest)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    public function getRequestsByStatus(string $status): JsonResponse
    {
        try {
            $jobRequests = JobRequest::with(['employee', 'jobType'])
                ->where('status', $status)
                ->latest()
                ->get();

            return $this->ok(
                'Job requests fetched successfully.',
                JobRequestResource::collection($jobRequests)
            );
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }
}
