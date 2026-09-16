<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Resources\RequestResource;
use App\Models\PurchaseOrder;
use App\Models\Request;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class PurchaseRequestController extends ApiController
{
    public function index(HttpRequest $request): JsonResponse
    {
        $status = $request->query('status', 'pending');

        $validStatus = ['all', 'pending', 'declined', 'approved', 'completed'];

        if (! in_array($status, $validStatus)) {
            $status = 'pending';
        }

        $requests = Request::with('employee')
            ->where('requests.status', $status)
            ->withCount('requestItems')
            ->withMin('requestItems as earliest_needed_at', 'needed_at')
            ->orderBy('earliest_needed_at')
            ->paginate(8);

        $activeRole = Auth::user()->active_role;

        if ($activeRole == RoleName::PropertyCustodian->value) {
            $role = 'pc';
        } elseif ($activeRole == RoleName::Admin->value) {
            $role = 'admin';
        } else {
            return $this->forbidden();
        }

        $requests->setPath(config('app.frontend_url').'/'.$role.'/puchase-requests');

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

        return $this->ok('Purchase Order fetched successfully.', new RequestResource($request));
    }

    public function getPendingRequests(): JsonResponse
    {
        $requests = Request::with(['employee'])->withCount('requestItems')->where('status', 'pending')->get();

        return $this->ok('Purchase Requests fetched successfully.', $requests);
    }

    public function countPendingRequests(): JsonResponse
    {
        $numOfPendingRequest = Request::where('status', 'pending')->count();

        return $this->ok('Purchase Requests fetched successfully.', $numOfPendingRequest);
    }

    public function convertToPOIndex(HttpRequest $request): JsonResponse
    {
        $id = $request->query('id', '');

        if (empty($id) || ! Str::isUuid($id)) {
            return $this->badRequest('Invalid ID format');
        }

        $req = Request::with(['requestItems' => function ($builder) {
            $builder->where('status', 'pending');
        }, 'requestItems.itemDetail', 'requestItems.itemDetail.item'])->find($id);

        $suppliers = Supplier::with(['itemDetails', 'itemDetails.item'])->get();

        return $this->ok('Data fetched successfully.', [
            'request' => $req,
            'suppliers' => $suppliers,
        ]);
    }

    public function getDraftPOs(HttpRequest $request): JsonResponse
    {
        $id = $request->query('id', '');

        if (empty($id) || ! Str::isUuid($id)) {
            return $this->badRequest('Invalid ID format');
        }

        $purchaseOrder = PurchaseOrder::where('supplier_id', $id)->where('status', 'draft')->get();

        return $this->ok('Data fetched successfully.', $purchaseOrder);
    }
}
