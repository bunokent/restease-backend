<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\UpdateCasketStock;
use App\Actions\ValidateQuantity;
use App\Enums\CasketInventoryLogType;
use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Inventory\AdjustCasketInventoryLogRequest;
use App\Models\Casket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class CasketInventoryController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $search = $request->query('search', '');

        $query = Casket::with('casketInventoryLogs');

        if (! empty(trim($search))) {
            $query->whereRaw('LOWER(caskets.type) LIKE ?', [strtolower(trim($search)).'%']);
        }

        $caskets = $query->orderBy('type')->paginate(8);

        $activeRole = Auth::user()->employee->user->active_role;
        $role = $activeRole == RoleName::PropertyCustodian->value ? 'pc' : 'admin';
        $caskets->setPath(config('app.frontend_url').'/'.$role.'/inventory/caskets');

        $low = Casket::whereColumn('stock', '<=', 'rop')->count();
        $out = Casket::where('stock', '<=', 0)->count();
        $healthy = Casket::whereColumn('stock', '>', 'rop')->count();

        return $this->ok('Caskets fetched successfully.', [
            ...$caskets->toArray(),
            'stats' => [
                'low' => $low,
                'out' => $out,
                'healthy' => $healthy,
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $casket = Casket::with([
            'itemDetail',
            'casketInventoryLogs' => function ($builder) {
                $builder->orderByDesc('created_at')->orderByDesc('id');
            },
            'casketInventoryLogs.delivery',
            'casketInventoryLogs.returnSlip',
        ])->findOrFail($id);

        return $this->ok('Casket fetched successfully.', $casket);
    }

    public function adjust(AdjustCasketInventoryLogRequest $request): JsonResponse
    {
        $data = $request->validated();
        $casket = Casket::find($data['casket_id']);

        if (! $casket) {
            return $this->notFound('Casket not found.');
        }

        try {
            DB::transaction(function () use ($data, $casket) {
                // Caskets are counted in pieces — a fractional adjustment is invalid.
                app(ValidateQuantity::class)->execute(
                    unit: 'piece',
                    quantity: (float) $data['quantity_change'],
                    field: 'quantity_change',
                    verb: 'adjusted',
                );

                $newStock = $casket->stock + $data['quantity_change'];

                if ($newStock < 0) {
                    throw new CustomValidationException(
                        'quantity_change',
                        'The quantity change cannot reduce stock below zero.'
                    );
                }

                app(UpdateCasketStock::class)->execute(
                    casket: $casket,
                    stockChange: $data['quantity_change'],
                    logType: CasketInventoryLogType::Adjustment,
                    note: $data['note'],
                );
            });
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            report($throwable);

            return $this->internalServerError('Something went wrong. Please try again later.');
        }

        $casket->load(['casketInventoryLogs' => function ($builder) {
            $builder->orderByDesc('created_at');
        }]);

        return $this->ok('Casket inventory updated successfully.', $casket);
    }
}
