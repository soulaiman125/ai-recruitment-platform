<?php

namespace Tests\Feature;

use App\Models\JobPosting;
use App\Models\User;
use Database\Seeders\PreviewJobsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CandidateJourneyTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_verified_candidates_can_use_demo_jobs(): void
    {
        $this->seed(PreviewJobsSeeder::class);
        $this->seed(PreviewJobsSeeder::class);
        $this->assertDatabaseCount('job_postings', 5);
        $user = User::factory()->unverified()->create();
        $user->assignRole(Role::findOrCreate('candidate', 'web'));
        $user->candidateProfile()->create(['location' => 'Rabat']);
        $this->actingAs($user);
        $this->get('/settings/profile')->assertRedirect(route('verification.notice'));
        $job = JobPosting::firstOrFail();
        foreach (['/candidate/dashboard', '/candidate/profile', '/candidate/jobs', '/candidate/resumes'] as $url) {
            $this->get($url)->assertRedirect(route('verification.notice'));
        }
        $this->post(route('candidate.jobs.apply', $job))->assertRedirect(route('verification.notice'));
        $user->markEmailAsVerified();
        foreach (['/candidate/dashboard', '/candidate/profile', '/candidate/jobs', '/candidate/resumes'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post(route('candidate.jobs.apply', $job))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseCount('notifications', 0);
    }
}
