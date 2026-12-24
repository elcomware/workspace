import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { router, usePage } from '@inertiajs/react';
import type { JSONContent } from '@tiptap/react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Chart } from '@/components/design-system/charts';
import type { DashboardProps } from './types';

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
    const { t } = useT();
    const {
        auth: { user },
    } = usePage().props;
    const [Composer, setComposer] = useState<
        | typeof import('@/components/workspace/NotebookComposer').NotebookComposer
        | null
    >(null);
    const [loading, setLoading] = useState(false);
    const [loadFailed, setLoadFailed] = useState(false);
    const days = week.map((entry) => formatter.weekday(entry.day));
    const notesPerDay = week.map((entry) => entry.count);

    async function openComposer() {
        if (loading || Composer) return;
        setLoading(true);
        setLoadFailed(false);
        try {
            const { NotebookComposer } =
                await import('@/components/workspace/NotebookComposer');
            setComposer(() => NotebookComposer);
        } catch {
            setLoadFailed(true);
        } finally {
            setLoading(false);
        }
    }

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
                <section className="suite-card grid gap-3 self-start">
                    <h2>{t('Your private notes this week')}</h2>
                    {notesPerDay.some((count) => count > 0) ? (
                        <Chart
                            kind="bars"
                            label={t('Notes saved each day')}
                            categories={days}
                            ticks={days}
                            series={[
                                {
                                    name: t('Notes'),
                                    values: notesPerDay,
                                    tone: 1,
                                },
                            ]}
                            unit=""
                            height={180}
                        />
                    ) : (
                        <p className="suite-muted">
                            {t('No private notes saved this week.')}
                        </p>
                    )}
                    {Composer ? (
                        <Composer />
                    ) : (
                        <div className="grid justify-items-start gap-2">
                            <Button
                                variant="primary"
                                loading={loading}
                                onClick={() => void openComposer()}
                            >
                                {t('Write a private note')}
                            </Button>
                            {loadFailed && (
                                <p
                                    className="text-xs text-[var(--danger)]"
                                    role="alert"
                                >
                                    {t(
                                        'The note editor could not load. Try again.',
                                    )}
                                </p>
                            )}
                        </div>
                    )}
                </section>
                <section className="suite-card grid gap-2.5 self-start">
                    <h2>{t('Recent private notes')}</h2>
                    {notes.length === 0 ? (
                        <p className="suite-muted">{t('No notes yet.')}</p>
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
