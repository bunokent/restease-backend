<?php

namespace Database\Seeders;

use App\Models\Item;
use App\Models\ItemDetail;
use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class PredefinedDispatchItemsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * Pre-populates the `predefined_dispatch_items` system setting with a
     * JSON array of common wake equipment items. These items are automatically
     * created as pending dispatch requests when a burial case is approved.
     *
     * Runs after ItemSeeder so that wake item_detail rows already exist.
     */
    public function run(): void
    {
        // Map of item name -> quantity to pre-select as predefined dispatch items.
        $predefinedItems = [
            'Folding Chair' => 10,
            'Register Stand' => 5,
            'Candle Set' => 5,
            'Flower Stand' => 3,
            'Condolence Book' => 20,
            'Funeral Wreath' => 5,
            'Sound System' => 2,
        ];

        $payload = [];

        foreach ($predefinedItems as $itemName => $quantity) {
            // Look up the wake item by name, then take its first detail row.
            $item = Item::where('name', $itemName)
                ->where('type', 'standard')
                ->where('is_wake_item', true)
                ->first();

            if (! $item) {
                $this->command->warn("Skipping '$itemName': no matching wake item found.");

                continue;
            }

            $detail = ItemDetail::where('item_id', $item->id)->first();

            if (! $detail) {
                $this->command->warn("Skipping '$itemName': no item detail found.");

                continue;
            }

            $payload[] = [
                'item_detail_id' => $detail->id,
                'item_name' => $item->name,
                'unit' => $item->unit,
                'quantity' => $quantity,
            ];
        }

        SystemSetting::set('predefined_dispatch_items', json_encode($payload));

        $this->command->info(
            'Predefined dispatch items seeded: '.count($payload).' item(s).'
        );
    }
}
