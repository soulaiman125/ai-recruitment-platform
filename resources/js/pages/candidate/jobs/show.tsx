import { Form, Head, Link } from '@inertiajs/react';
import {
    Bookmark,
    BookmarkCheck,
    CalendarDays,
    Building2,
    MapPin,
} from 'lucide-react';
import { useState } from 'react';
import ApplicationController from '@/actions/App/Http/Controllers/Candidate/ApplicationController';
import Heading from '@/components/heading';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Textarea } from '@/components/ui/textarea';
import { toggleSavedJob } from '@/lib/saved-jobs';
import { index } from '@/routes/candidate/jobs';
import { index as resumesIndex } from '@/routes/candidate/resumes';
import type { JobPostingWithCompany } from '@/types/job';
import type { Resume } from '@/types/resume';

/** Salaries arrive as `decimal:2` strings, so format them for display. */
function formatSalaryRange(min: string | null, max: string | null) {
    const format = (value: string) =>
        new Intl.NumberFormat(undefined, {
            maximumFractionDigits: 0,
        }).format(Number(value));

    if (min !== null && max !== null) {
        return `${format(min)} – ${format(max)}`;
    }

    if (min !== null) {
        return `From ${format(min)}`;
    }

    if (max !== null) {
        return `Up to ${format(max)}`;
    }

    return null;
}

function Section({ title, body }: { title: string; body: string }) {
    return (
        <section className="flex flex-col gap-2">
            <h2 className="font-medium">{title}</h2>

            <p className="text-sm whitespace-pre-line text-muted-foreground">
                {body}
            </p>
        </section>
    );
}

