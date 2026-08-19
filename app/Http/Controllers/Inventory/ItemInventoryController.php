<?php

namespace App\Http\Controllers\Inventory;

use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Inventory\CreateItemRequest;
use App\Http\Requests\Inventory\UpdateItemInventoryLogs;
use App\Models\Item;
use App\Models\ItemDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class ItemInventoryController extends ApiController
{
    public function index(): JsonResponse
    {
        $items = Item::with('itemDetails')->get();

        return $this->ok('Items fetched successfully.', $items);
    }

    public function create(CreateItemRequest $request): JsonResponse
    {
        $data = $request->validated();

        $item = null;
        try {
            DB::transaction(function () use ($data, &$item) {
                if (ItemDetail::where('description', trim($data['description']))->exists()) {
                    throw new CustomValidationException('description', 'Item with this description already exists.');
                }

                if ($data['item_id'] === null) {
                    if (Item::where('name', $data['item_name'])->exists()) {
                        throw new CustomValidationException('item_name', 'Item with this name already exists.');
                    }

                    $item = Item::create([
                        'name' => $data['item_name'],
                        'type' => $data['item_type'],
                        'unit' => $data['item_unit'],
                    ]);

                } else {
                    $item = Item::findOrFail($data['item_id']);

                }

                $item->itemDetails()->create([
                    'description' => $data['description'],
                ]);

            });
        } catch (CustomValidationException $e) {
            return $this->unprocessableEntity([
                'errors' => [
                    $e->getField() => [$e->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            \Log::error($throwable->getMessage());

            return $this->internalServerError('Something went wrong. Please try again later.');
        }

        $item->refresh()->load('itemDetails');

        return $this->created('Item created successfully.', $item);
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
