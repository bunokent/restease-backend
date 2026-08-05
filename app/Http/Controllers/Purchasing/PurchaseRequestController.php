<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Models\Request;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Str;

class PurchaseRequestController extends ApiController
{
    public function index(): JsonResponse
    {
        $requests = Request::withCount('requestItems')->orderBy('created_at')->get();

        return $this->ok('Purchase Orders fetched successfully.', $requests);
    }

    public function show(string $id): JsonResponse
    {
        if (Str::isUuid($id)) {
            $this->badRequest('Invalid ID format');
        }

        $request = Request::with(['employee', 'requestItems', 'requestItems.itemDetail' => function ($builder) {
            $builder->with('item');
        }])->find($id);

        return $this->ok('Purchase Order fetched successfully.', $request);
    }

    public function convertToPOIndex(HttpRequest $request): JsonResponse
    {
        $ids = $request->query('ids', '');

        if ($ids === '') {
            return $this->badRequest('No IDs provided');
        }

        $arrayIds = explode(',', $ids);

        foreach ($arrayIds as $id) {
            if (! Str::isUuid($id)) {
                return $this->badRequest('Invalid ID format');
            }
        }

        $requests = Request::with(['requestItems', 'requestItems.itemDetail' => function ($builder) {
            $builder->with('item');
        }])->whereIn('id', $arrayIds)->get();
        $suppliers = Supplier::with(['supplierItems', 'itemDetails', 'itemDetails.item'])->get();

        return $this->ok('Convert to PO data fetched successfully.', [
            'requests' => $requests,
            'suppliers' => $suppliers,
        ]);
    }
}
