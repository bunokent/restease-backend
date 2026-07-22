<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class SupplierItemController extends ApiController
{
    public function index(string $id): JsonResponse
    {
        if (!Str::isUuid($id)) {
            return $this->badRequest('Invalid supplier id');
        }

        $supplier = Supplier::find($id);

        if (!$supplier) {
            return $this->notFound('Supplier not found');
        }

        return $this->ok('Supplier items fetched successfully', $supplier->items()->get());
    }
}
