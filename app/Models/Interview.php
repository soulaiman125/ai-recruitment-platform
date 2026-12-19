<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Interview extends Model
{
    /** @use HasFactory<Factory<Interview>> */
    use HasFactory;

    public const TYPES = ['online', 'onsite', 'phone'];

    public const STATUSES = ['scheduled', 'completed', 'cancelled', 'no_show'];

    protected $fillable = [
        'application_id',
        'scheduled_by',
        'type',
        'scheduled_at',
        'duration_minutes',
        'location',
        'meeting_link',
        'notes',
        'feedback',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Application, $this> */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /** @return BelongsTo<User, $this> */
    public function scheduledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scheduled_by');
    }
}
