<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Models\Request;
use Illuminate\Http\JsonResponse;

class PurchaseOrderController extends ApiController
{
    public function index(): JsonResponse
    {
        $requests = Request::with(['requestItems', 'requestItems.itemDetail' => function ($builder) {
            $builder->with('item');
        }])->get();

        return $this->ok('Purchase Orders fetched successfully.', $requests);
    }
}
