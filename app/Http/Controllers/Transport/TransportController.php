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

            $dispatcherEmployee = Employee::where('user_id', auth()->id())->first();
            $dispatchedBy = $dispatcherEmployee?->id ?? $itemRequest->employee_id;

            $transport = DB::transaction(function () use ($itemRequest, $validated, $dispatchedBy) {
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

                foreach ($itemRequest->requestItems as $requestItem) {
                    TransportDelivery::create([
                        'transport_id' => $transport->id,
                        'request_item_id' => $requestItem->id,
                        'item_name' => $requestItem->itemDetail?->item?->name ?? 'Unknown',
                        'item_unit' => $requestItem->itemDetail?->item?->unit,
                        'quantity' => $requestItem->quantity,
                    ]);

                    // Deduct stock for this request item
                    if ($requestItem->itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $requestItem->itemDetail,
                            stockChange: -(float) $requestItem->quantity,
                            logType: ItemInventoryLogType::Dispatch->value,
                            request: $itemRequest,
                            note: "Dispatched via {$transport->transport_number}",
                        );
                    }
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
            // ⚠️ TEMPORARY: accept rider_id from query until auth is wired
            $employeeId = $httpRequest->input('rider_id');

            // Fallback to auth if a user is present
            if (! $employeeId) {
                $user = $httpRequest->user();
                if ($user) {
                    $employeeId = Employee::where('user_id', $user->id)->value('id');
                }
            }

            if (! $employeeId) {
                return $this->forbidden('No rider specified. Pass ?rider_id=<uuid>.');
            }

            $transports = Transport::with(['request', 'items', 'dispatcher'])
                ->where('rider_id', $employeeId)
                ->whereIn('status', ['assigned', 'picked_up', 'in_transit', 'delivered'])
                ->orderBy('scheduled_at', 'asc')
                ->get();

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
    public function handOver(Request $request, int $id): JsonResponse
    {
        try {
            $transport = Transport::find($id);

            if (! $transport) {
                return $this->notFound('Transport not found.');
            }

            if ($transport->status !== 'in_transit') {
                return $this->forbidden(
                    "Cannot hand over a transport with status '{$transport->status}'. Expected 'in_transit'."
                );
            }

            $validated = $request->validate([
                'received_by_name' => ['required', 'string', 'max:255'],
                'rider_notes' => ['nullable', 'string', 'max:1000'],
                'proof_of_delivery' => ['nullable', 'file', 'image', 'max:5120'], // 5MB
            ]);

            $proofUrl = null;
            if ($request->hasFile('proof_of_delivery')) {
                $path = $request->file('proof_of_delivery')->store('transport_proofs', 'public');
                $proofUrl = Storage::disk('public')->url($path);
            }

            $transport->update([
                'status' => 'delivered',
                'delivered_at' => now(),
                'received_by_name' => $validated['received_by_name'],
                'rider_notes' => $validated['rider_notes'] ?? null,
                'proof_of_delivery_url' => $proofUrl,
            ]);

            $transport->load(['rider', 'dispatcher', 'request', 'items']);

            return $this->ok(
                'Delivery completed successfully.',
                new TransportResource($transport)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to hand over: '.$e->getMessage());
        }
    }

    /**
     * Employee confirms receipt of the delivery.
     * Status: delivered → completed
     * Also marks the parent request as completed.
     */
    public function confirmReceipt(int $id): JsonResponse
    {
        try {
            $transport = Transport::with(['request', 'rider', 'dispatcher', 'items'])->find($id);

            if (! $transport) {
                return $this->notFound('Transport not found.');
            }

            if ($transport->status !== 'delivered') {
                return $this->forbidden(
                    "Cannot confirm a transport with status '{$transport->status}'. Expected 'delivered'."
                );
            }

            DB::transaction(function () use ($transport) {
                $transport->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                ]);

                if ($transport->request) {
                    $transport->request->update(['status' => 'completed']);
                }
            });

            $transport->refresh()->load(['request', 'rider', 'dispatcher', 'items']);

            return $this->ok(
                'Receipt confirmed. Request completed.',
                new TransportResource($transport)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to confirm receipt: '.$e->getMessage());
        }
    }

    /**
     * Rider reports that the delivery could not be completed.
     * Status: assigned | picked_up | in_transit → failed
     */
    public function reportFailure(Request $httpRequest, int $id): JsonResponse
    {
        try {
            $transport = Transport::with(['request', 'rider', 'dispatcher', 'items'])
                ->find($id);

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

                // ✅ Restore stock — items are back in inventory
                $transport->load('items.requestItem.itemDetail');
                foreach ($transport->items as $line) {
                    $itemDetail = $line->requestItem?->itemDetail;

                    if ($itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $itemDetail,
                            stockChange: (float) $line->quantity,   // ← positive = restore
                            logType: ItemInventoryLogType::DispatchReturn->value,
                            request: $transport->request,
                            note: "Delivery failed: {$transport->transport_number}",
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
}
