<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CandidateGoal extends Model
{
    protected $fillable = [
        'candidate_id',
        'title',
        'description',
        'status',
        'progress',
        'target_date',
    ];

    protected $casts = [
        'target_date' => 'date',
    ];

    /** @return BelongsTo<User, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'candidate_id');
    }
}
