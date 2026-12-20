import axios from 'axios';
import { FileSearch, Loader2 } from 'lucide-react';
import { useState } from 'react';
import type { FormEvent } from 'react';
import LocalOpenings from '@/components/local-openings';
import type { Opening } from '@/components/local-openings';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';

type Result = {
    analysis: {
        extracted_skills: string[];
        summary: string;
        overall_score: number;
        strengths: string[];
        recommendations: string[];
    };
    jobs: Opening[];
    city: string;
};

export default function ResumePreview() {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [result, setResult] = useState<Result | null>(null);
    async function analyze(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const file = data.get('file');
        setError('');
        setResult(null);

        if (!(file instanceof File) || file.size > 2 * 1024 * 1024) {
            setError('Choose a PDF no larger than 2 MB.');

            return;
        }

        setBusy(true);

        try {
            const response = await axios.post<Result>('/resume-preview', data, {
                headers: { Accept: 'application/json' },
            });

            if (!response.data.analysis) {
                throw new Error();
            }

            setResult({
                ...response.data,
                city: String(data.get('city')).trim(),
            });
        } catch (e) {
            const response = axios.isAxiosError(e) ? e.response : undefined;
            setError(
                response?.status === 422
                    ? response.data.message
                    : response?.status === 429
                      ? 'Please wait a minute before trying again.'
                      : 'Could not analyze this PDF. Refresh the page and try again.',
            );
        } finally {
            setBusy(false);
        }
    }

    return (
        <section
            id="check-cv"
            className="border-b bg-violet-50/50 dark:bg-violet-950/15"
        >
            <div className="mx-auto grid max-w-6xl items-start gap-8 px-6 py-16 lg:grid-cols-2 lg:gap-16">
                <div>
                    <h2 className="text-3xl font-bold tracking-tight">
                        Check your resume
                    </h2>
                    <p className="mt-3 max-w-md leading-relaxed text-muted-foreground">
                        Find skills in your PDF and compare them with open jobs
                        in your city. This free check uses keyword rules,
                        without an AI service.
                    </p>
                    <form
                        onSubmit={analyze}
                        onChange={() => {
                            setError('');
                            setResult(null);
                        }}
                        className="mt-6 space-y-4"
                    >
                        <label className="block text-sm font-medium">
                            City
                            <Input
                                name="city"
                                className="mt-2 bg-background"
                                required
                                maxLength={80}
                                disabled={busy}
                                placeholder="e.g. Rabat"
                            />
                        </label>
                        <label className="block text-sm font-medium">
                            Resume · PDF up to 2 MB
                            <Input
                                type="file"
                                name="file"
                                accept=".pdf,application/pdf"
                                className="mt-2 h-auto bg-background py-2"
                                required
                                disabled={busy}
                            />
                        </label>
                        <p className="text-xs leading-relaxed text-muted-foreground">
                            Use a text-based PDF. The server processes it for
                            this check without saving it to an account. Leave
                            out sensitive information.
                        </p>
                        <Button
                            disabled={busy}
                            className="rounded-full bg-violet-700 px-6 text-white hover:bg-violet-800"
                        >
                            {busy ? (
                                <Loader2 className="animate-spin" />
                            ) : (
                                <FileSearch />
                            )}
                            {busy ? 'Checking…' : 'Analyze my CV'}
                        </Button>
                        {error && (
                            <p
                                role="alert"
                                className="text-sm text-destructive"
                            >
                                {error}
                            </p>
                        )}
                    </form>
                </div>
                <div aria-live="polite" className="space-y-4">
                    {result ? (
                        <>
                            <div className="rounded-2xl border bg-card p-6">
                                <h3 className="font-semibold">
                                    Document coverage ·{' '}
                                    {result.analysis.overall_score}%
                                </h3>
                                <p className="my-3 text-sm text-muted-foreground">
                                    {result.analysis.summary}
                                </p>
                                <div className="flex flex-wrap gap-2">
                                    {result.analysis.extracted_skills.map(
                                        (skill) => (
                                            <span
                                                key={skill}
                                                className="rounded-md bg-violet-100 px-2 py-1 text-sm text-violet-900"
                                            >
                                                {skill}
                                            </span>
                                        ),
                                    )}
                                </div>
                                <p className="my-3 text-sm">
                                    {result.analysis.strengths.join(' · ')}
                                </p>
                                <h4 className="text-sm font-semibold">
                                    What to improve
                                </h4>
                                <ul className="mt-2 list-disc space-y-1 pl-5 text-sm">
                                    {result.analysis.recommendations.map(
                                        (tip) => (
                                            <li key={tip}>{tip}</li>
                                        ),
                                    )}
                                </ul>
                            </div>
                            <LocalOpenings
                                city={result.city}
                                jobs={result.jobs}
                                skills={result.analysis.extracted_skills}
                            />
                        </>
                    ) : (
                        <div className="rounded-2xl border bg-card p-7">
                            <h3 className="text-lg font-semibold">
                                How the check works
                            </h3>
                            <p className="mt-2 text-sm leading-relaxed text-muted-foreground">
                                Each of these five checks counts for 20% of the
                                document coverage score.
                            </p>
                            <ol className="mt-4 divide-y text-sm">
                                {[
                                    'Recognized skills',
                                    'Work experience',
                                    'Education or training',
                                    'Projects or portfolio',
                                    'Measurable outcomes',
                                ].map((label, i) => (
                                    <li className="flex gap-3 py-3" key={label}>
                                        <span className="font-semibold text-violet-500">
                                            0{i + 1}
                                        </span>
                                        {label}
                                    </li>
                                ))}
                            </ol>
                        </div>
                    )}
                </div>
            </div>
        </section>
    );
}
