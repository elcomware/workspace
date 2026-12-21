import { useFormat } from '@/lib/format';
import { date } from '../delivery/desk-model';
import type { Props, Entry } from './model';
export function RecordHistory({ row, p }: { row: Entry; p: Props }) {
    const formatter = useFormat();
    return (
        <section>
            <h3>Activity</h3>{' '}
            {row.history.map((h, index) => {
                const v = JSON.parse(h.snapshot) as Entry;
                return (
                    <article key={h.revision}>
                        <small>
                            version {h.revision} · {date(formatter, h.at, true)}{' '}
                            ·{' '}
                            {h.actor.startsWith('Member')
                                ? (p.members.find(
                                      (m) => m.id === h.actor.split(' ')[1],
                                  )?.name ?? 'Former member')
                                : h.actor.startsWith('Legacy')
                                  ? 'Previous project records'
                                  : h.actor}
                        </small>
                        <p>
                            {v.title} · {v.status} ·{' '}
                            {v.shared ? 'Shared' : 'Internal'}
                        </p>
                        {index > 0 && <p>{v.summary}</p>}
                        {index > 0 &&
                            Object.entries(v.data)
                                .filter(([, val]) => val)
                                .map(([k, val]) => (
                                    <p key={k}>
                                        {k} ·{' '}
                                        {k === 'review'
                                            ? date(formatter, val, true)
                                            : val}
                                    </p>
                                ))}
                    </article>
                );
            })}
        </section>
    );
}
