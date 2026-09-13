<?php

namespace App\Http\Controllers\HRIS;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class RoleController extends ApiController
{
    /**
     * Get All Roles
     */
    public function index(): JsonResponse
    {
        $roles = Role::all();

        return $this->ok('RoleName retrieved successfully.', RoleResource::collection($roles));
    }

    /**
     * Get Role with Permissions
     */
    public function showRoleWithPermissions(): JsonResponse
    {
        $query = Role::with('permissions');
        if (Auth::user()->hasRoleName(RoleName::HRPersonnel->value)) {
            $query->whereNotIn('name', [
                RoleName::Admin->value,
                RoleName::HRPersonnel->value,
            ]);
        }
        $roles = $query->get();

        return $this->ok(
            'RoleName & PermissionName fetched successfully.',
            RoleResource::collection($roles)
        );
    }
}
