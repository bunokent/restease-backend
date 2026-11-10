<?php

declare(strict_types=1);

namespace App\Http\Controllers\Requisition;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Requisition\CreateJobFulfillmentRequest;
use App\Http\Requests\Requisition\SubmitJobProofRequest;
use App\Http\Requests\Requisition\UpdateJobFulfillmentRequest;
use App\Http\Resources\JobFulfillmentProofResource;
use App\Http\Resources\JobFulfillmentResource;
use App\Models\Employee;
use App\Models\JobFulfillment;
use App\Models\JobFulfillmentProof;
use App\Models\JobRequest;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class JobFulfillmentController extends ApiController
{
    /** Relations always eager-loaded for the fulfillment payload. */
    private const RELATIONS = [
        'jobRequest',
        'jobRequest.employee',
        'providerEmployee',
        'createdBy',
        'costAdjustedBy',
        'proofs',
    ];

    private function loadResource(JobFulfillment $fulfillment): JobFulfillment
    {
        return $fulfillment->loadMissing(self::RELATIONS);
    }

    private function currentEmployee(): ?Employee
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user?->employee;
    }

    /**
     * Admin listing of every fulfillment record, newest first.
     */
    public function index(Request $request): JsonResponse
    {
        $query = JobFulfillment::query()->with(self::RELATIONS);

        if ($request->filled('status')) {
            $query->where('status', $request->query('status'));
        }

        if ($request->filled('search')) {
            $search = (string) $request->query('search');
            $query->where(function ($q) use ($search) {
                $q->where('fulfillment_number', 'like', "%{$search}%")
                    ->orWhere('service_provider', 'like', "%{$search}%")
                    ->orWhere('service_description', 'like', "%{$search}%");
            });
        }

        $fulfillments = $query->orderByDesc('created_at')
            ->paginate((int) $request->query('per_page', 10));

        return $this->ok('Job fulfillments fetched successfully', $fulfillments);
    }

    /**
     * Owner (the requesting employee) or admin can view a single record.
     */
    public function show(string $id): JsonResponse
    {
        $fulfillment = JobFulfillment::with(self::RELATIONS)->find($id);

        if (! $fulfillment) {
            return $this->notFound('Job fulfillment record not found');
        }

        if (! $this->canView($fulfillment)) {
            return $this->forbidden('You are not allowed to view this fulfillment record.');
        }

        return $this->ok('Job fulfillment record fetched successfully', JobFulfillmentResource::make($fulfillment));
    }

    /**
     * Admin: create the fulfillment record for an approved job request.
     * Prevents duplicate active records for the same job request.
     */
    public function store(CreateJobFulfillmentRequest $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        $data = $request->validated();
        $jobRequest = JobRequest::find($data['job_request_id']);

        if (! $jobRequest) {
            return $this->notFound('Job request not found');
        }

        if (! in_array($jobRequest->status, ['approved', 'in_progress'], true)) {
            return $this->badRequest('Fulfillment records can only be created for approved job requests.');
        }

        $hasActive = JobFulfillment::query()
            ->where('job_request_id', $jobRequest->id)
            ->whereIn('status', [JobFulfillment::STATUS_IN_PROGRESS, JobFulfillment::STATUS_PENDING_VERIFICATION])
            ->exists();

        if ($hasActive) {
            return $this->badRequest('There is already an active fulfillment record for this job request.');
        }

        try {
            $fulfillment = DB::transaction(function () use ($data, $jobRequest, $employee) {
                $fulfillment = new JobFulfillment;
                $fulfillment->fill($data);
                // One description: the fulfillment record shares the job
                // request's description instead of carrying its own.
                $fulfillment->service_description = $jobRequest->description;
                // Quantity is optional now — the admin records the final cost
                // directly, so default to a single unit when it's omitted.
                $fulfillment->quantity = $data['quantity'] ?? 1;
                // The agreed cost is the total cost — not a separate input,
                // so the two are always kept in sync.
                $fulfillment->estimated_cost = $data['total_cost'];
                $fulfillment->fulfillment_number = JobFulfillment::generateFulfillmentNumber();
                $fulfillment->applyProvider($data);
                $fulfillment->status = JobFulfillment::STATUS_IN_PROGRESS;
                $fulfillment->created_by = $employee?->id;
                $fulfillment->save();

                $jobRequest->update(['status' => 'in_progress']);

                return $fulfillment;
            });

            return $this->created(
                'Fulfillment record created successfully',
                JobFulfillmentResource::make($this->loadResource($fulfillment))
            );
        } catch (Throwable) {
            return $this->internalServerError('Failed to create the fulfillment record.');
        }
    }

    /**
     * Admin: edit the record, including the final cost. A reason is required
     * whenever the cost fields change.
     */
    public function update(UpdateJobFulfillmentRequest $request, string $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $fulfillment = JobFulfillment::find($id);

        if (! $fulfillment) {
            return $this->notFound('Job fulfillment record not found');
        }

        if ($fulfillment->status === JobFulfillment::STATUS_COMPLETED) {
            return $this->badRequest('Completed fulfillment records can no longer be edited.');
        }

        $data = $request->validated();

        $costChanged = $this->costChanged($fulfillment, $data);

        if ($costChanged) {
            $fulfillment->cost_adjustment_reason = $data['cost_adjustment_reason'] ?? null;
            $fulfillment->cost_adjusted_by = $employee?->id;
        }

        if (isset($data['provider_type'])) {
            $fulfillment->applyProvider($data);
            unset($data['provider_employee_id'], $data['service_provider'], $data['provider_contact'], $data['provider_type']);
        }

        $fulfillment->fill($data)->save();

        // The agreed cost is the total cost — keep them in sync so the two
        // can never diverge.
        if ($fulfillment->estimated_cost != $fulfillment->total_cost) {
            $fulfillment->estimated_cost = $fulfillment->total_cost;
            $fulfillment->save();
        }

        return $this->ok(
            'Fulfillment record updated successfully',
            JobFulfillmentResource::make($this->loadResource($fulfillment))
        );
    }

    /**
     * Employee: upload completion proof against a fulfillment record and move
     * the job request to pending_verification.
     *
     * The same endpoint is reused when the employee adds more proof after the
     * admin returns the submission for correction.
     */
    public function submitProof(SubmitJobProofRequest $request, string $id): JsonResponse
    {
        $employee = $this->currentEmployee();
        $fulfillment = JobFulfillment::with('jobRequest')->find($id);

        if (! $fulfillment) {
            return $this->notFound('Job fulfillment record not found');
        }

        $jobRequest = $fulfillment->jobRequest;

        if (! $jobRequest) {
            return $this->notFound('Job request not found');
        }

        if ($jobRequest->employee_id !== $employee?->id) {
            return $this->forbidden('You are not the responsible employee for this job request.');
        }

        if (! in_array($jobRequest->status, ['in_progress', 'pending_verification'], true)) {
            return $this->badRequest('This job request is not open for proof submission.');
        }

        $data = $request->validated();

        try {
            $fulfillment = DB::transaction(function () use ($fulfillment, $jobRequest, $request, $data, $employee) {
                foreach ($request->file('proofs', []) as $file) {
                    $path = $file->store('job-fulfillment-proofs', 'public');

                    JobFulfillmentProof::create([
                        'job_fulfillment_id' => $fulfillment->id,
                        'file_path' => $path,
                        'file_url' => Storage::disk('public')->url($path),
                        'original_name' => $file->getClientOriginalName(),
                        'uploaded_by' => $employee?->id,
                    ]);
                }

                $jobRequest->update([
                    'status' => 'pending_verification',
                    'submitted_at' => now(),
                    'submission_remarks' => $data['submission_remarks'] ?? $jobRequest->submission_remarks,
                    'correction_reason' => null,
                ]);

                $fulfillment->update(['status' => JobFulfillment::STATUS_PENDING_VERIFICATION]);

                return $this->loadResource($fulfillment->refresh());
            });

            return $this->ok('Completion proof submitted successfully', JobFulfillmentResource::make($fulfillment));
        } catch (Throwable) {
            return $this->internalServerError('Failed to submit the completion proof.');
        }
    }

    /**
     * Owner or admin: remove a single uploaded proof.
     */
    public function destroyProof(string $proofId): JsonResponse
    {
        $proof = JobFulfillmentProof::with('fulfillment')->find($proofId);

        if (! $proof) {
            return $this->notFound('Proof not found');
        }

        if (! $this->canView($proof->fulfillment)) {
            return $this->forbidden('You are not allowed to manage these proofs.');
        }

        Storage::disk('public')->delete($proof->file_path);
        $proof->delete();

        return $this->ok('Proof removed successfully', JobFulfillmentProofResource::collection([]));
    }

    /**
     * Owner or admin: download the fulfillment record as a PDF.
     */
    public function downloadPdf(string $id): Response
    {
        $fulfillment = JobFulfillment::with([
            'jobRequest.employee',
            'jobRequest.reviewedBy',
            'jobRequest.verifiedBy',
            'providerEmployee',
            'createdBy',
            'costAdjustedBy',
        ])->find($id);

        abort_unless($fulfillment, 404, 'Job fulfillment record not found');
        abort_unless($this->canView($fulfillment), 403, 'You are not allowed to download this record.');

        $pdf = Pdf::loadView('pdfs.job-fulfillment', [
            'fulfillment' => $fulfillment,
            'jobRequest' => $fulfillment->jobRequest,
        ])->setPaper('a4', 'portrait');

        return $pdf->download(($fulfillment->fulfillment_number ?? 'fulfillment').'.'.now()->format('Y-m-d').'.pdf');
    }

    private function canView(JobFulfillment $fulfillment): bool
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return false;
        }

        return $fulfillment->jobRequest?->employee_id === $employee->id || $this->isAdmin();
    }

    private function isAdmin(): bool
    {
        return Auth::user()?->active_role === RoleName::Admin->value;
    }

    private function costChanged(JobFulfillment $fulfillment, array $data): bool
    {
        foreach (['total_cost', 'unit_price'] as $field) {
            if (isset($data[$field]) && (float) $data[$field] !== (float) $fulfillment->{$field}) {
                return true;
            }
        }

        if (isset($data['quantity']) && (int) $data['quantity'] !== (int) $fulfillment->quantity) {
            return true;
        }

        return false;
    }
}
