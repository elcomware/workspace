import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { RecordSplit } from './RecordSplit';
import { MemberPicker, StatusChip } from '@/components/design-system/Controls';
import { Segmented } from '@/components/design-system/charts';
import { update, statuses } from './changes';
import { SectionAction } from '@/components/design-system/WorkspaceNav';
import { tableVisit } from '@/components/design-system/tableVisit';
import { actionIcons } from '@/components/design-system/actionIcons';
import { router } from '@inertiajs/react';
import { ScrollTools } from './ScrollTools';
import { useState, useRef, useLayoutEffect } from 'react';
import { DataTable } from '@/components/design-system/DataTable';
import { HeatMap } from '@/components/design-system/HeatMap';
import { date } from '../delivery/desk-model';
import { Panel } from './Panel';
import { fields, path, query, url } from './model';
import type { Data, Entry, Props } from './model';
import '@Modules/Delivery/resources/css/registers.css';
export default function Registers(p: Props) {
    const formatter = useFormat();
    const d = p.registers as Data;
    const initial = query().get('kind') ?? 'Risk';
    const [kind, setKind] = useState(
        Object.hasOwn(fields, initial) ? initial : 'Risk',
    );
    const scroll = useRef<HTMLDivElement>(null);
    const table = useRef<HTMLDivElement>(null);
    useLayoutEffect(() => {
        const el = scroll.current;
        const active = el?.querySelector<HTMLElement>('[aria-pressed=true]');
        if (el && active) {
            const a = active.getBoundingClientRect(),
                b = el.getBoundingClientRect();
            if (a.left < b.left || a.right > b.right)
                el.scrollLeft += a.left - b.left - 8;
        }
    }, [kind]);
    const [id, select] = useState(query().get('record') ?? '');
    const [cell, filter] = useState(query().get('cell') ?? '');
    const [error, notify] = useState('');
    const change = (k: string, r = '', c = '') => {
        if (d.server && (k !== kind || c !== cell)) {
            router.get(
                url(p, { tab: 'registers', kind: k, cell: c }),
                {},
                { preserveScroll: true },
            );
            return;
        }
        setKind(k);
        select(r);
        filter(c);
        history.replaceState(
            history.state,
            '',
            url(p, {
                tab: 'registers',
                ...(query().get('table')
                    ? { table: query().get('table')! }
                    : {}),
                kind: k,
                ...(r && { record: r }),
                ...(c && { cell: c }),
            }),
        );
    };
    const rows = d.records.filter((r) => r.kind === kind);
    const row = rows.find((r) => String(r.id) === id);
    const risk = kind === 'Risk';
    const x = risk ? 'impact' : 'interest',
        y = risk ? 'probability' : 'power';
    const key = (r: Entry) => r.data[y] + '-' + r.data[x];
    const score = (r: Entry) => Number(r.data[y]) * Number(r.data[x]) || 0;
    const counts: Record<string, number> = {};
    for (const r of rows) counts[key(r)] = (counts[key(r)] ?? 0) + 1;
    const open = row || id === 'new';
    return (
        <section className="rg">
            <div className="rg-bar rg-strip">
                <div ref={scroll} className="rg-switch">
                    <Segmented
                        label="Register"
                        value={kind}
                        items={Object.keys(fields).map((k) => ({
                            id: k,
                            label: k,
                            count:
                                d.totals?.[k] ??
                                d.records.filter((r) => r.kind === k).length,
                        }))}
                        onChange={(k) => change(k)}
                    />
                </div>
                <ScrollTools target={scroll} label="registers" />
                {p.canManage && (
                    <SectionAction>
                        <Button
                            variant="primary"
                            onClick={() => change(kind, 'new')}
                        >
                            New {kind.toLowerCase()}
                        </Button>
                    </SectionAction>
                )}
            </div>
            <RecordSplit
                name="Registers"
                panel={
                    open && (
                        <Panel
                            p={p}
                            key={kind + id}
                            kind={kind}
                            row={row}
                            close={() => change(kind, '', cell)}
                        />
                    )
                }
            >
                <div className="rg">
                    {(risk || kind === 'Stakeholder') && (
                        <div className="rg-box">
                            <HeatMap
                                x={x}
                                y={y}
                                counts={d.heat ?? counts}
                                selected={cell}
                                onSelect={(c) => change(kind, '', c)}
                            />
                            <div>
                                <h3>
                                    {risk
                                        ? 'Probability × impact'
                                        : 'Power × interest'}
                                </h3>
                                <p>
                                    {risk
                                        ? 'Scores of 15 or more need closer review.'
                                        : 'High power and interest warrant closer engagement.'}
                                </p>{' '}
                                {cell ? (
                                    <Button onClick={() => change(kind)}>
                                        Clear filter ·{' '}
                                        {cell.replace('-', ' × ')}
                                    </Button>
                                ) : (
                                    <b>
                                        {d.high ??
                                            rows.filter(
                                                (r) =>
                                                    score(r) >= 15 &&
                                                    ![
                                                        'Done',
                                                        'Closed',
                                                    ].includes(r.status),
                                            ).length}{' '}
                                        {risk
                                            ? 'high exposure'
                                            : 'high priority'}
                                    </b>
                                )}
                            </div>
                        </div>
                    )}
                    <div ref={table} key={kind + cell}>
                        <DataTable<Entry>
                            tools={
                                <ScrollTools target={table} find=".et-scroll" />
                            }
                            key={kind + cell}
                            id={'register-' + kind}
                            title={kind + ' register'}
                            serverState={d.server}
                            onQueryChange={
                                d.server
                                    ? (q) =>
                                          tableVisit(location.href, q, [
                                              'registers',
                                          ])
                                    : undefined
                            }
                            rows={
                                cell
                                    ? rows.filter((r) => key(r) === cell)
                                    : rows
                            }
                            columns={[
                                {
                                    key: 'title',
                                    label:
                                        kind === 'Risk'
                                            ? 'Risk event'
                                            : 'Title',
                                    value: (r) => r.title,
                                    render: (r) => (
                                        <button
                                            aria-current={String(r.id) === id}
                                            className="rg-link"
                                            onClick={() =>
                                                change(kind, String(r.id), cell)
                                            }
                                        >
                                            {r.title}
                                        </button>
                                    ),
                                },
                                {
                                    key: 'status',
                                    render: (r) => (
                                        <StatusChip
                                            label={r.title + ' status'}
                                            value={r.status}
                                            options={statuses}
                                            onChange={
                                                p.canManage &&
                                                r.kind !== 'Change'
                                                    ? (v) =>
                                                          void update(p, r, {
                                                              status: v,
                                                          })
                                                    : undefined
                                            }
                                        />
                                    ),
                                    label: 'Status',
                                    value: (r) => r.status,
                                    filter: true,
                                },
                                ...(risk
                                    ? [
                                          {
                                              key: 'score',
                                              label: 'P × I',
                                              value: score,
                                              sortable: !d.server,
                                              render: (r: Entry) => (
                                                  <b
                                                      className="rg-score"
                                                      data-high={score(r) >= 15}
                                                      title={
                                                          r.data.probability +
                                                          ' × ' +
                                                          r.data.impact
                                                      }
                                                  >
                                                      {score(r)}
                                                  </b>
                                              ),
                                          },
                                          {
                                              key: 'strategy',
                                              hidden: true,
                                              label: 'Response',
                                              value: (r: Entry) =>
                                                  r.data.strategy ?? '—',
                                              filter: true,
                                          },
                                      ]
                                    : []),
                                {
                                    key: 'owner',
                                    render: (r) => (
                                        <MemberPicker
                                            label={r.title + ' owner'}
                                            value={r.data.owner ?? ''}
                                            members={p.members}
                                            disabled={
                                                !p.canManage ||
                                                r.kind === 'Change'
                                            }
                                            onChange={(v) =>
                                                void update(p, r, {
                                                    data: {
                                                        ...r.data,
                                                        owner: v,
                                                    },
                                                })
                                            }
                                        />
                                    ),
                                    label: 'Owner',
                                    value: (r) =>
                                        p.members.find(
                                            (m) => m.id === r.data.owner,
                                        )?.name ?? 'Unassigned',
                                    filter: true,
                                },
                                {
                                    key: 'review',
                                    hidden: true,
                                    label: 'Review',
                                    value: (r) =>
                                        r.data.review
                                            ? date(
                                                  formatter,
                                                  r.data.review,
                                                  true,
                                              )
                                            : '—',
                                },
                                {
                                    key: 'shared',
                                    hidden: true,
                                    label: 'Visibility',
                                    value: (r) =>
                                        r.shared ? 'Shared' : 'Internal',
                                    filter: true,
                                },
                                {
                                    key: 'process',
                                    hidden: true,
                                    label: 'Process',
                                    value: (r) => r.process ?? '—',
                                    filter: true,
                                },
                                {
                                    key: 'version',
                                    hidden: true,
                                    label: 'Version',
                                    value: (r) => r.revision,
                                },
                            ]}
                            bulk={
                                p.canManage && kind !== 'Change'
                                    ? [
                                          {
                                              label: 'Mark done',
                                              icon: actionIcons.approve,
                                              run: (items) =>
                                                  void p
                                                      .send(path(p), {
                                                          ids: items.map(
                                                              (r) => r.id,
                                                          ),
                                                      })
                                                      .then((r) =>
                                                          notify(
                                                              r === true
                                                                  ? ''
                                                                  : String(r),
                                                          ),
                                                      ),
                                          },
                                      ]
                                    : undefined
                            }
                        />
                    </div>
                    {error && <p role="alert">{error}</p>}
                </div>
            </RecordSplit>
        </section>
    );
}
