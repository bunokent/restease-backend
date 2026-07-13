<?php

namespace App\Http\Controllers\HRIS;

use App\Http\Controllers\ApiController;
use App\Http\Resources\HRIS\RolePermissionResource;
use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RoleController extends ApiController
{
    /**
     * Get All Roles
     */
    public function index(): JsonResponse
    {
        $roles = Role::all();
        return $this->ok("RoleName retrieved successfully.", RoleResource::collection($roles));
    }

    /**
     * Get Role with Permissions
     */
    public function showRoleWithPermissions(): JsonResponse
    {
        $rolePermissions = Role::with('permissions:id,name')->get();

        return $this->ok(
            'RoleName & PermissionName fetched successfully.',
            RolePermissionResource::collection($rolePermissions)
        );
    }
}
