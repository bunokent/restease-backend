<?php

namespace App\Actions;

use App\Models\ItemDetail;
use Illuminate\Support\Str;

class GenerateItemNumber
{
    public function execute(): string
    {
        do {
            $itemNumber = 'SN-'.strtoupper(Str::random(8));
        } while (ItemDetail::where('item_number', $itemNumber)->exists());

        return $itemNumber;
    }
}
