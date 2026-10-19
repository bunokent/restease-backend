<?php

namespace App\Http\Controllers\Requisition;

use App\Http\Requests\Requisition\CreateCashReimbursementRequest;
use App\Http\Requests\Requisition\ReleaseCashReimbursementRequest;
use App\Http\Requests\Requisition\UpdateCashReimbursementRequest;
use App\Http\Resources\CashReimbursementRequestResource;
use App\Models\CashReimbursementRequest;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CashReimbursementRequestController extends CashRequestController
{
    protected function modelClass(): string
    {
        return CashReimbursementRequest::class;
    }

    protected function resourceClass(): string
    {
        return CashReimbursementRequestResource::class;
    }

    protected function numberColumn(): string
    {
        return 'reimbursement_number';
    }

    protected function numberPrefix(): string
    {
        return 'CRR';
    }

    protected function releaseStatus(): string
    {
        return 'paid';
    }

    protected function awaitingStatus(): string
    {
        return 'awaiting_payment';
    }

    protected function searchableColumns(): array
    {
        return ['reimbursement_number', 'expense_category', 'expense_description'];
    }

    public function store(CreateCashReimbursementRequest $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $data = $request->validated();

        try {
            [$receiptPath, $receiptUrl] = $this->storeDocument($request, 'receipt', 'cash_reimbursement_receipts');

            $reimbursement = DB::transaction(function () use ($data, $employee, $receiptPath, $receiptUrl) {
                return CashReimbursementRequest::create([
                    'reimbursement_number' => $this->generateNumber(),
                    'employee_id' => $employee->id,
                    'expense_date' => $data['expense_date'],
                    'expense_category' => $data['expense_category'],
                    'expense_description' => $data['expense_description'],
                    'business_justification' => $data['business_justification'],
                    'reimbursement_amount' => $data['reimbursement_amount'],
                    'payment_method' => $data['payment_method'],
                    'receipt_path' => $receiptPath,
                    'receipt_url' => $receiptUrl,
                    'status' => 'pending',
                    'remarks' => $data['remarks'] ?? null,
                ]);
            });

            $reimbursement = $this->loadResource($reimbursement);

            return $this->created(
                'Cash reimbursement request created successfully.',
                new CashReimbursementRequestResource($reimbursement)
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    public function update(UpdateCashReimbursementRequest $request, string $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $reimbursement = CashReimbursementRequest::find($id);

        if (! $reimbursement) {
            return $this->notFound('Request not found.');
        }

        if ($reimbursement->employee_id !== $employee->id) {
            return $this->forbidden('Only the requester can update this request.');
        }

        if (! in_array($reimbursement->status, ['pending', 'returned'], true)) {
            return $this->badRequest('Only pending or returned requests can be updated.');
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($request, $reimbursement, $data) {
                [$receiptPath, $receiptUrl] = $this->resolveDocumentUpdate(
                    $request,
                    'receipt',
                    'remove_receipt',
                    'cash_reimbursement_receipts',
                    $reimbursement,
                    'receipt_path',
                    'receipt_url'
                );

                $reimbursement->update([
                    'expense_date' => $data['expense_date'] ?? $reimbursement->expense_date,
                    'expense_category' => $data['expense_category'] ?? $reimbursement->expense_category,
                    'expense_description' => $data['expense_description'] ?? $reimbursement->expense_description,
                    'business_justification' => $data['business_justification'] ?? $reimbursement->business_justification,
                    'reimbursement_amount' => $data['reimbursement_amount'] ?? $reimbursement->reimbursement_amount,
                    'payment_method' => $data['payment_method'] ?? $reimbursement->payment_method,
                    'receipt_path' => $receiptPath,
                    'receipt_url' => $receiptUrl,
                    'remarks' => $data['remarks'] ?? $reimbursement->remarks,
                ]);
            });

            $reimbursement = $this->loadResource($reimbursement->refresh());

            return $this->ok(
                'Cash reimbursement request updated successfully.',
                new CashReimbursementRequestResource($reimbursement)
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    public function release(ReleaseCashReimbursementRequest $request, string $id): JsonResponse
    {
        $error = null;
        $reimbursement = $this->findReleasable($id, $error);

        if (! $reimbursement) {
            return $error;
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($reimbursement, $data) {
                $reimbursement->update([
                    'status' => 'form_generated',
                    'actual_reimbursed_amount' => $data['actual_reimbursed_amount'],
                    'paid_at' => $data['paid_at'],
                    'actual_payment_method' => $data['actual_payment_method'],
                    'payment_reference_number' => $data['payment_reference_number'],
                    'form_generated_at' => now(),
                    'form_generated_by' => $this->currentEmployee()?->id,
                    'awaiting_signature_at' => null,
                    'signed_at' => null,
                    'remarks' => $data['remarks'] ?? $reimbursement->remarks,
                ]);
            });

            $reimbursement = $this->loadResource($reimbursement->refresh());

            return $this->ok(
                'Reimbursement details recorded. The reimbursement form is ready to download.',
                new CashReimbursementRequestResource($reimbursement)
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Owner or admin: download the generated reimbursement form as PDF.
     */
    public function downloadForm(string $id): Response
    {
        $error = null;
        $reimbursement = $this->findDownloadable($id, $error);

        if (! $reimbursement) {
            return $error;
        }

        $pdf = Pdf::loadView('pdfs.cash-reimbursement-form', [
            'reimbursement' => $reimbursement,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("{$reimbursement->reimbursement_number}.pdf");
    }
}
