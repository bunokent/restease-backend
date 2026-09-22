<?php

namespace App\Actions;

use App\Models\Request;

class UpdateRequestStatus
{
    public function execute(Request $request): void
    {
        $items = $request->requestItems;

        if ($items->isEmpty()) {
            return;
        }

        if ($items->every(fn ($item) => $item->status === 'declined')) {
            $request->update(['status' => 'declined']);

            return;
        }

        if ($items->contains(fn ($item) => $item->status === 'pending')) {
            $request->update(['status' => 'pending']);

            return;
        }

        if ($items->every(
            fn ($item) => in_array($item->status, ['approved', 'declined'], true)
        )) {
            $request->update(['status' => 'approved']);
        }
    }
}
