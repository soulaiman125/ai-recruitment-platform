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
        $this->assertDatabaseCount('job_postings', 50);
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
        $user->candidateProfile()->update(['skills' => ['PHP', 'Laravel']]);
        $this->get('/candidate/jobs')->assertInertia(fn ($page) => $page->where('matchSource', 'Profile')->where('jobs.0.ai_match.score', 100)->where('jobs.49.ai_match.score', 0));
        $this->get('/candidate/jobs/practice-php-developer')->assertInertia(fn ($page) => $page->where('job.ai_match.score', 50));
        foreach (['/candidate/dashboard', '/candidate/profile', '/candidate/jobs', '/candidate/resumes'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post(route('candidate.jobs.apply', $job))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('applications', 1);
        $this->get('/candidate/jobs?hide_applied=1')->assertInertia(fn ($p) => $p->has('jobs', 49)->where('matchCounts.all', 49));
        $this->get('/candidate/jobs?match=strong')->assertInertia(fn ($p) => $p->where('matchCounts.all', 50)->where('jobs.0.ai_match.score', 100)->where('filters.match', 'strong'));
        $this->get('/candidate/jobs?match=medium&search=git')->assertInertia(fn ($p) => $p->where('jobs.0.ai_match.score', 50));
        $this->get('/candidate/jobs?search=ATLAS%20digital')->assertInertia(fn ($p) => $p->has('jobs', 9));
        $this->get('/candidate/jobs?match=low')->assertInertia(fn ($p) => $p->where('jobs.0.ai_match.score', 0));
        $this->get('/candidate/jobs?match=unknown')->assertInertia(fn ($p) => $p->has('jobs', 50)->where('filters.match', null));
        config(['services.ai_provider' => 'gemini', 'services.gemini.key' => null]);
        $this->postJson('/candidate/ai-coach/ask', ['message' => 'Which jobs match?'])->assertOk()->assertSee('Laravel Intern')->assertSee('100%');
        $this->postJson('/candidate/ai-coach/ask', ['message' => 'Interview practice'])->assertOk()->assertSee('Practice question');
        $this->assertDatabaseCount('notifications', 0);
    }
}
