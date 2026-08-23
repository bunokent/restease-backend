<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Inventory\CreateItemRequest;
use App\Http\Requests\Inventory\UpdateItemInventoryLogs;
use App\Models\Item;
use App\Models\ItemDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Throwable;

class ItemInventoryController extends ApiController
{
    public function index(Request $request): JsonResponse
    {

        $nameDirection = $request->query('sort-name');
        \Illuminate\Log\log($nameDirection);
        $descriptionDirection = $request->query('sort-description') ?? 'asc';

        if ($nameDirection != 'asc' && $nameDirection != 'desc') {
            $nameDirection = 'asc';
        }

        if ($descriptionDirection != 'asc' && $descriptionDirection != 'desc') {
            $descriptionDirection = 'asc';
        }

        $items = ItemDetail::with('item')
            ->join('items', 'item_details.item_id', '=', 'items.id')
            ->orderBy('items.name', $nameDirection)
            ->orderBy('item_details.description', $descriptionDirection)
            ->select('item_details.*')
            ->paginate(12);

        $activeRole = Auth::user()->employee->user->active_role;
        $role = 'admin';

        if ($activeRole == RoleName::PropertyCustodian->value) {
            $role = 'pc';
        }

        $items->setPath(config('app.frontend_url').'/'.$role.'/inventory/items');

        return $this->ok('Items fetched successfully.', $items);
    }

    public function create(CreateItemRequest $request): JsonResponse
    {
        $data = $request->validated();

        $items = collect();
        try {
            DB::transaction(function () use ($data, &$items) {
                foreach ($data['items'] as $reqItem) {
                    if ($reqItem['item_id'] === null) {
                        $item = Item::create([
                            'name' => $reqItem['item_name'],
                            'type' => $reqItem['item_type'],
                            'unit' => $reqItem['item_unit'],
                        ]);

                    } else {
                        $item = Item::findOrFail($reqItem['item_id']);

                    }

                    $item->itemDetails()->create([
                        'description' => $reqItem['description'],
                    ]);

                    $items->push($item);
                }

            });
        } catch (Throwable $throwable) {
            \Log::error($throwable->getMessage());

            return $this->internalServerError('Something went wrong. Please try again later.');
        }

        $items->each(fn ($item) => $item->load('itemDetails'));

        return $this->created('Item created successfully.', $items);
    }

    public function update(UpdateItemInventoryLogs $request): JsonResponse
    {
        $data = $request->validated();

        $itemDetail = ItemDetail::find($data['item_detail_id']);

        if (! $itemDetail) {
            return $this->notFound('Item detail not found');
        }

        try {
            DB::transaction(function () use ($data, $itemDetail) {
                $stock = $itemDetail->stock + $data['quantity_change'];
                $itemDetail->update([
                    'stock' => $stock,
                ]);
                $itemDetail->itemInventoryLogs()->create([
                    'quantity_change' => $data['quantity_change'],
                    'type' => $data['type'],
                    'note' => $data['note'] ?? null,
                ]);
            });
        } catch (Throwable $throwable) {
            \Log::error($throwable->getMessage());

            return $this->internalServerError('Something went wrong. Please try again later.');
        }

        return $this->ok('Item inventory updated successfully.', $itemDetail);
    }
}
