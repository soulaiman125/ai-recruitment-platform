<?php

namespace Tests\Feature;

use App\Models\Resume;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ResumePrivacyTest extends TestCase
{
    use RefreshDatabase;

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
}
