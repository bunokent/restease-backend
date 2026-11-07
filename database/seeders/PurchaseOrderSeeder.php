<?php

namespace Database\Seeders;

use App\Actions\RecomputePurchaseOrderNetTotals;
use App\Actions\UpdateStock;
use App\Enums\ItemInventoryLogType;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Employee;
use App\Models\Invoice;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Seeds completed net_15 purchase orders that were prepared by the property
 * custodian and approved by an administrator.
 *
 * Each order is fully delivered through a run of inbound deliveries spread
 * across October 1–31, and every delivery raises its matching invoice.
 * The invoices are left unbatched so they can be grouped into a payment batch
 * by hand, and their quantities are split unevenly so each invoice carries a
 * different amount.
 */
class PurchaseOrderSeeder extends Seeder
{
    /** Minimum deliveries per order (the brief asks for at least 10). */
    private const DELIVERIES_PER_ORDER = 10;

    /** How many purchase orders to create (one per supplier, cycling). */
    private const ORDERS = 3;

    private const TAX_PERCENTAGE = 12;

    public function run(): void
    {
        $custodian = $this->employeeForRole('property_custodian');
        $admin = $this->employeeForRole('admin');

        if (! $custodian || ! $admin) {
            $this->command->error('Property custodian and/or admin employee not found. Run EmployeeSeeder first.');

            return;
        }

        $suppliers = Supplier::with(['itemDetails.item'])
            ->get()
            ->filter(fn (Supplier $supplier) => $supplier->itemDetails->isNotEmpty())
            ->values();

        if ($suppliers->isEmpty()) {
            $this->command->error('No suppliers with items found. Run SupplierSeeder first.');

            return;
        }

        $october = Carbon::create(now()->year, 10, 1)->startOfMonth();

        DB::transaction(function () use ($suppliers, $custodian, $admin, $october) {
            foreach (range(0, self::ORDERS - 1) as $index) {
                $supplier = $suppliers[$index % $suppliers->count()];

                $this->seedOrder($supplier, $custodian, $admin, $october);
            }
        });
    }

    /**
     * Build one completed PO, its deliveries and their invoices.
     */
    private function seedOrder(
        Supplier $supplier,
        Employee $custodian,
        Employee $admin,
        Carbon $october
    ): void {
        $deliveryCount = self::DELIVERIES_PER_ORDER;

        // Use up to three of the supplier's catalogued items.
        $chosen = $supplier->itemDetails
            ->filter(fn ($detail) => $detail->item !== null)
            ->shuffle()
            ->take(3)
            ->values();

        if ($chosen->isEmpty()) {
            return;
        }

        $purchaseOrder = PurchaseOrder::create([
            'supplier_id' => $supplier->id,
            'approved_by' => $admin->id,
            'prepared_by' => $custodian->id,
            'po_number' => $this->generatePoNumber($october),
            'sub_total' => 0,
            'total' => 0,
            'tax_percentage' => self::TAX_PERCENTAGE,
            'tax_amount' => 0,
            'shipping_charge' => 0,
            'payment_method' => 'bank_transfer',
            'payment_terms' => 'net_15',
            'remaining_balance' => 0,
            'status' => 'completed',
            'approved_at' => $october->copy()->subDays(3),
            'completed_at' => $october->copy()->endOfMonth(),
            'needed_at' => $october->copy()->addDays(2)->toDateString(),
            'remarks' => 'Seeded completed net_15 purchase order.',
            'created_at' => $october->copy()->subDays(5),
        ]);

        // One fully-delivered purchase line per chosen item.
        $lines = $chosen->map(function ($detail) use ($purchaseOrder) {
            $unitPrice = (float) ($detail->pivot->price ?? 100);
            $quantity = random_int(20, 90);

            $item = PurchaseItem::create([
                'purchase_order_id' => $purchaseOrder->id,
                'item_detail_id' => $detail->id,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'total' => $quantity * $unitPrice,
                'status' => 'delivered',
                'number_of_deliveries' => $quantity,
                'fulfillment_status' => 'complete',
            ]);

            return ['item' => $item, 'detail' => $detail];
        });

        // Split each line's quantity into uneven per-delivery chunks so the
        // invoices differ in amount rather than being identical.
        $schedule = [];
        foreach ($lines as $lineIndex => $line) {
            $chunks = $this->splitIntoParts((int) $line['item']->quantity, $deliveryCount);

            foreach ($chunks as $deliveryIndex => $chunk) {
                $schedule[$deliveryIndex][$lineIndex] = $chunk;
            }
        }

        $invoices = 0;

        foreach (range(0, $deliveryCount - 1) as $d) {
            // Evenly spread the deliveries across Oct 1–31.
            $day = 1 + (int) round($d * 30 / ($deliveryCount - 1));
            $deliveredAt = $october->copy()->day($day)->setTime(9, 0);

            $delivery = Delivery::create([
                'received_by' => $custodian->id,
                'purchase_order_id' => $purchaseOrder->id,
                'type' => 'inbound',
                'delivery_source' => 'supplier',
                'delivery_person' => 'Supplier Delivery',
                'delivery_number' => $this->generateDeliveryNumber($october),
                'delivered_at' => $deliveredAt,
            ]);

            $subTotal = 0.0;

            foreach ($lines as $lineIndex => $line) {
                /** @var PurchaseItem $purchaseItem */
                $purchaseItem = $line['item'];
                $quantity = (float) ($schedule[$d][$lineIndex] ?? 0);

                if ($quantity <= 0) {
                    continue;
                }

                DeliveryItem::create([
                    'delivery_id' => $delivery->id,
                    'purchase_item_id' => $purchaseItem->id,
                    'quantity' => $quantity,
                    'quantity_returned' => 0,
                ]);

                $subTotal += $quantity * (float) $purchaseItem->unit_price;

                // Receive the stock in and log the movement, mirroring the
                // normal delivery flow.
                app(UpdateStock::class)->execute(
                    itemDetail: $line['detail'],
                    stockChange: $quantity,
                    logType: ItemInventoryLogType::Delivery->value,
                    delivery: $delivery,
                    purchaseOrder: $purchaseOrder,
                    note: 'Received via seeded delivery',
                );
            }

            $subTotal = round($subTotal, 2);
            $tax = round($subTotal * self::TAX_PERCENTAGE / 100, 2);

            Invoice::create([
                'invoice_number' => $this->generateInvoiceNumber($october),
                'supplier_id' => $purchaseOrder->supplier_id,
                'delivery_id' => $delivery->id,
                'purchase_order_id' => $purchaseOrder->id,
                'recorded_by' => $custodian->id,
                'sub_total' => $subTotal,
                'tax_amount' => $tax,
                'shipping_cost' => 0,
                'total' => round($subTotal + $tax, 2),
                'remaining_balance' => round($subTotal + $tax, 2),
                'payment_status' => 'pending',
                // Left unbatched so the batch can be created by hand.
                'payment_batch_id' => null,
                'issued_at' => $deliveredAt,
            ]);

            $invoices++;
        }

        app(RecomputePurchaseOrderNetTotals::class)->execute($purchaseOrder);

        $this->command->info(
            "Seeded PO {$purchaseOrder->po_number} ({$supplier->name}) with "
            .$invoices.' net_15 deliveries.'
        );
    }

