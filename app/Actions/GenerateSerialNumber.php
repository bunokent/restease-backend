<?php

namespace App\Actions;

use App\Models\ItemDetail;
use Illuminate\Support\Str;

class GenerateSerialNumber
{
    public function execute(): string
    {
        do {
            $serialNumber = 'SN-'.strtoupper(Str::random(8));
        } while (ItemDetail::where('serial_number', $serialNumber)->exists());

        return $serialNumber;
    }
}
