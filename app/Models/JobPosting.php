<?php

namespace App\Models;

use Database\Factories\JobPostingFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property list<string>|null $skills
 * @property bool $is_demo
 */
class JobPosting extends Model
{
    /** @use HasFactory<JobPostingFactory> */
    use HasFactory;

    public const EMPLOYMENT_TYPES = ['full-time', 'part-time', 'contract', 'internship'];

    public const WORK_MODES = ['remote', 'onsite', 'hybrid'];

    public const EXPERIENCE_LEVELS = ['junior', 'mid', 'senior'];

    public const STATUSES = ['draft', 'published', 'paused', 'closed'];

    protected $fillable = [
        'company_id',
        'recruiter_profile_id',
        'title',
        'slug',
        'description',
        'requirements',
        'skills',
        'location',
        'employment_type',
        'work_mode',
        'experience_level',
        'salary_min',
        'salary_max',
        'status',
        'deadline',
    ];

    /**
     * كنستعملو الـ slug فـ الـ URL عوض الـ id.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    protected function casts(): array
    {
        return [
            'skills' => 'array',
            'is_demo' => 'boolean',
            'salary_min' => 'decimal:2',
            'salary_max' => 'decimal:2',
            // Serialize as Y-m-d so <input type="date"> can consume it directly.
            'deadline' => 'date:Y-m-d',
        ];
    }

    /** @return BelongsTo<Company, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /** @return BelongsTo<RecruiterProfile, $this> */
    public function recruiter(): BelongsTo
    {
        return $this->belongsTo(RecruiterProfile::class, 'recruiter_profile_id');
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * The candidates who bookmarked this posting.
     *
     * @return BelongsToMany<CandidateProfile, $this>
     */
    public function savedBy(): BelongsToMany
    {
        return $this->belongsToMany(CandidateProfile::class, 'saved_jobs')
            ->withTimestamps();
    }
}
