import { Button } from '@/components/design-system/Button';
import { useT } from '@/lib/i18n';
import { EditorContent, useEditor, type JSONContent } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import {
    Bold,
    Heading2,
    Italic,
    Link2,
    List,
    ListOrdered,
    Underline,
    Unlink,
} from 'lucide-react';
import { useState } from 'react';

function safeLink(input: string): string | null {
    try {
        const url = new URL(input);
        const unsafe = Array.from(decodeURIComponent(input)).some(
            (char) =>
                char.charCodeAt(0) < 32 ||
                char.charCodeAt(0) === 127 ||
                char.charCodeAt(0) === 92,
        );
        if (
            !['http:', 'https:'].includes(url.protocol) ||
            url.username ||
            url.password ||
            unsafe
        )
            return null;
        return url.toString();
    } catch {
        return null;
    }
}

/** Lazy-loaded sample answer; uses the same strict JSON format as future review responses. */
export default function ReviewRichTextEditor({
    endpoint,
    label,
    onAnswer,
}: {
    endpoint?: string;
    label?: string;
    onAnswer?: (content: JSONContent | undefined) => void;
}) {
    const { t } = useT();
    const [linkOpen, setLinkOpen] = useState(false);
    const [href, setHref] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [verified, setVerified] = useState(false);
    const editor = useEditor({
        extensions: [
            StarterKit.configure({
                blockquote: false,
                code: false,
                codeBlock: false,
                horizontalRule: false,
                strike: false,
                heading: { levels: [1, 2, 3] },
                link: {
                    openOnClick: false,
                    autolink: false,
                    linkOnPaste: false,
                    isAllowedUri: (url) => safeLink(url) !== null,
                    HTMLAttributes: {
                        target: '_blank',
                        rel: 'noopener noreferrer nofollow',
                        class: null,
                    },
                },
            }),
        ],
        immediatelyRender: false,
        shouldRerenderOnTransaction: true,
        editorProps: {
            attributes: {
                'aria-label': label ?? t('Rich-text sample answer'),
                'aria-multiline': 'true',
                role: 'textbox',
            },
        },
        onUpdate: ({ editor }) => {
            onAnswer?.(editor.isEmpty ? undefined : editor.getJSON());
            setVerified(false);
            setError('');
        },
    });
    const verify = async () => {
        if (!editor || busy || !endpoint) return;
        setBusy(true);
        editor.setEditable(false, false);
        setError('');
        setVerified(false);
        try {
            const cookie = document.cookie
                .split('; ')
                .find((item) => item.startsWith('XSRF-TOKEN='));
            const response = await fetch(endpoint, {
                method: 'POST',
                credentials: 'same-origin',
                cache: 'no-store',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice(11) ?? ''),
                },
                body: JSON.stringify({ content: editor.getJSON() }),
            });
            if (!response.ok) {
                const body = (await response.json().catch(() => null)) as {
                    errors?: Record<string, string[]>;
                } | null;
                setError(
                    Object.values(body?.errors ?? {}).flat()[0] ??
                        t('Could not verify the sample answer.'),
                );
                return;
            }
            const body = (await response.json()) as { content: JSONContent };
            if (editor.isDestroyed) return;
            editor.commands.setContent(body.content, { emitUpdate: false });
            setVerified(true);
        } catch {
            setError(t('Could not verify the sample answer.'));
        } finally {
            if (!editor.isDestroyed) editor.setEditable(true, false);
            setBusy(false);
        }
    };
    const applyLink = () => {
        if (!editor) return;
        const url = safeLink(href);
        if (!url) {
            setError(t('Enter a valid HTTP or HTTPS link.'));
            return;
        }
        editor
            .chain()
            .focus()
            .extendMarkRange('link')
            .setLink({ href: url })
            .run();
        setLinkOpen(false);
        setError('');
    };
    if (!editor) return <p role="status">{t('Loading…')}</p>;
    const buttons = [
        {
            label: 'Bold',
            icon: Bold,
            active: editor.isActive('bold'),
            run: () => editor.chain().focus().toggleBold().run(),
        },
        {
            label: 'Italic',
            icon: Italic,
            active: editor.isActive('italic'),
            run: () => editor.chain().focus().toggleItalic().run(),
        },
        {
            label: 'Underline',
            icon: Underline,
            active: editor.isActive('underline'),
            run: () => editor.chain().focus().toggleUnderline().run(),
        },
        {
            label: 'Heading',
            icon: Heading2,
            active: editor.isActive('heading', { level: 2 }),
            run: () => editor.chain().focus().toggleHeading({ level: 2 }).run(),
        },
        {
            label: 'Bullet list',
            icon: List,
            active: editor.isActive('bulletList'),
            run: () => editor.chain().focus().toggleBulletList().run(),
        },
        {
            label: 'Numbered list',
            icon: ListOrdered,
            active: editor.isActive('orderedList'),
            run: () => editor.chain().focus().toggleOrderedList().run(),
        },
    ];
    return (
        <div className="suite-card suite">
            {endpoint && (
                <div className="suite-head">
                    <h3>{t('Rich-text sample answer')}</h3>
                    <span className="suite-muted">{t('Preview only')}</span>
                </div>
            )}
            <div
                className="suite-row"
                role="group"
                aria-label={t('Text formatting')}
            >
                {buttons.map((item) => (
                    <Button
                        key={item.label}
                        variant="icon"
                        aria-label={t(item.label)}
                        title={t(item.label)}
                        aria-pressed={item.active}
                        disabled={busy}
                        onClick={item.run}
                    >
                        <item.icon size={16} />
                    </Button>
                ))}
                <Button
                    variant="icon"
                    aria-label={t('Insert link')}
                    title={t('Insert link')}
                    disabled={busy}
                    onClick={() => {
                        setHref(editor.getAttributes('link').href ?? '');
                        setLinkOpen(!linkOpen);
                    }}
                >
                    <Link2 size={16} />
                </Button>
                <Button
                    variant="icon"
                    aria-label={t('Remove link')}
                    title={t('Remove link')}
                    disabled={busy || !editor.isActive('link')}
                    onClick={() => editor.chain().focus().unsetLink().run()}
                >
                    <Unlink size={16} />
                </Button>
            </div>
            {linkOpen && (
                <div className="suite-row">
                    <label>
                        {t('Link URL')}
                        <input
                            value={href}
                            type="url"
                            onChange={(event) => setHref(event.target.value)}
                        />
                    </label>
                    <Button onClick={applyLink}>{t('Apply')}</Button>
                    <Button onClick={() => setLinkOpen(false)}>
                        {t('Cancel')}
                    </Button>
                </div>
            )}
            <EditorContent
                editor={editor}
                className="review-rich-text min-h-24 rounded-md border border-[var(--rule)] bg-[var(--field)] p-3 text-sm"
            />
            {error && (
                <p role="alert" className="suite-muted">
                    {error}
                </p>
            )}
            {verified && (
                <p role="status" className="suite-muted">
                    {t('Sample format verified')}
                </p>
            )}
            {endpoint && (
                <div className="suite-row">
                    <Button
                        loading={busy}
                        disabled={busy}
                        onClick={() => void verify()}
                    >
                        {t('Verify sample answer')}
                    </Button>
                </div>
            )}
        </div>
    );
}
