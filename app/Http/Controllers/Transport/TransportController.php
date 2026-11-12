<?php

namespace App\Http\Controllers\Transport;

use App\Actions\UpdateStock;
use App\Enums\ItemInventoryLogType;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Transport\DispatchRequest;
use App\Http\Resources\RequestResource;
use App\Http\Resources\TransportResource;
use App\Models\Employee;
use App\Models\Request as ItemRequest;
use App\Models\Transport;
use App\Models\TransportDelivery;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class TransportController extends ApiController
{
    /**
     * PC's dispatch board — requests that need dispatching.
     */
    public function index(Request $httpRequest): JsonResponse
    {
        try {
            $query = Transport::with([
                'rider',
                'dispatcher',
                'request.employee',
                'items',
            ]);

            if ($httpRequest->filled('status')) {
                $query->where('status', $httpRequest->status);
            }

            if ($httpRequest->filled('rider_id')) {
                $query->where('rider_id', $httpRequest->rider_id);
            }

            if ($httpRequest->filled('search')) {
                $search = $httpRequest->search;
                $query->where(function ($q) use ($search) {
                    $q->where('transport_number', 'like', "%{$search}%")
                        ->orWhere('recipient_name', 'like', "%{$search}%")
                        ->orWhereHas('rider', function ($riderQuery) use ($search) {
                            $riderQuery->where('f_name', 'like', "%{$search}%")
                                ->orWhere('l_name', 'like', "%{$search}%");
                        });
                });
            }

            $query->orderByDesc('created_at')->orderByDesc('id');

            $limit = (int) $httpRequest->input('limit', 15);
            $paginator = $query->paginate($limit);

            return $this->ok('Transports retrieved successfully.', [
                'transports' => TransportResource::collection($paginator->items()),
                'meta' => [
                    'current_page' => $paginator->currentPage(),
                    'last_page' => $paginator->lastPage(),
                    'per_page' => $paginator->perPage(),
                    'total' => $paginator->total(),
                    'from' => $paginator->firstItem(),
                    'to' => $paginator->lastItem(),
                ],
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch transports: '.$e->getMessage());
        }
    }

    public function dispatchBoard(): JsonResponse
    {
        try {
            $requests = ItemRequest::with([
                'employee',
                'requestItems.itemDetail.item',
                'transports',
            ])
                ->withCount('requestItems')
                ->whereIn('status', ['pending', 'approved'])
                ->latest()
                ->get();

            return $this->ok(
                'Dispatch board fetched successfully.',
                RequestResource::collection($requests)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch dispatch board: '.$e->getMessage());
        }
    }

    /**
     * PC dispatches a request — creates a Transport + assigns a rider.
     */
    public function dispatch(DispatchRequest $request, string $requestId): JsonResponse
    {
        try {
            $itemRequest = ItemRequest::with([
                'employee',
                'requestItems.itemDetail.item',
                'transports',
            ])->find($requestId);

            if (! $itemRequest) {
                return $this->notFound('Request not found.');
            }

            $stockCheck = $itemRequest->stockCheck();

            if (! $stockCheck['dispatchable']) {
                return $this->forbidden(
                    $stockCheck['reason'] ?? 'This request cannot be dispatched.'
                );
            }

            $validated = $request->validated();

            //  Build the per-item override map (if provided)
            $overrides = collect($validated['items'] ?? [])
                ->keyBy('request_item_id');

            //  Validate overrides against the stock check
            foreach ($overrides as $requestItemId => $override) {
                $line = collect($stockCheck['items'])
                    ->firstWhere('request_item_id', $requestItemId);

                if (! $line) {
                    return $this->unprocessableEntity([
                        'errors' => [
                            'items' => ["Request item {$requestItemId} does not belong to this request."],
                        ],
                    ]);
                }

                if ($line['is_completed']) {
                    return $this->unprocessableEntity([
                        'errors' => [
                            'items' => ["Item '{$line['item_name']}' is already fully received."],
                        ],
                    ]);
                }

                if ((float) $override['quantity'] > $line['dispatchable_qty']) {
                    return $this->unprocessableEntity([
                        'errors' => [
                            'items' => [
                                "Item '{$line['item_name']}': requested quantity exceeds available stock ({$line['dispatchable_qty']}).",
                            ],
                        ],
                    ]);
                }
            }

            $dispatcherEmployee = Employee::where('user_id', auth()->id())->first();
            $dispatchedBy = $dispatcherEmployee?->id ?? $itemRequest->employee_id;

            $transport = DB::transaction(function () use (
                $itemRequest,
                $validated,
                $dispatchedBy,
                $overrides
            ) {
                $recipient = $itemRequest->employee;

                $transport = Transport::create([
                    'transport_number' => 'TRN-'.Str::upper(Str::random(8)),
                    'request_id' => $itemRequest->id,
                    'rider_id' => $validated['rider_id'],
                    'dispatched_by' => $dispatchedBy,
                    'status' => 'assigned',
                    'scheduled_at' => $validated['scheduled_at'],
                    'recipient_name' => $recipient
                        ? trim($recipient->f_name.' '.$recipient->l_name)
                        : 'Unknown',
                    'recipient_phone' => $recipient->contact_number ?? null,
                    'delivery_address' => $recipient->address ?? 'N/A',
                    'notes' => $validated['notes'] ?? null,
                ]);

                $dispatchCount = 0;

                foreach ($itemRequest->requestItems as $requestItem) {
                    $detail = $requestItem->itemDetail;

                    if (! $detail) {
                        continue;
                    }

                    $remaining = max(
                        (float) $requestItem->quantity
                        - (float) ($requestItem->quantity_received ?? 0),
                        0
                    );

                    $inStock = (float) $detail->stock;
                    $autoQty = min($inStock, $remaining);

                    //  Use the PC's override if provided, else auto
                    $override = $overrides->get($requestItem->id);

                    if ($override !== null) {
                        $dispatchQty = (float) $override['quantity'];
                    } else {
                        $dispatchQty = $autoQty;
                    }

                    if ($dispatchQty <= 0) {
                        continue;
                    }

                    //  Final safety: never exceed stock or remaining
                    $dispatchQty = min($dispatchQty, $inStock, $remaining);

                    TransportDelivery::create([
                        'transport_id' => $transport->id,
                        'request_item_id' => $requestItem->id,
                        'item_name' => $detail->item?->name ?? 'Unknown',
                        'item_unit' => $detail->item?->unit,
                        'quantity' => $dispatchQty,
                    ]);

                    app(UpdateStock::class)->execute(
                        itemDetail: $detail,
                        stockChange: -$dispatchQty,
                        logType: ItemInventoryLogType::Dispatch->value,
                        request: $itemRequest,
                        note: "Dispatched via {$transport->transport_number}",
                    );

                    $dispatchCount++;
                }

                if ($dispatchCount === 0) {
                    throw new \RuntimeException(
                        'Nothing to dispatch — all selected quantities were zero.'
                    );
                }

                $itemRequest->update(['status' => 'approved']);

                return $transport;
            });

            $transport->load(['rider', 'dispatcher', 'request', 'items']);

            return $this->created(
                'Transport dispatched successfully.',
                new TransportResource($transport)
            );

        } catch (Throwable $e) {
            return $this->dump('Failed to dispatch: '.$e->getMessage());
        }
    }

    /**
     * Rider's assigned trips — active and recently completed.
     */
    public function myTrips(Request $httpRequest): JsonResponse
    {
        try {
            $employeeId = $httpRequest->input('rider_id');

            if (! $employeeId) {
                $user = $httpRequest->user();
                if ($user) {
                    $employeeId = Employee::where('user_id', $user->id)->value('id');
                }
            }

            if (! $employeeId) {
                return $this->forbidden('No rider specified.');
            }

            $scope = $httpRequest->input('scope', 'active');

            $statuses = $scope === 'history'
                ? ['completed', 'failed', 'cancelled', 'delivered']
                : ['assigned', 'picked_up', 'in_transit'];

            $query = Transport::with(['request', 'items', 'dispatcher'])
                ->where('rider_id', $employeeId)
                ->whereIn('status', $statuses);

            // History: newest first. Active: scheduled first.
            if ($scope === 'history') {
                $query->orderByDesc('updated_at');
            } else {
                $query->orderBy('scheduled_at', 'asc');
            }

            $transports = $query->get();

            return $this->ok(
                'Trips fetched successfully.',
                TransportResource::collection($transports)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch trips: '.$e->getMessage());
        }
    }

    /**
     * Rider confirms pick-up from the PC.
     * Status: assigned → picked_up
     */
    public function pickUp(int $id): JsonResponse
    {
        try {
            $transport = Transport::find($id);

            if (! $transport) {
                return $this->notFound('Transport not found.');
            }

            if ($transport->status !== 'assigned') {
                return $this->forbidden(
                    "Cannot pick up a transport with status '{$transport->status}'. Expected 'assigned'."
                );
            }

            $transport->update([
                'status' => 'picked_up',
                'picked_up_at' => now(),
            ]);

            $transport->load(['rider', 'dispatcher', 'request', 'items']);

            return $this->ok(
                'Items picked up successfully.',
                new TransportResource($transport)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to pick up: '.$e->getMessage());
        }
    }

    /**
     * Rider starts the trip.
     * Status: picked_up → in_transit
     */
    public function startTransit(int $id): JsonResponse
    {
        try {
            $transport = Transport::find($id);

            if (! $transport) {
                return $this->notFound('Transport not found.');
            }

            if ($transport->status !== 'picked_up') {
                return $this->forbidden(
                    "Cannot start transit with status '{$transport->status}'. Expected 'picked_up'."
                );
            }

            $transport->update(['status' => 'in_transit']);

            $transport->load(['rider', 'dispatcher', 'request', 'items']);

            return $this->ok(
                'Transit started successfully.',
                new TransportResource($transport)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to start transit: '.$e->getMessage());
        }
    }

    /**
     * Rider hands over items to the employee.
     * Status: in_transit → delivered
     */
    public function handOver(Request $httpRequest, int $id): JsonResponse
    {
        try {
            $transport = Transport::with([
                'request.requestItems.itemDetail',
                'rider',
                'dispatcher',
                'items.requestItem',
            ])->find($id);

            if (! $transport) {
                return $this->notFound('Transport not found.');
            }

            if ($transport->status !== 'in_transit') {
                return $this->forbidden(
                    "Cannot hand over with status '{$transport->status}'."
                );
            }

            $validated = $httpRequest->validate([
                'received_by_name' => ['required', 'string', 'max:255'],
                'rider_notes' => ['nullable', 'string', 'max:1000'],
                'proof_of_delivery' => ['nullable', 'file', 'mimes:jpg,jpeg,png,jpg,png', 'max:5120'],
                'receiver_photo' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:5120'],
            ]);

            $finalStatus = DB::transaction(function () use ($transport, $httpRequest, $validated) {
                // Mark items received for this transport
                foreach ($transport->items as $line) {
                    $requestItem = $line->requestItem;
                    if (! $requestItem) {
                        continue;
                    }

                    $requestItem->increment(
                        'quantity_received',
                        (float) $line->quantity
                    );
                    $requestItem->refresh();

                    if (
                        (float) $requestItem->quantity_received >= (float) $requestItem->quantity
                        && $requestItem->status !== 'completed'
                    ) {
                        $requestItem->update(['status' => 'completed']);
                    }

                    $line->update(['quantity_received' => $line->quantity]);
                }

                // Is the entire request now fully delivered?
                $request = $transport->request->fresh('requestItems');

                $allReceived = $request->requestItems->every(
                    fn ($item) => (float) ($item->quantity_received ?? 0)
                        >= (float) $item->quantity
                );

                // Decide the transport's final status
                $status = $allReceived ? 'completed' : 'delivered';

                $proofPath = $transport->proof_of_delivery_path;
                $photoFile = $httpRequest->file('proof_of_delivery') ?? $httpRequest->file('receiver_photo');
                if ($photoFile) {
                    $proofPath = $photoFile->store('proof_of_delivery', 'public');
                }

                $transport->update([
                    'status' => $status,
                    'delivered_at' => now(),
                    'completed_at' => $allReceived ? now() : null,
                    'received_by_name' => $validated['received_by_name'],
                    'rider_notes' => $validated['rider_notes'] ?? null,
                    'proof_of_delivery_path' => $proofPath,
                ]);

                // Close the parent request if everything arrived
                if ($allReceived) {
                    $request->update(['status' => 'completed']);
                }

                return $status;
            });

            $transport->refresh()->load([
                'request', 'rider', 'dispatcher', 'items',
            ]);

            return $this->ok(
                $finalStatus === 'completed'
                    ? 'Delivery completed. Request is now closed.'
                    : 'Delivery recorded. Request remains open for remaining items.',
                new TransportResource($transport)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to hand over: '.$e->getMessage());
        }
    }

    /**
     * Rider reports that the delivery could not be completed.
     * Status: assigned | picked_up | in_transit → failed
     */
    public function reportFailure(Request $httpRequest, int $id): JsonResponse
    {
        try {
            $transport = Transport::with([
                'request',
                'rider',
                'dispatcher',
                'items.requestItem.itemDetail',
            ])->find($id);

            if (! $transport) {
                return $this->notFound('Transport not found.');
            }

            if (! in_array($transport->status, ['assigned', 'picked_up', 'in_transit'], true)) {
                return $this->forbidden(
                    "Cannot mark a transport with status '{$transport->status}' as failed."
                );
            }

            $validated = $httpRequest->validate([
                'failure_reason' => ['required', 'string', 'max:500'],
            ]);

            DB::transaction(function () use ($transport, $validated) {
                $transport->update([
                    'status' => 'failed',
                    'failure_reason' => $validated['failure_reason'],
                ]);

                // Restore only what wasn't yet handed over
                foreach ($transport->items as $line) {
                    $itemDetail = $line->requestItem?->itemDetail;

                    if (! $itemDetail) {
                        continue;
                    }

                    $dispatched = (float) $line->quantity;
                    $received = (float) ($line->quantity_received ?? 0);
                    $undelivered = $dispatched - $received;

                    if ($undelivered > 0) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $itemDetail,
                            stockChange: $undelivered,   // positive = restore
                            logType: ItemInventoryLogType::DispatchReturn->value,
                            request: $transport->request,
                            note: "Returned from failed {$transport->transport_number}",
                        );
                    }
                }
            });

            $transport->refresh()->load(['request', 'rider', 'dispatcher', 'items']);

            return $this->ok(
                'Delivery marked as failed.',
                new TransportResource($transport)
            );

        } catch (Throwable $e) {
            return $this->dump('Failed to report failure: '.$e->getMessage());
        }
    }

    public function riders(): JsonResponse
    {
        try {
            $riders = Employee::query()
                ->whereHas('user.roles', function ($query) {
                    $query->where('name', 'rider');
                })
                ->withCount([
                    'transports as active_trips_count' => function ($query) {
                        $query->whereIn('status', ['assigned', 'picked_up', 'in_transit']);
                    },
                ])
                ->orderBy('f_name')
                ->get(['id', 'f_name', 'l_name', 'contact_number', 'status'])
                ->map(function ($employee) {
                    return [
                        'id' => $employee->id,
                        'name' => trim($employee->f_name.' '.$employee->l_name),
                        'contact_number' => $employee->contact_number,
                        'status' => $employee->status,
                        'active_trips_count' => $employee->active_trips_count,
                    ];
                });

            return $this->ok('Riders fetched successfully.', $riders);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch riders: '.$e->getMessage());
        }
    }

    public function show(int $id): JsonResponse
    {
        try {
            $transport = Transport::with([
                'rider',
                'dispatcher',
                'request.employee',
                'items.requestItem.itemDetail.item',
            ])->find($id);

            if (! $transport) {
                return $this->notFound('Transport not found.');
            }

            return $this->ok(
                'Transport retrieved successfully.',
                new TransportResource($transport)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch transport: '.$e->getMessage());
        }
    }

    public function downloadReceipt(int $id)
    {
        $transport = Transport::with([
            'rider',
            'dispatcher',
            'request.employee',
            'items',
        ])->find($id);

        if (! $transport) {
            return $this->notFound('Transport not found.');
        }

        $pdf = Pdf::loadView('pdfs.transport-receipt', [
            'transport' => $transport,
        ]);

        // Paper size + orientation
        $pdf->setPaper('a4', 'portrait');

        return $pdf->download("{$transport->transport_number}.pdf");
    }

    public function downloadProofOfDelivery(int $id)
    {
        $transport = Transport::find($id);

        if (! $transport) {
            return $this->notFound('Transport not found.');
        }

        $path = $transport->proof_of_delivery_path;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return $this->notFound('Proof of delivery photo not found.');
        }

        return Storage::disk('public')->download($path, $transport->transport_number.'_proof_of_delivery.jpg');
    }

    public function downloadAcknowledgementReceipt(int $id)
    {
        $transport = Transport::find($id);

        if (! $transport) {
            return $this->notFound('Transport not found.');
        }

        $path = $transport->acknowledgement_receipt_path;

        if (! $path || ! Storage::disk('public')->exists($path)) {
            return $this->notFound('Acknowledgement receipt not found.');
        }

        return Storage::disk('public')->download($path, $transport->transport_number.'_acknowledgement_receipt.pdf');
    }

    public function uploadAcknowledgementReceipt(Request $httpRequest, int $id): JsonResponse
    {
        try {
            $httpRequest->validate([
                'acknowledgement_receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
                'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            ]);

            $transport = Transport::find($id);
            if (! $transport) {
                return $this->notFound('Transport not found.');
            }

            $file = $httpRequest->file('acknowledgement_receipt') ?? $httpRequest->file('receipt');
            if (! $file) {
                return $this->unprocessableEntity(['errors' => ['acknowledgement_receipt' => ['Receipt file is required.']]]);
            }

            $path = $file->store('acknowledgement_receipts', 'public');

            if ($transport->acknowledgement_receipt_path && Storage::disk('public')->exists($transport->acknowledgement_receipt_path)) {
                Storage::disk('public')->delete($transport->acknowledgement_receipt_path);
            }

            $transport->update([
                'acknowledgement_receipt_path' => $path,
            ]);

            $transport->load(['rider', 'dispatcher', 'request', 'items']);

            return $this->ok('Acknowledgement receipt uploaded successfully.', new TransportResource($transport));
        } catch (Throwable $e) {
            return $this->dump('Failed to upload acknowledgement receipt: '.$e->getMessage());
        }
    }
}