function ApplyDialog({
    job,
    resumes,
}: {
    job: JobPostingWithCompany;
    resumes: Resume[];
}) {
    // The redirect lands back on this page, so close the dialog by hand.
    const [open, setOpen] = useState(false);

    // The server sorts the default resume first, so it is the one preselected.
    const [resumeId, setResumeId] = useState(
        resumes.length === 0 ? '' : String(resumes[0].id),
    );

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button data-test="apply-button">Apply</Button>
            </DialogTrigger>

            <DialogContent>
                <DialogTitle>Apply to “{job.title}”</DialogTitle>

                <DialogDescription>
                    Attach a resume and add a cover letter if you would like to
                    introduce yourself. Both are optional.
                </DialogDescription>

                <Form
                    {...ApplicationController.store.form(job.slug)}
                    options={{
                        preserveScroll: true,
                    }}
                    onSuccess={() => setOpen(false)}
                >
                    {({ processing, errors }) => (
                        <div className="flex flex-col gap-4">
                            <div className="grid gap-2">
                                <Label htmlFor="resume_id">Resume</Label>

                                {resumes.length === 0 ? (
                                    <p className="text-sm text-muted-foreground">
                                        You have no resume yet.{' '}
                                        <Link
                                            href={resumesIndex()}
                                            className="underline"
                                            data-test="upload-resume-link"
                                        >
                                            Upload one
                                        </Link>{' '}
                                        to attach it to your applications.
                                    </p>
                                ) : (
                                    <>
                                        {/* Select is not a native input, so the
                                            value rides along in a hidden field. */}
                                        <input
                                            type="hidden"
                                            name="resume_id"
                                            value={resumeId}
                                        />

                                        <Select
                                            value={resumeId}
                                            onValueChange={setResumeId}
                                        >
                                            <SelectTrigger
                                                id="resume_id"
                                                className="w-full"
                                                data-test="resume-select"
                                            >
                                                <SelectValue />
                                            </SelectTrigger>

                                            <SelectContent>
                                                {resumes.map((resume) => (
                                                    <SelectItem
                                                        key={resume.id}
                                                        value={String(
                                                            resume.id,
                                                        )}
                                                    >
                                                        {resume.title ??
                                                            resume.original_name}
                                                        {resume.is_default &&
                                                            ' (default)'}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                    </>
                                )}

                                <InputError message={errors.resume_id} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="cover_letter">
                                    Cover letter
                                </Label>

                                <Textarea
                                    id="cover_letter"
                                    name="cover_letter"
                                    rows={6}
                                    maxLength={5000}
                                    placeholder="Tell the recruiter why you are a good fit"
                                    data-test="cover-letter-input"
                                />

                                <InputError message={errors.cover_letter} />
                            </div>

                            <DialogFooter className="gap-2">
                                <DialogClose asChild>
                                    <Button variant="secondary" type="button">
                                        Cancel
                                    </Button>
                                </DialogClose>

                                <Button disabled={processing} asChild>
                                    <button
                                        type="submit"
                                        data-test="confirm-apply-button"
                                    >
                                        Submit application
                                    </button>
                                </Button>
                            </DialogFooter>
                        </div>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

type ShowJobProps = {
    job: JobPostingWithCompany;
    hasApplied: boolean;
    isSaved: boolean;
    resumes: Resume[];
};

export default function ShowJob({
    job,
    hasApplied,
    isSaved,
    resumes,
}: ShowJobProps) {
    const salary = formatSalaryRange(job.salary_min, job.salary_max);
    const SaveIcon = isSaved ? BookmarkCheck : Bookmark;

    return (
        <>
            <Head title={job.title} />

            <div className="flex h-full flex-1 flex-col gap-6 p-4">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <Heading
                            title={job.title}
                            description={job.company.name}
                        />
                        {job.ai_match && (
                            <div className="mt-3 space-y-2 text-sm">
                                <strong
                                    className={
                                        job.ai_match.score >= 80
                                            ? 'text-green-600'
                                            : job.ai_match.score >= 50
                                              ? 'text-yellow-600'
                                              : job.ai_match.score >= 20
                                                ? 'text-orange-600'
                                                : 'text-red-600'
                                    }
                                >
                                    {job.ai_match.score}% Match ·{' '}
                                    {job.ai_match.matched_skills.length} of{' '}
                                    {job.ai_match.matched_skills.length +
                                        job.ai_match.missing_skills.length}{' '}
                                    skills
                                </strong>
                                <p>{job.ai_match.explanation}</p>
                            </div>
                        )}
                    </div>

                    <div className="flex items-center gap-2">
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => toggleSavedJob(job.slug, isSaved)}
                            aria-pressed={isSaved}
                            data-test="save-job-button"
                        >
                            <SaveIcon
                                className={
                                    isSaved
                                        ? 'size-4 fill-primary text-primary'
                                        : 'size-4'
                                }
                            />
                            {isSaved ? 'Saved' : 'Save'}
                        </Button>

                        {hasApplied ? (
                            <Button disabled data-test="applied-button">
                                Applied ✓
                            </Button>
                        ) : (
                            <ApplyDialog job={job} resumes={resumes} />
                        )}
                    </div>
                </div>

                <div className="flex flex-col gap-3">
                    <div className="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-muted-foreground">
                        <span className="flex items-center gap-1.5">
                            <Building2 className="size-3.5 shrink-0" />
                            {job.company.name}
                        </span>

                        {job.location && (
                            <span className="flex items-center gap-1.5">
                                <MapPin className="size-3.5 shrink-0" />
                                {job.location}
                            </span>
                        )}

                        {job.deadline && (
                            <span className="flex items-center gap-1.5">
                                <CalendarDays className="size-3.5 shrink-0" />
                                Apply before{' '}
                                {new Date(job.deadline).toLocaleDateString()}
                            </span>
                        )}
                    </div>

                    <div className="flex flex-wrap gap-1.5">
                        {job.employment_type && (
                            <Badge variant="secondary">
                                {job.employment_type}
                            </Badge>
                        )}

                        {job.work_mode && (
                            <Badge variant="outline">{job.work_mode}</Badge>
                        )}

                        {job.experience_level && (
                            <Badge variant="outline">
                                {job.experience_level}
                            </Badge>
                        )}
                    </div>

                    {salary !== null && (
                        <p className="text-sm">
                            <span className="text-muted-foreground">
                                Salary
                            </span>{' '}
                            <span className="font-medium">{salary}</span>
                        </p>
                    )}
                </div>

                <Separator />

                <div className="flex max-w-3xl flex-col gap-6">
                    <Section title="Description" body={job.description} />

                    {job.requirements && (
                        <Section title="Requirements" body={job.requirements} />
                    )}

                    {job.skills && job.skills.length > 0 && (
                        <section className="flex flex-col gap-2">
                            <h2 className="font-medium">Skills</h2>

                            <div className="flex flex-wrap gap-1.5">
                                {job.skills.map((skill) => (
                                    <Badge key={skill} variant="secondary">
                                        {skill}
                                    </Badge>
                                ))}
                            </div>
                        </section>
                    )}
                </div>
            </div>
        </>
    );
}

ShowJob.layout = {
    breadcrumbs: [
        {
            title: 'Browse Jobs',
            href: index(),
        },
        {
            title: 'Job details',
            href: index(),
        },
    ],
};
