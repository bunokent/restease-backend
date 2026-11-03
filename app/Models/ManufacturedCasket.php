<?php

// app/Models/ManufacturedCasket.php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManufacturedCasket extends Model
{
    const STATUS_PENDING = 'pending';

    const STATUS_CARPENTER_ACCEPTED = 'carpenter_accepted';

    const STATUS_CARPENTED = 'carpented';

    const STATUS_PAINTER_ACCEPTED = 'painter_accepted';

    const STATUS_PAINTED = 'painted';

    const STATUS_DESIGNER_ACCEPTED = 'designer_accepted';

    const STATUS_DONE = 'done';

    protected $fillable = [
    'casket_request_id',
    'created_by',
    'painted_by',
    'designed_by',
    'serial_num',
    'status',
    'carpented',
    'painted',
    'designed',
    'carpenter_accepted_at',
    'painter_accepted_at',
    'designer_accepted_at',
    'carpenter_image_path', 
    'painter_image_path',
    'designer_image_path',
];

    protected function casts(): array
    {
        return [
            'carpented' => 'datetime',
            'carpenter_accepted_at' => 'datetime',
            'painted' => 'datetime',
            'painter_accepted_at' => 'datetime',
            'designed' => 'datetime',
            'designer_accepted_at' => 'datetime',
        ];
    }

    public function casketRequest(): BelongsTo
    {
        return $this->belongsTo(CasketRequest::class, 'casket_request_id');
    }

    public function carpenter(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function painter(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'painted_by');
    }

    public function designer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'designed_by');
    }

    public function adminCreator(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_admin');
    }
}
