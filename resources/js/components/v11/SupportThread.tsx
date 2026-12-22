import { useT } from '@/lib/i18n';
import { useEffect, useRef, useState } from 'react';
import { useForm, usePoll } from '@inertiajs/react';
import { Paperclip, Send } from 'lucide-react';
import { Button } from './Button';
import { PersonAvatar } from './PersonAvatar';
import { Combobox } from './Controls';
import { MediaPicker, type PickedMedia } from './MediaPicker';
import { useFormat, type Formatter } from '@/lib/format';
import './support-thread.css';
export type Conversation = {
    id: string;
    title: string;
    status: string;
    body: string;
    at: string;
    replies: {
        id: string;
        author: string;
        at: string;
        fromClient: boolean;
        internal?: boolean;
        files?: { url: string; title: string }[];
        body: string;
        memberId?: number;
    }[];
};
export function sentAt(formatter: Formatter, at: string) {
    return formatter.dateTime(at);
}
// Keep the list live when the selected ticket leaves a filter or the inbox is empty.
export function ConversationPoll() {
    usePoll(15000, { only: ['tickets', 'workspace'] });
    return null;
}

export function SupportThread({
    ticket: t,
    endpoint,
    client,
    space,
    staff = false,
    canReply = true,
    historyEndpoint,
    olderBefore,
}: {
    ticket: Conversation;
    endpoint: string;
    client: string;
    space?: string;
    staff?: boolean;
    canReply?: boolean;
    historyEndpoint?: string;
    olderBefore?: string | null;
}) {
    const formatter = useFormat();
    const { t: translate } = useT();
    const form = useForm({
        body: '',
        internal: false,
        resolve: false,
        files: [] as number[],
    });
    const [picker, open] = useState(false);
    const [files, attach] = useState<PickedMedia[]>([]);
    const feed = useRef<HTMLDivElement>(null);
    const [history, setHistory] = useState<{
        replies: Conversation['replies'];
        olderBefore: string | null;
    } | null>(null);
    const [historyLoading, setHistoryLoading] = useState(false);
    const [historyError, setHistoryError] = useState(false);
    const request = useRef<AbortController | null>(null);
    const historyFocus = useRef(false);
    const olderButton = useRef<HTMLButtonElement>(null);
    const latestButton = useRef<HTMLButtonElement>(null);
    const cursor = history ? history.olderBefore : olderBefore;
    const replies = history?.replies ?? t.replies;
    const latestId = history ? null : t.replies.at(-1)?.id;
    useEffect(() => () => request.current?.abort(), []);
    useEffect(() => {
        const node = feed.current;
        if (node) node.scrollTop = history ? 0 : node.scrollHeight;
    }, [history, latestId]);
    useEffect(() => {
        if (!historyFocus.current || historyLoading) return;
        historyFocus.current = false;
        if (document.activeElement === document.body) {
            (olderButton.current ?? latestButton.current)?.focus();
        }
    }, [history, historyLoading]);
    const latest = () => {
        request.current?.abort();
        request.current = null;
        setHistory(null);
        setHistoryLoading(false);
        setHistoryError(false);
    };
    const older = async () => {
        if (!historyEndpoint || !cursor || historyLoading) return;
        historyFocus.current = true;
        const controller = new AbortController();
        request.current?.abort();
        request.current = controller;
        setHistoryLoading(true);
        setHistoryError(false);
        try {
            const response = await fetch(
                historyEndpoint + '?before=' + encodeURIComponent(cursor),
                {
                    headers: { Accept: 'application/json' },
                    signal: controller.signal,
                },
            );
            if (!response.ok) throw new Error('History unavailable');
            const page: {
                replies: Conversation['replies'];
                olderBefore: string | null;
            } = await response.json();
            if (request.current === controller && !controller.signal.aborted)
                setHistory(page);
        } catch {
            if (request.current === controller && !controller.signal.aborted)
                setHistoryError(true);
        } finally {
            if (request.current === controller && !controller.signal.aborted)
                setHistoryLoading(false);
        }
    };
    const send = (resolve = false) => {
        if (!form.data.body.trim() || form.processing) return;
        form.transform((data) =>
            staff
                ? { ...data, resolve, files: files.map((f) => f.id) }
                : { body: data.body },
        );
        form.post(endpoint, {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                attach([]);
                latest();
            },
        });
    };
    const items: Conversation['replies'] = [
        {
            id: 'original',
            author: client,
            fromClient: true,
            at: t.at,
            body: t.body,
        },
        ...replies,
    ];
    return (
        <div className="st-thread">
            {historyEndpoint && (cursor || history || historyError) && (
                <div className="v-line st-history">
                    {history && (
                        <small role="status">
                            {translate('Reading older replies')}
                        </small>
                    )}
                    {cursor && (
                        <Button
                            size="sm"
                            onClick={older}
                            ref={olderButton}
                            loading={historyLoading}
                        >
                            {translate('Older replies')}
                        </Button>
                    )}
                    {history && (
                        <Button
                            size="sm"
                            ref={latestButton}
                            onClick={() => {
                                historyFocus.current = true;
                                latest();
                            }}
                        >
                            {translate('Latest replies')}
                        </Button>
                    )}
                    {historyError && (
                        <small role="alert">
                            {translate(
                                'Could not load older replies. Try again.',
                            )}
                        </small>
                    )}
                </div>
            )}
            <div className="st-feed" role="log" ref={feed}>
                {items.map((m) => (
                    <div
                        key={m.id}
                        className="st-message"
                        data-own={m.fromClient !== staff}
                        data-note={!!m.internal}
                    >
                        <PersonAvatar
                            id={m.memberId}
                            name={m.author}
                            size={29}
                        />
                        <div>
                            <div className="v-line">
                                <b>{m.author}</b>
                                {m.internal && (
                                    <b>{translate('Team note · private')}</b>
                                )}
                                <small>{sentAt(formatter, m.at)}</small>
                            </div>
                            <p>{m.body}</p>
                            {m.files?.map((f) => (
                                <a key={f.url} href={f.url}>
                                    {f.title}
                                </a>
                            ))}
                        </div>
                    </div>
                ))}
            </div>
            {canReply && (
                <form
                    className="st-composer"
                    data-note={form.data.internal}
                    onSubmit={(e) => {
                        e.preventDefault();
                        send();
                    }}
                >
                    {staff && (
                        <div className="v-line">
                            <Button
                                size="sm"
                                aria-pressed={!form.data.internal}
                                onClick={() => form.setData('internal', false)}
                            >
                                {translate('Reply')}
                            </Button>
                            <Button
                                size="sm"
                                aria-pressed={form.data.internal}
                                onClick={() => form.setData('internal', true)}
                            >
                                {translate('Team note')}
                            </Button>
                            <Combobox
                                label={translate('Saved replies')}
                                value=""
                                placeholder={translate('Saved replies')}
                                options={[
                                    'Thanks for the details. We’re looking into this and will follow up here.',
                                    'Could you share a screenshot and the steps that led to the problem?',
                                    'We’ve made the change. Please let us know if it works for you.',
                                ].map((value) => translate(value))}
                                onChange={(v) => form.setData('body', v)}
                            />
                        </div>
                    )}
                    <textarea
                        rows={3}
                        value={form.data.body}
                        aria-label={translate('Message')}
                        maxLength={1400}
                        placeholder={
                            form.data.internal
                                ? translate('Only your team will see this note')
                                : staff
                                  ? translate('Reply to the client…')
                                  : translate('Reply to your project team…')
                        }
                        onChange={(e) => form.setData('body', e.target.value)}
                        onKeyDown={(e) => {
                            if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) {
                                e.preventDefault();
                                send();
                            }
                        }}
                    />
                    {files.map((f) => (
                        <Button
                            key={f.id}
                            size="sm"
                            onClick={() =>
                                attach(files.filter((a) => a.id !== f.id))
                            }
                        >
                            {f.title} ×
                        </Button>
                    ))}
                    {Object.values(form.errors).map((message) => (
                        <p role="alert" key={message}>
                            {message}
                        </p>
                    ))}
                    <div className="v-line">
                        {staff && space && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => open(true)}
                            >
                                <Paperclip size={15} />
                                {translate('Attach')}
                            </Button>
                        )}
                        <small>
                            {form.data.internal
                                ? translate('Private to staff')
                                : translate('Ctrl + Enter to send')}
                        </small>
                        {staff && !form.data.internal && (
                            <Button
                                onClick={() => send(true)}
                                disabled={
                                    form.processing || !form.data.body.trim()
                                }
                            >
                                {translate('Send and resolve')}
                            </Button>
                        )}
                        <Button
                            type="submit"
                            variant="primary"
                            loading={form.processing}
                            disabled={!form.data.body.trim()}
                        >
                            <Send size={14} />
                            {form.data.internal
                                ? translate('Save note')
                                : t.status === 'Resolved' && !staff
                                  ? translate('Reply and reopen')
                                  : translate('Send')}
                        </Button>
                    </div>
                </form>
            )}
            {picker && (
                <MediaPicker
                    modern
                    multiple
                    open
                    spaceKey={space}
                    onClose={() => open(false)}
                    onSelect={(items) => {
                        attach(items);
                        open(false);
                    }}
                />
            )}
        </div>
    );
}
