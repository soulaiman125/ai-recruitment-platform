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
            ['Rabat', 'Laravel Intern', ['PHP', 'Laravel'], 'Write validation rules and feature tests for a customer portal.'],
            ['Casablanca', 'React Developer', ['React', 'TypeScript', 'Git'], 'Build reusable components for an analytics dashboard.'],
            ['Tangier', 'Java API Engineer', ['Java', 'Spring Boot', 'SQL'], 'Design and document inventory APIs.'],
            ['Marrakech', 'Cloud Engineer', ['AWS', 'Linux', 'Docker'], 'Automate staging deployments and monitor availability.'],
            ['Agadir', 'Machine Learning Engineer', ['Python', 'Machine Learning', 'NumPy'], 'Evaluate model performance on anonymized datasets.'],
            ['Fes', 'BI Developer', ['Power BI', 'SQL', 'Excel'], 'Build a sales reporting dashboard.'],
            ['Oujda', 'Android Developer', ['Kotlin', 'Git', 'Java'], 'Deliver offline features for a travel app.'],
            ['Kenitra', 'iOS Developer', ['Swift', 'Git'], 'Improve navigation and accessibility in a booking app.'],
            ['Tetouan', 'Flutter Developer', ['Flutter', 'Git'], 'Create a cross-platform catalogue.'],
            ['Rabat', 'DevOps Engineer', ['Docker', 'Kubernetes', 'CI/CD', 'Linux'], 'Maintain deployment pipelines and release checks.'],
            ['Casablanca', 'Product Designer', ['Figma', 'Illustrator'], 'Prototype onboarding flows and test usability.'],
            ['Tangier', 'UX Researcher', ['Figma', 'Data Analysis'], 'Run interviews and report usability findings.'],
            ['Marrakech', 'QA Automation Engineer', ['JavaScript', 'Testing Library', 'Git'], 'Write regression tests for customer journeys.'],
            ['Agadir', 'Data Engineer', ['Python', 'PostgreSQL', 'SQL'], 'Validate data imports and maintain pipelines.'],
            ['Fes', 'Python Developer', ['Django', 'Python', 'Redis'], 'Maintain background jobs and reporting endpoints.'],
            ['Oujda', 'Node.js Developer', ['Node.js', 'TypeScript', 'MongoDB'], 'Build a real-time messaging service.'],
            ['Kenitra', 'Vue Developer', ['Vue', 'JavaScript', 'Tailwind CSS'], 'Implement responsive storefront pages.'],
            ['Tetouan', 'Angular Developer', ['Angular', 'TypeScript', 'CSS'], 'Modernize a business reporting portal.'],
            ['Rabat', 'Symfony Engineer', ['PHP', 'Symfony', 'MySQL'], 'Refactor billing and invoice services.'],
            ['Casablanca', 'WordPress Developer', ['WordPress', 'PHP', 'CSS'], 'Create accessible publishing templates.'],
            ['Tangier', 'Full Stack Engineer', ['React', 'Laravel', 'PHP', 'Git'], 'Develop a marketplace checkout flow.'],
            ['Marrakech', 'Web Integration Intern', ['HTML', 'CSS', 'JavaScript'], 'Turn design files into mobile-first pages.'],
            ['Agadir', 'Systems Administrator', ['Linux', 'Azure'], 'Maintain backups and user access policies.'],
            ['Fes', 'Database Administrator', ['PostgreSQL', 'SQL', 'Linux'], 'Improve query performance and restore procedures.'],
            ['Oujda', 'IT Support Specialist', ['Customer service', 'Linux'], 'Document solutions and handle support tickets.'],
            ['Kenitra', 'Security Analyst', ['Linux', 'Python', 'AWS'], 'Review access reports and maintain incident playbooks.'],
            ['Tetouan', 'Scrum Master', ['Agile', 'Scrum', 'Jira'], 'Facilitate sprint planning and retrospectives.'],
            ['Rabat', 'Project Coordinator', ['Gestion de projet', 'Excel', 'Jira'], 'Track milestones and project dependencies.'],
            ['Casablanca', 'Product Manager', ['Agile', 'Data Analysis', 'Sales'], 'Prioritize features using customer research.'],
            ['Tangier', 'Growth Marketer', ['Marketing', 'SEO', 'Google Ads'], 'Plan acquisition experiments and report results.'],
            ['Marrakech', 'Graphic Designer', ['Illustrator', 'Photoshop'], 'Create visual assets for product launches.'],
            ['Agadir', 'SEO Specialist', ['SEO', 'WordPress', 'HTML'], 'Audit content structure and improve search visibility.'],
            ['Fes', 'Account Executive', ['Sales', 'Salesforce'], 'Qualify leads and prepare account plans.'],
            ['Oujda', 'Customer Success Associate', ['Customer service', 'Salesforce'], 'Guide new customers through onboarding.'],
            ['Kenitra', 'Financial Analyst', ['Accounting', 'Excel', 'Power BI'], 'Prepare budget forecasts and variance reports.'],
            ['Tetouan', 'Accounting Assistant', ['Comptabilité', 'Excel', 'SAP'], 'Reconcile invoices and month-end records.'],
            ['Rabat', 'Supply Chain Planner', ['Logistics', 'SAP', 'Excel'], 'Forecast demand and track warehouse stock.'],
            ['Casablanca', 'Mechanical Designer', ['SolidWorks', 'AutoCAD'], 'Produce manufacturing drawings and part lists.'],
            ['Tangier', 'CAD Technician', ['AutoCAD', 'Excel'], 'Prepare site plans and drawing revisions.'],
            ['Marrakech', 'Analytics Intern', ['Pandas', 'Python', 'Excel'], 'Clean survey results and summarize trends.'],
            ['Agadir', 'Platform Engineer', ['Kubernetes', 'Azure', 'GitHub'], 'Maintain shared developer infrastructure.'],
            ['Fes', 'FastAPI Developer', ['Python', 'FastAPI', 'PostgreSQL'], 'Build typed endpoints for a scheduling service.'],
            ['Oujda', '.NET Developer', ['C#', '.NET', 'SQL'], 'Develop business workflows for customer support.'],
            ['Kenitra', 'Next.js Developer', ['Next.js', 'React', 'TypeScript'], 'Optimize product search and page performance.'],
            ['Tetouan', 'Laravel API Engineer', ['PHP', 'Laravel', 'MySQL', 'Redis'], 'Implement caching and API integration tests.'],
        ] as $index => [$city,$title,$skills,$description]) {
            $org = $company;
            $contact = $recruiter;
            if ($index >= 5) {
                $group = ['Atlas Digital', 'Rif Studio', 'Medina Systems', 'Cedar Labs', 'Dune Works'][$index % 5];
                $org = Company::firstOrCreate(['slug' => 'practice-'.Str::slug($group)], ['name' => $group.' · Demo']);
                $contact = $owner->recruiterProfile()->firstOrCreate(['company_id' => $org->id]);
            }
            $intern = str_contains($title, 'Intern');
            $level = $intern ? 0 : $index % 3;
            $pay = $intern ? 2500 : 8000 + 5000 * $level;
            JobPosting::firstOrCreate(['slug' => 'practice-'.Str::slug($title)], ['company_id' => $org->id, 'recruiter_profile_id' => $contact->id, 'title' => '[Demo] '.$title, 'skills' => $skills, 'location' => $city, 'description' => 'Practice only. No employer will receive your application. '.$description, 'requirements' => implode(', ', $skills), 'employment_type' => $intern ? 'internship' : ['full-time', 'contract', 'full-time', 'part-time'][$index % 4], 'work_mode' => ['onsite', 'hybrid', 'remote'][intdiv($index, 3) % 3], 'salary_min' => $pay, 'salary_max' => $pay + ($intern ? 1000 : 4000), 'experience_level' => ['junior', 'mid', 'senior'][$level], 'status' => 'published', 'is_demo' => true]);
        }
    }
}
