import { useReducedMotion } from 'framer-motion';
import {
    ArrowDown,
    ArrowUpRight,
    Check,
    CircleCheck,
    FileText,
    Sparkles,
    ScanText,
    ListFilter,
    CalendarDays,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { ANALYSIS_SCORE } from '@/components/landing/analysis-live-demo';
import { analysis } from '@/components/landing/sample-analysis';
import { ScoreRing } from '@/components/landing/score-ring';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';

const sections = [
    { label: 'Skills', items: analysis.skills },
    { label: 'Strengths', items: analysis.strengths },
    { label: 'Gaps', items: analysis.gaps },
];

function SampleReport() {
    const [selected, setSelected] = useState(0);
    const reduced = useReducedMotion();

    return (
        <div
            id="report"
            className="relative mx-auto w-full max-w-[490px] scroll-mt-28"
        >
            <div
                aria-hidden="true"
                className="absolute inset-1 rotate-[6deg] rounded-[26px] border border-white/90 bg-white/45 shadow-xl shadow-violet-950/10 dark:bg-violet-400/15"
            />
            <div className="relative rounded-[24px] border border-white bg-white p-5 text-[#201a39] shadow-[0_25px_65px_-22px_rgba(52,25,125,0.32)] sm:p-8 dark:border-white/15 dark:bg-[#211e36] dark:text-white">
                <div className="flex items-center justify-between gap-2 border-b border-current/10 pb-5">
                    <div className="flex items-center gap-2 text-sm font-bold sm:text-base">
                        <Sparkles
                            aria-hidden
                            className="size-5 text-violet-600 dark:text-violet-400"
                        />{' '}
                        Resume analysis
                    </div>
                    <span className="rounded-full bg-violet-50 px-2.5 py-1 text-xs font-medium text-violet-800 dark:bg-violet-400/10 dark:text-violet-200">
                        Sample
                    </span>
                </div>
                <div className="flex items-center justify-between gap-2 py-6 sm:py-7">
                    <div>
                        <span className="mb-3 inline-flex items-center gap-1.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                            <CircleCheck className="size-4" aria-hidden />{' '}
                            Strong match
                        </span>
                        <h2 className="text-xl font-bold tracking-tight sm:text-2xl">
                            Amelia Dubois
                        </h2>
                        <p className="mt-1 text-xs text-muted-foreground sm:text-sm">
                            {analysis.role}
                        </p>
                    </div>
                    <ScoreRing
                        value={ANALYSIS_SCORE}
                        reduceMotion={!!reduced}
                        strokeWidth={8}
                        delay={0}
                        className="size-[88px] shrink-0 sm:size-[114px]"
                    >
                        <strong className="text-3xl font-bold tracking-tighter sm:text-4xl">
                            {ANALYSIS_SCORE}
                            <span className="text-lg">%</span>
                        </strong>
                        <span className="text-[11px] text-muted-foreground">
                            Match
                        </span>
                    </ScoreRing>
                </div>
                <div
                    className="flex gap-5 border-b border-current/10 text-sm sm:gap-7"
                    aria-label="Sample report sections"
                    role="group"
                >
                    {sections.map(({ label }, index) => (
                        <button
                            key={label}
                            type="button"
                            aria-pressed={selected === index}
                            onClick={() => setSelected(index)}
                            className="cursor-pointer border-b-2 border-transparent pb-2.5 font-semibold text-muted-foreground hover:text-violet-600 aria-pressed:border-violet-600 aria-pressed:text-violet-700 dark:aria-pressed:text-violet-300"
                        >
                            {label}
                        </button>
                    ))}
                </div>
                <div
                    aria-live="polite"
                    className="min-h-[128px] py-5 sm:min-h-[126px]"
                >
                    {selected === 0 ? (
                        <ul className="flex flex-wrap gap-2">
                            {analysis.skills.map((skill) => (
                                <li
                                    key={skill}
                                    className="rounded-lg bg-[#f3f1fc] px-2.5 py-1.5 text-xs font-medium text-[#55458a] dark:bg-violet-400/15 dark:text-violet-100"
                                >
                                    {skill}
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <ul className="space-y-2 text-[13px]">
                            {sections[selected].items.map((item) => (
                                <li
                                    key={item}
                                    className="flex items-start gap-2"
                                >
                                    <Check
                                        className="mt-0.5 size-4 shrink-0 text-violet-500"
                                        aria-hidden
                                    />
                                    {item}
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
                <DialogTrigger asChild>
                    <button
                        type="button"
                        className="flex w-full cursor-pointer items-center justify-between gap-2 border-t border-current/10 pt-4 text-sm font-semibold hover:text-violet-600"
                    >
                        <FileText
                            className="size-4 text-violet-500"
                            aria-hidden
                        />
                        View full report
                        <ArrowUpRight className="ml-auto size-4" aria-hidden />
                    </button>
                </DialogTrigger>
            </div>
        </div>
    );
}

export function HeroSection() {
    const opener = useRef<HTMLElement | null>(null);

    return (
        <Dialog>
            <section className="relative isolate overflow-hidden bg-[#faf9ff] text-[#1e1839] dark:bg-[#110f20] dark:text-white">
                <div
                    aria-hidden
                    className="absolute inset-0 -z-10 bg-[radial-gradient(ellipse_at_83%_58%,#b59aff_0%,#e2d9ff_29%,transparent_61%)] dark:opacity-25"
                />
                <svg
                    aria-hidden="true"
                    className="pointer-events-none absolute inset-0 -z-10 size-full opacity-50"
                    viewBox="0 0 1440 660"
                    preserveAspectRatio="none"
                    fill="none"
                >
                    <defs>
                        <linearGradient id="thread" x1="0" x2="1" y1="0" y2="0">
                            <stop
                                offset="0"
                                stopColor="#a78bfa"
                                stopOpacity="0"
                            />
                            <stop offset=".45" stopColor="#9370fa" />
                            <stop offset="1" stopColor="#fff" />
                        </linearGradient>
                    </defs>
                    {Array.from({ length: 42 }, (_, i) => (
                        <path
                            key={i}
                            stroke="url(#thread)"
                            strokeWidth=".9"
                            d={`M -80 ${510 + i * 7} C 400 ${945 - i * 4}, 480 ${320 + i * 6}, 897 ${385 + i * 5} S 1370 ${315 - i * 10}, 1560 ${50 + i * 7}`}
                        />
                    ))}
                </svg>
                <div className="mx-auto grid max-w-[1248px] items-center gap-14 px-5 py-14 sm:px-6 sm:py-20 lg:grid-cols-[1fr_0.96fr] lg:gap-10 lg:py-24">
                    <div className="max-w-[600px]">
                        <p className="flex items-center gap-2 text-xs font-bold tracking-[0.14em] text-violet-700 uppercase dark:text-violet-300">
                            <span className="h-px w-7 bg-current" /> AI resume
                            analysis
                        </p>
                        <h1 className="mt-6 text-[clamp(2.7rem,6.1vw,5.6rem)] leading-[1.02] font-bold tracking-[-0.048em]">
                            Find the right
                            <br />
                            fit,{' '}
                            <span className="bg-gradient-to-r from-indigo-600 via-violet-600 to-fuchsia-500 bg-clip-text text-transparent dark:from-indigo-300 dark:via-violet-400">
                                faster.
                            </span>
                        </h1>
                        <p className="mt-6 max-w-[460px] text-[17px] leading-relaxed text-[#58536c] sm:text-lg dark:text-violet-100/80">
                            Compare a resume with a job description. See where
                            skills overlap, spot gaps and plan your next
                            interview.
                        </p>
                        <div className="mt-8 flex flex-wrap items-center gap-x-4 gap-y-2 sm:gap-x-6">
                            <DialogTrigger asChild>
                                <button className="inline-flex cursor-pointer items-center gap-3 rounded-full bg-violet-700 px-4 py-3.5 text-[13px] font-semibold text-white shadow-lg shadow-violet-600/20 transition hover:bg-violet-800 sm:px-6 sm:text-sm">
                                    Explore sample report{' '}
                                    <ArrowUpRight
                                        className="size-4"
                                        aria-hidden
                                    />
                                </button>
                            </DialogTrigger>
                            <a
                                href="#how-it-works"
                                className="inline-flex items-center gap-2 py-2 text-sm font-semibold hover:underline"
                            >
                                How it works{' '}
                                <ArrowDown className="size-4" aria-hidden />
                            </a>
                        </div>
                        <p className="mt-5 text-sm text-muted-foreground">
                            Try the sample without signing in or uploading a
                            file.
                        </p>
                    </div>
                    <SampleReport />
                </div>
            </section>
            <div className="border-y border-border/70">
                <ul className="mx-auto grid max-w-[1248px] gap-6 px-6 py-9 sm:grid-cols-3 sm:gap-4 lg:py-11">
                    {[
                        {
                            icon: ScanText,
                            title: 'Resume insights',
                            detail: 'Review skills and experience.',
                        },
                        {
                            icon: ListFilter,
                            title: 'Candidate matching',
                            detail: 'Compare applicants for one role.',
                        },
                        {
                            icon: CalendarDays,
                            title: 'Interview tracking',
                            detail: 'Keep dates and feedback together.',
                        },
                    ].map(({ icon: Icon, title, detail }) => (
                        <li
                            className="flex items-center gap-4 sm:flex-col sm:text-center lg:flex-row lg:text-left"
                            key={title}
                        >
                            <span className="grid size-12 shrink-0 place-items-center rounded-2xl bg-violet-100 text-violet-700 dark:bg-violet-400/15 dark:text-violet-300">
                                <Icon
                                    aria-hidden
                                    className="size-6"
                                    strokeWidth={1.7}
                                />
                            </span>
                            <div>
                                <h2 className="font-semibold tracking-tight">
                                    {title}
                                </h2>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    {detail}
                                </p>
                            </div>
                        </li>
                    ))}
                </ul>
            </div>
            <DialogContent
                onOpenAutoFocus={() => {
                    opener.current =
                        document.activeElement instanceof HTMLElement
                            ? document.activeElement
                            : null;
                }}
                onCloseAutoFocus={(event) => {
                    if (opener.current) {
                        event.preventDefault();
                        opener.current.focus();
                    }
                }}
                className="max-h-[85dvh] overflow-y-auto sm:max-w-xl"
            >
                <DialogHeader>
                    <DialogTitle>Amelia Dubois · Sample report</DialogTitle>
                    <DialogDescription>
                        {analysis.role} · {ANALYSIS_SCORE}% match
                    </DialogDescription>
                </DialogHeader>
                <p className="text-sm leading-relaxed">{analysis.summary}</p>
                {[
                    ...sections,
                    {
                        label: 'Interview recommendations',
                        items: analysis.recommendations,
                    },
                ].map(({ label, items }) => (
                    <div key={label}>
                        <h3 className="mb-1.5 font-semibold">{label}</h3>
                        {label === 'Skills' ? (
                            <p className="text-sm">{items.join(' · ')}</p>
                        ) : (
                            <ul className="list-disc space-y-1 pl-5 text-sm">
                                {items.map((item) => (
                                    <li key={item}>{item}</li>
                                ))}
                            </ul>
                        )}
                    </div>
                ))}
            </DialogContent>
        </Dialog>
    );
}
