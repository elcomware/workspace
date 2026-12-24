import { Button } from '@/components/design-system/Button';
import { RecordSplit } from './RecordSplit';
import { StatusChip } from '@/components/design-system/Controls';
import { Segmented } from '@/components/design-system/charts';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { useState, useRef, useLayoutEffect } from 'react';
import { toast } from 'sonner';
import { update } from './changes';
import { Panel } from './Panel';
import { ScrollTools } from './ScrollTools';
import { path, query, states, url, type Data, type Props } from './model';
import '@Modules/Delivery/resources/css/registers.css';

const short: Record<string, string> = {
    '4.1': 'Charter',
    '4.2': 'Management plan',
    '4.3': 'Direct work',
    '4.4': 'Knowledge',
    '4.5': 'Monitor work',
    '4.6': 'Change control',
    '4.7': 'Close phase',
    '5.1': 'Scope plan',
    '5.2': 'Requirements',
    '6.1': 'Schedule plan',
    '6.4': 'Estimate duration',
    '7.1': 'Cost plan',
    '8.1': 'Quality plan',
    '9.1': 'Resource plan',
    '9.2': 'Estimate resources',
    '10.1': 'Comms plan',
    '10.2': 'Manage comms',
    '10.3': 'Monitor comms',
    '11.1': 'Risk plan',
    '11.3': 'Qualitative analysis',
    '11.4': 'Quantitative analysis',
    '11.6': 'Apply responses',
    '12.1': 'Procurement plan',
    '12.2': 'Procure',
    '12.3': 'Control contracts',
    '13.1': 'Identify stakeholders',
    '13.2': 'Plan engagement',
    '13.3': 'Manage engagement',
    '13.4': 'Monitor engagement',
};

