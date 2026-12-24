import { HelpTip } from '@/components/design-system/HelpTip';
import { useT } from '@/lib/i18n';
import { useRef, useState } from 'react';
import {
    ArrowUpRight,
    ArrowUp,
    Building2,
    ChevronLeft,
    ChevronRight,
    MapPin,
    Network,
    Search,
    UsersRound,
} from 'lucide-react';
import type { Ctx, Employee } from './people-model';

const groups = {
    manager: 'Reporting line',
    unit: 'Department',
    team: 'Team',
    branch: 'Sub-organisation',
    location: 'Location',
};
type Mode = keyof typeof groups;
type Props = {
    c: Ctx;
    select: (id: number) => void;
    initial?: number | null;
    onFocus?: (id: number | null) => void;
};
const normalise = (s: string) =>
    s
        .normalize('NFKD')
        .replace(/\p{Diacritic}/gu, '')
        .toLocaleLowerCase()
        .trim();
export function Monogram({ name }: { name: string }) {
    const words = name.trim().split(/\s+/);
    return (
        <span className="org-avatar" aria-hidden="true">
            {(words[0][0] ?? '') + (words.length > 1 ? words.at(-1)![0] : '')}
        </span>
    );
}

export function OrgChart({ c, select, initial = null, onFocus }: Props) {
    const { staff } = c;
    const { t, tc } = useT();
    const map = useRef<HTMLDivElement>(null);
    // Keep keyboard focus in the branch when the control that opened it is replaced.
    function revealBranch() {
        requestAnimationFrame(() => {
            const el = map.current?.querySelector<HTMLElement>(
                '.org-lead h3, .org-node',
            );
            if (!el) return;
            el.focus({ preventScroll: true });
            el.scrollIntoView({ block: 'nearest' });
        });
    }
    const byId = new Map(staff.map((e) => [e.id, e]));
    const roots = staff.filter(
        (e) => e.manager === null || !byId.has(e.manager),
    );
    const children = new Map<number | null, Employee[]>();
    for (const e of staff) {
        const list = children.get(e.manager) ?? [];
        list.push(e);
        children.set(e.manager, list);
    }
    const [mode, setMode] = useState<Mode>('manager');
    const [section, choose] = useState('');
    const [current, setCurrent] = useState<number | null>(initial);
    const [query, setQuery] = useState('');
    const [offset, skip] = useState(0);
    const direct = mode === 'manager';
    const leader =
        (current !== null ? byId.get(current) : undefined) ??
        (roots.length === 1 ? roots[0] : undefined);
    const parent =
        leader && leader.manager !== null
            ? byId.get(leader.manager)
            : undefined;
    const ancestors: Employee[] = [];
    const visited = new Set<number | undefined>([leader?.id]);
    let node = parent;
    while (node && !visited.has(node.id)) {
        ancestors.unshift(node);
        visited.add(node.id);
        node = node.manager !== null ? byId.get(node.manager) : undefined;
    }
    const lookup = (e: Employee) =>
        (mode === 'manager' ? '' : e[mode]) || 'Unassigned';
    const units = direct
        ? []
        : [...new Set(staff.map(lookup))].sort((a, b) => a.localeCompare(b));
    const key =
        units.find((x) => x === section) ??
        (units.length === 1 ? units[0] : '');
    const keyword = normalise(query);
    const filtered = keyword
        ? staff.filter((e) =>
              normalise(
                  [e.name, e.role, e.unit, e.team, e.branch, e.location].join(
                      ' ',
                  ),
              ).includes(keyword),
          )
        : [];
    const branch = direct
        ? leader
            ? (children.get(leader.id) ?? [])
            : roots
        : staff.filter((e) => lookup(e) === key);
    const showGroups = !direct && !keyword && !key;
    const members = keyword ? filtered : branch;
    const limit = 10;
    const count = showGroups ? units.length : members.length;
    const pageStart = Math.min(
        offset,
        Math.max(0, Math.floor((count - 1) / limit) * limit),
    );
    const pageEnd = pageStart + limit;
    const view = (id: number | null) => {
        revealBranch();
        setCurrent(id);
        onFocus?.(id);
        skip(0);
        setMode('manager');
        choose('');
        setQuery('');
    };
    function unitView(unit: string, focus = true) {
        if (focus) revealBranch();
        choose(unit);
        skip(0);
        setQuery('');
    }
    function page(position: number) {
        skip(position);
        requestAnimationFrame(() =>
            map.current?.querySelector<HTMLButtonElement>('.org-node')?.focus(),
        );
    }
    const topLevel = roots.length === 1 ? roots[0].id : null;
    const caption = keyword
        ? t('Search results')
        : showGroups
          ? t('Groups')
          : direct
            ? leader
                ? t('Direct reports')
                : t('Top level')
            : t('People');
    const outside = keyword || !direct;
    return (
        <section className="org-chart" aria-label={t('Organisation chart')}>
            <div className="suite-head org-heading">
                <div className="suite-row">
                    <h2>{t('Organisation chart')}</h2>
                    <HelpTip
                        label={t('Organisation chart')}
                        ariaLabel={t('Help with Organisation chart')}
                    >
                        {t(
                            'Select a colleague to follow their reporting line. The number beside a manager shows direct reports. Switch the grouping to explore teams, departments, locations or branches.',
                        )}
                    </HelpTip>
                </div>
                <div className="suite-row org-tools">
                    <label className="org-search">
                        <Search size={15} aria-hidden="true" />
                        <input
                            type="search"
                            aria-label={t('Find a colleague')}
                            placeholder={t('Find a colleague or team')}
                            value={query}
                            onChange={(e) => {
                                setQuery(e.target.value);
                                skip(0);
                            }}
                        />
                    </label>
                    <select
                        aria-label={t('Group by')}
                        value={mode}
                        onChange={(e) => {
                            setMode(e.target.value as Mode);
                            unitView('', false);
                        }}
                    >
                        {Object.entries(groups).map(([id, name]) => (
                            <option key={id} value={id}>
                                {t(name)}
                            </option>
                        ))}
                    </select>
                    <button
                        type="button"
                        className="suite-btn"
                        onClick={() => view(c.currentEmployeeId)}
                    >
                        <Network size={15} />
                        {t('My reporting line')}
                    </button>
                </div>
            </div>
            <div className="org-map" ref={map}>
                <div className="org-path">
                    <nav aria-label={t('Organisation path')}>
                        <button onClick={() => view(null)}>
                            <Building2 size={15} />
                            {c.organization.name}
                        </button>
                        {keyword ? (
                            <>
                                <ChevronRight size={14} />
                                <span>{t('Search')}</span>
                            </>
                        ) : direct ? (
                            [...ancestors, ...(leader ? [leader] : [])].map(
                                (e) => (
                                    <span key={e.id}>
                                        <ChevronRight size={14} />
                                        {leader?.id === e.id ? (
                                            <strong>{e.name}</strong>
                                        ) : (
                                            <button onClick={() => view(e.id)}>
                                                {e.name}
                                            </button>
                                        )}
                                    </span>
                                ),
                            )
                        ) : (
                            <>
                                <ChevronRight size={14} />
                                {key && units.length > 1 ? (
                                    <button onClick={() => unitView('')}>
                                        {t(groups[mode])}
                                    </button>
                                ) : (
                                    <span>{t(groups[mode])}</span>
                                )}
                                {key && (
                                    <span>
                                        <ChevronRight size={14} />
                                        <strong>{key}</strong>
                                    </span>
                                )}
                            </>
                        )}
                    </nav>
                    <small aria-live="polite">
                        {caption} · {count}
                    </small>
                </div>
                <div className="org-body">
                    {!outside && leader && (
                        <article className="org-lead">
                            <div className="org-lead-main">
                                <Monogram name={leader.name} />
                                <div>
                                    <h3 tabIndex={-1}>{leader.name}</h3>
                                    <p>{leader.role}</p>
                                    <small>
                                        <MapPin size={13} />
                                        {leader.location} · {leader.team}
                                    </small>
                                </div>
                            </div>
                            <div className="org-choices">
                                {leader.id !== topLevel && (
                                    <button
                                        className="org-inline"
                                        onClick={() => view(parent?.id ?? null)}
                                    >
                                        <ArrowUp size={14} />
                                        {parent ? t('Manager') : t('Top level')}
                                    </button>
                                )}
                                <button
                                    className="org-inline"
                                    onClick={() => select(leader.id)}
                                >
                                    {t('Profile')} <ArrowUpRight size={14} />
                                </button>
                            </div>
                        </article>
                    )}
                    {showGroups ? (
                        <ul className="org-tiles">
                            {units.slice(pageStart, pageEnd).map((title) => {
                                const grouped = staff.filter(
                                    (e) => lookup(e) === title,
                                );
                                return (
                                    <li key={title}>
                                        <button
                                            className="org-node"
                                            onClick={() => unitView(title)}
                                        >
                                            <UsersRound
                                                size={19}
                                                className="org-ico"
                                            />
                                            <span className="org-name">
                                                <strong>{title}</strong>
                                                <small>
                                                    {grouped.length === 1
                                                        ? grouped[0].name
                                                        : tc(
                                                              ':count person|:count people',
                                                              grouped.length,
                                                          )}
                                                </small>
                                            </span>
                                            <ChevronRight size={16} />
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    ) : members.length > 0 ? (
                        <ul
                            className={
                                'org-tiles' +
                                (!outside && leader ? ' org-lines' : '')
                            }
                            aria-label={caption}
                        >
                            {members.slice(pageStart, pageEnd).map((e) => {
                                const reports = children.get(e.id)?.length ?? 0;
                                const mgr =
                                    e.manager !== null
                                        ? byId.get(e.manager)
                                        : undefined;
                                return (
                                    <li key={e.id}>
                                        <button
                                            type="button"
                                            className="org-node"
                                            onClick={() => view(e.id)}
                                            aria-label={t('Focus on :name', {
                                                name: e.name,
                                            })}
                                            aria-describedby={
                                                'position-' + e.id
                                            }
                                        >
                                            <Monogram name={e.name} />
                                            <span
                                                className="org-name"
                                                id={'position-' + e.id}
                                            >
                                                <strong>{e.name}</strong>
                                                <small>{e.role}</small>
                                                {outside && (
                                                    <small>
                                                        {mgr
                                                            ? t(
                                                                  'Reports to :name',
                                                                  {
                                                                      name: mgr.name,
                                                                  },
                                                              )
                                                            : e.branch}
                                                    </small>
                                                )}
                                            </span>
                                            {reports > 0 ? (
                                                <span
                                                    className="org-count"
                                                    title={tc(
                                                        ':count direct report|:count direct reports',
                                                        reports,
                                                    )}
                                                >
                                                    <Network size={14} />
                                                    {reports}
                                                </span>
                                            ) : (
                                                <ChevronRight size={16} />
                                            )}
                                        </button>
                                    </li>
                                );
                            })}
                        </ul>
                    ) : (
                        <div className="org-empty">
                            {keyword
                                ? t('No colleagues match this search.')
                                : leader
                                  ? t('No direct reports.')
                                  : t('No reporting lines found.')}
                            {keyword && (
                                <button
                                    onClick={() => {
                                        setQuery('');
                                        skip(0);
                                    }}
                                    className="org-inline"
                                >
                                    {t('Clear search')}
                                </button>
                            )}
                        </div>
                    )}
                </div>
                {count > limit && (
                    <div className="org-page">
                        <small>
                            {t(':from–:to of :total', {
                                from: pageStart + 1,
                                to: Math.min(count, pageEnd),
                                total: count,
                            })}
                        </small>
                        <button
                            aria-label={t('Show previous group')}
                            className="suite-btn"
                            disabled={!pageStart}
                            onClick={() => page(pageStart - limit)}
                        >
                            <ChevronLeft size={15} />
                        </button>
                        <button
                            aria-label={t('Show next group')}
                            className="suite-btn"
                            disabled={pageEnd >= count}
                            onClick={() => page(pageEnd)}
                        >
                            <ChevronRight size={15} />
                        </button>
                    </div>
                )}
            </div>
        </section>
    );
}
