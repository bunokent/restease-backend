<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('delivery_return_item', function (Blueprint $table) {
            $table->foreignUuid('delivery_item_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('return_item_id')->constrained()->cascadeOnDelete();

            $table->primary(['delivery_item_id', 'return_item_id']);
        });

        // Backfill: link the line items of each existing single replacement
        // delivery to the return item it was recorded for.
        DB::table('return_items')
            ->whereNotNull('replacement_delivery_id')
            ->orderBy('id')
            ->each(function (object $returnItem): void {
                $purchaseItemId = DB::table('delivery_items')
                    ->where('id', $returnItem->delivery_item_id)
                    ->value('purchase_item_id');

                if ($purchaseItemId === null) {
                    return;
                }

                $deliveryItemIds = DB::table('delivery_items')
                    ->where('delivery_id', $returnItem->replacement_delivery_id)
                    ->where('purchase_item_id', $purchaseItemId)
                    ->pluck('id');

                foreach ($deliveryItemIds as $deliveryItemId) {
                    DB::table('delivery_return_item')->insertOrIgnore([
                        'delivery_item_id' => $deliveryItemId,
                        'return_item_id' => $returnItem->id,
                    ]);
                }
            });

        Schema::table('return_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('replacement_delivery_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('return_items', function (Blueprint $table) {
            $table->foreignUuid('replacement_delivery_id')
                ->nullable()
                ->constrained('deliveries')
                ->cascadeOnDelete();
        });

        Schema::dropIfExists('delivery_return_item');
    }
};
