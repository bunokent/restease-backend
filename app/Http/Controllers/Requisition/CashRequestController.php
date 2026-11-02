<?php

namespace App\Http\Controllers\Requisition;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Requisition\ApproveCashRequestRequest;
use App\Http\Requests\Requisition\CompleteCashRequestRequest;
use App\Http\Requests\Requisition\RejectCashRequestRequest;
use App\Http\Requests\Requisition\ReturnCashRequestRequest;
use App\Models\CashRequestUpdate;
use App\Models\Employee;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Shared behaviour for the cash disbursement and cash reimbursement requests.
 *
 * Both resources follow the same workflow:
 *     pending -> awaiting_disbursement|awaiting_payment -> form_generated
 *             -> awaiting_signed_form -> completed
 *
 * The reviewer may reject a pending request (with a reason) or return it to the
 * owner for correction. The admin is responsible for the whole release flow:
 * recording the actual release details generates the downloadable PDF form,
 * which the employee signs before the admin marks the transaction complete.
 */
abstract class CashRequestController extends ApiController
{
    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    /**
     * The resource used to shape responses, or null to return the models
     * as-is.
     *
     * @return class-string|null
     */
    abstract protected function resourceClass(): ?string;

    abstract protected function numberColumn(): string;

    abstract protected function numberPrefix(): string;

    /** Status reached when funds are actually released ("disbursed" | "paid"). */
    abstract protected function releaseStatus(): string;

    /** Status between approval and the release details ("awaiting_disbursement" | "awaiting_payment"). */
    abstract protected function awaitingStatus(): string;

    /** Columns matched against the free-text `search` query parameter. */
    abstract protected function searchableColumns(): array;

    /**
     * The request fields tracked in the history trail, keyed by column.
     *
     * Each entry describes how the value is presented in the trail:
     *   label  – human label shown in the timeline
     *   format – text | money | date | payment_method
     */
    abstract protected function historyFields(): array;

    /**
     * Roles allowed to process (review / release / complete) this request type.
     * Cash advances are also processed by HR personnel.
     *
     * @return array<int, string>
     */
    protected function reviewerRoles(): array
    {
        return [RoleName::Admin->value];
    }

    /** Every status a request may hold, used for filtering and stats. */
    protected function statuses(): array
    {
        return [
            'pending',
            'approved',
            $this->awaitingStatus(),
            'form_generated',
            'awaiting_signed_form',
            'completed',
            $this->releaseStatus(),
            'returned',
            'rejected',
            'cancelled',
        ];
    }

