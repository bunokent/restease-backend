<?php

namespace App\Http\Controllers\CaseManagement;

use App\Actions\UpdateStock;
use App\Actions\ValidateQuantity;
use App\Enums\ItemInventoryLogType;
use App\Enums\ItemType;
use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\CaseManagement\DispatchEquipmentRequest;
use App\Http\Requests\CaseManagement\ReturnEquipmentRequest;
use App\Http\Requests\CaseManagement\ReviewEquipmentRequest;
use App\Http\Resources\FuneralCaseEquipmentDispatchResource;
use App\Models\Employee;
use App\Models\FuneralCase;
use App\Models\FuneralCaseEquipmentDispatch;
use App\Models\FuneralCaseEquipmentDispatchHistory;
use App\Models\FuneralCaseEquipmentReturn;
use App\Models\FuneralCaseEquipmentReturnHistory;
use App\Models\ItemDetail;
use App\Models\Notification;
use App\Models\User;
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
            // A pending row is a request for review, not stock in the field.
            // It lives in the custodian's queue until it is approved or changed.
            ->where('status', '!=', FuneralCaseEquipmentDispatch::STATUS_PENDING)
            ->with(['itemDetail.item', 'dispatcher', 'returns.returnedBy', 'returns.returnHistories.returnedBy', 'dispatchHistories.dispatcher'])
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
     * Eligible deliverers — active employees with the Driver or Rider role,
     * available to be picked as the dispatched_by / returned_by on equipment
     * dispatches and returns.
     */
    public function deliverers(): JsonResponse
    {
        try {
            $deliverers = Employee::query()
                ->whereHas('user.roles', function ($query) {
                    $query->where('name', RoleName::Driver->value)
                        ->orWhere('name', RoleName::Rider->value);
                })
                ->with('user')
                ->orderBy('f_name')
                ->get(['id', 'user_id', 'f_name', 'l_name', 'contact_number'])
                ->map(fn ($employee) => [
                    'id' => $employee->id,
                    'name' => trim($employee->f_name.' '.$employee->l_name),
                    'contact_number' => $employee->contact_number,
                    'role' => $employee->user?->active_role
                        ? strtolower($employee->user->active_role)
                        : null,
                ]);

            return $this->ok('Deliverers fetched successfully.', $deliverers);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch deliverers: '.$e->getMessage());
        }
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
        $clientRequestId = $data['client_request_id'] ?? null;

        try {
            // The custodian picks the driver/rider who physically delivers the items.
            $dispatchedBy = $this->resolveDeliverer($data['dispatched_by'], 'dispatched_by');

            DB::transaction(function () use ($data, $funeralCase, $dispatchedBy, $clientRequestId) {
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

                    // A pending row was auto-created from the predefined list.
                    // It must go through the custodian's review first — direct
                    // dispatch would skip that approval and the chosen deliverer.
                    if ($dispatch?->status === FuneralCaseEquipmentDispatch::STATUS_PENDING) {
                        throw new CustomValidationException(
                            "items.{$index}.item_detail_id",
                            'This item has a pending dispatch request that must be reviewed by the custodian first.'
                        );
                    }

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
                        $dispatch->dispatched_by = $dispatchedBy;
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

                        $this->recordDispatchHistory($dispatch, $quantity, $dispatchedBy, $clientRequestId);
                    } else {
                        $dispatch = FuneralCaseEquipmentDispatch::create([
                            'funeral_case_id' => $funeralCase->id,
                            'item_detail_id' => $itemDetail->id,
                            'quantity' => $quantity,
                            'status' => FuneralCaseEquipmentDispatch::STATUS_DISPATCHED,
                            'dispatched_by' => $dispatchedBy,
                            'dispatched_at' => now(),
                            'client_request_id' => $clientRequestId,
                        ]);

                        $this->recordDispatchHistory($dispatch, $quantity, $dispatchedBy, $clientRequestId);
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
     * Resolve and validate the employee who will physically deliver / return
     * the equipment — restricted to Driver or Rider roles.
     */
    private function resolveDeliverer(?string $employeeId, string $field): string
    {
        if (! $employeeId) {
            throw new CustomValidationException(
                $field,
                'Select a valid driver or rider to deliver the equipment.'
            );
        }

        $employee = Employee::query()
            ->whereKey($employeeId)
            ->whereHas('user.roles', function ($query) {
                $query->whereIn('name', [
                    RoleName::Driver->value,
                    RoleName::Rider->value,
                ]);
            })
            ->first();

        if (! $employee) {
            throw new CustomValidationException(
                $field,
                'Select a valid driver or rider to deliver the equipment.'
            );
        }

        return $employee->id;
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
     * Record one dispatch event in the history table — who delivered, when,
     * and how many — for every submit (including repeated dispatches).
     */
    private function recordDispatchHistory(
        FuneralCaseEquipmentDispatch $dispatch,
        float $quantity,
        string $dispatchedBy,
        ?string $clientRequestId
    ): void {
        FuneralCaseEquipmentDispatchHistory::create([
            'dispatch_id' => $dispatch->id,
            'funeral_case_id' => $dispatch->funeral_case_id,
            'item_detail_id' => $dispatch->item_detail_id,
            'quantity' => $quantity,
            'dispatched_by' => $dispatchedBy,
            'dispatched_at' => $dispatch->dispatched_at ?? now(),
            'client_request_id' => $clientRequestId,
        ]);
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

        try {
            DB::transaction(function () use ($data, $funeralCase) {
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

                    // Defaults to the dispatch's deliverer; custodian may pick a
                    // different driver/rider who physically brought the items back.
                    $returnedBy = $this->resolveDeliverer(
                        $line['returned_by'] ?? $dispatch->dispatched_by,
                        "returns.{$index}.returned_by",
                    );

                    $return = FuneralCaseEquipmentReturn::create([
                        'dispatch_id' => $dispatch->id,
                        'quantity' => $good,
                        'quantity_damaged' => $damaged,
                        'quantity_lost' => $lost,
                        'notes' => $line['notes'] ?? null,
                        'returned_by' => $returnedBy,
                        'recorded_by' => Auth::user()?->employee?->id,
                        'returned_at' => now(),
                    ]);

                    $this->recordReturnHistory($return, $dispatch, $returnedBy);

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

                    // Damaged/lost wake items become a case expense so the cost is
                    // visible in Case Details and can be tracked as unpaid/paid.
                    $damagedOrLost = $damaged + $lost;
                    if ($damagedOrLost > 0) {
                        $itemDetail = $dispatch->itemDetail;
                        $unitPrice = (float) ($itemDetail->supplierItems()->max('price') ?? 0);
                        $amount = round($damagedOrLost * $unitPrice, 2);
                        $itemName = $itemDetail->item?->name ?? $itemDetail->description ?? 'Wake Item';
                        $itemLabel = trim($itemName.(($itemDetail->item_number ?? null) ? " ({$itemDetail->item_number})" : ''));

                        $parts = [];
                        if ($damaged > 0) {
                            $parts[] = "Damaged: {$damaged}";
                        }
                        if ($lost > 0) {
                            $parts[] = "Lost: {$lost}";
                        }

                        $funeralCase->additionalExpenses()->create([
                            'name' => "Damaged/Lost Wake Item - {$itemLabel}",
                            'description' => implode(', ', $parts)
                                .". Quantity: {$damagedOrLost} x Unit Price: "
                                .number_format($unitPrice, 2)
                                .' = Total: '
                                .number_format($amount, 2)
                                .($line['notes'] ?? null ? ". Notes: {$line['notes']}" : ''),
                            'type' => 'other',
                            'amount' => $amount,
                            'status' => 'unpaid',
                            'paid_at' => null,
                        ]);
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
     * Record one return event in the history table — who returned, when, and
     * how many good / damaged / lost — for every return submit.
     */
    private function recordReturnHistory(
        FuneralCaseEquipmentReturn $return,
        FuneralCaseEquipmentDispatch $dispatch,
        string $returnedBy
    ): void {
        FuneralCaseEquipmentReturnHistory::create([
            'return_id' => $return->id,
            'funeral_case_id' => $dispatch->funeral_case_id,
            'dispatch_id' => $dispatch->id,
            'item_detail_id' => $dispatch->item_detail_id,
            'quantity' => (float) $return->quantity,
            'quantity_damaged' => (float) $return->quantity_damaged,
            'quantity_lost' => (float) $return->quantity_lost,
            'notes' => $return->notes,
            'returned_by' => $returnedBy,
            'returned_at' => $return->returned_at ?? now(),
        ]);
    }

    /**
     * Report of every damaged / lost unit recorded on returns.
     */
    public function damageLoss(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $query = FuneralCaseEquipmentReturn::query()
            ->with(['dispatch.funeralCase', 'dispatch.itemDetail.item', 'returnedBy', 'recordedBy'])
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
                    'reported_by' => $return->recordedBy
                        ? trim($return->recordedBy->f_name.' '.$return->recordedBy->l_name)
                        : null,
                    'returned_by' => $return->returnedBy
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

    /**
     * Admin dispatch-request overview: one row per funeral case with the
     * custodian's review outcome, aggregate dispatch status, change count,
     * damage/loss flag, reviewer and deliverer. Expanding a case reveals every
     * item request, with the custodian-adjusted quantities highlighted.
     */
    public function dispatchChanges(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));

        $query = FuneralCaseEquipmentDispatch::query()
            ->with([
                'funeralCase.deceasedProfile',
                'itemDetail.item',
                'reviewer',
                'dispatcher',
            ]);

        if ($search !== '') {
            $term = '%'.strtolower($search).'%';

            $query->where(function ($q) use ($term) {
                $q->whereHas('funeralCase', function ($case) use ($term) {
                    $case->whereRaw('LOWER(case_number) LIKE ?', [$term])
                        ->orWhereHas('deceasedProfile', fn ($deceased) => $deceased
                            ->whereRaw("LOWER(CONCAT(f_name, ' ', l_name)) LIKE ?", [$term]));
                })
                    ->orWhereHas('itemDetail', function ($detail) use ($term) {
                        $detail->whereRaw('LOWER(description) LIKE ?', [$term])
                            ->orWhereHas('item', fn ($item) => $item->whereRaw('LOWER(name) LIKE ?', [$term]));
                    })
                    ->orWhereHas('reviewer', function ($employee) use ($term) {
                        $employee->whereRaw("LOWER(CONCAT(f_name, ' ', l_name)) LIKE ?", [$term]);
                    })
                    ->orWhereHas('dispatcher', function ($employee) use ($term) {
                        $employee->whereRaw("LOWER(CONCAT(f_name, ' ', l_name)) LIKE ?", [$term]);
                    });
            });
        }

        $allDispatches = $query->orderByDesc('reviewed_at')->get();

        // Group by funeral case so each case is one record.
        $cases = $allDispatches->groupBy('funeral_case_id')->map(function ($caseDispatches, $caseId) {
            $case = $caseDispatches->first()?->funeralCase;
            $deceased = $case?->deceasedProfile;

            $changed = $caseDispatches->filter(fn ($dispatch) => $dispatch->previous_quantity !== null
                && (float) $dispatch->previous_quantity !== (float) $dispatch->quantity);

            $statuses = $caseDispatches->pluck('status')->unique()->values()->all();
            $pending = FuneralCaseEquipmentDispatch::STATUS_PENDING;

            // One aggregate status for the case. Any pending item still needs
            // the custodian's attention, so it wins over the other states.
            if (in_array($pending, $statuses, true)) {
                $aggregateStatus = $pending;
            } elseif ($statuses === [FuneralCaseEquipmentDispatch::STATUS_CANCELLED]) {
                $aggregateStatus = FuneralCaseEquipmentDispatch::STATUS_CANCELLED;
            } elseif ($statuses === [FuneralCaseEquipmentDispatch::STATUS_RETURNED]) {
                $aggregateStatus = FuneralCaseEquipmentDispatch::STATUS_RETURNED;
            } elseif (array_intersect([
                FuneralCaseEquipmentDispatch::STATUS_DISPATCHED,
                FuneralCaseEquipmentDispatch::STATUS_PARTIALLY_RETURNED,
                FuneralCaseEquipmentDispatch::STATUS_RETURNED,
            ], $statuses) !== []) {
                $aggregateStatus = FuneralCaseEquipmentDispatch::STATUS_DISPATCHED;
            } else {
                $aggregateStatus = $statuses[0] ?? $pending;
            }

            $reviewOutcome = in_array($pending, $statuses, true)
                ? 'pending'
                : ($changed->isNotEmpty() ? 'changes_requested' : 'approved');

            $latestReviewed = $caseDispatches
                ->filter(fn ($dispatch) => $dispatch->reviewed_at !== null)
                ->sortByDesc('reviewed_at')
                ->first();

            $deliverer = $caseDispatches->first(fn ($dispatch) => $dispatch->dispatcher !== null)?->dispatcher;

            $damageLossCount = (float) $caseDispatches->sum(
                fn ($dispatch) => (float) $dispatch->quantity_damaged + (float) $dispatch->quantity_lost
            );

            return [
                'funeral_case_id' => $caseId,
                'case_number' => $case?->case_number,
                'deceased_name' => $deceased
                    ? trim($deceased->f_name.' '.$deceased->l_name)
                    : null,
                'review_outcome' => $reviewOutcome,
                'dispatch_status' => $aggregateStatus,
                'dispatch_count' => $caseDispatches->count(),
                'changed_count' => $changed->count(),
                'damage_loss_count' => $damageLossCount,
                'latest_reviewed_at' => $latestReviewed?->reviewed_at,
                'reviewer_name' => $latestReviewed?->reviewer
                    ? trim($latestReviewed->reviewer->f_name.' '.$latestReviewed->reviewer->l_name)
                    : null,
                'deliverer_name' => $deliverer
                    ? trim($deliverer->f_name.' '.$deliverer->l_name)
                    : null,
                'dispatches' => $caseDispatches->map(function ($dispatch) {
                    $detail = $dispatch->itemDetail;
                    $dispatcher = $dispatch->dispatcher;
                    $reviewer = $dispatch->reviewer;

                    return [
                        'id' => $dispatch->id,
                        'item_name' => $detail?->item?->name,
                        'description' => $detail?->description,
                        'item_number' => $detail?->item_number,
                        'unit' => $detail?->item?->unit,
                        'previous_quantity' => $dispatch->previous_quantity !== null
                            ? (float) $dispatch->previous_quantity
                            : null,
                        'quantity' => (float) $dispatch->quantity,
                        'changed' => $dispatch->previous_quantity !== null
                            && (float) $dispatch->previous_quantity !== (float) $dispatch->quantity,
                        'status' => $dispatch->status,
                        'quantity_damaged' => (float) $dispatch->quantity_damaged,
                        'quantity_lost' => (float) $dispatch->quantity_lost,
                        'dispatcher_name' => $dispatcher
                            ? trim($dispatcher->f_name.' '.$dispatcher->l_name)
                            : null,
                        'reviewed_by' => $reviewer
                            ? trim($reviewer->f_name.' '.$reviewer->l_name)
                            : null,
                        'reviewed_at' => $dispatch->reviewed_at,
                        'custodian_feedback' => $dispatch->custodian_feedback,
                    ];
                })->values()->all(),
            ];
        })->values()->all();

        // Exception-driven order: unreviewed first, then custodian changes,
        // then damage/loss, then most recently reviewed.
        $priority = static fn (array $case): int => match ($case['review_outcome']) {
            'pending' => 0,
            'changes_requested' => 1,
            default => 2,
        };

        usort($cases, function (array $a, array $b) use ($priority) {
            $outcome = $priority($a) <=> $priority($b);
            if ($outcome !== 0) {
                return $outcome;
            }

            $damage = $b['damage_loss_count'] <=> $a['damage_loss_count'];
            if ($damage !== 0) {
                return $damage;
            }

            return strcmp((string) $b['latest_reviewed_at'], (string) $a['latest_reviewed_at']);
        });

        // Manual pagination over grouped cases.
        $perPage = 10;
        $currentPage = max(1, (int) $request->query('page', 1));
        $total = count($cases);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $offset = ($currentPage - 1) * $perPage;
        $paginatedCases = array_slice($cases, $offset, $perPage);

        return $this->ok('Dispatch requests fetched successfully.', [
            'data' => $paginatedCases,
            'current_page' => $currentPage,
            'from' => $total > 0 ? $offset + 1 : 0,
            'to' => min($offset + $perPage, $total),
            'last_page' => $lastPage,
            'links' => [],
            'next_page_url' => $currentPage < $lastPage ? null : null,
            'path' => request()->path(),
            'per_page' => $perPage,
            'prev_page_url' => $currentPage > 1 ? null : null,
            'total' => $total,
        ]);
    }

    /**
     * Pending equipment dispatch requests for a case  created automatically
     * when the case is approved (burial only). The property custodian reviews
     * each one and either approves the dispatch or requests changes.
     */
    public function pendingRequests(FuneralCase $funeralCase): JsonResponse
    {
        try {
            $dispatches = $funeralCase->equipmentDispatches()
                ->where('status', FuneralCaseEquipmentDispatch::STATUS_PENDING)
                ->with(['itemDetail.item', 'dispatcher', 'reviewer'])
                ->orderByDesc('created_at')
                ->get();

            return $this->ok('Pending equipment requests fetched successfully.', [
                'dispatches' => FuneralCaseEquipmentDispatchResource::collection($dispatches)->resolve(),
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch pending requests: '.$e->getMessage());
        }
    }

    /**
     * All pending equipment dispatch requests grouped by funeral case — for the
     * property custodian's dedicated review page. Each case groups its pending
     * items so the custodian can review and act on all items at once.
     */
    public function allPendingRequests(): JsonResponse
    {
        try {
            $dispatches = FuneralCaseEquipmentDispatch::with(['itemDetail.item', 'funeralCase.deceasedProfile', 'dispatcher', 'reviewer'])
                ->where('status', FuneralCaseEquipmentDispatch::STATUS_PENDING)
                ->orderByDesc('created_at')
                ->get();

            // Group dispatches by funeral case
            $grouped = $dispatches->groupBy('funeral_case_id');

            $cases = $grouped->map(function ($caseDispatches, $caseId) {
                $first = $caseDispatches->first();
                $funeralCase = $first->funeralCase;

                return [
                    'funeral_case_id' => $caseId,
                    'case_number' => $funeralCase?->case_number ?? '—',
                    'deceased_name' => $funeralCase?->deceasedProfile
                        ? trim($funeralCase->deceasedProfile->f_name.' '.$funeralCase->deceasedProfile->l_name)
                        : '—',
                    'created_at' => $funeralCase?->created_at,
                    'dispatches' => FuneralCaseEquipmentDispatchResource::collection($caseDispatches->values()->all())->resolve(),
                ];
            })->values()->all();

            return $this->ok('All pending equipment requests fetched successfully.', [
                'cases' => $cases,
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch all pending requests: '.$e->getMessage());
        }
    }

    /**
     * Bulk review all pending dispatch requests for a funeral case. The
     * property custodian either approves them — choosing the driver/rider who
     * will deliver the items — or requests changes, which keeps the requests
     * pending and records feedback and any adjusted quantities.
     */
    public function reviewPendingCaseRequests(
        ReviewEquipmentRequest $request,
        FuneralCase $funeralCase
    ): JsonResponse {
        $data = $request->validated();
        $isApproval = $data['action'] === 'approve';

        $pendingDispatches = FuneralCaseEquipmentDispatch::with('itemDetail.item')
            ->where('funeral_case_id', $funeralCase->id)
            ->where('status', FuneralCaseEquipmentDispatch::STATUS_PENDING)
            ->get();

        if ($pendingDispatches->isEmpty()) {
            return $this->notFound('No pending dispatch requests found for this case.');
        }

        $custodianId = Auth::user()?->employee?->id;

        try {
            // Approval requires a real driver/rider; "changes" never assigns
            // one because no stock has moved yet.
            $dispatchedBy = $isApproval
                ? $this->resolveDeliverer($data['dispatched_by'] ?? null, 'dispatched_by')
                : null;

            $reviewedCount = 0;

            DB::transaction(function () use ($data, $pendingDispatches, $funeralCase, $custodianId, $isApproval, $dispatchedBy, &$reviewedCount) {
                $overrides = collect($data['items'] ?? [])->keyBy('item_detail_id');

                foreach ($pendingDispatches as $queuedDispatch) {
                    // Lock each row inside the transaction; another custodian
                    // may have reviewed it since the queue was loaded.
                    $dispatch = FuneralCaseEquipmentDispatch::with('itemDetail.item')
                        ->whereKey($queuedDispatch->id)
                        ->where('status', FuneralCaseEquipmentDispatch::STATUS_PENDING)
                        ->lockForUpdate()
                        ->first();

                    if (! $dispatch) {
                        continue;
                    }

                    // Optional quantity adjustment when requesting changes.
                    // A quantity of 0 means the item is removed/canceled.
                    $adjustedQuantity = null;
                    if (! $isApproval && $overrides->has($dispatch->item_detail_id)) {
                        $adjustedQuantity = (float) $overrides[$dispatch->item_detail_id]['quantity'];

                        app(ValidateQuantity::class)->execute(
                            unit: $dispatch->itemDetail?->item?->unit,
                            quantity: $adjustedQuantity,
                            field: 'items.'.$dispatch->id.'.quantity',
                            verb: 'requested',
                        );

                        // Capture the original quantity before it is overwritten
                        // so admins can see the diff (e.g. "1 → 5"). Only set
                        // once — repeated changes keep the first value as the
                        // reference point.
                        if ($dispatch->previous_quantity === null) {
                            $dispatch->previous_quantity = (float) $dispatch->quantity;
                        }

                        $dispatch->quantity = $adjustedQuantity;
                    }

                    $dispatch->reviewed_by = $custodianId;
                    $dispatch->reviewed_at = now();

                    // Only update feedback when requesting changes; approving
                    // must not wipe feedback that was saved during a previous
                    // changes request for the same dispatch row.
                    if ($data['feedback'] !== null) {
                        $dispatch->custodian_feedback = $data['feedback'];
                    }

                    if ($isApproval) {
                        // Re-read and lock stock inside the transaction so a
                        // concurrent approval cannot spend the same units twice.
                        $itemDetail = ItemDetail::with('item')
                            ->whereKey($dispatch->item_detail_id)
                            ->lockForUpdate()
                            ->first();

                        if (! $itemDetail) {
                            throw new CustomValidationException(
                                'items.'.$dispatch->id.'.item_detail_id',
                                'Item does not exist.'
                            );
                        }

                        $quantity = (float) $dispatch->quantity;

                        app(ValidateQuantity::class)->execute(
                            unit: $itemDetail->item?->unit,
                            quantity: $quantity,
                            field: 'items.'.$dispatch->id.'.quantity',
                            verb: 'dispatched',
                        );

                        if ((float) $itemDetail->stock < $quantity) {
                            throw new CustomValidationException(
                                'items.'.$dispatch->id.'.quantity',
                                'Insufficient stock for '.$itemDetail->description.'. Available: '.(float) $itemDetail->stock.'.'
                            );
                        }

                        $dispatch->status = FuneralCaseEquipmentDispatch::STATUS_DISPATCHED;
                        $dispatch->dispatched_by = $dispatchedBy;
                        $dispatch->dispatched_at = now();

                        $this->recordDispatchHistory($dispatch, $quantity, $dispatchedBy, $dispatch->client_request_id);

                        app(UpdateStock::class)->execute(
                            itemDetail: $itemDetail,
                            stockChange: -$quantity,
                            logType: ItemInventoryLogType::Dispatch->value,
                            funeralCase: $funeralCase,
                            note: "Dispatched to {$funeralCase->case_number} (approved by custodian)",
                        );
                    } else {
                        // When requesting changes: if quantity was adjusted to 0,
                        // mark the item canceled (removed). Otherwise keep pending
                        // with the adjusted quantity if any.
                        $dispatch->status = $adjustedQuantity !== null && $adjustedQuantity === 0
                            ? FuneralCaseEquipmentDispatch::STATUS_CANCELLED
                            : FuneralCaseEquipmentDispatch::STATUS_PENDING;
                    }

                    $dispatch->save();
                    $reviewedCount++;
                }
            });

            // Notify admins when the custodian requested changes so they can
            // see what was adjusted (original quantity → new quantity).
            if (! $isApproval) {
                $this->notifyAdminOfChangesRequested(
                    $funeralCase,
                    $data['feedback'] ?? null,
                    $reviewedCount,
                );
            }

            return $this->ok(
                $isApproval
                    ? 'All equipment dispatch requests approved successfully.'
                    : 'Changes requested for all pending dispatch requests.',
                [
                    'funeral_case_id' => $funeralCase->id,
                    'case_number' => $funeralCase->case_number,
                    'action' => $data['action'],
                    'reviewed_dispatches' => $reviewedCount,
                ]
            );
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            return $this->internalServerError('Failed to review dispatch requests: '.$throwable->getMessage());
        }
    }

    /**
     * Notify all admins that a custodian requested changes to a dispatch
     * request, including what was adjusted and the custodian's feedback.
     */
    private function notifyAdminOfChangesRequested(
        FuneralCase $funeralCase,
        ?string $feedback,
        int $reviewedCount
    ): void {
        $admins = User::query()
            ->whereHas('roles', function ($query) {
                $query->where('name', RoleName::Admin->value);
            })
            ->get();

        foreach ($admins as $admin) {
            Notification::create([
                'user_id' => $admin->id,
                'type' => 'equipment_dispatch_changes_requested',
                'title' => 'Equipment Dispatch Changes Requested',
                'message' => 'The custodian requested changes to '.$reviewedCount.
                    ' dispatch item(s) for case '.$funeralCase->case_number.
                    '. '.($feedback ?: 'No feedback provided.'),
                'link' => '/admin/dispatch-requests',
                'is_read' => false,
            ]);
        }
    }
}
