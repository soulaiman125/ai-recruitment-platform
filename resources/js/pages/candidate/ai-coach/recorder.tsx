import { Mic, Video, Square, Send, RotateCcw, Trash2 } from 'lucide-react';
import { useRef, useState, useEffect, useCallback } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';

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
    busy: boolean;
    draft: string;
    send: (text: string, file: File, kind: Kind) => Promise<string | null>;
};
export default function Recorder({ busy, draft, send }: RecorderProps) {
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
    const release = useCallback(() => {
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
        setLanguage('');
    }
    function stop() {
        if (rec.current?.state === 'recording') {
            rec.current.stop();
            release();
        }
    }
    async function begin() {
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

    return (
        <>
            {(['audio', 'video'] as const).map((k) => (
                <Button
                    key={k}
                    type="button"
                    disabled={busy}
                    variant="outline"
                    size="icon"
                    className="rounded-full"
                    aria-label={k === 'audio' ? 'Voice note' : 'Video note'}
                    title={k === 'audio' ? 'Voice note' : 'Video note'}
                    onClick={() => reset(k)}
                >
                    {k === 'audio' ? <Mic /> : <Video />}
                </Button>
            ))}
            <Dialog
                open={!!kind}
                onOpenChange={(open) => {
                    if (!open && !busy) {
                        reset(null);
                    }
                }}
            >
                <DialogContent className="max-h-[92dvh] overflow-y-auto sm:max-w-md">
                    <DialogTitle>
                        {kind === 'audio' ? 'Voice note' : 'Video note'}
                    </DialogTitle>
                    <DialogDescription>
                        Up to 30 seconds · 4 MB. Review before sending. Your
                        chat can hold five recordings across conversations.
                    </DialogDescription>
                    {stage === 'ready' && (
                        <label className="grid gap-2 text-sm">
                            Dictation
                            <select
                                className="rounded-lg border bg-background p-2"
                                value={language}
                                onChange={(e) => setLanguage(e.target.value)}
                            >
                                <option value="">Off · recording only</option>
                                {kind && speech() && (
                                    <>
                                        <option value="ar-MA">
                                            العربية (المغرب)
                                        </option>
                                        <option value="fr-FR">Français</option>
                                        <option value="en-US">English</option>
                                    </>
                                )}
                            </select>
                            {language && (
                                <span className="text-xs text-muted-foreground">
                                    Your browser may send speech to its
                                    recognition provider during recording.
                                </span>
                            )}
                        </label>
                    )}
                    {kind === 'video' && !clip && (
                        <video
                            className={
                                stage === 'recording'
                                    ? 'max-h-[32dvh] w-full rounded-xl bg-black'
                                    : 'hidden'
                            }
                            ref={camera}
                            autoPlay
                            playsInline
                            muted
                        />
                    )}
                    {stage === 'waiting' && (
                        <p role="status">Waiting for device permission…</p>
                    )}
                    {stage === 'recording' && (
                        <div className="flex items-center gap-3">
                            <span className="size-3 animate-pulse rounded-full bg-red-600" />
                            <span className="tabular-nums">
                                0:{String(seconds).padStart(2, '0')} / 0:30
                            </span>
                            <progress
                                className="min-w-0 flex-1 accent-violet-600"
                                value={seconds}
                                max={30}
                            />
                        </div>
                    )}
                    {clip && kind && (
                        <div className="flex justify-center">
                            {player(kind, clip.url)}
                        </div>
                    )}
                    {stage === 'review' && (
                        <label className="grid gap-2 text-sm">
                            Question or transcript
                            <textarea
                                className="w-full rounded-xl border p-3"
                                value={note}
                                rows={3}
                                maxLength={1000}
                                disabled={busy}
                                onChange={(e) => setNote(e.target.value)}
                                placeholder="Optional · the coach responds to text only"
                            />
                            <span className="text-xs text-muted-foreground">
                                Only text is analyzed. Sending saves the
                                recording privately in your chat.
                            </span>
                        </label>
                    )}
                    {error && (
                        <p role="alert" className="text-sm text-red-600">
                            {error}
                        </p>
                    )}
                    <div className="flex flex-wrap justify-end gap-2">
                        <Button
                            type="button"
                            variant="ghost"
                            disabled={busy}
                            onClick={() => reset(null)}
                        >
                            Cancel
                        </Button>
                        {stage === 'ready' && (
                            <Button type="button" onClick={begin}>
                                Start recording
                            </Button>
                        )}
                        {stage === 'recording' && (
                            <Button
                                variant="destructive"
                                type="button"
                                onClick={stop}
                            >
                                <Square />
                                Stop
                            </Button>
                        )}
                        {clip && kind && (
                            <>
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={busy}
                                    onClick={() => reset(kind)}
                                >
                                    <RotateCcw />
                                    Retake
                                </Button>
                                <Button
                                    type="button"
                                    disabled={busy}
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
                                    <Send />
                                    {busy ? 'Sending…' : 'Send note'}
                                </Button>
                            </>
                        )}
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
