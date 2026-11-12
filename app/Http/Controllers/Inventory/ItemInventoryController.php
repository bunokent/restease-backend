<?php

namespace App\Http\Controllers\Inventory;

use App\Actions\GenerateItemNumber;
use App\Actions\UpdateStock;
use App\Actions\ValidateQuantity;
use App\Enums\CasketInventoryLogType;
use App\Enums\ItemInventoryLogType;
use App\Enums\ItemType;
use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Inventory\AdjustItemInventoryLogs;
use App\Http\Requests\Inventory\CreateItemRequest;
use App\Http\Requests\Inventory\UpdateItemRequest;
use App\Models\Casket;
use App\Models\Item;
use App\Models\ItemDetail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ItemInventoryController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $search = $request->query('search', '');
        $wake = $request->query('wake', 'all');
        $sort = $request->query('sort', '');
        $dir = strtolower((string) $request->query('dir', 'asc')) === 'desc' ? 'desc' : 'asc';

        $query = ItemDetail::with('item')
            ->join('items', 'item_details.item_id', '=', 'items.id')
            ->select('item_details.*')
            ->whereNot('items.type', ItemType::Casket->value);

        if (! empty($search)) {
            $term = strtolower($search).'%';
            $query->where(function ($inner) use ($term) {
                $inner->whereRaw('LOWER(items.name) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(item_details.item_number) LIKE ?', [$term]);
            });
        }

        // Wake / non-wake filter.
        if ($wake === 'wake') {
            $query->where('items.is_wake_item', true);
        } elseif ($wake === 'non_wake') {
            $query->where('items.is_wake_item', false);
        }

        // Sortable columns (item name / description / stock); the default is the
        // stock-first ordering used by the inventory list.
        match ($sort) {
            'name' => $query->orderBy('items.name', $dir),
            'description' => $query->orderBy('item_details.description', $dir),
            'stock' => $query->orderBy('item_details.stock', $dir),
            default => $query->orderByDesc('item_details.stock')->orderBy('items.name'),
        };

        $items = $query->paginate(8);

        $activeRole = Auth::user()->employee->user->active_role;
        $role = $activeRole == RoleName::PropertyCustodian->value ? 'pc' : 'admin';

        $items->setPath(config('app.frontend_url').'/'.$role.'/inventory/items');

        // Stats mirror the list above: casket-type items are excluded, so the
        // "Restock Low Items" badge only counts non-casket item details.
        $itemDetailScope = fn () => ItemDetail::whereHas('item', function ($query) {
            $query->where('type', '!=', ItemType::Casket->value);
        });

        $out = $itemDetailScope()->where('stock', '=', 0)->count();
        $low = $itemDetailScope()->where('stock', '>', 0)
            ->whereColumn('stock', '<=', 'item_details.rop')->count();
        $healthy = $itemDetailScope()->whereColumn('stock', '>', 'item_details.rop')->count();

        return $this->ok('Items fetched successfully.', [
            ...$items->toArray(),
            'stats' => [
                'out' => $out,
                'low' => $low,
                'healthy' => $healthy,
            ],

        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Item detail id invalid.');
        }

        $itemDetail = ItemDetail::with(['item', 'casket'])->find($id);

        if (! $itemDetail) {
            return $this->notFound('Item detail does not exist.');
        }

        if ($itemDetail->item && $itemDetail->item->type === ItemType::Casket->value) {
            return $this->notFound('Item detail does not exist.');
        }

        $logsQuery = $itemDetail->itemInventoryLogs()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->with(['request', 'delivery', 'returnSlip', 'purchaseOrder']);

        if ($request->filled('month') && $request->query('month') !== 'all') {
            $monthVal = $request->query('month');
            $monthMap = [
                'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
                'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
                'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
            ];
            $monthNum = $monthMap[strtolower(trim($monthVal))] ?? (is_numeric($monthVal) ? (int) $monthVal : null);
            if ($monthNum) {
                $logsQuery->whereMonth('created_at', $monthNum);
            }
        }
        if ($request->filled('year') && $request->query('year') !== 'all') {
            $logsQuery->whereYear('created_at', $request->query('year'));
        }

        $logs = $logsQuery->paginate(8);

        $itemDetail->setRelation('itemInventoryLogs', $logs);

        return $this->ok('Item detail fetched successfully.', $itemDetail);
    }

    public function showItemDetail(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Item detail id invalid.');
        }

        $itemDetail = ItemDetail::with(['item', 'casket'])->find($id);

        if (! $itemDetail) {
            return $this->notFound('Item detail does not exist.');
        }

        return $this->ok('Item detail fetched successfully.', $itemDetail);
    }

    public function create(CreateItemRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            DB::transaction(function () use ($data, $request) {
                foreach ($data['items'] as $index => $reqItem) {
                    // Items linked to a casket are always a casket measured in pieces.
                    $isCasketLink = filled($reqItem['casket_id'] ?? null);

                    if ($reqItem['item_id'] === null) {
                        $item = Item::create([
                            'name' => $reqItem['item_name'],
                            'type' => $isCasketLink ? ItemType::Casket->value : ItemType::Standard->value,
                            'unit' => $isCasketLink ? 'piece' : $reqItem['item_unit'],
                            'is_wake_item' => $reqItem['is_wake_item'] ?? false,
                        ]);

                    } else {
                        $item = Item::findOrFail($reqItem['item_id']);
                        if (isset($reqItem['is_wake_item'])) {
                            $item->update(['is_wake_item' => $reqItem['is_wake_item']]);
                        }
                    }

                    if ($isCasketLink) {
                        app(ValidateQuantity::class)->execute(
                            unit: 'piece',
                            quantity: (float) $reqItem['rop'],
                            field: "items.{$index}.rop",
                            verb: 'entered',
                        );
                    }

                    $imagePath = $request->hasFile("items.{$index}.image")
                        ? $request->file("items.{$index}.image")->store('item_images', 'public')
                        : null;

                    $item->itemDetails()->create([
                        'item_number' => app(GenerateItemNumber::class)->execute(),
                        'description' => $reqItem['description'],
                        'rop' => $reqItem['rop'],
                        'casket_id' => $reqItem['casket_id'] ?? null,
                        'image' => $imagePath,
                    ]);

                    // Linking a casket to an item turns it into a purchased
                    // casket, which is the only kind that can be restocked.
                    if ($isCasketLink) {
                        Casket::whereKey($reqItem['casket_id'])->update([
                            'is_purchasable' => true,
                        ]);
                    }
                }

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

        return $this->created('Item created successfully.');
    }

    public function adjust(AdjustItemInventoryLogs $request): JsonResponse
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
                // A fractional adjustment is invalid for discrete units (piece, box, ...).
                app(ValidateQuantity::class)->execute(
                    unit: $itemDetail->item?->unit,
                    quantity: (float) $data['quantity_change'],
                    field: 'quantity_change',
                    verb: 'adjusted',
                );

                $stock = $itemDetail->stock + $data['quantity_change'];

                if ($stock < 0) {
                    throw new CustomValidationException('quantity_change', 'The stock cannot be negative.');
                }

                app(UpdateStock::class)->execute(
                    itemDetail: $itemDetail,
                    stockChange: (float) $data['quantity_change'],
                    logType: ItemInventoryLogType::Adjustment->value,
                    casketLogType: CasketInventoryLogType::Adjustment,
                    note: $data['note'],
                );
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

    public function update(UpdateItemRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($data['item_detail_id'])) {
            return $this->badRequest('Item detail id invalid.');
        }

        try {
            DB::transaction(function () use ($data, $request) {
                $itemDetail = ItemDetail::with('item')->find($data['item_detail_id']);

                if (Item::whereRaw('LOWER(name) = ?', [strtolower($data['name'])])
                    ->whereNot('id', $itemDetail->item->id)
                    ->exists()) {
                    throw new CustomValidationException('name', 'Name already exists.');
                }

                if (ItemDetail::whereRaw('LOWER(description) = ?', [strtolower($data['description'])])
                    ->whereNot('id', $itemDetail->id)
                    ->exists()) {
                    throw new CustomValidationException('description', 'Description already exists.');
                }

                $isCasketItem = $itemDetail->item->type === ItemType::Casket->value;

                // A fractional reorder point is invalid for discrete units (piece, box, ...).
                app(ValidateQuantity::class)->execute(
                    unit: $isCasketItem
                        ? $itemDetail->item->unit
                        : ($data['unit'] ?? $itemDetail->item->unit),
                    quantity: (float) $data['rop'],
                    field: 'rop',
                    verb: 'entered',
                );

                // A new upload replaces the old image; an explicit removal clears it.
                $imagePayload = [];

                if ($request->hasFile('image')) {
                    if ($itemDetail->image) {
                        Storage::disk('public')->delete($itemDetail->image);
                    }

                    $imagePayload['image'] = $request->file('image')->store('item_images', 'public');
                } elseif ($request->boolean('remove_image')) {
                    if ($itemDetail->image) {
                        Storage::disk('public')->delete($itemDetail->image);
                    }

                    $imagePayload['image'] = null;
                }

                if ($itemDetail->description === $data['description']) {
                    $itemDetail->update([
                        'rop' => $data['rop'],
                        ...$imagePayload,
                    ]);
                } else {
                    $itemDetail->update([
                        'description' => trim($data['description']),
                        'rop' => $data['rop'],
                        ...$imagePayload,
                    ]);
                }

                $itemPayload = [
                    'name' => trim($data['name']),
                ];

                // Casket-linked items only ever update name, description, and rop.
                if (! $isCasketItem) {
                    $itemPayload['type'] = $data['type'] ?? $itemDetail->item->type;
                    $itemPayload['unit'] = $data['unit'] ?? $itemDetail->item->unit;
                    $itemPayload['is_wake_item'] = $data['is_wake_item'] ?? $itemDetail->item->is_wake_item;
                }

                $itemDetail->item()->update($itemPayload);
            });
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            \Illuminate\Log\log($throwable->getMessage());

            return $this->internalServerError('Something went wrong. Please try again later.');
        }

        return $this->ok('Item inventory updated successfully.');
    }

    public function getItemsName(): JsonResponse
    {
        $items = Item::where('type', '!=', ItemType::Casket->value)
            ->orderBy('name')
            ->get();

        return $this->ok('Item', $items);
    }

    public function countLowStockItems(): JsonResponse
    {
        $numberOfLowStocks = ItemDetail::whereColumn('rop', '>=', 'stock')->count();

        return $this->ok('Low stock count fetched.', $numberOfLowStocks);
    }
}
