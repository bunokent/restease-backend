<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;


    
#[Fillable([
    'title',
    'content',
    'publish_date',
    'expiry_date',
    'status',
    'is_pinned',
])]

class Announcement extends Model
{
}