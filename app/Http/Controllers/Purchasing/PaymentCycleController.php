<?php

namespace App\Http\Controllers\Purchasing;

use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreatePaymentCycleRequest;
use App\Models\PaymentCycle;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PaymentCycleController extends ApiController
{
    public function index(HttpRequest $request): JsonResponse
    {
        $status = $request->query('status', 'all');
        $search = $request->query('search', '');

        $query = PaymentCycle::with('supplier')->withCount('purchaseOrders');

        if ($status !== 'all' && ! empty($status)) {
            $query->where('status', $status);
        }

        if (! empty($search)) {
            $term = strtolower($search);
            $query->where(function ($inner) use ($term) {
                $inner->whereRaw('LOWER(cycle_code) LIKE ?', [$term.'%'])
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->whereRaw('LOWER(name) LIKE ?', [$term.'%']));
            });
        }

        $cycles = $query->latest('created_at')->paginate(8);

        // ── Stats ─────────────────────────────────────────────────────────
        $stats = [
            'total' => PaymentCycle::count(),
            'open' => PaymentCycle::where('status', 'open')->count(),
            'closed' => PaymentCycle::where('status', 'closed')->count(),
            'paid' => PaymentCycle::where('status', 'paid')->count(),
            'total_remaining' => (float) PaymentCycle::sum('remaining_balance'),
        ];
        // ──────────────────────────────────────────────────────────────────

        return $this->ok('Payment cycles fetched successfully.', [
            ...$cycles->toArray(),
            'stats' => $stats,
        ]);
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payment cycle ID');
        }

        $cycle = PaymentCycle::with(['supplier', 'purchaseOrders'])
            ->withCount('purchaseOrders')
            ->find($id);

        if (! $cycle) {
            return $this->notFound('Payment cycle not found');
        }

        return $this->ok('Payment cycle fetched successfully.', $cycle);
    }

    public function create(CreatePaymentCycleRequest $request): JsonResponse
    {
        $data = $request->validated();

        $startDate = Carbon::parse($data['start_date'])->format('Y-m-d');
        $endDate = Carbon::parse($data['end_date'])->format('Y-m-d');

        try {
            $cycle = PaymentCycle::create([
                'supplier_id' => $data['supplier_id'],
                'cycle_code' => $this->generateCycleCode($data['supplier_id'], $startDate),
                'start_date' => $startDate,
                'end_date' => $endDate,
                'cutoff_time' => $data['cutoff_time'] ?? '12:00:00',
                'total' => 0,
                'remaining_balance' => 0,
                'status' => 'open',
                'created_at' => now(),
            ]);

            $cycle->refresh();
            $cycle->load('supplier');

            return $this->created('Payment cycle created successfully.', $cycle);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [$exception->getField() => [$exception->getErrorMessage()]],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to create payment cycle', [
                'message' => $throwable->getMessage(),
                'payload' => $data,
            ]);

            return $this->internalServerError('Something went wrong while creating the payment cycle.');
        }
    }

    /**
     * Build a unique code like PCL-2026-A1B2C3.
     */
    private function generateCycleCode(string $supplierId, string $startDate): string
    {
        $year = Carbon::parse($startDate)->format('Y');

        do {
            $code = 'PCL-'.$year.'-'.Str::upper(Str::random(6));
        } while (
            PaymentCycle::where('supplier_id', $supplierId)
                ->where('cycle_code', $code)
                ->exists()
        );

        return $code;
    }
}