export default function Matrix(p: Props) {
    const d = p.registers as Data;
    const [lens, setLens] = useState(query().get('lens') === '7' ? '7' : '6');
    const [selected, select] = useState(query().get('process') ?? '');
    const [templates, show] = useState(false);
    const [busy, setBusy] = useState(false);
    const scroll = useRef<HTMLDivElement>(null);
    const processes = new Map(
        d.records
            .filter((r) => r.kind === 'Process')
            .map((r) => [r.process, r]),
    );
    const item = d.catalog.find((r) => r[0] === selected);
    const by = lens === '7' ? 3 : 1;
    const groups = [...new Set(d.catalog.map((r) => r[2]))];
    const areas = [...new Set(d.catalog.map((r) => r[by]))].map((area) => {
        const rows = d.catalog.filter((c) => c[by] === area);
        const included = rows.filter(
            (c) => processes.get(c[0])?.status !== 'Not applicable',
        );
        const done = included.filter((c) =>
            ['Done', 'Verified'].includes(processes.get(c[0])?.status ?? ''),
        ).length;
        return {
            area,
            rows,
            coverage: (
                <span className="rg-coverage">
                    <span>
                        {done} / {included.length} complete
                    </span>
                    <progress
                        aria-label={area + ' coverage'}
                        max={included.length || 1}
                        value={done}
                    />
                </span>
            ),
        };
    });
    useLayoutEffect(() => {
        const el = scroll.current;
        const cell = el?.querySelector<HTMLElement>('[data-active=true]');
        if (!el || !cell || !el.clientWidth) return;
        const area = el.querySelector('th')?.clientWidth ?? 140;
        const r = el.getBoundingClientRect(),
            c = cell.getBoundingClientRect();
        if (c.left < r.left + area || c.right > r.right)
            el.scrollLeft += c.left - r.left - area - 12;
        if (c.top < r.top + 40 || c.bottom > r.bottom)
            el.scrollTop += c.top - r.top - 50;
    }, [selected, lens]);

    function change(key: string, l = lens) {
        select(key);
        setLens(l);
        history.replaceState(
            history.state,
            '',
            url(p, { tab: 'matrix', lens: l, ...(key && { process: key }) }),
        );
    }
    async function save(values: Record<string, unknown>) {
        setBusy(true);
        const result = await p.send(path(p), values);
        if (result === true) {
            toast.success('Matrix updated');
            show(false);
        } else toast.error(String(result));
        setBusy(false);
    }
    function cell([key, , group, , name]: string[]) {
        const row = processes.get(key);
        const status = row?.status ?? 'Not started';
        return (
            <div
                key={key}
                className="rg-cell"
                data-state={status}
                data-active={selected === key}
            >
                <button
                    title={name}
                    onClick={() => change(selected === key ? '' : key)}
                >
                    <small>{key}</small>
                    {short[key] ?? name}
                    <span>{group}</span>
                </button>
                <StatusChip
                    label={name + ' state'}
                    value={status}
                    disabled={!p.canManage || busy}
                    options={[
                        ...states,
                        ...(status === 'Not applicable' ? [status] : []),
                    ]}
                    onChange={(v) =>
                        row
                            ? void update(p, row, { status: v })
                            : void save({
                                  kind: 'Process',
                                  process: key,
                                  status: v,
                              })
                    }
                />
            </div>
        );
    }
    return (
        <section className="rg">
            <div className="rg-bar">
                <Segmented
                    label="Matrix lens"
                    value={lens}
                    items={[
                        { id: '6', label: 'Processes · 6th edition' },
                        { id: '7', label: 'Domains · 7th edition' },
                    ]}
                    onChange={(v) => change(selected, v)}
                />
                <ScrollTools target={scroll} />
                {p.canManage && (
                    <SectionAction>
                        <Button
                            aria-expanded={templates}
                            onClick={() => show(!templates)}
                        >
                            Templates
                        </Button>
                    </SectionAction>
                )}
            </div>
            {templates && (
                <div className="rg-box">
                    <form
                        className="rg-bar"
                        onSubmit={(e) => {
                            e.preventDefault();
                            void save({
                                template: new FormData(e.currentTarget).get(
                                    'name',
                                ),
                            });
                        }}
                    >
                        <input
                            required
                            name="name"
                            aria-label="Template name"
                            placeholder="Template name"
                        />
                        <Button type="submit" disabled={busy}>
                            Save tailoring
                        </Button>
                    </form>
                    {d.templates.map((t) => (
                        <Button
                            key={t.id}

                            disabled={busy}
                            onClick={() => void save({ apply: t.id })}
                        >
                            Apply {t.name}
                        </Button>
                    ))}
                    <small>
                        Only unconfigured processes receive owners and
                        exclusions.
                    </small>
                </div>
            )}
            <RecordSplit
                name="Matrix"
                panel={
                    item && (
                        <Panel
                            key={selected}
                            p={p}
                            row={processes.get(selected)}
                            kind="Process"
                            item={item}
                            close={() => change('')}
                        />
                    )
                }
            >
                <div
                    ref={scroll}
                    className="rg-scroll"
                    tabIndex={0}
                    role="region"
                    aria-label="Process groups"
                >
                    <table className="rg-matrix">
                        <thead>
                            <tr>
                                <th>
                                    {by === 1
                                        ? 'Knowledge area'
                                        : 'Performance domain'}
                                </th>
                                {groups.map((g) => (
                                    <th scope="col" key={g}>
                                        {g === 'Monitoring and controlling'
                                            ? 'Monitor & control'
                                            : g}
                                    </th>
                                ))}
                            </tr>
                        </thead>
                        <tbody>
                            {areas.map(({ area, rows, coverage }) => (
                                <tr key={area}>
                                    <th scope="row">
                                        {area}
                                        {coverage}
                                    </th>
                                    {groups.map((g) => (
                                        <td key={g}>
                                            <div className="rg-stack">
                                                {rows
                                                    .filter((r) => r[2] === g)
                                                    .map(cell)}
                                            </div>
                                        </td>
                                    ))}
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="rg-mobile">
                    {areas.map(({ area, rows, coverage }) => (
                        <section key={lens + area}>
                            {' '}
                            <h3>
                                {area}
                                {coverage}
                            </h3>
                            {rows.map(cell)}
                        </section>
                    ))}
                </div>
            </RecordSplit>
        </section>
    );
}
