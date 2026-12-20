import { Link } from '@inertiajs/react';
import { ArrowUpRight, MapPin } from 'lucide-react';
import { show } from '@/routes/candidate/jobs';

export type Opening = {
    title: string;
    slug: string;
    location: string;
    company: string;
    matched: string[];
    date: string;
};

export default function LocalOpenings({
    city,
    jobs,
    skills,
    signedIn = false,
}: {
    city: string;
    jobs: Opening[];
    skills: string[];
    signedIn?: boolean;
}) {
    const search = new URLSearchParams({
        location: city,
        keywords: skills.slice(0, 2).join(' '),
        f_TPR: 'r604800',
    });

    return (
        <section className="rounded-2xl border bg-card p-5 text-card-foreground">
            <h2 className="flex items-center gap-2 font-semibold">
                <MapPin className="size-4 text-violet-500" aria-hidden />{' '}
                {city ? 'New matches in ' + city : 'Local job matches'}
            </h2>
            {!city ? (
                <p className="mt-2 text-sm text-muted-foreground">
                    Add your city to your profile to see local openings.
                </p>
            ) : (
                <>
                    {jobs.length ? (
                        <ul className="mt-3 divide-y">
                            {jobs.map((job) => (
                                <li key={job.slug} className="py-3">
                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                        {signedIn ? (
                                            <Link
                                                className="font-semibold hover:underline"
                                                href={show(job.slug)}
                                            >
                                                {job.title}
                                            </Link>
                                        ) : (
                                            <strong>{job.title}</strong>
                                        )}
                                        <time className="text-sm text-muted-foreground">
                                            {job.date}
                                        </time>
                                    </div>
                                    <p className="text-sm">
                                        {job.company} · {job.location}
                                    </p>
                                    <p className="mt-1 text-sm text-muted-foreground">
                                        {job.matched.join(' · ')}
                                    </p>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="mt-2 text-sm text-muted-foreground">
                            {skills.length
                                ? 'No open listings on this platform match your city and skills yet.'
                                : 'Add skills to your profile or analyze your resume to find matches.'}
                        </p>
                    )}
                    <a
                        className="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-violet-700 hover:underline dark:text-violet-300"
                        href={
                            'https://www.linkedin.com/jobs/search/?' +
                            search.toString()
                        }
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        Search LinkedIn jobs from the last week{' '}
                        <ArrowUpRight className="size-4" aria-hidden />
                    </a>
                    <p className="mt-1 text-xs text-muted-foreground">
                        Opens a search using your city and up to two skills.
                    </p>
                </>
            )}
        </section>
    );
}
