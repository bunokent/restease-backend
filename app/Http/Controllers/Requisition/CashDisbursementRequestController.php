<?php

namespace App\Http\Controllers\Requisition;

use App\Http\Requests\Requisition\CreateCashDisbursementRequest;
use App\Http\Requests\Requisition\ReleaseCashDisbursementRequest;
use App\Http\Requests\Requisition\UpdateCashDisbursementRequest;
use App\Models\CashDisbursementRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CashDisbursementRequestController extends CashRequestController
{
    protected function modelClass(): string
    {
        return CashDisbursementRequest::class;
    }

    protected function resourceClass(): ?string
    {
        // The disbursement is returned as-is — no API resource.
        return null;
    }

    protected function numberColumn(): string
    {
        return 'request_number';
    }

    protected function numberPrefix(): string
    {
        return 'CDR';
    }

    protected function releaseStatus(): string
    {
        return 'disbursed';
    }

    protected function awaitingStatus(): string
    {
        return 'awaiting_disbursement';
    }

    protected function searchableColumns(): array
    {
        return ['request_number', 'purpose', 'expense_category'];
    }

    /**
     * The request fields tracked in the history trail.
     */
    protected function historyFields(): array
    {
        return [
            'purpose' => ['label' => 'Purpose', 'format' => 'text'],
            'expense_category' => ['label' => 'Category', 'format' => 'text'],
            'requested_amount' => ['label' => 'Amount requested', 'format' => 'money'],
            'required_disbursement_date' => ['label' => 'Required date', 'format' => 'date'],
            'payment_method' => ['label' => 'Payment method', 'format' => 'payment_method'],
            'remarks' => ['label' => 'Remarks', 'format' => 'text'],
        ];
    }

    /**
     * Disbursements may have been raised from a purchase order; carry that
     * link into every list/detail payload.
     */
    protected function baseQuery(): Builder
    {
        return parent::baseQuery()
            ->with('purchaseOrder')
            ->withSum(
                ['cashReturns as pending_returns_sum' => fn ($q) => $q->where('status', 'returned')],
                'amount'
            );
    }

    protected function loadResource(Model $model): Model
    {
        return parent::loadResource($model)
            ->load('purchaseOrder')
            ->loadSum(
                ['cashReturns as pending_returns_sum' => fn ($q) => $q->where('status', 'returned')],
                'amount'
            );
    }

    /**
     * A disbursement only becomes spendable once it is disbursed — the balance
     * is the amount actually released to the requester.
     */
    protected function markFundsReleased(Model $model): void
    {
        $model->update([
            'balance' => $model->actual_disbursed_amount ?? $model->requested_amount,
        ]);
    }

    public function store(CreateCashDisbursementRequest $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $data = $request->validated();

        try {
            [$documentPath, $documentUrl] = $this->storeDocument(
                $request,
                'supporting_document',
                'cash_disbursement_documents'
            );

            $disbursement = DB::transaction(function () use ($data, $employee, $documentPath, $documentUrl) {
                $disbursement = CashDisbursementRequest::create([
                    'request_number' => $this->generateNumber(),
                    'employee_id' => $employee->id,
                    'purpose' => $data['purpose'],
                    'expense_category' => $data['expense_category'],
                    'requested_amount' => $data['requested_amount'],
                    // No spendable balance until the funds are actually disbursed.
                    'balance' => 0,
                    'required_disbursement_date' => $data['required_disbursement_date'],
                    // Cash disbursements are always paid in cash.
                    'payment_method' => 'cash',
                    'supporting_document_path' => $documentPath,
                    'supporting_document_url' => $documentUrl,
                    'status' => 'pending',
                    'remarks' => $data['remarks'] ?? null,
                ]);

                // Opening entry of the history trail.
                $this->recordHistory(
                    $disbursement,
                    'created',
                    $employee,
                    $this->historySnapshot($disbursement)
                );

                return $disbursement;
            });

            $disbursement = $this->loadResource($disbursement);

            return $this->created(
                'Cash disbursement request created successfully.',
                $disbursement
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    public function update(UpdateCashDisbursementRequest $request, string $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $disbursement = CashDisbursementRequest::find($id);

        if (! $disbursement) {
            return $this->notFound('Request not found.');
        }

        if ($disbursement->employee_id !== $employee->id) {
            return $this->forbidden('Only the requester can update this request.');
        }

        if (! in_array($disbursement->status, ['pending', 'returned'], true)) {
            return $this->badRequest('Only pending or returned requests can be updated.');
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($request, $disbursement, $data, $employee) {
                [$documentPath, $documentUrl] = $this->resolveDocumentUpdate(
                    $request,
                    'supporting_document',
                    'remove_supporting_document',
                    'cash_disbursement_documents',
                    $disbursement,
                    'supporting_document_path',
                    'supporting_document_url'
                );

                $values = [
                    'purpose' => $data['purpose'] ?? $disbursement->purpose,
                    'expense_category' => $data['expense_category'] ?? $disbursement->expense_category,
                    'requested_amount' => $data['requested_amount'] ?? $disbursement->requested_amount,
                    'required_disbursement_date' => $data['required_disbursement_date'] ?? $disbursement->required_disbursement_date,
                    // Payment method is always cash and cannot be changed.
                    'remarks' => $data['remarks'] ?? $disbursement->remarks,
                ];

                // What the requester changed — recorded before the write.
                $changes = $this->historyChanges($disbursement, $values);

                $disbursement->update([
                    ...$values,
                    'supporting_document_path' => $documentPath,
                    'supporting_document_url' => $documentUrl,
                ]);

                if ($request->hasFile('supporting_document')) {
                    $changes[] = [
                        'field' => 'supporting_document_path',
                        'label' => 'Supporting document',
                        'from' => '—',
                        'to' => 'Replaced',
                    ];
                }

                $this->recordHistory($disbursement, 'updated', $employee, $changes);
            });

            $disbursement = $this->loadResource($disbursement->refresh());

            return $this->ok(
                'Cash disbursement request updated successfully.',
                $disbursement
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    public function release(ReleaseCashDisbursementRequest $request, string $id): JsonResponse
    {
        $error = null;
        $disbursement = $this->findReleasable($id, $error);

        if (! $disbursement) {
            return $error;
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($disbursement, $data) {
                $disbursement->update([
                    'status' => 'completed',
                    'actual_disbursed_amount' => $data['actual_disbursed_amount'],
                    'disbursed_at' => $data['disbursed_at'],
                    'form_generated_at' => now(),
                    'form_generated_by' => $this->currentEmployee()?->id,
                    'completed_at' => now(),
                    'completed_by' => $this->currentEmployee()?->id,
                    'remarks' => $data['remarks'] ?? $disbursement->remarks,
                ]);

                // The released funds become spendable straight away.
                $this->markFundsReleased($disbursement);

                $this->recordHistory($disbursement, 'released', $this->currentEmployee());
            });

            $disbursement = $this->loadResource($disbursement->refresh());

            return $this->ok(
                'Disbursement recorded successfully. The disbursement form is ready to download.',
                $disbursement
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Total amount actually disbursed across all completed disbursement requests.
     * Used by the admin dashboard financial distribution chart.
     */
    public function totalDisbursed(): JsonResponse
    {
        $total = CashDisbursementRequest::where('status', 'completed')
            ->sum('actual_disbursed_amount');

        return $this->ok(
            'Total disbursed amount fetched successfully.',
            ['total_amount' => (float) $total]
        );
    }

    /**
     * Owner or admin: download the generated cash disbursement form as PDF.
     */
    public function downloadForm(string $id): Response
    {
        $error = null;
        $disbursement = $this->findDownloadable($id, $error);

        if (! $disbursement) {
            return $error;
        }

        $pdf = Pdf::loadView('pdfs.cash-disbursement-form', [
            'disbursement' => $disbursement,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("{$disbursement->request_number}.pdf");
    }
}
