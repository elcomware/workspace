import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
import { Link } from '@inertiajs/react';

import type { Workspace } from './model';
export default function PortfolioTimeline({
    projects,
    performance,
    base,
    today,
}: Workspace) {
    const formatter = useFormat();
    const { t } = useT();
    const start = Math.min(
        ...projects.map((p) => Date.parse(p.start)),
        Date.parse(today),
    );
    const finish = Math.max(
        ...projects.map((p) => Date.parse(p.due || p.start)),
        Date.parse(today) + 86400000,
    );
    const pos = (s: string) =>
        (100 * (Date.parse(s) - start)) / (finish - start);
    return (
        <SharedPanel className="dx-card">
            <div className="dx-row v-card-heading" data-workspace="delivery">
                <h2>{t('Delivery timeline')}</h2>
                <span className="dx-end" />
                <small>
                    {formatter.date(new Date(start).toISOString())} –{' '}
                    {formatter.date(new Date(finish).toISOString())}
                </small>
            </div>
            {projects.map((p) => (
                <div className="dx-track" key={p.id}>
                    <Link href={base + '?project=' + p.id}>
                        <b>{p.name}</b>
                    </Link>
                    <span>
                        {performance[p.id].phases.map((f) => (
                            <Link
                                href={
                                    base +
                                    '?project=' +
                                    p.id +
                                    '&tab=gates&phase=' +
                                    f.id
                                }
                                className="dx-bar"
                                key={f.id}
                                title={f.name + ' · ' + formatter.date(f.end)}
                                style={{
                                    left: pos(f.start) + '%',
                                    width:
                                        Math.max(
                                            1,
                                            pos(f.end || f.start) -
                                                pos(f.start),
                                        ) + '%',
                                }}
                            >
                                {f.name}
                            </Link>
                        ))}
                        <i style={{ left: pos(today) + '%' }} />
                    </span>
                </div>
            ))}
            {!projects.length && <p>{t('No projects match these filters.')}</p>}
        </SharedPanel>
    );
}
