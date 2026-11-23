<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manufacturing;

use App\Http\Controllers\ApiController;
use App\Http\Controllers\Manufacturing\Concerns\HandlesManufacturing;
use App\Http\Resources\Manufacturing\DashboardCasketRequest;
use App\Models\CasketRequest;
use App\Models\ManufacturedCasket;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DashboardController extends ApiController
{
    use HandlesManufacturing;

    public function carpenterDashboard(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can access this dashboard.');
        }
        $employee = $user->employee;
        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with(['casket', 'manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer'])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where(function ($inner) use ($employee) {
                        $inner->where('status', ManufacturedCasket::STATUS_PENDING)->orWhere('created_by', $employee->id);
                    });
            })
            ->orderByDesc('is_urgent')
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    public function painterDashboard(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can access this dashboard.');
        }
        $employee = $user->employee;
        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with(['casket', 'manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer'])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where(function ($inner) use ($employee) {
                        $inner->whereIn('status', [ManufacturedCasket::STATUS_CARPENTED, ManufacturedCasket::STATUS_PAINTER_ACCEPTED])
                            ->orWhere('painted_by', $employee->id);
                    });
            })
            ->orderByDesc('is_urgent')
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    public function designerDashboard(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can access this dashboard.');
        }
        $employee = $user->employee;
        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with(['casket', 'manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer'])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where(function ($inner) use ($employee) {
                        $inner->whereIn('status', [ManufacturedCasket::STATUS_PAINTED, ManufacturedCasket::STATUS_DESIGNER_ACCEPTED])
                            ->orWhere('designed_by', $employee->id);
                    });
            })
            ->orderByDesc('is_urgent')
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    public function carpenterHistory(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can view their history.');
        }
        $employee = $user->employee;
        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with(['casket', 'manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer'])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])->where('created_by', $employee->id);
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    public function painterHistory(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can view their history.');
        }
        $employee = $user->employee;
        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with(['casket', 'manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer'])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])->where('painted_by', $employee->id);
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    public function designerHistory(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user || ! $user->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can view their history.');
        }
        $employee = $user->employee;
        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with(['casket', 'manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer'])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])->where('designed_by', $employee->id);
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }
}
