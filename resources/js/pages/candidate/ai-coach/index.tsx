import { Head } from '@inertiajs/react';
import axios from 'axios';
import {
    ArrowUpRight,
    BriefcaseBusiness,
    FileText,
    History,
    ImagePlus,
    Loader2,
    MessagesSquare,
    Ellipsis,
    Archive,
    ArchiveRestore,
    Pin,
    PinOff,
    Trash2,
    Pencil,
    Mic,
    Plus,
    Plug,
    Sparkles,
    SquarePen,
    X,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import ReactMarkdown from 'react-markdown';
import remarkGfm from 'remark-gfm';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuTrigger,
    DropdownMenuItem,
} from '@/components/ui/dropdown-menu';
import { ask } from '@/routes/candidate/ai-coach';
import { connectResources, readImage } from './attachments';
import Recorder, { Playback } from './recorder';
import type { Clip } from './recorder';
type Message = {
    role: 'user' | 'assistant';
    content: string;
    recording?: Clip | null;
};
type Chat = { id: number; title: string; is_pinned: boolean };
const prompts = [
    {
        title: 'Review my CV',
        detail: 'Find gaps and improve my score',
        icon: FileText,
        question: 'Review my CV and suggest improvements.',
    },
    {
        title: 'Find my matches',
        detail: 'Compare skills with open jobs',
        icon: BriefcaseBusiness,
        question: 'Which jobs match my skills?',
    },
    {
        title: 'Practice an interview',
        detail: 'Rehearse a question for my role',
        icon: Mic,
        question: 'Give me an interview question based on my skills.',
    },
];
const chats = '/candidate/ai-coach/conversations';
export default function AiCoachPage({ local }: { local: boolean }) {
    const [history, setHistory] = useState<Chat[]>([]),
        [messages, setMessages] = useState<Message[]>([]),
        [id, setId] = useState<number | null>(null);
    const [input, setInput] = useState(''),
        [busy, setBusy] = useState(''),
        [error, setError] = useState(''),
        [panel, setPanel] = useState(false),
        [dialog, setDialog] = useState(false);
    const [address, setAddress] = useState(''),
        [server, setServer] = useState<Awaited<
            ReturnType<typeof connectResources>
        > | null>(null);
    const [attachment, setAttachment] = useState(''),
        [preview, setPreview] = useState(''),
        [page, setPage] = useState(1),
        [more, setMore] = useState(false),
        [older, setOlder] = useState(false),
        [msgPage, setMsgPage] = useState(1);
    const file = useRef<HTMLInputElement>(null),
        box = useRef<HTMLTextAreaElement>(null),
        end = useRef<HTMLDivElement>(null);
    useEffect(
        () => () => {
            if (preview) {
                URL.revokeObjectURL(preview);
            }
        },
        [preview],
    );
    useEffect(
        () => () => {
            if (server) {
                void server.close();
            }
        },
        [server],
    );
    const [archived, setArchived] = useState(false),
        [edit, setEdit] = useState<{
            chat: Chat;
            action: 'delete' | 'rename';
        } | null>(null),
        [title, setTitle] = useState('');
    const request = useRef(0);
    async function manage(
        c: Chat,
        change:
            | { title?: string; is_archived?: boolean; is_pinned?: boolean }
            | 'delete',
    ) {
        setBusy('Updating chat');
        setError('');

        try {
            const url = chats + '/' + c.id;

            if (change === 'delete') {
await axios.delete(url);
} else {
await axios.patch(url, change);
}

            if (
                c.id === id &&
                (change === 'delete' || change.is_archived === true)
            ) {
start();
}

            setEdit(null);
            await loadHistory();
        } catch {
            setEdit(null);
            setPanel(false);
            setError('Unable to update this chat. Please try again.');
        } finally {
            setBusy('');
        }
    }
    async function loadHistory(n = 1, archive = archived) {
        const token = ++request.current;

        try {
            const { data } = await axios.get(chats, {
                params: { page: n, archived: Number(archive) },
            });

            if (token !== request.current) {
return;
}

            setArchived(archive);
            setHistory((prev) =>
                n === 1 ? data.data : [...prev, ...data.data],
            );
            setPage(n);
            setMore(!!data.next_page_url);
        } catch {
            setError('Could not load chat history. Refresh to retry.');
        }
    }
    useEffect(() => {
        const controller = new AbortController();
        const token = ++request.current;
        axios
            .get(chats, { signal: controller.signal })
            .then(({ data }) => {
                if (token !== request.current) {
return;
}

                setHistory(data.data);
                setMore(!!data.next_page_url);
            })
            .catch(() => {
                if (!controller.signal.aborted) {
                    setError('Could not load chat history.');
                }
            });

        return () => controller.abort();
    }, []);
    function clearAttachment() {
        setPreview('');
        setAttachment('');
    }
    function start() {
        setMessages([]);
        setId(null);
        setInput('');
        setError('');
        setPanel(false);
        setOlder(false);
        clearAttachment();
        box.current?.focus();
    }
    async function openChat(chat: number, n = 1) {
        setBusy('Loading chat');
        setError('');

        try {
            const { data } = await axios.get(chats + '/' + chat, {
                params: { page: n },
            });
            const rows = data.messages.data.reverse();
            setMessages((prev) => (n === 1 ? rows : [...rows, ...prev]));
            setOlder(!!data.messages.next_page_url);
            setMsgPage(n);
            setId(chat);
            setPanel(false);

            if (n === 1) {
                setInput('');
                clearAttachment();
                requestAnimationFrame(() => end.current?.scrollIntoView());
            }
        } catch {
            setError('Conversation unavailable.');
        } finally {
            setBusy('');
        }
    }
    async function sendClip(
        text: string,
        file: File,
        kind: Clip['kind'],
    ): Promise<string | null> {
        setBusy('Saving recording');
        setError('');

        try {
            const form = new FormData();
            form.append('recording', file);
            form.append('kind', kind);

            if (text.trim()) {
                form.append('message', text.trim());
            }

            if (id) {
                form.append('conversation_id', String(id));
            }

            const { data } = await axios.post(ask().url, form);
            setId(data.conversation_id);
            setMessages((m) => [
                ...m,
                {
                    role: 'user',
                    content:
                        text.trim() ||
                        (kind === 'audio' ? 'Voice note' : 'Video note'),
                    recording: data.recording,
                },
                { role: 'assistant', content: data.answer },
            ]);
            setInput('');
            clearAttachment();
            await loadHistory();
            requestAnimationFrame(() => end.current?.scrollIntoView());

            return null;
        } catch (e) {
            if (axios.isAxiosError(e)) {
                return (
                    e.response?.data?.errors?.recording?.[0] ??
                    e.response?.data?.errors?.message?.[0] ??
                    (e.response?.status === 429
                        ? 'Please wait a minute and retry.'
                        : 'Could not save recording. Please retry.')
                );
            }

            return 'Could not save recording.';
        } finally {
            setBusy('');
        }
    }
    async function removeClip(clip: Clip) {
        try {
            await axios.delete('/candidate/ai-coach/recordings/' + clip.id);
            setMessages((prev) =>
                prev.map((m) =>
                    m.recording?.id === clip.id ? { ...m, recording: null } : m,
                ),
            );
        } catch {
            setError('Could not delete recording. Please retry.');
        }
    }
    async function send(value: string) {
        const message = value.trim();

        if (!message || busy || message.length > 1000) {
            return;
        }

        setInput('');
        setError('');
        setBusy('Reviewing your question');
        setMessages((m) => [...m, { role: 'user', content: message }]);
        requestAnimationFrame(() => end.current?.scrollIntoView());

        try {
            const { data } = await axios.post(ask().url, {
                message,
                conversation_id: id,
            });
            setId(data.conversation_id);
            setMessages((m) => [
                ...m,
                { role: 'assistant', content: data.answer },
            ]);
            clearAttachment();
            await loadHistory();
        } catch (e) {
            setMessages((m) => m.slice(0, -1));
            setInput(message);
            setError(
                axios.isAxiosError(e) && e.response?.status === 429
                    ? 'Please wait a minute before sending again.'
                    : 'Could not send. Your draft is still here.',
            );
        } finally {
            setBusy('');
            requestAnimationFrame(() => {
                end.current?.scrollIntoView();
                box.current?.focus();
            });
        }
    }
    function insert(text: string, title: string) {
        const next = [input, text].filter(Boolean).join('\n');
        setInput(next.slice(0, 1000));
        setAttachment(title);

        if (next.length > 1000) {
            setError(
                'Only the first 1,000 characters fit. Review before sending.',
            );
        }

        box.current?.focus();
    }
    async function upload(f: File) {
        setBusy('Reading text on this device');
        setError('');

        try {
            const text = await readImage(f);
            setPreview(URL.createObjectURL(f));
            insert(text, f.name);
        } catch (e) {
            setError(
                e instanceof Error ? e.message : 'Unable to read the image.',
            );
        } finally {
            setBusy('');
        }
    }
    const list = (
        <div className="flex h-full min-h-0 flex-col gap-2 p-3">
            <Button
                variant="outline"
                className="justify-start rounded-xl"
                disabled={!!busy}
                onClick={start}
            >
                <SquarePen /> New chat
            </Button>
            <div className="mt-3 flex rounded-xl bg-muted p-1">
                {[false, true].map((a) => (
                    <button
                        key={String(a)}
                        aria-pressed={archived === a}
                        className={
                            'flex-1 rounded-lg py-1.5 text-xs font-medium ' +
                            (archived === a
                                ? 'bg-background shadow-sm'
                                : 'text-muted-foreground')
                        }
                        disabled={!!busy}
                        onClick={() => loadHistory(1, a)}
                    >
                        {a ? 'Archived' : 'Chats'}
                    </button>
                ))}
            </div>
            <div className="min-h-0 flex-1 overflow-y-auto">
                {history.length === 0 && (
                    <p className="p-2 text-sm text-muted-foreground">
                        {archived
                            ? 'No archived chats.'
                            : 'Your conversations will appear here.'}
                    </p>
                )}
                {history.map((c) => (
                    <div
                        key={c.id}
                        data-chat={c.id}
                        className={
                            'flex items-center rounded-xl hover:bg-muted ' +
                            (id === c.id ? 'bg-muted font-medium' : '')
                        }
                    >
                        <button
                            type="button"
                            disabled={!!busy}
                            className="flex min-w-0 flex-1 items-center gap-2 px-2 py-2.5 text-left text-sm"
                            onClick={() => openChat(c.id)}
                        >
                            {c.is_pinned ? (
                                <Pin
                                    aria-label="Pinned"
                                    className="size-4 shrink-0 text-violet-600"
                                />
                            ) : (
                                <MessagesSquare className="size-4 shrink-0 text-muted-foreground" />
                            )}
                            <span className="truncate">{c.title}</span>
                        </button>
                        <DropdownMenu>
                            <DropdownMenuTrigger asChild>
                                <Button
                                    disabled={!!busy}
                                    variant="ghost"
                                    size="icon"
                                    className="size-8 shrink-0 rounded-full"
                                    aria-label={'Options for ' + c.title}
                                >
                                    <Ellipsis />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem
                                    onSelect={() =>
                                        manage(c, { is_pinned: !c.is_pinned })
                                    }
                                >
                                    {c.is_pinned ? <PinOff /> : <Pin />}
                                    {c.is_pinned ? 'Unpin' : 'Pin'}
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    onSelect={() => {
                                        setTitle(c.title);
                                        setEdit({ chat: c, action: 'rename' });
                                    }}
                                >
                                    <Pencil />
                                    Rename
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    onSelect={() =>
                                        manage(c, { is_archived: !archived })
                                    }
                                >
                                    {archived ? (
                                        <ArchiveRestore />
                                    ) : (
                                        <Archive />
                                    )}
                                    {archived ? 'Restore' : 'Archive'}
                                </DropdownMenuItem>
                                <DropdownMenuItem
                                    className="text-red-600 focus:text-red-600"
                                    onSelect={() =>
                                        setEdit({ chat: c, action: 'delete' })
                                    }
                                >
                                    <Trash2 />
                                    Delete
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </div>
                ))}
                {more && (
                    <Button
                        variant="ghost"
                        onClick={() => loadHistory(page + 1)}
                    >
                        More chats
                    </Button>
                )}
            </div>
        </div>
    );

    return (
        <>
            <Head title="AI Career Coach" />
            <Dialog
                open={!!edit}
                onOpenChange={(v) => {
                    if (!v && !busy) {
setEdit(null);
}
                }}
            >
                <DialogContent className="max-w-sm">
                    <DialogTitle>
                        {edit?.action === 'delete'
                            ? 'Delete chat?'
                            : 'Rename chat'}
                    </DialogTitle>
                    <DialogDescription>
                        {edit?.action === 'delete'
                            ? 'This permanently deletes “' +
                              edit.chat.title +
                              '” and all its recordings.'
                            : 'Choose a name for this conversation.'}
                    </DialogDescription>
                    {edit && (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();

                                if (!busy) {
manage(
                                        edit.chat,
                                        edit.action === 'delete'
                                            ? 'delete'
                                            : { title: title.trim() },
                                    );
}
                            }}
                        >
                            {edit.action === 'rename' && (
                                <input
                                    aria-label="Chat name"
                                    required
                                    maxLength={80}
                                    className="mb-4 w-full rounded-lg border p-2"
                                    value={title}
                                    onChange={(e) => setTitle(e.target.value)}
                                />
                            )}
                            <div className="flex justify-end gap-2">
                                <Button
                                    type="button"
                                    variant="outline"
                                    disabled={!!busy}
                                    onClick={() => setEdit(null)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    variant={
                                        edit.action === 'delete'
                                            ? 'destructive'
                                            : 'default'
                                    }
                                    disabled={
                                        !!busy ||
                                        (edit.action === 'rename' &&
                                            !title.trim())
                                    }
                                >
                                    {edit.action === 'delete'
                                        ? 'Delete chat'
                                        : 'Save'}
                                </Button>
                            </div>
                        </form>
                    )}
                </DialogContent>
            </Dialog>
            <div className="relative flex h-[calc(100dvh-4rem)] min-h-0 w-full min-w-0">
                <aside className="hidden w-56 shrink-0 border-r bg-muted/25 xl:block">
                    {list}
                </aside>
                <Dialog open={panel} onOpenChange={setPanel}>
                    <DialogContent className="flex h-[70dvh] flex-col">
                        <DialogTitle>Chat history</DialogTitle>
                        <DialogDescription className="sr-only">
                            Choose a conversation
                        </DialogDescription>
                        {list}
                    </DialogContent>
                </Dialog>
                <section className="flex min-w-0 flex-1 flex-col">
                    <div className="flex items-center gap-2 border-b px-3 py-2 sm:px-6">
                        <Button
                            variant="ghost"
                            size="icon"
                            className="xl:hidden"
                            aria-label="Chat history"
                            onClick={() => setPanel(true)}
                        >
                            <History />
                        </Button>
                        <span className="font-semibold">Career Coach</span>
                        <span className="rounded-full bg-muted px-2 py-1 text-xs text-muted-foreground">
                            {local ? 'Built-in guide' : 'AI'}
                        </span>
                        <Button
                            disabled={!!busy}
                            variant="ghost"
                            size="icon"
                            className="ml-auto"
                            aria-label="Start new chat"
                            onClick={start}
                        >
                            <SquarePen />
                        </Button>
                    </div>
                    <div
                        className="flex-1 overflow-y-auto px-4"
                        aria-live="polite"
                    >
                        {!messages.length ? (
                            <div className="mx-auto flex min-h-full max-w-3xl flex-col justify-center py-6">
                                <div className="mx-auto mb-4 grid size-12 place-items-center rounded-2xl bg-violet-100 text-violet-700 dark:bg-violet-950 dark:text-violet-300">
                                    <Sparkles />
                                </div>
                                <h1 className="text-center text-2xl font-semibold tracking-tight sm:text-4xl">
                                    What’s your next career move?
                                </h1>
                                <p className="mx-auto mt-3 max-w-md text-center text-sm text-muted-foreground">
                                    {local
                                        ? 'Get practical suggestions from your CV, profile and listed jobs. This guide uses rules, not a live AI model.'
                                        : 'Ask about a role, prepare for interviews or refine your CV.'}
                                </p>
                                <div className="mt-7 grid gap-3 md:grid-cols-3">
                                    {prompts.map(
                                        ({
                                            icon: Icon,
                                            title,
                                            detail,
                                            question,
                                        }) => (
                                            <button
                                                type="button"
                                                key={title}
                                                disabled={!!busy}
                                                onClick={() => send(question)}
                                                className="group flex items-center gap-3 rounded-2xl border p-4 text-left transition hover:border-violet-400 hover:bg-muted/50 md:flex-col md:items-start"
                                            >
                                                <span className="flex items-center justify-between text-violet-600 md:w-full">
                                                    <Icon className="size-5" />
                                                    <ArrowUpRight className="hidden size-4 text-muted-foreground md:block" />
                                                </span>
                                                <span>
                                                    <strong className="block text-sm font-medium">
                                                        {title}
                                                    </strong>
                                                    <span className="text-xs text-muted-foreground">
                                                        {detail}
                                                    </span>
                                                </span>
                                            </button>
                                        ),
                                    )}
                                </div>
                            </div>
                        ) : (
                            <div className="mx-auto max-w-3xl space-y-6 py-6">
                                {older && id && (
                                    <Button
                                        disabled={!!busy}
                                        variant="outline"
                                        onClick={() =>
                                            openChat(id, msgPage + 1)
                                        }
                                    >
                                        Earlier messages
                                    </Button>
                                )}
                                {messages.map((m, i) =>
                                    m.role === 'user' ? (
                                        <div
                                            key={i}
                                            className="ml-auto w-fit max-w-[85%] rounded-2xl bg-muted px-4 py-3 text-sm [overflow-wrap:anywhere] whitespace-pre-wrap"
                                        >
                                            {m.content}
                                            {m.recording && (
                                                <Playback
                                                    clip={m.recording}
                                                    remove={() =>
                                                        removeClip(m.recording!)
                                                    }
                                                />
                                            )}
                                        </div>
                                    ) : (
                                        <div key={i} className="flex gap-3">
                                            <Sparkles className="mt-1 size-5 shrink-0 text-violet-600" />
                                            <div className="min-w-0 space-y-3 text-sm leading-7 [overflow-wrap:anywhere] [&_a]:underline [&_h3]:text-lg [&_h3]:font-semibold [&_li]:ml-5 [&_ol]:list-decimal [&_pre]:overflow-auto [&_ul]:list-disc">
                                                <ReactMarkdown
                                                    skipHtml
                                                    remarkPlugins={[remarkGfm]}
                                                    components={{
                                                        img: () => null,
                                                    }}
                                                >
                                                    {m.content}
                                                </ReactMarkdown>
                                            </div>
                                        </div>
                                    ),
                                )}
                                <div ref={end} />
                            </div>
                        )}
                    </div>
                    <div className="mx-auto w-full max-w-3xl px-3 pb-3 sm:pb-5">
                        {busy && (
                            <p
                                role="status"
                                className="flex items-center gap-2 p-2 text-sm"
                            >
                                <Loader2 className="size-4 animate-spin" />
                                {busy}…
                            </p>
                        )}
                        {error && (
                            <p
                                role="alert"
                                className="p-2 text-sm text-red-600"
                            >
                                {error}
                            </p>
                        )}
                        <form
                            className="rounded-[28px] border bg-background p-2 shadow-[0_3px_18px_#0000000d] focus-within:border-violet-400"
                            onSubmit={(e) => {
                                e.preventDefault();
                                send(input);
                            }}
                        >
                            {attachment && (
                                <div className="flex items-center gap-2 rounded-xl bg-muted p-2 text-xs">
                                    {preview && (
                                        <img
                                            className="size-9 rounded object-cover"
                                            src={preview}
                                            alt="Preview"
                                        />
                                    )}
                                    <span className="truncate">
                                        {attachment} · Review imported text
                                    </span>
                                    <button
                                        type="button"
                                        className="ml-auto"
                                        aria-label="Clear imported draft"
                                        onClick={() => {
                                            clearAttachment();
                                            setInput('');
                                        }}
                                    >
                                        <X className="size-4" />
                                    </button>
                                </div>
                            )}
                            <Recorder
                                key={id ?? 'new'}
                                busy={!!busy}
                                draft={input}
                                send={sendClip}
                            >
                                {(settings) => (
                                    <>
                                        <input
                                            hidden
                                            type="file"
                                            accept="image/png,image/jpeg,image/webp"
                                            ref={file}
                                            onChange={(e) => {
                                                const f = e.target.files?.[0];

                                                if (f) {
                                                    upload(f);
                                                }

                                                e.target.value = '';
                                            }}
                                        />
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    type="button"
                                                    disabled={!!busy}
                                                    variant="ghost"
                                                    size="icon"
                                                    className="rounded-full"
                                                    aria-label="Add context"
                                                >
                                                    <Plus />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent
                                                align="start"
                                                side="top"
                                            >
                                                <DropdownMenuItem
                                                    onSelect={() =>
                                                        file.current?.click()
                                                    }
                                                >
                                                    <ImagePlus />
                                                    Read text from image
                                                </DropdownMenuItem>
                                                <DropdownMenuItem asChild>
                                                    <a href="/candidate/resumes">
                                                        <FileText />
                                                        Upload CV
                                                    </a>
                                                </DropdownMenuItem>
                                                <DropdownMenuItem
                                                    onSelect={() =>
                                                        setDialog(true)
                                                    }
                                                >
                                                    <Plug />
                                                    Connect local MCP
                                                </DropdownMenuItem>
                                                {settings}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                        <textarea
                                            ref={box}
                                            rows={1}
                                            aria-label="Message Career Coach"
                                            placeholder="Ask Career Coach…"
                                            value={input}
                                            maxLength={1000}
                                            disabled={!!busy}
                                            className="[field-sizing:content] max-h-32 min-w-0 flex-1 resize-none bg-transparent py-2 text-base outline-none"
                                            onChange={(e) =>
                                                setInput(e.target.value)
                                            }
                                            onKeyDown={(e) => {
                                                if (
                                                    e.key === 'Enter' &&
                                                    !e.shiftKey &&
                                                    !e.nativeEvent.isComposing
                                                ) {
                                                    e.preventDefault();
                                                    send(input);
                                                }
                                            }}
                                        />
                                    </>
                                )}
                            </Recorder>
                        </form>
                    </div>
                </section>
            </div>
            <Dialog
                open={dialog}
                onOpenChange={(v) => {
                    setDialog(v);

                    if (!v) {
                        setServer(null);
                    }
                }}
            >
                <DialogContent>
                    <DialogTitle>Connect local MCP</DialogTitle>
                    <DialogDescription>
                        Read text from a trusted local Streamable HTTP server
                        that allows this site. No messages or CVs are sent to
                        it.
                    </DialogDescription>
                    <input
                        aria-label="Local MCP URL"
                        className="rounded-lg border p-2"
                        placeholder="http://localhost:3000/mcp"
                        value={address}
                        disabled={!!server || !!busy}
                        onChange={(e) => setAddress(e.target.value)}
                    />
                    {!server ? (
                        <Button
                            disabled={!address || !!busy}
                            onClick={async () => {
                                setBusy('Connecting');
                                setError('');

                                try {
                                    setServer(await connectResources(address));
                                } catch {
                                    setError(
                                        'Check the local URL, server permissions and resources support.',
                                    );
                                } finally {
                                    setBusy('');
                                }
                            }}
                        >
                            {busy || 'List resources'}
                        </Button>
                    ) : (
                        <div className="max-h-64 overflow-y-auto">
                            {!server.resources.length && (
                                <p>No resources available.</p>
                            )}
                            {server.resources.map((r) => (
                                <Button
                                    className="w-full justify-start"
                                    variant="ghost"
                                    key={r.uri}
                                    disabled={!!busy}
                                    onClick={async () => {
                                        setBusy('Reading resource');
                                        setError('');

                                        try {
                                            insert(
                                                await server.read(r.uri),
                                                r.name,
                                            );
                                            setDialog(false);
                                            setServer(null);
                                        } catch {
                                            setError(
                                                'Could not read this text resource.',
                                            );
                                        } finally {
                                            setBusy('');
                                        }
                                    }}
                                >
                                    {r.name}
                                </Button>
                            ))}
                        </div>
                    )}
                    {error && <p role="alert">{error}</p>}
                </DialogContent>
            </Dialog>
        </>
    );
}
