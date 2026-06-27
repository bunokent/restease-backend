<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'user_id',
    'status',
    'employment_status',
    'f_name',
    'l_name',
    'm_name',
    'sex',
    'dob',
    'civil_status',
    'contact_number',
    'address',
])]
class Employee extends Model
{
    use HasUuids;

    const UPDATED_AT = null;

    public function hasRole(int $roleId): bool {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('id', $roleId);
        }

        return $this->roles()->where('id', $roleId)->exists();
    }

    public function hasRoleName(string $roleName): bool {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('name', $roleName);
        }

        return $this->roles()->where('name', $roleName)->exists();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'employee_roles');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
