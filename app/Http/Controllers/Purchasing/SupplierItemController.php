<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreateSupplierItemRequest;
use App\Http\Requests\Purchasing\UpdateSupplierItemRequest;
use App\Models\Item;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SupplierItemController extends ApiController
{
    public function index(string $id): JsonResponse
    {
        if (!Str::isUuid($id)) {
            return $this->badRequest('Invalid supplier id');
        }

        $supplier = Supplier::with(['itemDetails', 'supplierItems', 'itemDetails.item'])->find($id);

        if (!$supplier) {
            return $this->notFound('Supplier not found');
        }

        return $this->ok('Supplier items fetched successfully', $supplier->itemDetails);
    }

    public function create(CreateSupplierItemRequest $request, string $id): JsonResponse {
        $data = $request->validated();

        $supplier = Supplier::with('itemDetails')->find($id);

        if (!$supplier) {
            return $this->notFound('Supplier not found');
        }

        $itemDetailIds = $supplier->itemDetails->pluck('id')->toArray();


        $items = [];
        foreach ($data['items'] as $item) {
            if (in_array($item['item_detail_id'], $itemDetailIds)) {
                return $this->badRequest('Item already exists.');
            }

            $items[$item['item_detail_id']] = ['price' => $item['price']];
        }

        try {
            DB::transaction(function () use ($supplier, $items) {
                $supplier->itemDetails()->attach($items);
            });
        } catch (Throwable $throwable) {
            // debugging only
            return  $this->dump($throwable);
        }

        return $this->created('Item(s) created successfully.', $supplier->itemDetails()->with("item")->get());
    }

    public function update(UpdateSupplierItemRequest $request, string $id) {
        $data = $request->validated();
        if (!Str::isUuid($id)) {
            return $this->badRequest('Supplier id is invalid');
        }

        $supplier = Supplier::find($id);

        if (!$supplier) {
            return $this->notFound('Supplier not found.');
        }

        $supplierItem = $supplier->supplierItems()->find($data['supplier_item_id']);
        if (!$supplierItem) {
            return $this->notFound('Supplier Item not found.');
        }

        $supplierItem->update([
            'price' => $data['price']
        ]);

        return $this->ok('Supplier Item updated Successfully', $supplierItem);
    }

    public function getRemainingItems(string $id): JsonResponse
    {
        if (!Str::isUuid($id)) {
            return $this->badRequest('Supplier id invalid.');
        }

        $supplier = Supplier::with('itemDetails')->find($id);

        if (!$supplier) {
            return $this->notFound('Supplier not found.');
        }

       $itemDetailIds =  $supplier->itemDetails->pluck('id')->toArray();

        $items = Item::with('details')->get();

        foreach ($items as $item) {
            $filtered = $item->details->filter(fn($detail) => !in_array($detail->id, $itemDetailIds))->values();

            $item->setRelation('details', $filtered);
        }

        $response = $items->filter(fn($item) => $item->details->isNotEmpty())->values();


        return $this->ok('Item fetched successfully.', $response);
    }

    public function destroy(string $id, string $supplierItemId) {
        if (!Str::isUuid($id)) {
            return $this->badRequest('Invalid supplier ID.');
        }

        $supplier = Supplier::find($id);
        if (!$supplier) {
            return $this->notFound('Supplier not found.');
        }

        $supplierItem = $supplier->supplierItems()->find($supplierItemId);
        if (!$supplierItem) {
            return $this->notFound('Supplier item not found');
        }

        $supplierItem->delete();

        return $this->ok('Item deleted successfully.');
    }
}
