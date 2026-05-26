<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'user_id',
    'code',
    'active_role',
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
    'created_at',
])]
class Employee extends Model
{
    //
}
