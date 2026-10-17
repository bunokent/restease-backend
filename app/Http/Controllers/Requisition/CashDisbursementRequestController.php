<?php

namespace App\Http\Controllers\Requisition;

use App\Http\Requests\Requisition\CreateCashDisbursementRequest;
use App\Http\Requests\Requisition\ReleaseCashDisbursementRequest;
use App\Http\Requests\Requisition\UpdateCashDisbursementRequest;
use App\Http\Resources\CashDisbursementRequestResource;
use App\Models\CashDisbursementRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class CashDisbursementRequestController extends CashRequestController
{
    protected function modelClass(): string
    {
        return CashDisbursementRequest::class;
    }

    protected function resourceClass(): string
    {
        return CashDisbursementRequestResource::class;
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

    protected function searchableColumns(): array
    {
        return ['request_number', 'purpose', 'expense_category'];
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
                return CashDisbursementRequest::create([
                    'request_number' => $this->generateNumber(),
                    'employee_id' => $employee->id,
                    'purpose' => $data['purpose'],
                    'expense_category' => $data['expense_category'],
                    'requested_amount' => $data['requested_amount'],
                    'required_disbursement_date' => $data['required_disbursement_date'],
                    'payment_method' => $data['payment_method'],
                    'supporting_document_path' => $documentPath,
                    'supporting_document_url' => $documentUrl,
                    'status' => 'pending',
                    'remarks' => $data['remarks'] ?? null,
                ]);
            });

            $disbursement = $this->loadResource($disbursement);

            return $this->created(
                'Cash disbursement request created successfully.',
                new CashDisbursementRequestResource($disbursement)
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

        if ($disbursement->status !== 'pending') {
            return $this->badRequest('Only pending requests can be updated.');
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($request, $disbursement, $data) {
                [$documentPath, $documentUrl] = $this->resolveDocumentUpdate(
                    $request,
                    'supporting_document',
                    'remove_supporting_document',
                    'cash_disbursement_documents',
                    $disbursement,
                    'supporting_document_path',
                    'supporting_document_url'
                );

                $disbursement->update([
                    'purpose' => $data['purpose'] ?? $disbursement->purpose,
                    'expense_category' => $data['expense_category'] ?? $disbursement->expense_category,
                    'requested_amount' => $data['requested_amount'] ?? $disbursement->requested_amount,
                    'required_disbursement_date' => $data['required_disbursement_date'] ?? $disbursement->required_disbursement_date,
                    'payment_method' => $data['payment_method'] ?? $disbursement->payment_method,
                    'supporting_document_path' => $documentPath,
                    'supporting_document_url' => $documentUrl,
                    'remarks' => $data['remarks'] ?? $disbursement->remarks,
                ]);
            });

            $disbursement = $this->loadResource($disbursement->refresh());

            return $this->ok(
                'Cash disbursement request updated successfully.',
                new CashDisbursementRequestResource($disbursement)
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
                    'status' => $this->releaseStatus(),
                    'actual_disbursed_amount' => $data['actual_disbursed_amount'],
                    'disbursed_at' => $data['disbursed_at'],
                    'actual_payment_method' => $data['actual_payment_method'],
                    'reference_number' => $data['reference_number'],
                    'remarks' => $data['remarks'] ?? $disbursement->remarks,
                ]);
            });

            $disbursement = $this->loadResource($disbursement->refresh());

            return $this->ok(
                'Cash disbursement marked as disbursed successfully.',
                new CashDisbursementRequestResource($disbursement)
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }
}
