<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\JobPosting;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class PreviewJobsSeeder extends Seeder
{
    public function run(): void
    {
        $company = Company::firstOrCreate(['slug' => 'recruitai-practice'], ['name' => 'RecruitAI • Demo only']);
        $owner = User::firstOrCreate(['email' => 'practice@system.invalid'], ['name' => 'Practice only', 'password' => Str::random(64)]);
        $recruiter = $owner->recruiterProfile()->firstOrCreate(['company_id' => $company->id]);
        foreach ([
            ['Rabat', 'PHP Developer', ['PHP', 'Laravel', 'SQL', 'Git'], 'Build API endpoints and test database queries.'],
            ['Casablanca', 'Frontend Developer', ['React', 'TypeScript', 'JavaScript', 'CSS'], 'Build accessible interfaces and test mobile layouts.'],
            ['Rabat', 'Data Analyst', ['Python', 'SQL', 'Excel'], 'Prepare reports and explain trends in sales data.'],
            ['Tangier', 'Backend Developer', ['Python', 'Docker', 'PostgreSQL'], 'Develop services and maintain container deployments.'],
            ['Marrakech', 'Full Stack Developer', ['PHP', 'Laravel', 'React'], 'Build a booking dashboard and REST API.'],
        ] as [$city,$title,$skills,$description]) {
            JobPosting::firstOrCreate(['slug' => 'practice-'.Str::slug($title)], ['company_id' => $company->id, 'recruiter_profile_id' => $recruiter->id, 'title' => '[Demo] '.$title, 'skills' => $skills, 'location' => $city, 'description' => 'Practice only. No employer will receive your application. '.$description, 'requirements' => implode(', ', $skills), 'employment_type' => 'full-time', 'work_mode' => 'hybrid', 'experience_level' => 'junior', 'status' => 'published', 'is_demo' => true]);
        }
    }
}
