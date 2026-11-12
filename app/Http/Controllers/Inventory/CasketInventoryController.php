<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\UpdateCasketStock;
use App\Actions\UpdateStock;
use App\Actions\ValidateQuantity;
use App\Enums\CasketInventoryLogType;
use App\Enums\ItemInventoryLogType;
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
        $kind = $request->query('kind', 'all');
        $sort = $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = Casket::with(['casketInventoryLogs', 'itemDetail']);

        if (! empty(trim($search))) {
            $query->whereRaw('LOWER(caskets.type) LIKE ?', [strtolower(trim($search)).'%']);
        }

        // Purchased vs manufactured filter (manufactured = is_purchasable false).
        if ($kind === 'purchasable') {
            $query->where('is_purchasable', true);
        } elseif ($kind === 'manufactured') {
            $query->where('is_purchasable', false);
        }

        // Sortable columns (type / stock); the default is type ascending.
        match ($sort) {
            'type' => $query->orderBy('type', $dir),
            'stock' => $query->orderBy('stock', $dir),
            default => $query->orderBy('type'),
        };

        $caskets = $query->paginate(8);

        $activeRole = Auth::user()->employee->user->active_role;
        $role = $activeRole == RoleName::PropertyCustodian->value ? 'pc' : 'admin';
        $caskets->setPath(config('app.frontend_url').'/'.$role.'/inventory/caskets');

        // Out of stock: caskets whose stock has hit zero.
        $out = Casket::where('stock', 0)->count();

        // Manufactured caskets (is_purchasable = false) are low when stock
        // falls at or below their manufacturing point.
        $manufacturedLow = Casket::where('is_purchasable', false)
            ->whereColumn('stock', '<=', 'mfg_point')
            ->count();

        // Purchased caskets (is_purchasable = true) are low when the stock of
        // their linked item falls at or below that item's reorder point.
        $purchasedLow = Casket::where('is_purchasable', true)
            ->whereHas('itemDetail', function ($query) {
                $query->whereColumn('stock', '<=', 'rop');
            })
            ->count();

        $low = $manufacturedLow + $purchasedLow;

        $healthy = Casket::where('is_purchasable', false)
            ->whereColumn('stock', '>', 'mfg_point')
            ->count()
            + Casket::where('is_purchasable', true)
                ->whereHas('itemDetail', function ($query) {
                    $query->whereColumn('stock', '>', 'rop');
                })
                ->count();

        // Only purchased caskets (is_purchasable = true) can be restocked
        // through a purchase order; manufactured caskets have no supplier.
        // Filtering is_purchasable directly keeps this query cheap.
        $restockable = Casket::where('is_purchasable', true)
            ->whereHas('itemDetail', function ($query) {
                $query->whereColumn('stock', '<=', 'rop');
            })
            ->count();

        return $this->ok('Caskets fetched successfully.', [
            ...$caskets->toArray(),
            'stats' => [
                'low' => $low,
                'out' => $out,
                'healthy' => $healthy,
                'restockable' => $restockable,
            ],
        ]);
    }

    /**
     * Out-of-stock caskets (stock has hit zero) — drives the sidebar badge.
     */
    public function countOutOfStock(): JsonResponse
    {
        $count = Casket::where('stock', '<=', 0)->count();

        return $this->ok('Out-of-stock caskets fetched successfully.', $count);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $casket = Casket::with('itemDetail')->findOrFail($id);

        $logsQuery = $casket->casketInventoryLogs()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with(['delivery', 'returnSlip', 'manufacturedCasket']);

        if ($request->filled('month') && $request->query('month') !== 'all') {
            $monthVal = $request->query('month');
            $monthMap = [
                'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
                'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
                'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
            ];
            $monthNum = $monthMap[strtolower(trim($monthVal))] ?? (is_numeric($monthVal) ? (int) $monthVal : null);
            if ($monthNum) {
                $logsQuery->whereMonth('created_at', $monthNum);
            }
        }
        if ($request->filled('year') && $request->query('year') !== 'all') {
            $logsQuery->whereYear('created_at', $request->query('year'));
        }

        $logs = $logsQuery->paginate(8);

        $casket->setRelation('casketInventoryLogs', $logs);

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

                // A purchased casket and its linked item are the same stock;
                // adjusting the casket must move the item detail as well.
                if ($casket->itemDetail) {
                    app(UpdateStock::class)->execute(
                        itemDetail: $casket->itemDetail,
                        stockChange: (float) $data['quantity_change'],
                        logType: ItemInventoryLogType::Adjustment->value,
                        casketLogType: CasketInventoryLogType::Adjustment,
                        note: $data['note'],
                    );
                } else {
                    app(UpdateCasketStock::class)->execute(
                        casket: $casket,
                        stockChange: $data['quantity_change'],
                        logType: CasketInventoryLogType::Adjustment,
                        note: $data['note'],
                    );
                }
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
            $builder->orderByDesc('created_at')->with('manufacturedCasket');
        }]);

        return $this->ok('Casket inventory updated successfully.', $casket);
    }
}
