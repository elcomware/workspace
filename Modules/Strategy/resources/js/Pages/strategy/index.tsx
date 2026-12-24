import { Head, router, usePage } from '@inertiajs/react';
import {
    CalendarCheck2,
    CalendarRange,
    ChartLine,
    Gauge,
    LayoutDashboard,
    Network,
    Pencil,
    Plus,
    Rocket,
    Target,
    UsersRound,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { msg, useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import {
    WorkspaceNav,
    type WorkspaceItem,
} from '@/components/design-system/WorkspaceNav';
import '@Modules/Strategy/resources/css/strategy.css';
import { AnnualPlanSection } from '../../Components/strategy/AnnualPlanSection';
import { InitiativesSection } from '../../Components/strategy/InitiativesSection';
import { KpisSection } from '../../Components/strategy/KpisSection';
import { OkrsSection } from '../../Components/strategy/OkrsSection';
import { OverviewSection } from '../../Components/strategy/OverviewSection';
import { PlanModal } from '../../Components/strategy/PlanModal';
import { QuotedWorkControl } from '../../Components/strategy/QuotedWorkControl';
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

const APPROACH_LABELS: Record<string, string> = {
    Differentiation: msg('Differentiation'),
    'Cost leadership': msg('Cost leadership'),
    'Focused differentiation': msg('Focused differentiation'),
    'Cost focus': msg('Cost focus'),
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
    const { t } = useT();
    const formatter = useFormat();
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
            label: t('Overview'),
            href: buildHref('overview'),
            icon: LayoutDashboard,
            active: section === 'overview',
        },
        {
            label: t('Strategy map'),
            href: buildHref('map'),
            icon: Network,
            active: section === 'map',
        },
        {
            label: t('Objectives'),
            href: buildHref('okrs'),
            icon: Target,
            count: direction.objectives.length,
            active: section === 'okrs',
        },
        {
            label: t('KPIs'),
            href: buildHref('kpis'),
            icon: ChartLine,
            count: direction.kpis.length,
            active: section === 'kpis',
        },
        {
            label: t('Initiatives'),
            href: buildHref('initiatives'),
            icon: Rocket,
            count: direction.initiatives.length,
            active: section === 'initiatives',
        },
        {
            label: t('Annual plan'),
            href: buildHref('annual'),
            icon: CalendarRange,
            active: section === 'annual',
        },
        {
            label: t('Stakeholders'),
            href: buildHref('stakeholders'),
            icon: UsersRound,
            count: direction.stakeholderProfiles.length,
            active: section === 'stakeholders',
        },
        {
            label: t('Reviews'),
            href: buildHref('reviews'),
            icon: CalendarCheck2,
            count: direction.reviews.length,
            active: section === 'reviews',
        },
    ];

    const currentYear = direction.activeYear ?? activePlan?.start ?? 2026;
    const totalYears = activePlan
        ? Math.max(1, activePlan.end - activePlan.start + 1)
        : 1;
    const yearIndex = activePlan
        ? Math.min(totalYears, Math.max(1, currentYear - activePlan.start + 1))
        : 1;

    if (section === 'units') {
        return (
            <div className="dir-root">
                <Head title={t('Business units')} />
                <UnitsSection
                    data={direction}
                    orgSlug={organization.slug}
                    orgName={organization.name}
                    selectedId={openId}
                    onSelectId={selectRecord}
                    onOpenObjective={(id) =>
                        router.get(buildHref('okrs', null, id))
                    }
                    onOpenKpi={(id) => router.get(buildHref('kpis', null, id))}
                />
            </div>
        );
    }

    return (
        <div className="dir-root">
            <Head
                title={
                    t('Direction') + ' · ' + (activePlan?.name ?? t('Strategy'))
                }
            />
            <WorkspaceNav
                storageKey={`dir-nav:${direction.me}:${organization.id}`}
                label={t('Direction navigation')}
                items={navItems}
                switcher={
                    direction.plans.length > 0 && activePlan
                        ? {
                              label: t('Switch strategic plan'),
                              current: String(activePlan.id),
                              all: {
                                  label: t('All plans overview'),
                                  href: base,
                              },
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
                horizontalHeader={(planSwitcher) => (
                    <header className="dir-page-head dir-page-head-horizontal">
                        <div className="dir-head-title">
                            <span className="dir-heading-context">
                                {t('Direction')} / {t('Strategy')}
                            </span>
                            <h1 className="sr-only">{t('Strategy')}</h1>
                            {planSwitcher}
                            {activePlan && (
                                <span className="dir-plan-meta">
                                    {activePlan.start}–{activePlan.end} ·{' '}
                                    {APPROACH_LABELS[activePlan.approach]
                                        ? t(
                                              APPROACH_LABELS[
                                                  activePlan.approach
                                              ],
                                          )
                                        : activePlan.approach}
                                </span>
                            )}
                            {activePlan && section !== 'overview' && (
                                <span className="dir-plan-meta dir-num">
                                    {t('Year :year of :total', {
                                        year: yearIndex,
                                        total: totalYears,
                                    })}{' '}
                                    ·{' '}
                                    {t(':progress elapsed', {
                                        progress: formatter.percent(
                                            activePlan.elapsedPercent / 100,
                                        ),
                                    })}
                                </span>
                            )}
                        </div>
                        {(direction.canManage ||
                            (section === 'overview' &&
                                direction.companyQuotedWork)) && (
                            <div className="dir-row-actions">
                                {section === 'overview' &&
                                    direction.companyQuotedWork && (
                                        <QuotedWorkControl
                                            data={direction.companyQuotedWork}
                                        />
                                    )}
                                {direction.canManage && (
                                    <>
                                        <Button
                                            size="sm"
                                            onClick={() =>
                                                router.get(
                                                    base + '/contributions',
                                                    {
                                                        view: 'all',
                                                    },
                                                )
                                            }
                                        >
                                            {t('Contributions')}
                                        </Button>
                                        {activePlan && (
                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    router.get(
                                                        base +
                                                            '/b4w/company/' +
                                                            activePlan.id,
                                                        { year: currentYear },
                                                    )
                                                }
                                            >
                                                <Gauge size={14} aria-hidden />
                                                {t('B4W company scorecard')}
                                            </Button>
                                        )}
                                        {activePlan && (
                                            <Button
                                                variant="primary"
                                                size="sm"
                                                onClick={() =>
                                                    setPlanModal('edit')
                                                }
                                            >
                                                <Pencil size={13} />{' '}
                                                {t('Edit strategic plan')}
                                            </Button>
                                        )}
                                        <Button
                                            variant={
                                                activePlan
                                                    ? 'secondary'
                                                    : 'primary'
                                            }
                                            size="sm"
                                            onClick={() =>
                                                setPlanModal('create')
                                            }
                                        >
                                            <Plus size={14} /> {t('New plan')}
                                        </Button>
                                    </>
                                )}
                            </div>
                        )}
                    </header>
                )}
            >
                <div className="dir-workspace">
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
