<?php

namespace App\Http\Controllers\CaseManagement;

use App\Actions\UpdateStock;
use App\Actions\ValidateQuantity;
use App\Enums\ItemInventoryLogType;
use App\Enums\ItemType;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\CaseManagement\DispatchEquipmentRequest;
use App\Http\Requests\CaseManagement\ReturnEquipmentRequest;
use App\Http\Resources\FuneralCaseEquipmentDispatchResource;
use App\Models\Employee;
use App\Models\FuneralCase;
use App\Models\FuneralCaseEquipmentDispatch;
use App\Models\FuneralCaseEquipmentReturn;
use App\Models\ItemDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reusable ("Fixed") equipment lent to a funeral case.
 *
 * Stock itself is never touched here directly — every movement goes through
 * the existing UpdateStock action so the inventory page and the stock history
 * stay the single source of truth.
 *
 * One running row is kept per case + item, so repeated dispatches simply add
 * to its quantity while every movement is still individually written to the
 * stock history.
 */
class FuneralCaseEquipmentController extends ApiController
{
    /**
     * Dispatches recorded for a case, with their return/condition progress.
     */
    public function index(FuneralCase $funeralCase): JsonResponse
    {
        return $this->ok('Equipment fetched successfully.', $this->payload($funeralCase));
    }

    /**
     * The case's dispatched equipment, ready for the detail view.
     *
     * @return array<int, mixed>
     */
    private function payload(FuneralCase $funeralCase): array
    {
        $dispatches = $funeralCase->equipmentDispatches()
            ->with(['itemDetail.item', 'dispatcher', 'returns.returnedBy'])
            ->orderByDesc('dispatched_at')
            ->get();

        return [
            'dispatches' => FuneralCaseEquipmentDispatchResource::collection($dispatches)->resolve(),
        ];
    }

    /**
     * Fixed item details that can be dispatched (with live stock).
     *
     * Ranked by how often they are actually dispatched so the most common
     * rentals surface first in the picker.
     */
    public function fixedItems(): JsonResponse
    {
        $dispatchCounts = FuneralCaseEquipmentDispatch::query()
            ->selectRaw('item_detail_id, COUNT(*) as dispatch_count')
            ->groupBy('item_detail_id')
            ->pluck('dispatch_count', 'item_detail_id');

        $items = ItemDetail::with('item')
            ->whereHas('item', function ($query) {
                $query->where('type', ItemType::Standard->value)
                    ->where('is_wake_item', 'true');
            })
            ->get()
            ->map(fn (ItemDetail $detail) => [
                'id' => $detail->id,
                'name' => $detail->item?->name,
                'description' => $detail->description,
                'item_number' => $detail->item_number,
                'unit' => $detail->item?->unit,
                'stock' => (float) $detail->stock,
                'dispatch_count' => (int) ($dispatchCounts[$detail->id] ?? 0),
            ])
            ->sortBy([
                ['dispatch_count', 'desc'],
                ['name', 'asc'],
            ])
            ->values();

        return $this->ok('Fixed items fetched successfully.', $items);
    }

