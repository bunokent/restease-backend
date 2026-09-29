<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\BulkUpdateSupplierItemRequest;
use App\Http\Requests\Purchasing\CreateSupplierItemRequest;
use App\Http\Requests\Purchasing\UpdateSupplierItemRequest;
use App\Http\Resources\ItemDetailResource;
use App\Models\Item;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class SupplierItemController extends ApiController
{
    public function index(Request $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid supplier id');
        }

        $supplier = Supplier::find($id);

        if (! $supplier) {
            return $this->notFound('Supplier not found');
        }

        $search = trim((string) $request->query('search'));

        $itemDetails = $supplier->itemDetails()
            ->with('item')
            ->join('items', 'items.id', '=', 'item_details.item_id')
            ->when($search !== '', function ($q) use ($search) {
                $q->where('items.name', 'ilike', $search.'%');
            })
            ->orderBy('items.name')
            ->select('item_details.*')
            ->paginate(8);

        $activeRole = Auth::user()->employee->user->active_role;
        $role = $activeRole === RoleName::PropertyCustodian->value ? 'pc' : 'admin';

        $itemDetails->setPath(
            config('app.frontend_url').'/'.$role.'/supplier/items/'.$id
        );

        return $this->ok('Supplier fetched successfully', [
            ...$itemDetails->toArray(),
            'supplier' => [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'contact_person' => $supplier->contact_person,
                'contact_number' => $supplier->contact_number,
                'address' => $supplier->address,
                'status' => $supplier->status,
                'since' => $supplier->since,
            ],
        ]);
    }

    public function create(CreateSupplierItemRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        $supplier = Supplier::with('itemDetails')->find($id);

        if (! $supplier) {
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
            return $this->dump($throwable);
        }

        return $this->created('Item(s) created successfully.', ItemDetailResource::collection($supplier->itemDetails()->with('item')->get()));
    }

    public function update(UpdateSupplierItemRequest $request, string $id, string $supplier_item_id)
    {
        $data = $request->validated();
        if (! Str::isUuid($id)) {
            return $this->badRequest('Supplier ID is invalid');
        }

        $supplier = Supplier::find($id);

        if (! $supplier) {
            return $this->notFound('Supplier not found.');
        }

        $supplierItem = $supplier->supplierItems()->find($supplier_item_id);
        if (! $supplierItem) {
            return $this->notFound('Supplier Item not found.');
        }

        $supplierItem->update([
            'price' => $data['price'],
        ]);

        $supplier->load(['itemDetails' => function ($builder) {
            $builder->orderBy(
                Item::select('name')
                    ->whereColumn('items.id', 'item_details.item_id')
                    ->limit(1)
            );
        }, 'itemDetails.item', 'itemDetails.supplierItems' => function ($builder) use ($supplier) {
            $builder->where('supplier_id', $supplier->id)->limit(1);
        }]);

        return $this->ok('Supplier Item updated Successfully', ItemDetailResource::collection($supplier->itemDetails));
    }

    public function bulkUpdate(BulkUpdateSupplierItemRequest $request, string $id)
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Supplier ID is invalid');
        }

        $supplier = Supplier::find($id);

        if (! $supplier) {
            return $this->notFound('Supplier not found.');
        }

        $items = [];
        foreach ($data['items'] as $item) {
            $items[$item['item_detail_id']] = ['price' => $item['price']];
        }

        try {
            DB::transaction(function () use ($supplier, $items) {
                $supplier->itemDetails()->sync($items);
            });
        } catch (Throwable $throwable) {
            \Illuminate\Log\log($throwable->getMessage());

            return $this->internalServerError('Something went wrong.');
        }

        $supplier->load(['itemDetails' => function ($builder) {
            $builder->orderBy(
                Item::select('name')
                    ->whereColumn('items.id', 'item_details.item_id')
                    ->limit(1)
            );
        }, 'itemDetails.item', 'itemDetails.supplierItems' => function ($builder) use ($supplier) {
            $builder->where('supplier_id', $supplier->id)->limit(1);
        }]);

        return $this->ok('Item(s) updated successfully.', ItemDetailResource::collection($supplier->itemDetails));
    }

    public function getRemainingItems(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Supplier id invalid.');
        }

        $supplier = Supplier::with('itemDetails')->find($id);
        if (! $supplier) {
            return $this->notFound('Supplier not found.');
        }

        $items = Item::with('itemDetails')->get();

        if ($supplier->itemDetails->isEmpty()) {
            return $this->ok('Item fetched successfully.', $items);
        }

        $itemDetailIds = $supplier->itemDetails->pluck('id')->toArray();

        foreach ($items as $item) {
            $filtered = $item->itemDetails->filter(fn ($detail) => ! in_array($detail->id, $itemDetailIds))->values();

            $item->setRelation('itemDetails', $filtered);
        }

        $remainingItems = $items->filter(fn ($item) => $item->itemDetails->isNotEmpty())->values();

        return $this->ok('Item fetched successfully.', $remainingItems);
    }

    public function destroy(string $id, string $supplier_item_id)
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid supplier ID.');
        }

        $supplier = Supplier::find($id);
        if (! $supplier) {
            return $this->notFound('Supplier not found.');
        }

        $supplierItem = $supplier->supplierItems()->find($supplier_item_id);
        if (! $supplierItem) {
            return $this->notFound('Supplier item not found');
        }

        $supplierItem->delete();

        return $this->ok('Item deleted successfully.');
    }
}
