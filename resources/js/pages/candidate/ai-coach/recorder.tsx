import {
    Mic,
    Video,
    Square,
    ArrowUp,
    X,
    Languages,
    RotateCcw,
    Trash2,
} from 'lucide-react';
import { useRef, useState, useEffect, useCallback } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenuItem,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';

type Kind = 'audio' | 'video';
export type Clip = { id: number; kind: Kind };
type Recognition = {
    lang: string;
    continuous: boolean;
    interimResults: boolean;
    start: () => void;
    stop: () => void;
    abort: () => void;
    onerror: () => void;
    onresult: (e: {
        results: ArrayLike<{ 0: { transcript: string } }>;
    }) => void;
};
function speech() {
    const w = window as Window & {
        SpeechRecognition?: new () => Recognition;
        webkitSpeechRecognition?: new () => Recognition;
    };

    return w.SpeechRecognition ?? w.webkitSpeechRecognition;
}
function player(kind: Kind, url: string) {
    return kind === 'video' ? (
        <video
            className="max-h-[32dvh] w-full rounded-xl bg-black"
            controls
            playsInline
            preload="metadata"
            src={url}
        />
    ) : (
        <audio
            aria-label="Voice recording"
            className="w-72 max-w-full"
            controls
            preload="metadata"
            src={url}
        />
    );
}
export function Playback({ clip, remove }: { clip: Clip; remove: () => void }) {
    const [confirm, setConfirm] = useState(false);

    return (
        <div className="mt-2 grid gap-1">
            {player(clip.kind, '/candidate/ai-coach/recordings/' + clip.id)}
            {confirm ? (
                <div className="flex flex-wrap gap-2">
                    <Button
                        variant="destructive"
                        size="sm"
                        onClick={() => {
                            setConfirm(false);
                            remove();
                        }}
                    >
                        Delete recording
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setConfirm(false)}
                    >
                        Cancel
                    </Button>
                </div>
            ) : (
                <button
                    className="inline-flex items-center gap-1 text-xs text-muted-foreground"
                    onClick={() => setConfirm(true)}
                >
                    <Trash2 size={13} />
                    Remove recording
                </button>
            )}
        </div>
    );
}
type RecorderProps = {
    children: (settings: React.ReactNode) => React.ReactNode;
    busy: boolean;
    draft: string;
    send: (text: string, file: File, kind: Kind) => Promise<string | null>;
};
export default function Recorder({
    busy,
    draft,
    send,
    children,
}: RecorderProps) {
    const [kind, setKind] = useState<Kind | null>(null),
        [stage, setStage] = useState<
            'ready' | 'waiting' | 'recording' | 'review'
        >('ready'),
        [seconds, setSeconds] = useState(0),
        [note, setNote] = useState(''),
        [error, setError] = useState(''),
        [language, setLanguage] = useState(''),
        [clip, setClip] = useState<{ file: File; url: string } | null>(null);
    const stream = useRef<MediaStream | null>(null),
        rec = useRef<MediaRecorder | null>(null),
        speechRef = useRef<Recognition | null>(null),
        timer = useRef<number | undefined>(undefined),
        camera = useRef<HTMLVideoElement>(null),
        session = useRef(0);
    const meter = useRef<HTMLCanvasElement>(null);
    const cleanup = useRef<() => void>(() => {});
    const release = useCallback(() => {
        cleanup.current();
        cleanup.current = () => {};
        window.clearInterval(timer.current);
        stream.current?.getTracks().forEach((t) => t.stop());
        stream.current = null;

        if (camera.current) {
            camera.current.srcObject = null;
        }
    }, []);
    const dispose = useCallback(() => {
        session.current++;
        speechRef.current?.abort();
        speechRef.current = null;

        if (rec.current?.state === 'recording') {
            rec.current.stop();
        }

        rec.current = null;
        release();
    }, [release]);
    useEffect(() => dispose, [dispose]);
    useEffect(
        () => () => {
            if (clip) {
                URL.revokeObjectURL(clip.url);
            }
        },
        [clip],
    );
    function reset(next: Kind | null) {
        dispose();
        setKind(next);
        setSeconds(0);
        setStage('ready');
        setClip(null);
        setError('');
        setNote(draft);
    }
    function stop() {
        if (rec.current?.state === 'recording') {
            rec.current.stop();
            release();
        }
    }
    async function begin(kind: Kind) {
        reset(kind);

        if (!kind) {
            return;
        }

        if (!navigator.mediaDevices?.getUserMedia || !window.MediaRecorder) {
            setError(
                'Recording needs a supported browser on HTTPS. You can still type.',
            );

            return;
        }

        const token = ++session.current;
        setError('');
        setStage('waiting');

        try {
            const video = kind === 'video';
            const source = await navigator.mediaDevices.getUserMedia({
                audio: true,
                video: video
                    ? {
                          width: { ideal: 640 },
                          height: { ideal: 360 },
                          frameRate: { ideal: 20 },
                      }
                    : false,
            });

            if (token !== session.current) {
                source.getTracks().forEach((t) => t.stop());

                return;
            }

            stream.current = source;

            if (camera.current) {
                camera.current.srcObject = source;
            }

            const mimeType = (
                video
                    ? ['video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4']
                    : [
                          'audio/webm;codecs=opus',
                          'audio/mp4',
                          'audio/ogg;codecs=opus',
                      ]
            ).find((t) => MediaRecorder.isTypeSupported(t));

            if (!mimeType) {
                throw Error();
            }

            const recorder = new MediaRecorder(source, {
                mimeType,
                audioBitsPerSecond: 64000,
                ...(video ? { videoBitsPerSecond: 600000 } : {}),
            });
            rec.current = recorder;
            const parts: Blob[] = [];
            recorder.ondataavailable = (e) => {
                if (e.data.size) {
                    parts.push(e.data);
                }
            };
            recorder.onerror = () => {
                if (session.current !== token) {
                    return;
                }

                dispose();
                setStage('ready');
                setError('Recording interrupted. Please try again.');
            };
            recorder.onstop = () => {
                if (session.current !== token) {
                    return;
                }

                release();
                speechRef.current?.stop();
                const type = mimeType.split(';')[0];
                const file = new File(parts, 'note.' + type.split('/')[1], {
                    type,
                });

                if (!file.size || file.size > 4194304) {
                    setError(
                        'No usable recording. Try a shorter clip under 4 MB.',
                    );
                    setStage('ready');

                    return;
                }

                setClip({ file, url: URL.createObjectURL(file) });
                setStage('review');
            };
            recorder.start();
            cleanup.current = drawSound(source, meter);
            setStage('recording');
            const start = Date.now();
            timer.current = window.setInterval(() => {
                const elapsed = Math.floor((Date.now() - start) / 1000);
                setSeconds(Math.min(elapsed, 30));

                if (elapsed >= 30) {
                    stop();
                }
            }, 200);
            const Speech = speech();

            if (language && Speech) {
                try {
                    const recognition = new Speech();
                    speechRef.current = recognition;
                    recognition.lang = language;
                    recognition.continuous = true;
                    recognition.interimResults = true;
                    recognition.onresult = (e) => {
                        if (
                            token === session.current &&
                            recorder.state === 'recording'
                        ) {
                            setNote(
                                [
                                    draft,
                                    Array.from(
                                        e.results,
                                        (r) => r[0].transcript,
                                    ).join(' '),
                                ]
                                    .join(' ')
                                    .trim()
                                    .slice(0, 1000),
                            );
                        }
                    };
                    recognition.onerror = () => {
                        if (token === session.current) {
                            setError(
                                'Dictation unavailable. Type your question after recording.',
                            );
                        }
                    };
                    recognition.start();
                } catch {
                    setError(
                        'Dictation unavailable. You can add text manually.',
                    );
                }
            }
        } catch (e) {
            if (session.current !== token) {
                return;
            }

            dispose();
            setStage('ready');
            setError(
                e instanceof DOMException && e.name === 'NotAllowedError'
                    ? 'Access denied. Allow the microphone or camera in site settings, or continue typing.'
                    : 'Could not start recording. Check that your device is connected and available.',
            );
        }
    }

    const settings = (
        <>
            <DropdownMenuSeparator />
            <div className="max-w-56 px-2 py-1 text-xs text-muted-foreground">
                Dictation · Your browser may send audio to its speech service.
            </div>
            {[
                ['', 'Off'],
                ['ar-MA', 'العربية (المغرب)'],
                ['fr-FR', 'Français'],
                ['en-US', 'English'],
            ].map(([code, label]) => (
                <DropdownMenuItem key={code} onSelect={() => setLanguage(code)}>
                    <Languages />
                    {label}
                    {language === code ? ' ✓' : ''}
                </DropdownMenuItem>
            ))}
        </>
    );
    const round = 'shrink-0 rounded-full';
    const action =
        round + ' bg-foreground text-background hover:bg-foreground/85';
    const cancel = (
        <Button
            type="button"
            disabled={busy}
            size="icon"
            variant="ghost"
            className={round}
            aria-label="Cancel recording"
            title="Cancel"
            onClick={() => reset(null)}
        >
            <X />
        </Button>
    );
    const active = stage === 'waiting' || stage === 'recording';

    return (
        <div
            onKeyDown={(e) => {
                if (e.key === 'Escape' && !busy) {
                    reset(null);
                }
            }}
        >
            {stage === 'ready' && (
                <div className="flex items-end gap-0.5 sm:gap-2">
                    {children(settings)}
                    {draft.length >= 900 && (
                        <span className="self-center text-xs text-muted-foreground">
                            {1000 - draft.length}
                        </span>
                    )}
                    <Button
                        type="button"
                        disabled={busy}
                        variant="ghost"
                        size="icon"
                        className={round}
                        aria-label="Video note"
                        title="Record video"
                        onClick={() => begin('video')}
                    >
                        <Video className="size-5" />
                    </Button>
                    <Button
                        type="button"
                        disabled={busy}
                        size="icon"
                        variant={draft.trim() ? 'ghost' : 'default'}
                        className={draft.trim() ? round : action}
                        aria-label="Voice note"
                        title="Record voice"
                        onClick={() => begin('audio')}
                    >
                        <Mic className="size-5" />
                    </Button>
                    {draft.trim() && (
                        <Button
                            type="submit"
                            className={action}
                            disabled={busy}
                            size="icon"
                            aria-label="Send message"
                        >
                            <ArrowUp />
                        </Button>
                    )}
                </div>
            )}
            {active && (
                <>
                    {kind === 'video' && (
                        <video
                            ref={camera}
                            muted
                            autoPlay
                            playsInline
                            className="mx-auto mb-2 max-h-[25dvh] rounded-2xl bg-black"
                        />
                    )}
                    <div className="flex items-center gap-3">
                        {cancel}
                        {stage === 'waiting' ? (
                            <span role="status" className="text-sm">
                                Waiting for permission…
                            </span>
                        ) : (
                            <>
                                <span className="size-2 rounded-full bg-red-500 motion-safe:animate-pulse" />
                                <span className="text-sm tabular-nums">
                                    0:{String(seconds).padStart(2, '0')}{' '}
                                    <span className="text-muted-foreground">
                                        / 0:30
                                    </span>
                                </span>
                                <canvas
                                    ref={meter}
                                    aria-hidden
                                    width={600}
                                    height={60}
                                    className="h-8 min-w-0 flex-1 text-violet-500"
                                />
                                <Button
                                    aria-label="Stop"
                                    title="Stop and review"
                                    className={action}
                                    type="button"
                                    size="icon"
                                    onClick={stop}
                                >
                                    <Square className="size-3 fill-current" />
                                </Button>
                            </>
                        )}
                    </div>
                </>
            )}
            {clip && kind && (
                <div className="space-y-2 px-1">
                    <div className="flex items-center gap-1">
                        {cancel}
                        <div className="grid min-w-0 flex-1 justify-items-center [&_audio]:h-10 [&_audio]:w-full [&_audio]:min-w-0 [&_video]:max-h-[24dvh]">
                            {player(kind, clip.url)}
                        </div>
                        <Button
                            type="button"
                            size="icon"
                            variant="ghost"
                            className={round}
                            disabled={busy}
                            title="Retake"
                            aria-label="Retake"
                            onClick={() => begin(kind)}
                        >
                            <RotateCcw />
                        </Button>
                    </div>
                    <div className="flex items-end gap-2">
                        <textarea
                            rows={1}
                            aria-label="Question or transcript"
                            placeholder="Add a question…"
                            maxLength={1000}
                            disabled={busy}
                            value={note}
                            onChange={(e) => setNote(e.target.value)}
                            className="[field-sizing:content] max-h-24 min-w-0 flex-1 resize-none bg-transparent px-2 py-2 outline-none"
                        />
                        <Button
                            type="button"
                            disabled={busy}
                            size="icon"
                            className={action}
                            title="Send note"
                            aria-label="Send note"
                            onClick={async () => {
                                const failure = await send(
                                    note,
                                    clip.file,
                                    kind,
                                );

                                if (failure) {
                                    setError(failure);
                                } else {
                                    reset(null);
                                }
                            }}
                        >
                            <ArrowUp />
                        </Button>
                    </div>
                    <p className="px-2 pb-1 text-xs text-muted-foreground">
                        Private · Only text gets feedback · 5 clips max
                    </p>
                </div>
            )}
            {error && (
                <p role="alert" className="px-3 py-1 text-sm text-red-600">
                    {error}
                </p>
            )}
            {stage === 'ready' && language && (
                <p className="px-3 text-xs text-muted-foreground">
                    Dictation · {language}
                </p>
            )}
        </div>
    );
}
function drawSound(
    stream: MediaStream,
    ref: React.RefObject<HTMLCanvasElement | null>,
) {
    let context: AudioContext | undefined,
        frame = 0;

    try {
        context = new AudioContext();
        const analyser = context.createAnalyser();
        analyser.fftSize = 512;
        context.createMediaStreamSource(stream).connect(analyser);
        const data = new Uint8Array(analyser.fftSize),
            levels = Array<number>(60).fill(0);
        let last = 0;
        function tick(now: number) {
            frame = requestAnimationFrame(tick);
            const canvas = ref.current;

            if (!canvas || now - last < 50) {
                return;
            }

            last = now;
            const ctx = canvas.getContext('2d');

            if (!ctx) {
                return;
            }

            analyser.getByteTimeDomainData(data);
            levels.shift();
            levels.push(Math.min(28, Math.max(...data) - 128));
            ctx.clearRect(0, 0, 600, 60);
            ctx.fillStyle = getComputedStyle(canvas).color;
            levels.forEach((v, i) =>
                ctx.fillRect(i * 10, 28 - v, 5, 4 + 2 * v),
            );
        }
        frame = requestAnimationFrame(tick);
    } catch {
        void context?.close();

        return () => {};
    }

    return () => {
        cancelAnimationFrame(frame);
        void context?.close();
    };
}
