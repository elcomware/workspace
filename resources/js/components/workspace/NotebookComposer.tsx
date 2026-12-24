import { router } from '@inertiajs/react';
import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { useT } from '@/lib/i18n';
import { store } from '@/routes/notes';

/** Loaded only when a person chooses to write. Keep the existing document format. */
export function NotebookComposer() {
    const { t } = useT();
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const editor = useEditor({
        extensions: [StarterKit.configure({ link: false })],
        immediatelyRender: false,
        autofocus: 'end',
        editorProps: {
            attributes: {
                'aria-label': t('Private note'),
                'aria-multiline': 'true',
                role: 'textbox',
            },
        },
    });

    return (
        <div className="grid gap-2">
            <EditorContent
                editor={editor}
                className="min-h-24 rounded-md border border-[var(--rule)] bg-[var(--field)] p-3 text-sm"
            />
            {error && (
                <p role="alert" className="text-xs text-[var(--danger)]">
                    {error}
                </p>
            )}
            <Button
                variant="primary"
                loading={busy}
                disabled={!editor}
                onClick={() => {
                    if (!editor) return;
                    setBusy(true);
                    setError('');
                    router.post(
                        store.url(),
                        { content: editor.getJSON() },
                        {
                            preserveScroll: true,
                            onSuccess: () => editor.commands.clearContent(),
                            onError: (errors) =>
                                setError(
                                    errors.content ?? t('Unable to save note.'),
                                ),
                            onFinish: () => setBusy(false),
                        },
                    );
                }}
            >
                {t('Save private note')}
            </Button>
        </div>
    );
}
