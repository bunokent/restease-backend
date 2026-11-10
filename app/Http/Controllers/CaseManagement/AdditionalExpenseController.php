<?php

namespace App\Http\Controllers\CaseManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\CaseManagement\CreateAdditionalExpenseRequest;
use App\Http\Requests\CaseManagement\UpdateAdditionalExpenseRequest;
use App\Http\Resources\AdditionalExpenseResource;
use App\Models\AdditionalExpense;
use App\Models\FuneralCase;
use Illuminate\Http\JsonResponse;
use Throwable;

/**
 * Extra charges raised on a funeral case and their paid/unpaid status.
 *
 * The expense always belongs to a case; updating or removing one is scoped
 * to its case so an id from another case cannot be touched.
 */
class AdditionalExpenseController extends ApiController
{
    /**
     * Additional expenses recorded for a case, oldest first.
     */
    public function index(FuneralCase $funeralCase): JsonResponse
    {
        $expenses = $funeralCase->additionalExpenses()
            ->orderBy('created_at')
            ->get();

        return $this->ok('Additional expenses retrieved successfully.', [
            'additional_expenses' => AdditionalExpenseResource::collection($expenses),
        ]);
    }

    /**
     * Record a new expense against a case. It starts as "unpaid" unless the
     * caller explicitly records it as already settled.
     */
    public function store(
        CreateAdditionalExpenseRequest $request,
        FuneralCase $funeralCase,
    ): JsonResponse {
        $data = $request->validated();
        $status = $data['status'] ?? 'unpaid';
        $data['type'] = $data['type'] ?? 'other';

        try {
            $expense = $funeralCase->additionalExpenses()->create([
                ...$data,
                'status' => $status,
                'paid_at' => $status === 'paid' ? now() : null,
            ]);

            return $this->created('Additional expense recorded successfully.', [
                'additional_expense' => new AdditionalExpenseResource($expense),
            ]);
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to record additional expense: '.$e->getMessage());
        }
    }

    /**
     * Update an expense. Setting the status stamps (or clears) `paid_at` so
     * the two never drift apart.
     */
    public function update(
        UpdateAdditionalExpenseRequest $request,
        FuneralCase $funeralCase,
        AdditionalExpense $additionalExpense,
    ): JsonResponse {
        $data = $request->validated();

        if (array_key_exists('status', $data)) {
            $data['paid_at'] = $data['status'] === 'paid'
                ? ($additionalExpense->paid_at ?? now())
                : null;
        }

        try {
            $additionalExpense->update($data);

            return $this->ok('Additional expense updated successfully.', [
                'additional_expense' => new AdditionalExpenseResource($additionalExpense->refresh()),
            ]);
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to update additional expense: '.$e->getMessage());
        }
    }

    /**
     * Remove a recorded expense.
     */
    public function destroy(
        FuneralCase $funeralCase,
        AdditionalExpense $additionalExpense,
    ): JsonResponse {
        try {
            $additionalExpense->delete();

            return $this->ok('Additional expense deleted successfully.');
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to delete additional expense: '.$e->getMessage());
        }
    }
}
