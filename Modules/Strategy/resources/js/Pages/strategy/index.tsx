import { Head, usePage } from '@inertiajs/react';
import {
    Building2,
    CalendarCheck2,
    CalendarRange,
    ChartLine,
    LayoutDashboard,
    Network,
    Pencil,
    Plus,
    Rocket,
    Target,
    UsersRound,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/v11/Button';
import { Panel } from '@/components/v11/Panel';
import {
    WorkspaceNav,
    type WorkspaceItem,
} from '@/components/v11/WorkspaceNav';
import '../../../css/strategy.css';
import { AnnualPlanSection } from '../../Components/strategy/AnnualPlanSection';
import { InitiativesSection } from '../../Components/strategy/InitiativesSection';
import { KpisSection } from '../../Components/strategy/KpisSection';
import { OkrsSection } from '../../Components/strategy/OkrsSection';
import { OverviewSection } from '../../Components/strategy/OverviewSection';
import { PlanModal } from '../../Components/strategy/PlanModal';
import { ReviewsSection } from '../../Components/strategy/ReviewsSection';
import { StakeholdersSection } from '../../Components/strategy/StakeholdersSection';
import { StrategyMapSection } from '../../Components/strategy/StrategyMapSection';
import { UnitsSection } from '../../Components/strategy/UnitsSection';
import type {
    DirectionData,
    DirectionSection,
    PlanInfo,
} from '../../Components/strategy/types';

type Props = {
    organization: { id: number; name: string; slug: string; currency: string };
    choices: string[];
    direction: DirectionData;
};

const VALID_SECTIONS: DirectionSection[] = [
    'overview',
    'map',
    'okrs',
    'kpis',
    'initiatives',
    'annual',
    'stakeholders',
    'reviews',
    'units',
];

function resolveFromSearch(
    params: URLSearchParams,
    fallback: DirectionSection,
): DirectionSection {
    const qSection = params.get('section') as DirectionSection | null;
    if (qSection && VALID_SECTIONS.includes(qSection)) return qSection;
    if (params.get('view') === 'units') return 'units';
    return VALID_SECTIONS.includes(fallback) ? fallback : 'overview';
}

function readQuery(): URLSearchParams {
    if (typeof window === 'undefined') return new URLSearchParams();
    return new URLSearchParams(window.location.search);
}

export default function StrategyIndex({
    organization,
    choices,
    direction,
}: Props) {
    const base = `/work/${organization.slug}/strategy`;
    const activePlan: PlanInfo | null =
        direction.plans.find((p) => p.id === direction.activePlanId) ??
        direction.plans[0] ??
        null;

    const query = readQuery();
    const { url } = usePage();
    const [section, setSection] = useState<DirectionSection>(() =>
        resolveFromSearch(query, direction.activeSection),
    );
    const [subView, setSubView] = useState<string>(() => {
        const v = query.get('view');
        return v && v !== 'units' ? v : 'list';
    });
    const [openId, setOpenId] = useState<number | null>(
        Number(query.get('open')) || null,
    );
    const [planModal, setPlanModal] = useState<'create' | 'edit' | null>(null);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const params = new URL(url, window.location.origin).searchParams;
        setSection(resolveFromSearch(params, direction.activeSection));
        const v = params.get('view');
        setSubView(v && v !== 'units' ? v : 'list');
        setOpenId(Number(params.get('open')) || null);
    }, [url, direction.activeSection]);

    const buildHref = (
        nextSection: DirectionSection,
        nextView: string | null = null,
        nextOpen: number | null = null,
    ) => {
        const params = new URLSearchParams();
        if (activePlan) params.set('plan', String(activePlan.id));
        if (nextSection === 'units') {
            params.set('view', 'units');
        } else {
            params.set('section', nextSection);
            if (nextView && nextView !== 'list') params.set('view', nextView);
        }
        if (nextOpen !== null) params.set('open', String(nextOpen));
        return `${base}?${params.toString()}`;
    };

    const syncUrl = (
        nextSection: DirectionSection,
        nextView: string | null,
        nextOpen: number | null,
    ) => {
        if (typeof window === 'undefined') return;
        window.history.replaceState(
            {},
            '',
            buildHref(nextSection, nextView, nextOpen),
        );
    };

    const goSection = (
        next: DirectionSection,
        nextOpen: number | null = null,
        nextView = 'list',
    ) => {
        setSection(next);
        setSubView(nextView);
        setOpenId(nextOpen);
        syncUrl(next, nextView, nextOpen);
    };

    const changeView = (nextView: string) => {
        setSubView(nextView);
        syncUrl(section, nextView, openId);
    };

    const selectRecord = (id: number | null) => {
        setOpenId(id);
        syncUrl(section, subView, id);
    };

    const navItems: WorkspaceItem[] = [
        {
            label: 'Overview',
            href: buildHref('overview'),
            icon: LayoutDashboard,
            active: section === 'overview',
        },
        {
            label: 'Strategy map',
            href: buildHref('map'),
            icon: Network,
            active: section === 'map',
        },
        {
            label: 'Objectives',
            href: buildHref('okrs'),
            icon: Target,
            count: direction.objectives.length,
            active: section === 'okrs',
        },
        {
            label: 'KPIs',
            href: buildHref('kpis'),
            icon: ChartLine,
            count: direction.kpis.length,
            active: section === 'kpis',
        },
        {
            label: 'Initiatives',
            href: buildHref('initiatives'),
            icon: Rocket,
            count: direction.initiatives.length,
            active: section === 'initiatives',
        },
        {
            label: 'Annual plan',
            href: buildHref('annual'),
            icon: CalendarRange,
            active: section === 'annual',
        },
        {
            label: 'Stakeholders',
            href: buildHref('stakeholders'),
            icon: UsersRound,
            count: direction.stakeholderProfiles.length,
            active: section === 'stakeholders',
        },
        {
            label: 'Reviews',
            href: buildHref('reviews'),
            icon: CalendarCheck2,
            count: direction.reviews.length,
            active: section === 'reviews',
        },
    ];

    const navFooter: WorkspaceItem[] = [
        {
            label: 'Business units',
            href: `${base}?view=units`,
            icon: Building2,
            count: direction.unitTree.length,
            active: section === 'units',
        },
    ];

    const currentYear = direction.activeYear ?? activePlan?.start ?? 2026;
    const totalYears = activePlan
        ? Math.max(1, activePlan.end - activePlan.start + 1)
        : 1;
    const yearIndex = activePlan
        ? Math.min(totalYears, Math.max(1, currentYear - activePlan.start + 1))
        : 1;

    return (
        <div className="dir-root">
            <Head title={`Direction · ${activePlan?.name ?? 'Strategy'}`} />
            <WorkspaceNav
                storageKey={`dir-nav:${direction.me}:${organization.id}`}
                label="Direction navigation"
                items={navItems}
                footer={navFooter}
                switcher={
                    direction.plans.length > 0 && activePlan
                        ? {
                              label: 'Switch strategic plan',
                              current: String(activePlan.id),
                              all: { label: 'All plans overview', href: base },
                              choices: direction.plans.map((p) => ({
                                  id: String(p.id),
                                  code: `${p.start}–${p.end}`,
                                  name: p.name,
                                  stage: p.status,
                                  href: `${base}?plan=${p.id}&section=${section}`,
                              })),
                          }
                        : undefined
                }
            >
                <div className="dir-workspace">
                    <Panel className="dir-page-head">
                        <div className="dir-head-title">
                            <h1>
                                {activePlan?.name ?? 'Direction & strategy'}
                            </h1>
                            {activePlan && (
                                <span className="dir-badge">
                                    {activePlan.start}–{activePlan.end} ·{' '}
                                    {activePlan.approach}
                                </span>
                            )}
                            {activePlan && (
                                <span className="dir-badge is-accent dir-num">
                                    Year {yearIndex} of {totalYears} ·{' '}
                                    {activePlan.elapsedPercent}% passed
                                </span>
                            )}
                        </div>
                        {direction.canManage && (
                            <div className="dir-row-actions">
                                {activePlan && (
                                    <Button
                                        size="sm"
                                        onClick={() => setPlanModal('edit')}
                                    >
                                        <Pencil size={13} /> Edit plan
                                    </Button>
                                )}
                                <Button
                                    variant="primary"
                                    size="sm"
                                    onClick={() => setPlanModal('create')}
                                >
                                    <Plus size={14} /> New plan
                                </Button>
                            </div>
                        )}
                    </Panel>

                    {section === 'overview' && (
                        <OverviewSection
                            data={direction}
                            plan={activePlan}
                            base={base}
                            onOpenRecord={(target, recordId) =>
                                goSection(target, recordId)
                            }
                        />
                    )}
                    {section === 'map' && (
                        <StrategyMapSection
                            data={direction}
                            plan={activePlan}
                            base={base}
                            selectedId={openId}
                            onSelectId={selectRecord}
                            onEditObjective={(obj) => goSection('okrs', obj.id)}
                        />
                    )}
                    {section === 'okrs' && (
                        <OkrsSection
                            data={direction}
                            plan={activePlan}
                            base={base}
                            view={subView === 'tree' ? 'tree' : 'list'}
                            onChangeView={changeView}
                            selectedId={openId}
                            onSelectId={selectRecord}
                        />
                    )}
                    {section === 'kpis' && (
                        <KpisSection
                            data={direction}
                            base={base}
                            view={subView === 'tree' ? 'tree' : 'list'}
                            onChangeView={changeView}
                            selectedId={openId}
                            onSelectId={selectRecord}
                        />
                    )}
                    {section === 'initiatives' && (
                        <InitiativesSection
                            data={direction}
                            plan={activePlan}
                            base={base}
                            view={
                                subView === 'timeline' || subView === 'matrix'
                                    ? subView
                                    : 'list'
                            }
                            onChangeView={changeView}
                            selectedId={openId}
                            onSelectId={selectRecord}
                        />
                    )}
                    {section === 'annual' && (
                        <AnnualPlanSection data={direction} plan={activePlan} />
                    )}
                    {section === 'stakeholders' && (
                        <StakeholdersSection
                            data={direction}
                            base={base}
                            view={subView === 'map' ? 'map' : 'list'}
                            onChangeView={changeView}
                            selectedId={openId}
                            onSelectId={selectRecord}
                        />
                    )}
                    {section === 'reviews' && (
                        <ReviewsSection
                            data={direction}
                            plan={activePlan}
                            base={base}
                            orgSlug={organization.slug}
                            selectedId={openId}
                            onSelectId={selectRecord}
                        />
                    )}
                    {section === 'units' && (
                        <UnitsSection
                            data={direction}
                            orgSlug={organization.slug}
                            selectedId={openId}
                            onSelectId={selectRecord}
                            onOpenObjective={(id) => goSection('okrs', id)}
                            onOpenKpi={(id) => goSection('kpis', id)}
                        />
                    )}
                </div>
            </WorkspaceNav>

            <PlanModal
                open={planModal !== null}
                plan={planModal === 'edit' ? activePlan : null}
                base={base}
                choices={choices}
                onClose={() => setPlanModal(null)}
            />
        </div>
    );
}