    /** Statuses that represent an already-approved, not-yet-released request. */
    protected function releasableStatuses(): array
    {
        return ['approved', $this->awaitingStatus(), 'form_generated', 'awaiting_signed_form'];
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    protected function baseQuery(): Builder
    {
        return $this->modelClass()::query()->with([
            'employee',
            'reviewedBy',
            'formGeneratedBy',
            'completedBy',
            'updates',
            'updates.editedBy',
        ]);
    }

    protected function currentEmployee(): ?Employee
    {
        return Auth::user()?->employee;
    }

    protected function isReviewer(): bool
    {
        return in_array(Auth::user()?->active_role, $this->reviewerRoles(), true);
    }

    protected function generateNumber(): string
    {
        $model = $this->modelClass();
        $column = $this->numberColumn();

        do {
            $number = $this->numberPrefix().'-'.Str::upper(Str::random(8));
        } while ($model::where($column, $number)->exists());

        return $number;
    }

    /**
     * Restrict a query to what the authenticated user may see.
     */
    protected function scopeVisible(Builder $query, Employee $employee): Builder
    {
        if (! $this->isReviewer()) {
            $query->where('employee_id', $employee->id);
        }

        return $query;
    }

    /**
     * Store an uploaded document on the public disk.
     *
     * @return array{0: ?string, 1: ?string} [path, url]
     */
    protected function storeDocument(Request $request, string $field, string $folder): array
    {
        if (! $request->hasFile($field)) {
            return [null, null];
        }

        $path = $request->file($field)->store($folder, 'public');

        return [$path, Storage::disk('public')->url($path)];
    }

    /**
     * Replace / remove / keep an already-stored document.
     *
     * @return array{0: ?string, 1: ?string} [path, url]
     */
    protected function resolveDocumentUpdate(
        Request $request,
        string $field,
        string $removeFlag,
        string $folder,
        Model $model,
        string $pathColumn,
        string $urlColumn
    ): array {
        // 1) A new file was uploaded.
        if ($request->hasFile($field)) {
            if ($model->{$pathColumn}) {
                Storage::disk('public')->delete($model->{$pathColumn});
            }

            return $this->storeDocument($request, $field, $folder);
        }

        // 2) Explicit removal requested.
        if ($request->boolean($removeFlag)) {
            if ($model->{$pathColumn}) {
                Storage::disk('public')->delete($model->{$pathColumn});
            }

            return [null, null];
        }

        // 3) No change — keep the existing document.
        return [$model->{$pathColumn}, $model->{$urlColumn}];
    }

    protected function loadResource(Model $model): Model
    {
        return $model->load([
            'employee',
            'reviewedBy',
            'formGeneratedBy',
            'completedBy',
            'updates',
            'updates.editedBy',
        ]);
    }

    /**
     * Shape a single model for the response — the model itself when the
     * controller opts out of a resource.
     */
    protected function present(Model $model): mixed
    {
        $resourceClass = $this->resourceClass();

        return $resourceClass === null ? $model : new $resourceClass($model);
    }

    /**
     * Shape a collection of models for the response.
     *
     * @param  Collection<int, Model>  $models
     */
    protected function presentCollection(Collection $models): mixed
    {
        $resourceClass = $this->resourceClass();

        return $resourceClass === null
            ? $models->values()
            : $resourceClass::collection($models);
    }

    // ------------------------------------------------------------------
    // History trail
    // ------------------------------------------------------------------

    /**
     * Append an entry to the request's history trail.
     *
     * @param  array<int, array{field: string, label: string, from: ?string, to: ?string}>  $changes
     */
    protected function recordHistory(
        Model $request,
        string $action,
        ?Employee $actor = null,
        array $changes = [],
        ?string $note = null
    ): void {
        CashRequestUpdate::create([
            'requestable_type' => $request->getMorphClass(),
            'requestable_id' => $request->getKey(),
            'edited_by' => $actor?->id,
            'action' => $action,
            'status' => $request->status,
            'changes' => $changes,
            'note' => $note,
        ]);
    }

    /**
     * Compare the stored request with the incoming values and build the list
     * of changes for the history trail. Only the fields listed in
     * historyFields() are tracked.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, array{field: string, label: string, from: ?string, to: ?string}>
     */
    protected function historyChanges(Model $request, array $values): array
    {
        $changes = [];

        foreach ($this->historyFields() as $field => $definition) {
            $from = $this->formatHistoryValue($request->getAttribute($field), $definition);
            $to = $this->formatHistoryValue(
                array_key_exists($field, $values) ? $values[$field] : $request->getAttribute($field),
                $definition
            );

            if ($from === $to) {
                continue;
            }

            $changes[] = [
                'field' => $field,
                'label' => $definition['label'],
                'from' => $from,
                'to' => $to,
            ];
        }

        return $changes;
    }

    /**
     * Build the entry for a freshly created request — every tracked field is
     * listed with its initial value.
     *
     * @return array<int, array{field: string, label: string, from: ?string, to: ?string}>
     */
    protected function historySnapshot(Model $request): array
    {
        $changes = [];

        foreach ($this->historyFields() as $field => $definition) {
            $to = $this->formatHistoryValue($request->getAttribute($field), $definition);

            if ($to === null) {
                continue;
            }

            $changes[] = [
                'field' => $field,
                'label' => $definition['label'],
                'from' => null,
                'to' => $to,
            ];
        }

        return $changes;
    }

    /**
     * Render a raw column value the way it reads in the trail.
     *
     * @param  array{label: string, format?: string}  $definition
     */
    protected function formatHistoryValue(mixed $value, array $definition): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match ($definition['format'] ?? 'text') {
            'money' => '₱'.number_format((float) $value, 2),
            'date' => $this->formatHistoryDate($value),
            'payment_method' => $this->paymentMethodLabel((string) $value),
            default => (string) $value,
        };
    }