    /**
     * Record one or more equipment dispatches against a case.
     *
     * Dispatching the same item again is allowed and simply grows the running
     * quantity. A repeated submit (same `client_request_id`) is ignored.
     */
    public function dispatch(DispatchEquipmentRequest $request, FuneralCase $funeralCase): JsonResponse
    {
        $data = $request->validated();
        $employeeId = Employee::where('user_id', Auth::id())->value('id');
        $clientRequestId = $data['client_request_id'] ?? null;

        try {
            DB::transaction(function () use ($data, $funeralCase, $employeeId, $clientRequestId) {
                foreach ($data['items'] as $index => $line) {
                    // Lock the row so two concurrent dispatches cannot both
                    // pass the stock check.
                    $itemDetail = ItemDetail::with('item')
                        ->whereKey($line['item_detail_id'])
                        ->lockForUpdate()
                        ->first();

                    if (! $itemDetail) {
                        throw new CustomValidationException(
                            "items.{$index}.item_detail_id",
                            'Item does not exist.'
                        );
                    }

                    if ($itemDetail->item?->type !== ItemType::Standard->value) {
                        throw new CustomValidationException(
                            "items.{$index}.item_detail_id",
                            'Only reusable equipment (Fixed items) can be dispatched.'
                        );
                    }

                    $quantity = (float) $line['quantity'];

                    app(ValidateQuantity::class)->execute(
                        unit: $itemDetail->item?->unit,
                        quantity: $quantity,
                        field: "items.{$index}.quantity",
                        verb: 'dispatched',
                    );

                    $dispatch = FuneralCaseEquipmentDispatch::query()
                        ->where('funeral_case_id', $funeralCase->id)
                        ->where('item_detail_id', $itemDetail->id)
                        ->lockForUpdate()
                        ->first();

                    // Idempotency: an identical re-submit was already applied.
                    if (
                        $dispatch
                        && $clientRequestId !== null
                        && $dispatch->client_request_id === $clientRequestId
                    ) {
                        continue;
                    }

                    if ((float) $itemDetail->stock < $quantity) {
                        throw new CustomValidationException(
                            "items.{$index}.quantity",
                            "Insufficient stock for {$itemDetail->description}. Available: ".(float) $itemDetail->stock.'.'
                        );
                    }

                    if ($dispatch) {
                        // Repeated dispatch of the same item to the same case.
                        $dispatch->quantity = (float) $dispatch->quantity + $quantity;
                        $dispatch->dispatched_by = $employeeId;
                        $dispatch->dispatched_at = now();

                        // Never wipe a stored request id with a later blank one.
                        if ($clientRequestId !== null) {
                            $dispatch->client_request_id = $clientRequestId;
                        }

                        $dispatch->status = $this->resolveStatus($dispatch);

                        if ($dispatch->status !== FuneralCaseEquipmentDispatch::STATUS_RETURNED) {
                            $dispatch->returned_at = null;
                        }

                        $dispatch->save();
                    } else {
                        FuneralCaseEquipmentDispatch::create([
                            'funeral_case_id' => $funeralCase->id,
                            'item_detail_id' => $itemDetail->id,
                            'quantity' => $quantity,
                            'status' => FuneralCaseEquipmentDispatch::STATUS_DISPATCHED,
                            'dispatched_by' => $employeeId,
                            'dispatched_at' => now(),
                            'client_request_id' => $clientRequestId,
                        ]);
                    }

                    app(UpdateStock::class)->execute(
                        itemDetail: $itemDetail,
                        stockChange: -$quantity,
                        logType: ItemInventoryLogType::Dispatch->value,
                        funeralCase: $funeralCase,
                        note: "Dispatched to {$funeralCase->case_number}",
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
            return $this->internalServerError('Failed to dispatch equipment: '.$throwable->getMessage());
        }

        return $this->ok('Equipment dispatched successfully.', $this->payload($funeralCase));
    }

    /**
     * Status derived from how much of the dispatched quantity is accounted for
     * (good returns + damaged + lost).
     */
    private function resolveStatus(FuneralCaseEquipmentDispatch $dispatch): string
    {
        $accounted = (float) $dispatch->quantity_returned
            + (float) $dispatch->quantity_damaged
            + (float) $dispatch->quantity_lost;

        if ($accounted <= 0) {
            return FuneralCaseEquipmentDispatch::STATUS_DISPATCHED;
        }

        if ($accounted + 1e-9 >= (float) $dispatch->quantity) {
            return FuneralCaseEquipmentDispatch::STATUS_RETURNED;
        }

        return FuneralCaseEquipmentDispatch::STATUS_PARTIALLY_RETURNED;
    }

    /**
     * Record a (possibly partial) return, split into good / damaged / lost.
     *
     * Only the good-condition units are added back to stock; damaged and lost
     * units are written off and stay out of inventory, but are kept on record
     * so the admin can see what happened.
     */
    public function returnEquipment(ReturnEquipmentRequest $request, FuneralCase $funeralCase): JsonResponse
    {
        $data = $request->validated();
        $employeeId = Employee::where('user_id', Auth::id())->value('id');

        try {
            DB::transaction(function () use ($data, $funeralCase, $employeeId) {
                foreach ($data['returns'] as $index => $line) {
                    $dispatch = FuneralCaseEquipmentDispatch::with('itemDetail.item')
                        ->whereKey($line['dispatch_id'])
                        ->where('funeral_case_id', $funeralCase->id)
                        ->lockForUpdate()
                        ->first();

                    if (! $dispatch) {
                        throw new CustomValidationException(
                            "returns.{$index}.dispatch_id",
                            'This equipment is not dispatched to this case.'
                        );
                    }

                    $good = (float) ($line['quantity'] ?? 0);
                    $damaged = (float) ($line['quantity_damaged'] ?? 0);
                    $lost = (float) ($line['quantity_lost'] ?? 0);
                    $accounted = $good + $damaged + $lost;

                    if ($accounted <= 0) {
                        throw new CustomValidationException(
                            "returns.{$index}.quantity",
                            'Enter a quantity that was returned, damaged, or lost.'
                        );
                    }

                    $outstanding = (float) $dispatch->outstanding_quantity;

                    if ($outstanding <= 0) {
                        throw new CustomValidationException(
                            "returns.{$index}.quantity",
                            'This equipment has already been fully accounted for.'
                        );
                    }

                    if ($accounted > $outstanding + 1e-9) {
                        throw new CustomValidationException(
                            "returns.{$index}.quantity",
                            "You cannot record more than the outstanding quantity ({$outstanding})."
                        );
                    }

                    foreach (['quantity' => $good, 'quantity_damaged' => $damaged, 'quantity_lost' => $lost] as $field => $value) {
                        if ($value <= 0) {
                            continue;
                        }

                        app(ValidateQuantity::class)->execute(
                            unit: $dispatch->itemDetail?->item?->unit,
                            quantity: $value,
                            field: "returns.{$index}.{$field}",
                            verb: 'recorded',
                        );
                    }

                    FuneralCaseEquipmentReturn::create([
                        'dispatch_id' => $dispatch->id,
                        'quantity' => $good,
                        'quantity_damaged' => $damaged,
                        'quantity_lost' => $lost,
                        'notes' => $line['notes'] ?? null,
                        'returned_by' => $employeeId,
                        'returned_at' => now(),
                    ]);

                    $dispatch->quantity_returned = (float) $dispatch->quantity_returned + $good;
                    $dispatch->quantity_damaged = (float) $dispatch->quantity_damaged + $damaged;
                    $dispatch->quantity_lost = (float) $dispatch->quantity_lost + $lost;
                    $dispatch->status = $this->resolveStatus($dispatch);
                    $dispatch->returned_at = now();
                    $dispatch->save();

                    // Only good-condition units go back into stock.
                    if ($good > 0) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $dispatch->itemDetail,
                            stockChange: $good,
                            logType: ItemInventoryLogType::DispatchReturn->value,
                            funeralCase: $funeralCase,
                            note: "Equipment returned for {$funeralCase->case_number}",
                        );
                    }
                }
            });
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            return $this->internalServerError('Failed to record return: '.$throwable->getMessage());
        }

        return $this->ok('Return recorded successfully.', $this->payload($funeralCase));
    }

    /**
     * Report of every damaged / lost unit recorded on returns.
     */
    public function damageLoss(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $query = FuneralCaseEquipmentReturn::query()
            ->with(['dispatch.funeralCase', 'dispatch.itemDetail.item', 'returnedBy'])
            ->where(function ($q) {
                $q->where('quantity_damaged', '>', 0)
                    ->orWhere('quantity_lost', '>', 0);
            });

        if ($search !== '') {
            $term = '%'.strtolower($search).'%';

            $query->where(function ($q) use ($term) {
                $q->whereHas('dispatch.funeralCase', fn ($case) => $case->whereRaw('LOWER(case_number) LIKE ?', [$term]))
                    ->orWhereHas('dispatch.itemDetail', function ($detail) use ($term) {
                        $detail->whereRaw('LOWER(description) LIKE ?', [$term])
                            ->orWhereHas('item', fn ($item) => $item->whereRaw('LOWER(name) LIKE ?', [$term]));
                    });
            });
        }

        $returns = $query->orderByDesc('returned_at')->paginate(10);

        $summary = (clone $query)
            ->withoutEagerLoads()
            ->reorder()
            ->selectRaw('COALESCE(SUM(quantity_damaged), 0) as damaged, COALESCE(SUM(quantity_lost), 0) as lost')
            ->first();

        $paginator = $returns->toArray();
        $paginator['data'] = $returns->getCollection()
            ->map(function (FuneralCaseEquipmentReturn $return) {
                $dispatch = $return->dispatch;
                $detail = $dispatch?->itemDetail;

                return [
                    'id' => $return->id,
                    'funeral_case_id' => $dispatch?->funeral_case_id,
                    'case_number' => $dispatch?->funeralCase?->case_number,
                    'item_name' => $detail?->item?->name,
                    'description' => $detail?->description,
                    'item_number' => $detail?->item_number,
                    'unit' => $detail?->item?->unit,
                    'quantity_damaged' => (float) $return->quantity_damaged,
                    'quantity_lost' => (float) $return->quantity_lost,
                    'notes' => $return->notes,
                    'reported_by' => $return->returnedBy
                        ? trim($return->returnedBy->f_name.' '.$return->returnedBy->l_name)
                        : null,
                    'returned_at' => $return->returned_at,
                ];
            })
            ->values()
            ->all();

        $paginator['totals'] = [
            'damaged' => (float) ($summary->damaged ?? 0),
            'lost' => (float) ($summary->lost ?? 0),
        ];

        return $this->ok('Damage and loss report fetched successfully.', $paginator);
    }
}
