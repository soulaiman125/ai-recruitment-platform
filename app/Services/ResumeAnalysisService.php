<?php

namespace App\Services;

use App\Events\ResumeAnalysisCompleted;
use App\Models\JobPosting;
use App\Models\Resume;
use App\Models\ResumeAnalysis;
use App\Services\AI\AiProvider;
use Illuminate\Support\Facades\Log;
use Smalot\PdfParser\Parser;
use Throwable;

class ResumeAnalysisService
{
    /**
     * Below this many characters a PDF is almost certainly a scanned image with
     * no text layer, and there is nothing for the model to read.
     */
    private const MIN_USABLE_CHARS = 40;

    public function __construct(
        private readonly AiProvider $provider,
        private readonly Parser $parser,
    ) {}

    /**
     * Analyze a resume and persist the result, optionally against the job it
     * targets. Throws {@see ResumeAnalysisException} with a message safe to show
     * the candidate, having first recorded the failure on the analysis row.
     *
     * @throws ResumeAnalysisException
     */
    public function analyze(Resume $resume, ?JobPosting $job = null): ResumeAnalysis
    {
        // A re-analysis reuses the existing row, so a resume never accumulates
        // more than the one analysis its `hasOne` promises.
        $analysis = ResumeAnalysis::firstOrCreate(['resume_id' => $resume->id], ['status' => 'pending']);

        $local = $this->provider->name() !== 'ollama' && blank(config('services.'.$this->provider->name().'.key'));
        $analysis->update([
            'status' => 'processing',
            'ai_provider' => $local ? 'local' : $this->provider->name(),
        ]);

        try {
            $text = $this->resumeText($resume);

            $result = $local ? (new LocalResumeReview)->analyze($text) : $this->provider->analyzeResume($text, $job?->description);

            $analysis->update([
                ...$result,
                'status' => 'completed',
                'analyzed_at' => now(),
            ]);

            event(new ResumeAnalysisCompleted(
                $resume,
                $analysis->fresh(),
            ));
        } catch (Throwable $e) {
            // The row records the attempt so the UI can offer a retry, and the
            // real cause goes to the log rather than to the candidate.
            $analysis->update([
                'status' => 'failed',
                'analyzed_at' => now(),
            ]);

            Log::error('Resume analysis failed.', [
                'resume_id' => $resume->id,
                'provider' => $this->provider->name(),
                'exception' => $e,
            ]);

            throw new ResumeAnalysisException($this->friendlyMessage($e), previous: $e);
        }

        return $analysis;
    }

    /**
     * Score how well a resume fits a job posting, or null when there is nothing
     * to score against. A scoring failure is deliberately swallowed: the score
     * is a nice-to-have on someone's job application, never a reason to fail it.
     */
    public function matchScore(Resume $resume, JobPosting $job): ?int
    {
        $description = trim((string) $job->description);

        /** @var ResumeAnalysis|null $analysis */
        $analysis = $resume->analysis;

        // Only a completed analysis guarantees `parsed_text` is populated, and
        // a job with no description gives the model nothing to match against.
        if ($analysis?->ai_provider === 'local') {
            return $this->matchDetails($resume, $job)['score'] ?? null;
        }

        if ($analysis?->status !== 'completed' || $description === '') {
            return null;
        }

        $text = trim((string) $resume->parsed_text);

        if ($text === '') {
            return null;
        }

        try {
            return $this->provider->matchResumeToJob($text, $description);
        } catch (Throwable $e) {
            Log::warning('Match scoring failed.', [
                'resume_id' => $resume->id,
                'job_posting_id' => $job->id,
                'provider' => $this->provider->name(),
                'exception' => $e,
            ]);

            return null;
        }
    }

    /**
     * Explain a job match from persisted analysis data without another paid
     * model call. The application queue still owns the authoritative AI score.
     *
     * @return array{score:int,matched_skills:list<string>,missing_skills:list<string>,extra_skills:list<string>,explanation:string}|null
     */
    public function matchDetails(Resume $resume, JobPosting $job): ?array
    {
        $analysis = $resume->analysis;

        if ($analysis?->status !== 'completed') {
            return null;
        }

        $candidateSkills = $this->normalizedSkills($analysis->extracted_skills);
        $jobSkills = $this->normalizedSkills($job->skills);

        if ($jobSkills === []) {
            return null;
        }

        $matched = array_values(array_intersect($jobSkills, $candidateSkills));
        $missing = array_values(array_diff($jobSkills, $candidateSkills));
        $extra = array_values(array_diff($candidateSkills, $jobSkills));
        $score = (int) round(count($matched) / count($jobSkills) * 100);

        return [
            'score' => $score,
            'matched_skills' => $matched,
            'missing_skills' => $missing,
            'extra_skills' => array_slice($extra, 0, 10),
            'explanation' => $missing === []
                ? __('Your skills cover every requirement listed for this role.')
                : __('Your strongest overlap is :skills. Build evidence for :missing next.', [
                    'skills' => $matched === [] ? __('no explicitly listed skills') : implode(', ', $matched),
                    'missing' => implode(', ', $missing),
                ]),
        ];
    }