    protected function formatHistoryDate(mixed $value): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format('M j, Y');
        }

        try {
            return Carbon::parse((string) $value)->format('M j, Y');
        } catch (Throwable) {
            return (string) $value;
        }
    }

    protected function paymentMethodLabel(string $value): string
    {
        return match ($value) {
            'cash' => 'Cash',
            'cheque' => 'Cheque',
            'bank_transfer' => 'Bank Transfer',
            'online' => 'Online Payment',
            default => $value,
        };
    }

    // ------------------------------------------------------------------
    // Shared endpoints
    // ------------------------------------------------------------------

    public function index(Request $request): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));
        $scope = (string) $request->query('scope', $this->isReviewer() ? 'all' : 'mine');

        $validStatuses = ['all', ...$this->statuses()];
        if (! in_array($status, $validStatuses, true)) {
            $status = 'all';
        }

        // Non-reviewers may only ever see their own requests.
        $requestedAll = $this->isReviewer() && $scope === 'all';

        $applyFilters = function (Builder $query) use ($employee, $status, $search, $requestedAll) {
            if (! $requestedAll) {
                $query->where('employee_id', $employee->id);
            }

            if ($status !== 'all') {
                // The terminal status is `completed` in the new workflow, but
                // legacy rows may still be stored as `disbursed` / `paid`.
                if (in_array($status, ['completed', $this->releaseStatus()], true)) {
                    $query->whereIn('status', ['completed', $this->releaseStatus()]);
                } elseif (in_array($status, ['approved', $this->awaitingStatus()], true)) {
                    // Legacy rows may still sit on `approved` instead of the
                    // newer `awaiting_*` status — show them together.
                    $query->whereIn('status', ['approved', $this->awaitingStatus()]);
                } elseif (in_array($status, ['pending', 'returned'], true)) {
                    // Both are writable by the requester (edit / resubmit), so
                    // the admin and employee filters surface them together.
                    $query->whereIn('status', ['pending', 'returned']);
                } else {
                    $query->where('status', $status);
                }
            }

            if ($search !== '') {
                $like = strtolower($search).'%';
                $query->where(function (Builder $sub) use ($like) {
                    foreach ($this->searchableColumns() as $column) {
                        $sub->orWhereRaw("LOWER({$column}) LIKE ?", [$like]);
                    }
                });
            }
        };

        $results = $this->baseQuery();
        $applyFilters($results);
        $results->latest();

        // Stats are computed over the visible scope, ignoring the status filter.
        $statsQuery = $this->modelClass()::query();
        if (! $requestedAll) {
            $statsQuery->where('employee_id', $employee->id);
        }

        $statusColumn = 'status';
        $stats = [
            'total' => (clone $statsQuery)->count(),
            // `pending` and `returned` are both editable by the requester.
            'pending' => (clone $statsQuery)->whereIn($statusColumn, ['pending', 'returned'])->count(),
            'approved' => (clone $statsQuery)->where($statusColumn, 'approved')->count(),
            $this->awaitingStatus() => (clone $statsQuery)->whereIn($statusColumn, ['approved', $this->awaitingStatus()])->count(),
            'form_generated' => (clone $statsQuery)->where($statusColumn, 'form_generated')->count(),
            'awaiting_signed_form' => (clone $statsQuery)->where($statusColumn, 'awaiting_signed_form')->count(),
            // `completed` is the terminal status of the new workflow; legacy rows
            // may still hold the old `disbursed` / `paid` values, so count both.
            'completed' => (clone $statsQuery)->whereIn($statusColumn, ['completed', $this->releaseStatus()])->count(),
            $this->releaseStatus() => (clone $statsQuery)->whereIn($statusColumn, ['completed', $this->releaseStatus()])->count(),
            'returned' => (clone $statsQuery)->where($statusColumn, 'returned')->count(),
            'rejected' => (clone $statsQuery)->where($statusColumn, 'rejected')->count(),
            'cancelled' => (clone $statsQuery)->where($statusColumn, 'cancelled')->count(),
        ];

        $resourceClass = $this->resourceClass();

        // The admin processing queue is paginated; the employee's own list is not.
        if ($requestedAll) {
            $perPage = max(1, min((int) $request->query('per_page', 10), 100));

            $paginator = $results->paginate($perPage);

            if ($resourceClass !== null) {
                $paginator->through(
                    fn (Model $model) => (new $resourceClass($model))->resolve()
                );
            }

            $paginator->setPath($request->url());

            return $this->ok('Cash requests retrieved successfully.', [
                ...$paginator->toArray(),
                'requests' => $paginator->items(),
                'stats' => $stats,
            ]);
        }

        return $this->ok(
            'Cash requests retrieved successfully.',
            [
                'requests' => $this->presentCollection($results->get()),
                'stats' => $stats,
            ]
        );
    }

    public function show(string $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $model = $this->modelClass()::find($id);

        if (! $model) {
            return $this->notFound('Request not found.');
        }

        $model = $this->loadResource($model);

        if ($model->employee_id !== $employee->id && ! $this->isReviewer()) {
            return $this->forbidden('You are not allowed to view this request.');
        }

        return $this->ok(
            'Cash request retrieved successfully.',
            $this->present($model)
        );
    }

    public function cancel(string $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $model = $this->modelClass()::find($id);

        if (! $model) {
            return $this->notFound('Request not found.');
        }

        if ($model->employee_id !== $employee->id) {
            return $this->forbidden('Only the requester can cancel this request.');
        }

        if (! in_array($model->status, ['pending', 'returned'], true)) {
            return $this->badRequest('Only pending or returned requests can be cancelled.');
        }

        try {
            DB::transaction(function () use ($model, $employee) {
                $model->update(['status' => 'cancelled']);

                $this->recordHistory($model, 'cancelled', $employee);
            });

            $model = $this->loadResource($model->refresh());

            return $this->ok('Request cancelled successfully.', $this->present($model));
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    public function approve(ApproveCashRequestRequest $request, string $id): JsonResponse
    {
        $model = $this->modelClass()::find($id);

        if (! $model) {
            return $this->notFound('Request not found.');
        }

        if ($model->status !== 'pending') {
            return $this->badRequest('Only pending requests can be approved.');
        }

        try {
            $data = $request->validated();

            DB::transaction(function () use ($model, $data) {
                $model->update([
                    'status' => $this->awaitingStatus(),
                    'reviewed_by' => $this->currentEmployee()?->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => null,
                    'return_reason' => null,
                    'returned_at' => null,
                    'remarks' => $data['remarks'] ?? $model->remarks,
                ]);

                $this->recordHistory($model, 'approved', $this->currentEmployee());
            });

            $model = $this->loadResource($model->refresh());

            return $this->ok('Request approved successfully.', $this->present($model));
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    public function reject(RejectCashRequestRequest $request, string $id): JsonResponse
    {
        $model = $this->modelClass()::find($id);

        if (! $model) {
            return $this->notFound('Request not found.');
        }

        if ($model->status !== 'pending') {
            return $this->badRequest('Only pending requests can be rejected.');
        }

        try {
            $data = $request->validated();

            DB::transaction(function () use ($model, $data) {
                $model->update([
                    'status' => 'rejected',
                    'reviewed_by' => $this->currentEmployee()?->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => $data['rejection_reason'],
                ]);

                $this->recordHistory($model, 'rejected', $this->currentEmployee(), note: $data['rejection_reason']);
            });

            $model = $this->loadResource($model->refresh());

            return $this->ok('Request rejected successfully.', $this->present($model));
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Admin: return an approved / under-review request to the employee for
     * correction. The employee edits it and resubmits.
     */
    public function returnForCorrection(ReturnCashRequestRequest $request, string $id): JsonResponse
    {
        $model = $this->modelClass()::find($id);

        if (! $model) {
            return $this->notFound('Request not found.');
        }

        if (! in_array($model->status, ['pending', 'approved', $this->awaitingStatus()], true)) {
            return $this->badRequest('Only pending or approved requests can be returned for correction.');
        }

        try {
            $data = $request->validated();

            DB::transaction(function () use ($model, $data) {
                $model->update([
                    'status' => 'returned',
                    'reviewed_by' => $this->currentEmployee()?->id,
                    'reviewed_at' => now(),
                    'return_reason' => $data['return_reason'],
                    'returned_at' => now(),
                ]);

                $this->recordHistory(
                    $model,
                    'returned',
                    $this->currentEmployee(),
                    note: $data['return_reason']
                );
            });

            $model = $this->loadResource($model->refresh());

            return $this->ok('Request returned for correction.', $this->present($model));
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Owner: resubmit a returned request after applying the corrections.
     */
    public function resubmit(string $id): JsonResponse
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            return $this->forbidden('No employee record is associated with your account.');
        }

        $model = $this->modelClass()::find($id);

        if (! $model) {
            return $this->notFound('Request not found.');
        }

        if ($model->employee_id !== $employee->id) {
            return $this->forbidden('Only the requester can resubmit this request.');
        }

        if ($model->status !== 'returned') {
            return $this->badRequest('Only returned requests can be resubmitted.');
        }

        try {
            DB::transaction(function () use ($model, $employee) {
                $model->update([
                    'status' => 'pending',
                    'return_reason' => null,
                    'returned_at' => null,
                    'reviewed_by' => null,
                    'reviewed_at' => null,
                ]);

                $this->recordHistory($model, 'resubmitted', $employee);
            });

            $model = $this->loadResource($model->refresh());

            return $this->ok('Request resubmitted successfully.', $this->present($model));
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Admin: mark the generated form as handed to the employee and awaiting
     * their signature.
     */
    public function awaitSignature(string $id): JsonResponse
    {
        $model = $this->modelClass()::find($id);

        if (! $model) {
            return $this->notFound('Request not found.');
        }

        if ($model->status !== 'form_generated') {
            return $this->badRequest('Only requests with a generated form can await a signature.');
        }

        try {
            DB::transaction(function () use ($model) {
                $model->update([
                    'status' => 'awaiting_signed_form',
                    'awaiting_signature_at' => now(),
                ]);

                $this->recordHistory($model, 'awaiting_signature', $this->currentEmployee());
            });

            $model = $this->loadResource($model->refresh());

            return $this->ok('Form marked as awaiting signature.', $this->present($model));
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Admin: complete the transaction after the signed form is returned.
     * This is the terminal transition — the admin is responsible for it.
     */
    public function complete(CompleteCashRequestRequest $request, string $id): JsonResponse
    {
        $model = $this->modelClass()::find($id);

        if (! $model) {
            return $this->notFound('Request not found.');
        }

        if (! in_array($model->status, ['form_generated', 'awaiting_signed_form'], true)) {
            return $this->badRequest('Only requests with a generated form can be completed.');
        }

        try {
            $data = $request->validated();

            DB::transaction(function () use ($model, $data) {
                $model->update([
                    'status' => 'completed',
                    'signed_at' => $data['signed_at'] ?? now(),
                    'completed_at' => now(),
                    'completed_by' => $this->currentEmployee()?->id,
                ]);

                $this->recordHistory($model, 'completed', $this->currentEmployee());

                // Make the released funds spendable (disbursements only).
                $this->markFundsReleased($model);
            });

            $model = $this->loadResource($model->refresh());

            return $this->ok(
                'Transaction marked as completed.',
                $this->present($model)
            );
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Hook run when a request is completed. Request types that track a
     * spendable balance (cash disbursements) override this to make the released
     * funds available; the others do nothing.
     */
    protected function markFundsReleased(Model $model): void
    {
        //
    }

    /**
     * Guard the release-details transition: the request must be approved and
     * must not yet be completed / cancelled / rejected.
     */
    protected function findReleasable(string $id, mixed &$error): ?Model
    {
        $model = $this->modelClass()::find($id);

        if (! $model) {
            $error = $this->notFound('Request not found.');

            return null;
        }

        if (in_array($model->status, ['completed', $this->releaseStatus()], true)) {
            $error = $this->badRequest('This request has already been completed.');

            return null;
        }

        if (! in_array($model->status, $this->releasableStatuses(), true)) {
            $error = $this->badRequest('Only approved requests can be released.');

            return null;
        }

        return $model;
    }

    /** Owner or reviewer: load a request for the PDF form download. */
    protected function findDownloadable(string $id, mixed &$error): ?Model
    {
        $employee = $this->currentEmployee();

        if (! $employee) {
            $error = $this->forbidden('No employee record is associated with your account.');

            return null;
        }

        $model = $this->modelClass()::query()
            ->with(['employee', 'reviewedBy', 'formGeneratedBy', 'completedBy'])
            ->find($id);

        if (! $model) {
            $error = $this->notFound('Request not found.');

            return null;
        }

        if ($model->employee_id !== $employee->id && ! $this->isReviewer()) {
            $error = $this->forbidden('You are not allowed to download this form.');

            return null;
        }

        if (! $model->form_generated_at) {
            $error = $this->badRequest('The form has not been generated yet.');

            return null;
        }

        return $model;
    }
}
