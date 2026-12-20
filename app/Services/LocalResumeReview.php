<?php

namespace App\Services;

use App\Models\JobPosting;
use Illuminate\Support\Str;

/** @phpstan-import-type AnalysisResult from \App\Services\AI\AiProvider */
final class LocalResumeReview
{
    private const SKILLS = [
        'Laravel', 'PHP', 'Symfony', 'JavaScript', 'TypeScript', 'React', 'Vue', 'Angular', 'Inertia', 'Node.js', 'Next.js', 'HTML', 'CSS', 'Tailwind CSS', 'Python', 'Pandas', 'NumPy', 'Django', 'FastAPI', 'SQL', 'MySQL', 'PostgreSQL', 'MongoDB', 'Redis', 'Excel', 'Power BI', 'Tableau', 'Java', 'Spring Boot', 'C#', 'C++', '.NET', 'Flutter', 'Kotlin', 'Swift', 'Docker', 'Kubernetes', 'Linux', 'AWS', 'Azure', 'Git', 'GitHub', 'CI/CD', 'Figma', 'Photoshop', 'Illustrator', 'SEO', 'Google Ads', 'Salesforce', 'SAP', 'Marketing', 'Accounting', 'Comptabilité', 'Gestion de projet', 'Customer service', 'Sales', 'Logistics', 'AutoCAD', 'SolidWorks', 'Machine Learning', 'Data Analysis', 'Scrum', 'Agile', 'Jira', 'WordPress', 'Testing Library',
    ];

    /** @return AnalysisResult */
    public function analyze(string $text): array
    {
        $text = mb_substr($text, 0, 80000);
        $skills = array_values(array_filter(self::SKILLS, static fn (string $skill): bool => preg_match('/(?<![\pL\pN])'.preg_quote($skill, '/').'(?![\pL\pN])/iu', $text) === 1));
        $checks = [
            [count($skills) > 0, 'Recognized skills', 'List the specific tools or methods you use.'],
            [preg_match('/experience|expérience|employment|stage\b|worked|خبرة|تجربة/iu', $text), 'Experience mentioned', 'Add an experience or internship section.'],
            [preg_match('/education|formation|bachelor|degree|dipl[oô]me|master|university|certifi|تعليم|شهادة/iu', $text), 'Education or training mentioned', 'Include relevant education or certifications.'],
            [preg_match('/project|projet|portfolio|github\.com|مشروع/iu', $text), 'Project or portfolio reference', 'Describe a project and your contribution.'],
            [preg_match('/\d+\s*(%|users|clients|customers|utilisateurs|hours|heures|teams|projects|projets)/iu', $text), 'Quantified work', 'Include measurable outcomes where possible.'],
        ];
        $strengths = $missing = $tips = [];
        foreach ($checks as [$found, $label, $tip]) {
            if ($found) {
                $strengths[] = $label;
            } else {
                $missing[] = $label.' — no matching keywords';
                $tips[] = $tip;
            }
        }
        $passed = count($strengths);

        return [
            'extracted_skills' => $skills, 'extracted_education' => [], 'extracted_experience' => [],
            'overall_score' => $passed * 20,
            'summary' => "Keyword review found {$passed} of 5 document checks and ".count($skills).' recognized skills. This measures resume coverage only. It does not assess ability or predict hiring.',
            'strengths' => $strengths, 'weaknesses' => $missing,
            'recommendations' => $tips ?: ['Tailor your strongest examples to the specific opening.'],
        ];
    }

    private function city(string $location): string
    {
        $city = trim(mb_strtolower(explode(',', $location)[0]));
        $city = preg_match('/\p{Arabic}/u', $city) ? $city : Str::ascii($city);

        return match ($city) {
            'tanger','طنجة' => 'tangier',
            'casa','الدار البيضاء' => 'casablanca',
            'marrakesh','مراكش' => 'marrakech',
            'الرباط' => 'rabat',
            'فاس','fez' => 'fes',
            'أكادير','اكادير' => 'agadir',
            default => $city,
        };
    }

    /**
     * @param  array<mixed>  $skills
     * @return list<array{title:string,slug:string,location:string,company:string,matched:list<string>,date:string}>
     */
    public function openings(string $location, array $skills): array
    {
        $city = $this->city($location);
        $results = [];
        $known = array_map(fn (string $skill) => mb_strtolower(trim($skill)), array_filter($skills, 'is_string'));
        if ($city === '' || $known === []) {
            return [];
        }

        $jobs = JobPosting::query()->where('status', 'published')
            ->whereNotNull('location')
            ->where(fn ($q) => $q->whereNull('deadline')->orWhereDate('deadline', '>=', today()))
            ->whereHas('company', fn ($q) => $q->where('is_active', true))
            ->with('company:id,name')->latest()->orderByDesc('id')
            ->select(['id', 'slug', 'company_id', 'title', 'skills', 'location', 'created_at'])->lazy(100);

        foreach ($jobs as $job) {
            if ($this->city((string) $job->location) !== $city) {
                continue;
            }
            $matched = [];
            foreach ($job->skills ?? [] as $skill) {
                if (in_array(mb_strtolower(trim($skill)), $known, true)) {
                    $matched[] = $skill;
                }
            }
            if ($matched === []) {
                continue;
            }
            $results[] = [
                'title' => $job->title, 'slug' => $job->slug, 'location' => (string) $job->location,
                'company' => $job->company?->name ?? '', 'matched' => $matched,
                'date' => $job->created_at?->toDateString() ?? '',
            ];
            if (count($results) === 5) {
                break;
            }
        }

        return $results;
    }
}
