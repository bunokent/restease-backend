<?php

namespace App\Http\Controllers\Requisition;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Requisition\ApproveCashRequestRequest;
use App\Http\Requests\Requisition\RejectCashRequestRequest;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Shared behaviour for the cash disbursement and cash reimbursement requests.
 *
 * Both resources follow the same workflow:
 *     pending -> approved | rejected -> released (disbursed / paid)
 * and additionally allow the owner to cancel a still-pending request.
 * Approval is intentionally kept separate from the actual fund release.
 */
abstract class CashRequestController extends ApiController
{
    /** @return class-string<Model> */
    abstract protected function modelClass(): string;

    /** @return class-string */
    abstract protected function resourceClass(): string;

    abstract protected function numberColumn(): string;

    abstract protected function numberPrefix(): string;

    /** Status reached when funds are actually released ("disbursed" | "paid"). */
    abstract protected function releaseStatus(): string;

    /** Columns matched against the free-text `search` query parameter. */
    abstract protected function searchableColumns(): array;

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    protected function baseQuery(): Builder
    {
        return $this->modelClass()::query()->with(['employee', 'reviewedBy']);
    }

    protected function currentEmployee(): ?Employee
    {
        return Auth::user()?->employee;
    }

    protected function isReviewer(): bool
    {
        return Auth::user()?->active_role === RoleName::Admin->value;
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
        return $model->load(['employee', 'reviewedBy']);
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

        $validStatuses = ['all', 'pending', 'approved', 'rejected', $this->releaseStatus(), 'cancelled'];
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
                $query->where('status', $status);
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
            'pending' => (clone $statsQuery)->where($statusColumn, 'pending')->count(),
            'approved' => (clone $statsQuery)->where($statusColumn, 'approved')->count(),
            'rejected' => (clone $statsQuery)->where($statusColumn, 'rejected')->count(),
            $this->releaseStatus() => (clone $statsQuery)->where($statusColumn, $this->releaseStatus())->count(),
            'cancelled' => (clone $statsQuery)->where($statusColumn, 'cancelled')->count(),
        ];

        $resourceClass = $this->resourceClass();

        // The admin processing queue is paginated; the employee's own list is not.
        if ($requestedAll) {
            $perPage = max(1, min((int) $request->query('per_page', 10), 100));

            $paginator = $results->paginate($perPage)->through(
                fn (Model $model) => (new $resourceClass($model))->resolve()
            );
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
                'requests' => $resourceClass::collection($results->get()),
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

        $resourceClass = $this->resourceClass();

        return $this->ok(
            'Cash request retrieved successfully.',
            new $resourceClass($model)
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

        if ($model->status !== 'pending') {
            return $this->badRequest('Only pending requests can be cancelled.');
        }

        try {
            DB::transaction(function () use ($model) {
                $model->update(['status' => 'cancelled']);
            });

            $model = $this->loadResource($model->refresh());

            $resourceClass = $this->resourceClass();

            return $this->ok('Request cancelled successfully.', new $resourceClass($model));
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
                    'status' => 'approved',
                    'reviewed_by' => $this->currentEmployee()?->id,
                    'reviewed_at' => now(),
                    'rejection_reason' => null,
                    'remarks' => $data['remarks'] ?? $model->remarks,
                ]);
            });

            $model = $this->loadResource($model->refresh());

            $resourceClass = $this->resourceClass();

            return $this->ok('Request approved successfully.', new $resourceClass($model));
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
            });

            $model = $this->loadResource($model->refresh());

            $resourceClass = $this->resourceClass();

            return $this->ok('Request rejected successfully.', new $resourceClass($model));
        } catch (Throwable $e) {
            return $this->internalServerError($e->getMessage());
        }
    }

    /**
     * Guard the fund-release transition: only approved, never-released requests.
     */
    protected function findReleasable(string $id, mixed &$error): ?Model
    {
        $model = $this->modelClass()::find($id);

        if (! $model) {
            $error = $this->notFound('Request not found.');

            return null;
        }

        if ($model->status === $this->releaseStatus()) {
            $error = $this->badRequest('This request has already been released.');

            return null;
        }

        if ($model->status !== 'approved') {
            $error = $this->badRequest('Only approved requests can be released.');

            return null;
        }

        return $model;
    }
}
