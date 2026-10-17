<?php

declare(strict_types=1);

namespace App\Http\Controllers\HRIS;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\HRIS\CreatePayRateRequest;
use App\Http\Requests\HRIS\UpdatePayRateRequest;
use App\Models\PayRate;
use App\Models\Role;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PayRateController extends ApiController
{
    /**
     * Get All Pay Rates (grouped client-side by role) & the eligible roles.
     */
    public function index(): JsonResponse
    {
        $user = Auth::user();
        if (! $user->hasRoleName(RoleName::Admin->value) && ! $user->hasRoleName(RoleName::HRPersonnel->value)) {
            return $this->unauthorized();
        }

        $payRates = PayRate::with(['role', 'createdBy'])
            ->orderByDesc('effective_from')
            ->get();

        $roleOrder = array_flip(RoleName::payrollRoles());

        $roles = Role::whereIn('name', RoleName::payrollRoles())
            ->get()
            ->sortBy(fn (Role $role) => $roleOrder[$role->name] ?? PHP_INT_MAX)
            ->values();

        return $this->ok('Pay rates fetched successfully.', [
            'pay_rates' => $payRates,
            'roles' => $roles,
        ]);
    }

    /**
     * Create a new Pay Rate.
     */
    public function create(CreatePayRateRequest $request): JsonResponse
    {
        $data = $request->validated();

        $overlap = $this->assertNoOverlap(
            (int) $data['role_id'],
            $data['effective_from'],
            $data['effective_to'] ?? null
        );

        if ($overlap !== null) {
            return $overlap;
        }

        try {
            $payRate = PayRate::create([
                'role_id' => $data['role_id'],
                'day_rate' => $data['day_rate'],
                'night_rate' => $data['night_rate'] ?? null,
                'effective_from' => $data['effective_from'],
                'effective_to' => $data['effective_to'] ?? null,
                'created_by' => Auth::user()?->employee?->id,
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to create pay rate', [
                'message' => $throwable->getMessage(),
                'payload' => $data,
            ]);

            return $this->internalServerError('Something went wrong while creating the pay rate.');
        }

        return $this->created(
            'Pay rate created successfully.',
            $payRate->load(['role', 'createdBy'])
        );
    }

    /**
     * Update an existing Pay Rate.
     */
    public function update(UpdatePayRateRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid pay rate ID');
        }

        $payRate = PayRate::find($id);

        if (! $payRate) {
            return $this->notFound('Pay rate not found.');
        }

        $data = $request->validated();

        $overlap = $this->assertNoOverlap(
            (int) $data['role_id'],
            $data['effective_from'],
            $data['effective_to'] ?? null,
            $payRate->id
        );

        if ($overlap !== null) {
            return $overlap;
        }

        try {
            $payRate->update([
                'role_id' => $data['role_id'],
                'day_rate' => $data['day_rate'],
                'night_rate' => $data['night_rate'] ?? null,
                'effective_from' => $data['effective_from'],
                'effective_to' => $data['effective_to'] ?? null,
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to update pay rate', [
                'message' => $throwable->getMessage(),
                'payload' => $data,
            ]);

            return $this->internalServerError('Something went wrong while updating the pay rate.');
        }

        return $this->ok(
            'Pay rate updated successfully.',
            $payRate->fresh()->load(['role', 'createdBy'])
        );
    }

    /**
     * Ensure the given period does not overlap an existing rate for the same role.
     */
    private function assertNoOverlap(
        int $roleId,
        string $effectiveFrom,
        ?string $effectiveTo,
        ?string $ignoreId = null
    ): ?JsonResponse {
        $from = Carbon::parse($effectiveFrom)->format('Y-m-d');
        $to = $effectiveTo !== null
            ? Carbon::parse($effectiveTo)->format('Y-m-d')
            : '9999-12-31';

        $query = PayRate::where('role_id', $roleId)
            ->whereDate('effective_from', '<=', $to)
            ->where(function ($builder) use ($from) {
                $builder->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $from);
            });

        if ($ignoreId !== null) {
            $query->where('id', '!=', $ignoreId);
        }

        if ($query->exists()) {
            return $this->unprocessableEntity([
                'errors' => [
                    'effective_from' => ['This pay rate period overlaps an existing pay rate for the selected role.'],
                ],
            ]);
        }

        return null;
    }
}
