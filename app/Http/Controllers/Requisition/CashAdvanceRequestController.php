<?php

namespace App\Http\Controllers\Requisition;

use App\Enums\RoleName;
use App\Http\Requests\Requisition\CreateCashAdvanceRequest;
use App\Http\Requests\Requisition\ReleaseCashAdvanceRequest;
use App\Http\Requests\Requisition\UpdateCashAdvanceRequest;
use App\Http\Resources\CashAdvanceRequestResource;
use App\Models\CashAdvanceRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Cash advance requests.
 *
 * An employee may request a cash advance before spending, while a
 * reimbursement covers money already spent. The approval, return, release,
 * signature and completion steps are shared with the other cash requests.
 *
 * Processed by the admin and HR personnel.
 */
class CashAdvanceRequestController extends CashRequestController
{
    protected function modelClass(): string
    {
        return CashAdvanceRequest::class;
    }

    protected function resourceClass(): string
    {
        return CashAdvanceRequestResource::class;
    }

    protected function numberColumn(): string
    {
        return 'advance_number';
    }

    protected function numberPrefix(): string
    {
        return 'CAR';
    }

    protected function releaseStatus(): string
    {
        return 'released';
    }

    protected function awaitingStatus(): string
    {
        return 'awaiting_release';
    }

    /** Cash advances are processed by the admin and HR personnel. */
    protected function reviewerRoles(): array
    {
        return [RoleName::Admin->value, RoleName::HRPersonnel->value];
    }

    protected function searchableColumns(): array
    {
        return ['advance_number'];
    }

    /**
     * The request fields tracked in the history trail.
     *
     * Cash advances intentionally omit purpose, category and supporting
     * documents — those are confidential for this request type.
     */
    protected function historyFields(): array
    {
        return [
            'advance_amount' => ['label' => 'Advance amount', 'format' => 'money'],
            'required_date' => ['label' => 'Required date', 'format' => 'date'],
            'payment_method' => ['label' => 'Payment method', 'format' => 'payment_method'],
            'remarks' => ['label' => 'Remarks', 'format' => 'text'],
        ];
    }

    public function store(CreateCashAdvanceRequest $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $data = $request->validated();

        try {
            $advance = DB::transaction(function () use ($data, $employee) {
                $advance = CashAdvanceRequest::create([
                    'advance_number' => $this->generateNumber(),
                    'employee_id' => $employee->id,
                    'advance_amount' => $data['advance_amount'],
                    'required_date' => $data['required_date'],
                    'payment_method' => $data['payment_method'],
                    'status' => 'pending',
                    'remarks' => $data['remarks'] ?? null,
                ]);

                // Opening entry of the history trail.
                $this->recordHistory(
                    $advance,
                    'created',
                    $employee,
                    $this->historySnapshot($advance)
                );

                return $advance;
            });

            $advance = $this->loadResource($advance);

            return $this->created(
                'Cash advance request created successfully.',
                new CashAdvanceRequestResource($advance)
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    public function update(UpdateCashAdvanceRequest $request, string $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $advance = CashAdvanceRequest::find($id);

        if (! $advance) {
            return $this->notFound('Request not found.');
        }

        if ($advance->employee_id !== $employee->id) {
            return $this->forbidden('Only the requester can update this request.');
        }

        if (! in_array($advance->status, ['pending', 'returned'], true)) {
            return $this->badRequest('Only pending or returned requests can be updated.');
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($advance, $data, $employee) {
                $values = [
                    'advance_amount' => $data['advance_amount'] ?? $advance->advance_amount,
                    'required_date' => $data['required_date'] ?? $advance->required_date,
                    'payment_method' => $data['payment_method'] ?? $advance->payment_method,
                    'remarks' => $data['remarks'] ?? $advance->remarks,
                ];

                // What the requester changed — recorded before the write.
                $changes = $this->historyChanges($advance, $values);

                $advance->update($values);

                $this->recordHistory($advance, 'updated', $employee, $changes);
            });

            $advance = $this->loadResource($advance->refresh());

            return $this->ok(
                'Cash advance request updated successfully.',
                new CashAdvanceRequestResource($advance)
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    public function release(ReleaseCashAdvanceRequest $request, string $id): JsonResponse
    {
        $error = null;
        $advance = $this->findReleasable($id, $error);

        if (! $advance) {
            return $error;
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($advance, $data) {
                $advance->update([
                    'status' => 'completed',
                    'payment_status' => 'ongoing',
                    'actual_released_amount' => $data['actual_released_amount'],
                    'released_at' => $data['released_at'],
                    'actual_payment_method' => $data['actual_payment_method'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'form_generated_at' => now(),
                    'form_generated_by' => $this->currentEmployee()?->id,
                    'completed_at' => now(),
                    'completed_by' => $this->currentEmployee()?->id,
                    'remarks' => $data['remarks'] ?? $advance->remarks,
                ]);

                $this->recordHistory($advance, 'released', $this->currentEmployee());
            });

            $advance = $this->loadResource($advance->refresh());

            return $this->ok(
                'Cash advance released successfully. The advance form is ready to download.',
                new CashAdvanceRequestResource($advance)
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Owner, admin or HR: download the generated cash advance form as PDF.
     */
    public function downloadForm(string $id): Response
    {
        $error = null;
        $advance = $this->findDownloadable($id, $error);

        if (! $advance) {
            return $error;
        }

        $pdf = Pdf::loadView('pdfs.cash-advance-form', [
            'advance' => $advance,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("{$advance->advance_number}.pdf");
    }
}