    /**
     * @param  list<string>  $profileSkills
     * @param  iterable<JobPosting>  $jobs
     * @return array<int, array{score:int,matched_skills:list<string>,missing_skills:list<string>,extra_skills:list<string>,explanation:string}|null>
     */
    public function batchMatchDetails(?Resume $resume, iterable $jobs, array $profileSkills = []): array
    {
        $analysis = $resume?->analysis;
        $candidateSkills = $this->normalizedSkills($analysis?->status === 'completed' ? ($analysis->extracted_skills ?? []) : $profileSkills);
        if ($candidateSkills === [] && $analysis?->status !== 'completed') {
            return [];
        }
        $results = [];

        foreach ($jobs as $job) {
            $jobSkills = $this->normalizedSkills($job->skills);

            if ($jobSkills === []) {
                $results[$job->id] = null;

                continue;
            }

            $matched = array_values(array_intersect($jobSkills, $candidateSkills));
            $missing = array_values(array_diff($jobSkills, $candidateSkills));
            $extra = array_values(array_diff($candidateSkills, $jobSkills));
            $score = (int) round(count($matched) / count($jobSkills) * 100);

            $results[$job->id] = [
                'score' => $score,
                'matched_skills' => $matched,
                'missing_skills' => $missing,
                'extra_skills' => array_slice($extra, 0, 10),
                'explanation' => $missing === []
                    ? __('Your skills cover every requirement listed for this role.')
                    : __('Your strongest overlap is :skills. Build evidence for :missing next.', [
                        'skills' => $matched === [] ? __('no explicitly listed skills') : implode(', ', $matched),
                        'missing' => implode(', ', $missing),
                    ]),
            ];
        }

        return $results;
    }

    /** @param mixed $skills @return list<string> */
    /** @return list<string> */
    private function normalizedSkills(mixed $skills): array
    {
        if (! is_array($skills)) {
            return [];
        }

        return array_values(collect($skills)->filter(fn ($skill) => is_string($skill))->map(fn (string $skill): string => trim(mb_strtolower($skill)))
            ->filter()->unique()->all());
    }

    /**
     * The resume's text, extracted from the PDF and cached on the row the first
     * time. Extraction is the slow, failure-prone half of an analysis, so a
     * re-analysis never pays for it twice.
     *
     * @throws ResumeAnalysisException
     */
    private function resumeText(Resume $resume): string
    {
        $cached = trim((string) $resume->parsed_text);

        if ($cached !== '') {
            return $cached;
        }

        $text = $this->extractPdf(ResumeDocuments::read($resume));
        $resume->update(['parsed_text' => $text]);

        return $text;
    }

    public function extractPdf(string $contents): string
    {
        try {
            $text = $this->parser->parseContent($contents)->getText();
        } catch (Throwable $e) {
            throw new ResumeAnalysisException(
                __('We could not read this PDF. Try re-exporting it and uploading it again.'),
                previous: $e,
            );
        }

        $text = $this->normalize(str_replace("\0", '', $text));

        // A text layer this thin means a scan or an image-only export. Sending
        // it would burn a call to have the model describe an empty page.
        if (mb_strlen($text) < self::MIN_USABLE_CHARS) {
            throw new ResumeAnalysisException(
                __('We could not find any text in this PDF. It looks like a scanned image rather than a text document.')
            );
        }

        return $text;
    }

    /**
     * pdfparser emits ligatures, non-breaking spaces, and a lot of vertical
     * whitespace. Collapsing it keeps the prompt cheap and readable, and any
     * remaining garbage is passed through for the model to do its best with.
     */
    private function normalize(string $text): string
    {
        $text = str_replace(["\u{00A0}", "\r\n", "\r"], [' ', "\n", "\n"], $text);

        // Trailing spaces on every line, then runs of 3+ blank lines.
        $text = (string) preg_replace('/[ \t]+$/m', '', $text);
        $text = (string) preg_replace('/\n{3,}/', "\n\n", $text);
        $text = (string) preg_replace('/[ \t]{2,}/', ' ', $text);

        return trim($text);
    }

    /**
     * Extraction failures already carry a message written for the candidate.
     * Anything else — a provider outage, a malformed completion — becomes one.
     */
    private function friendlyMessage(Throwable $e): string
    {
        return $e instanceof ResumeAnalysisException
            ? $e->getMessage()
            : __('The AI service could not analyze this resume right now. Please try again in a moment.');
    }
}
