import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { router, usePage } from '@inertiajs/react';
import { saveWithUndo } from '@/components/design-system/Controls';
import { Gantt } from '@/components/design-system/Gantt';
import { date } from '../delivery/desk-model';
import { day, iso, type ViewProps } from './model';
export function Timeline(p: ViewProps) {
    const formatter = useFormat();
    const { url } = usePage();
    const preview = p.info.preview;
    const changes: Record<string, [string, string]> =
        preview && 'changes' in preview ? preview.changes : {};
    function request(id?: string, shift?: number) {
        const q = new URLSearchParams(p.query);
        if (id && shift) {
            q.set('moveTask', id);
            q.set('moveDays', String(shift));
        } else {
            q.delete('moveTask');
            q.delete('moveDays');
        }
        router.get(
            url.split('?')[0] + '?' + q,
            {},
            {
                only: ['work'],
                replace: true,
                preserveState: true,
                preserveScroll: true,
            },
        );
    }
    const zoom = p.query.get('zoom') ?? 'week';
    return (
        <SharedPanel className="wk-card wk-stack">
            {preview && (
                <section className="wk-tools" role="status">
                    {'error' in preview ? (
                        <strong>{preview.error}</strong>
                    ) : (
                        <>
                            <strong>
                                Preview · {Object.keys(changes).length} tasks
                            </strong>
                            {Object.entries(changes).map(([id, dates]) => (
                                <small key={id}>
                                    {p.all.find((t) => t.id === id)?.title} ·{' '}
                                    {date(formatter, dates[0])} –{' '}
                                    {date(formatter, dates[1])}
                                </small>
                            ))}
                            {p.edit && (
                                <Button
                                    variant="primary"
                                    onClick={async () => {
                                        const send = (undo: boolean) =>
                                            p.send('/work/' + p.project.id, {
                                                move: preview.token,
                                                undo,
                                            });
                                        if (
                                            await saveWithUndo(
                                                'Schedule updated',
                                                () => send(false),
                                                () => send(true),
                                            )
                                        )
                                            request();
                                    }}
                                >
                                    Apply move
                                </Button>
                            )}
                        </>
                    )}
                    <Button onClick={() => request()}>Cancel</Button>
                </section>
            )}
            <Gantt
                groups={p.info.calendar.map((g) => ({
                    id: String(g.id),
                    name: g.name,
                    gate: g.gate ? day(g.gate) : null,
                }))}
                today={day(p.today)}
                format={(n) => date(formatter, iso(n), true)}
                open={p.open}
                move={p.edit && !preview ? request : undefined}
                zoom={zoom === 'day' || zoom === 'month' ? zoom : 'week'}

                rows={p.rows.map((t) => ({
                    id: t.id,
                    title: t.title,
                    group: String(t.phase ?? ''),
                    fixed: !!t.done || !!t.fixed,
                    start: day(changes[t.id]?.[0] ?? t.forecastStart),
                    end: day(changes[t.id]?.[1] ?? t.forecastEnd),
                    preview: !!changes[t.id],
                    baseline: (t.baseline ?? [t.start, t.end]).map(day),
                    critical: !t.slack,
                    done: t.done ? day(t.done) : undefined,
                    links: t.links.map((l) => ({
                        from: String(l.from),
                        type: l.type,
                        lag: l.lag,
                    })),
                }))}
            />
        </SharedPanel>
    );
}
