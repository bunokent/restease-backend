<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Http\Resources\RequestResource;
use App\Models\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class PurchaseRequestController extends ApiController
{
    public function index(): JsonResponse
    {
        $requests = Request::with('employee')->withCount('requestItems')->orderBy('created_at')->get();

        return $this->ok('Purchase Orders fetched successfully.', RequestResource::collection($requests));
    }

    public function show(string $id): JsonResponse
    {
        if (Str::isUuid($id)) {
            $this->badRequest('Invalid ID format');
        }

        $request = Request::with(['employee', 'requestItems', 'requestItems.itemDetail' => function ($builder) {
            $builder->with('item');
        }])->find($id);

        return $this->ok('Purchase Order fetched successfully.', new RequestResource($request));
    }

    public function getPendingRequests(): JsonResponse
    {
        $requests = Request::with(['employee'])->withCount('requestItems')->where('status', 'pending')->get();

        return $this->ok('Purchase Requests fetched successfully.', $requests);
    }
}
