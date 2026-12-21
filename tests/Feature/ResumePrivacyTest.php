<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\Resume;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ResumePrivacyTest extends TestCase
{
    use RefreshDatabase;

    private function examplePdf(): string
    {
        $pdf = <<<'PDF'
%PDF-1.4
1 0 obj
<< /Type /Catalog /Pages 2 0 R >>
endobj
2 0 obj
<< /Type /Pages /Kids [3 0 R] /Count 1 >>
endobj
3 0 obj
<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>
endobj
4 0 obj
<< /Length 111 >>
stream
BT /F1 12 Tf 50 700 Td (PHP developer with five years of experience building web applications in Laravel) Tj ET
endstream
endobj
5 0 obj
<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>
endobj
PDF;
        $pdf .= "\n";
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        for ($i = 1; $i <= 5; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", strpos($pdf, "$i 0 obj"));
        }
        $pdf .= "trailer\n<< /Root 1 0 R /Size 6 >>\nstartxref\n$xref\n%%EOF";

        return $pdf;
    }

    public function test_private_upload_owner_access_analysis_and_deletion(): void
    {
        config(['filesystems.default' => 's3']);
        if (getenv('TEST_DISPOSABLE_MINIO') === '1') {
            Storage::disk('s3')->getClient()->createBucket(['Bucket' => config('filesystems.disks.s3.bucket')]);
        } else {
            config(['filesystems.disks.s3.bucket' => 'fixture']);
            Storage::fake('s3');
        }
        Storage::fake('public');
        config(['services.ai_provider' => 'openai', 'services.openai.key' => 'fixture']);
        Http::preventStrayRequests();
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => [
            'content' => '{"overall_score":88,"extracted_skills":["PHP"]}',
        ]]]])]);
        $owner = User::factory()->create();
        $other = User::factory()->create();
        foreach ([$owner, $other] as $candidate) {
            $candidate->assignRole(Role::findOrCreate('candidate'));
            $candidate->candidateProfile()->create();
        }
        $pdf = $this->examplePdf();
        $this->actingAs($owner)->post(route('candidate.resumes.store'), [
            'file' => UploadedFile::fake()->createWithContent('cv.pdf', $pdf),
        ])->assertSessionHasNoErrors()->assertRedirect();
        $resume = Resume::sole();
        Storage::disk('s3')->assertExists($resume->file_path);
        Storage::disk('public')->assertMissing($resume->file_path);
        if (getenv('TEST_DISPOSABLE_MINIO') === '1') {
            $publicUrl = Storage::disk('s3')->url($resume->file_path);
            $this->assertStringContainsString('403', get_headers($publicUrl)[0]);
        }
        $url = route('candidate.resumes.download', $resume);
        $this->get($url)->assertDownload('cv.pdf');
        $this->actingAs($other)->get($url)->assertForbidden();
        $this->delete(route('candidate.resumes.destroy', $resume))->assertForbidden();
        $this->post(route('candidate.resumes.analyze', $resume))->assertForbidden();
        $this->actingAs($owner)->post(route('candidate.resumes.analyze', $resume))->assertRedirect();
        $this->assertDatabaseHas('resume_analyses', ['status' => 'completed', 'overall_score' => 88]);
        $this->assertDatabaseHas('candidate_skill_progress', ['candidate_id' => $owner->id, 'xp' => 10]);
        Http::assertSentCount(1);
        $this->delete(route('candidate.resumes.destroy', $resume))->assertRedirect();
        Storage::disk('s3')->assertMissing($resume->file_path);
    }

    public function test_free_review_matches_open_local_jobs_without_saving_guest_data(): void
    {
        Http::preventStrayRequests();
        $company = Company::create(['name' => 'Example Ltd', 'slug' => 'example']);
        $recruiter = $company->recruiters()->create(['user_id' => User::factory()->create()->id]);
        $factory = JobPosting::factory()->state([
            'company_id' => $company->id, 'recruiter_profile_id' => $recruiter->id,
            'skills' => ['PHP', 'Laravel'], 'status' => 'published', 'location' => 'Tangier, Morocco', 'deadline' => null,
        ]);
        $factory->create(['slug' => 'old', 'created_at' => now()->subDays(3)]);
        $factory->create(['slug' => 'new']);
        $factory->create(['status' => 'draft']);
        $factory->create(['status' => 'closed']);
        $factory->create(['deadline' => today()->subDay()]);
        $factory->create(['location' => 'Rabat']);
        $factory->create(['skills' => ['Excel']]);

        $file = fn () => UploadedFile::fake()->createWithContent('cv.pdf', $this->examplePdf());
        $this->postJson('/resume-preview', ['city' => 'Tanger', 'file' => $file()])
            ->assertOk()->assertJsonCount(2, 'jobs')->assertJsonPath('jobs.0.slug', 'new')
            ->assertJsonPath('jobs.0.matched', ['PHP', 'Laravel'])
            ->assertJsonPath('analysis.overall_score', 40)->assertJsonCount(2, 'analysis.extracted_skills');
        $this->assertDatabaseCount('resumes', 0);
        $this->postJson('/resume-preview', ['city' => 'Rabat', 'file' => UploadedFile::fake()->createWithContent('invalid.pdf', '%PDF-1.4 invalid')])->assertUnprocessable();

        $owner = User::factory()->create();
        $owner->assignRole(Role::findOrCreate('candidate'));
        $owner->candidateProfile()->create(['location' => 'Tanger']);
        config(['filesystems.default' => 's3', 'filesystems.disks.s3.bucket' => null, 'services.ai_provider' => 'gemini', 'services.gemini.key' => null]);
        $this->actingAs($owner)->post(route('candidate.resumes.store'), ['file' => $file()])->assertSessionHasNoErrors();
        $resume = Resume::sole();
        $this->assertSame('database', $resume->storageDisk());
        $this->assertDatabaseHas('resume_analyses', ['ai_provider' => 'local', 'status' => 'completed', 'overall_score' => 40]);
        $this->get(route('candidate.profile.edit'))->assertOk()->assertInertia(fn ($page) => $page->where('resumeScore', 40));
        $this->assertStringNotContainsString('PHP developer', DB::table('resume_documents')->value('payload'));
        $this->get(route('candidate.resumes.download', $resume))->assertDownload('cv.pdf');
        $this->post(route('candidate.resumes.analyze', $resume))->assertRedirect();
        $this->assertDatabaseHas('resume_analyses', ['ai_provider' => 'local', 'status' => 'completed', 'overall_score' => 40]);
        $this->get(route('candidate.dashboard'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('stats.resume_score', 40)->has('local_matches.jobs', 2)->where('local_matches.jobs.0.slug', 'new'));
        $this->delete(route('candidate.resumes.destroy', $resume))->assertRedirect();
        $this->assertDatabaseCount('resume_documents', 0);
        Http::assertNothingSent();
    }
}
