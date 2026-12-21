import { useFormat } from '@/lib/format';
import { router, usePage } from '@inertiajs/react';
import { EditorContent, useEditor, type JSONContent } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { BarChart } from 'echarts/charts';
import { GridComponent, TooltipComponent } from 'echarts/components';
import { init, use } from 'echarts/core';
import { SVGRenderer } from 'echarts/renderers';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { store } from '@/routes/notes';
import type { DashboardProps } from './types';

use([BarChart, GridComponent, TooltipComponent, SVGRenderer]);

function plain(node: JSONContent): string {
    return (
        node.text ??
        node.content?.map(plain).join(node.type === 'paragraph' ? '' : ' ') ??
        ''
    );
}

/** Private notebook (personal notes and a weekly count), reached at /dashboard?view=notebook. */
export function Notebook({
    week,
    notes,
}: Pick<DashboardProps, 'week' | 'notes'>) {
    const formatter = useFormat();
    const {
        auth: { user },
    } = usePage().props;
    const chartRef = useRef<HTMLDivElement>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const editor = useEditor({
        extensions: [StarterKit.configure({ link: false })],
        immediatelyRender: false,
        editorProps: {
            attributes: { 'aria-label': 'Private note', role: 'textbox' },
        },
    });

    useEffect(() => {
        if (!chartRef.current) return;
        const element = chartRef.current;
        const graph = init(element, undefined, { renderer: 'svg' });
        graph.setOption({
            grid: { left: 30, right: 14, top: 12, bottom: 32 },
            tooltip: { trigger: 'axis' },
            xAxis: {
                type: 'category',
                data: week.map((w) => formatter.weekday(w.day)),
            },
            yAxis: { type: 'value', minInterval: 1 },
            series: [
                {
                    type: 'bar',
                    data: week.map((w) => w.count),
                    itemStyle: { color: '#bd9146', borderRadius: [4, 4, 0, 0] },
                    barMaxWidth: 34,
                },
            ],
        });
        const watcher = new ResizeObserver(() => graph.resize());
        watcher.observe(element);

        return () => {
            watcher.disconnect();
            graph.dispose();
        };
    }, [week, formatter]);

    useEffect(() => {
        if (!import.meta.env.VITE_REVERB_APP_KEY) return;
        let stopped = false;
        let release = () => {};
        void import('@/workspace-live').then(({ watch }) => {
            if (!stopped) {
                release = watch(user.id, () =>
                    router.reload({ only: ['week', 'notes'] }),
                );
            }
        });

        return () => {
            stopped = true;
            release();
        };
    }, [user.id]);

    return (
        <div className="suite">
            <div className="grid gap-3 md:grid-cols-2">
                <section className="suite-card grid gap-3">
                    <h2>Your private notes this week</h2>
                    <div
                        ref={chartRef}
                        className="h-56"
                        role="img"
                        aria-label="Number of personal notes saved each day over the last seven days"
                    />
                    <div className="grid gap-2 border-t border-[var(--rule)] pt-3">
                        <EditorContent
                            editor={editor}
                            className="min-h-24 rounded-md border border-[var(--rule)] bg-[var(--field)] p-3 text-sm"
                        />
                        {error && (
                            <p
                                role="alert"
                                className="text-xs text-[var(--danger)]"
                            >
                                {error}
                            </p>
                        )}
                        <Button
                            disabled={busy}
                            onClick={() => {
                                if (!editor) return;
                                setBusy(true);
                                setError('');
                                router.post(
                                    store.url(),
                                    { content: editor.getJSON() },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () =>
                                            editor.commands.clearContent(),
                                        onError: (errors) =>
                                            setError(
                                                errors.content ??
                                                    'Unable to save note.',
                                            ),
                                        onFinish: () => setBusy(false),
                                    },
                                );
                            }}
                        >
                            Save private note
                        </Button>
                    </div>
                </section>
                <section className="suite-card grid gap-2.5 self-start">
                    <h2>Recent private notes</h2>
                    {notes.length === 0 ? (
                        <p className="suite-muted">No notes yet.</p>
                    ) : (
                        notes.map((note) => (
                            <article
                                key={note.id}
                                className="rounded-md border border-[var(--rule)] bg-[var(--field)] p-3 text-sm"
                            >
                                <p>{plain(note.content)}</p>
                                <small className="mt-1 block text-xs text-[var(--quiet)]">
                                    {formatter.dateTime(note.created)}
                                </small>
                            </article>
                        ))
                    )}
                </section>
            </div>
        </div>
    );
}
