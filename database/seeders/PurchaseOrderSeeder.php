<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseOrderSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $suppliers = Supplier::with('itemDetails')->get();
        $employee = Employee::first();

        if ($suppliers->isEmpty() || ! $employee) {
            $this->command->error('Suppliers or Employees not found. Please seed suppliers and employees first.');
            return;
        }

        DB::transaction(function () use ($suppliers, $employee) {
            for ($i = 1; $i <= 10; $i++) {
                $supplier = $suppliers->random();
                $supplierItemDetails = $supplier->itemDetails;

                if ($supplierItemDetails->isEmpty()) {
                    continue;
                }

                $paymentTerms = $i % 2 === 0 ? 'on_purchase' : 'credit';
                $paymentMethod = $i % 3 === 0 ? 'cheque' : 'cash';
                $poNumber = 'PO-2026-' . strtoupper(Str::random(6));
                $receiptNumber = 'RCP-' . strtoupper(Str::random(6));

                $purchaseOrder = PurchaseOrder::create([
                    'supplier_id' => $supplier->id,
                    'prepared_by' => $employee->id,
                    'approved_by' => $employee->id,
                    'po_number' => $poNumber,
                    'sub_total' => 0,
                    'total' => 0,
                    'tax_percentage' => 12,
                    'tax_amount' => 0,
                    'shipping_charge' => 500.00,
                    'payment_method' => $paymentMethod,
                    'payment_terms' => $paymentTerms,
                    'remaining_balance' => 0,
                    'status' => 'completed',
                    'completed_at' => now(),
                    'receipt_number' => $receiptNumber,
                    'needed_at' => now()->addDays(7),
                ]);

                $subTotal = 0;
                $itemCount = rand(2, 4);
                $selectedDetails = $supplierItemDetails->random(min($itemCount, $supplierItemDetails->count()));

                foreach ($selectedDetails as $detail) {
                    $qty = rand(5, 20);
                    $price = (float) ($detail->pivot->price ?? 500.00);
                    $lineTotal = $qty * $price;
                    $subTotal += $lineTotal;

                    PurchaseItem::create([
                        'purchase_order_id' => $purchaseOrder->id,
                        'item_detail_id' => $detail->id,
                        'quantity' => $qty,
                        'unit_price' => $price,
                        'total' => $lineTotal,
                        'status' => 'completed',
                    ]);
                }

                $taxAmount = $subTotal * 0.12;
                $total = $subTotal + $taxAmount + 500.00;

                $purchaseOrder->update([
                    'sub_total' => $subTotal,
                    'tax_amount' => $taxAmount,
                    'total' => $total,
                    'remaining_balance' => $total,
                ]);
            }
        });
    }
}