    /**
     * Split a whole quantity into $parts uneven positive chunks that sum back
     * to the original — used to give each delivery (and its invoice) a
     * different amount.
     *
     * @return array<int, int>
     */
    private function splitIntoParts(int $total, int $parts): array
    {
        $chunks = [];
        $remaining = $total;

        for ($i = 0; $i < $parts - 1; $i++) {
            // Keep at least one unit for every remaining delivery.
            $slotsLeft = $parts - $i;
            $max = $remaining - ($slotsLeft - 1);
            $chunk = random_int(1, max(1, intdiv($max, 2)));

            $chunks[] = $chunk;
            $remaining -= $chunk;
        }

        $chunks[] = $remaining;

        return $chunks;
    }

    /**
     * The employee behind the demo user for the given role.
     */
    private function employeeForRole(string $role): ?Employee
    {
        // 1. Whoever is currently acting in that role.
        $user = User::where('active_role', $role)->whereHas('employee')->first();

        if ($user?->employee) {
            return $user->employee;
        }

        // 2. The demo account seeded for the role.
        $demoEmail = [
            'admin' => 'admin@gmail.com',
            'property_custodian' => 'pc@gmail.com',
        ][$role] ?? null;

        if ($demoEmail) {
            $user = User::where('email', $demoEmail)->first();

            if ($user?->employee) {
                return $user->employee;
            }
        }

        // 3. A user holding the role on its account.
        $user = User::whereHas('roles', fn ($query) => $query->where('name', $role))
            ->whereHas('employee')
            ->first();

        if ($user?->employee) {
            return $user->employee;
        }

        // 4. An employee carrying the role directly.
        return Employee::whereHas('roles', fn ($query) => $query->where('name', $role))->first();
    }

    private function generatePoNumber(Carbon $october): string
    {
        do {
            $number = 'PO-'.$october->year.'-'.Str::upper(Str::random(6));
        } while (PurchaseOrder::where('po_number', $number)->exists());

        return $number;
    }

    private function generateDeliveryNumber(Carbon $october): string
    {
        do {
            $number = 'DEL-'.$october->year.'-'.Str::upper(Str::random(8));
        } while (Delivery::where('delivery_number', $number)->exists());

        return $number;
    }

    private function generateInvoiceNumber(Carbon $october): string
    {
        do {
            $number = 'INV-'.$october->year.'-'.Str::upper(Str::random(6));
        } while (Invoice::where('invoice_number', $number)->exists());

        return $number;
    }
}
