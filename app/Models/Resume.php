<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Resume extends Model
{
    /** @use HasFactory<Factory<Resume>> */
    use HasFactory;

    protected $hidden = ['file_path', 'parsed_text'];

    public function storageDisk(): string
    {
        // Legacy uploads keep their original path until migrated.
        return match (true) {
            str_starts_with($this->file_path, 'resumes/') => 'public',
            str_starts_with($this->file_path, 'private-resumes/s3/') => 's3',
            str_starts_with($this->file_path, 'private-resumes/database/') => 'database',
            default => 'local',
        };
    }

    protected $fillable = [
        'candidate_profile_id',
        'title',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'parsed_text',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    /** @return BelongsTo<CandidateProfile, $this> */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(CandidateProfile::class, 'candidate_profile_id');
    }

    /** @return HasOne<ResumeAnalysis, $this> */
    public function analysis(): HasOne
    {
        return $this->hasOne(ResumeAnalysis::class);
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }
}
