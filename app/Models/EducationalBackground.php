<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EducationalBackground extends Model
{
    protected $table = 'educational_backgrounds';

    protected $fillable = [
        'employee_id',
        'highest_attainment',
        'degree_or_program',
        'field_of_study',
        'strand',
        'institution',
        'start_year',
        'end_year',
        'honors',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
