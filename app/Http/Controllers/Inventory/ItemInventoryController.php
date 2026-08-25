<?php

namespace App\Http\Controllers\Inventory;

use App\Enums\ItemInventoryLogType;
use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Inventory\CreateItemRequest;
use App\Http\Requests\Inventory\UpdateItemInventoryLogs;
use App\Models\Item;
use App\Models\ItemDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ItemInventoryController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $sortBy = $request->query('sort-by');
        $direction = $request->query('direction');

        $validDirections = ['asc', 'desc'];

        if (! in_array($direction, $validDirections)) {
            $direction = 'asc';
        }

        $fieldMap = [
            'name' => 'items.name',
            'description' => 'item_details.description',
            'stock' => 'item_details.stock',
        ];

        $query = ItemDetail::with('item')
            ->join('items', 'item_details.item_id', '=', 'items.id')
            ->select('item_details.*');

        if (in_array($sortBy, ['name', 'description', 'stock'])) {
            $query->orderBy($fieldMap[$sortBy], $direction);
        } else {
            $query->orderBy('items.name');
        }

        $items = $query->paginate(12);

        $activeRole = Auth::user()->employee->user->active_role;
        $role = $activeRole == RoleName::PropertyCustodian->value ? 'pc' : 'admin';

        $items->setPath(config('app.frontend_url').'/'.$role.'/inventory/items');

        return $this->ok('Items fetched successfully.', $items);
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Item detail id invalid.');
        }

        $itemDetail = ItemDetail::with(['item', 'itemInventoryLogs' => function ($builder) {
            $builder->orderByDesc('created_at');
        }])->find($id);

        if (! $itemDetail) {
            return $this->notFound('Item detail does not exist.');
        }

        return $this->ok('Item detail fetched successfully.', $itemDetail);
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

        if (! Str::isUuid($data['item_detail_id'])) {
            return $this->badRequest('Item detail id invalid.');
        }

        $itemDetail = ItemDetail::find($data['item_detail_id']);

        if (! $itemDetail) {
            return $this->notFound('Item detail not found');
        }

        try {
            DB::transaction(function () use ($data, $itemDetail) {
                $stock = $itemDetail->stock + $data['quantity_change'];

                if ($stock < 0) {
                    throw new CustomValidationException('quantity_change', 'The stock cannot be negative.');
                }

                $itemDetail->update([
                    'stock' => $stock,
                ]);
                $itemDetail->itemInventoryLogs()->create([
                    'quantity_change' => $data['quantity_change'],
                    'type' => ItemInventoryLogType::Adjustment->value,
                    'note' => $data['note'],
                ]);
            });
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            \Log::error($throwable->getMessage());

            return $this->internalServerError('Something went wrong. Please try again later.');
        }

        $itemDetail->load(['item', 'itemInventoryLogs' => function ($builder) {
            $builder->orderByDesc('created_at');
        }]);

        return $this->ok('Item inventory updated successfully.', $itemDetail);
    }

    public function getItemsName(): JsonResponse
    {
        $items = Item::orderBy('name')->get();

        return $this->ok('Item', $items);
    }
}
