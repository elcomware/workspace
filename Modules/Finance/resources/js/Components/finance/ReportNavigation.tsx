import { Link, router } from '@inertiajs/react';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { Segmented } from '@/components/design-system/charts';
import { useT } from '@/lib/i18n';

export const REPORT_VIEWS = [
    ['income', 'Income statement'],
    ['health', 'Financial health'],
    ['balance', 'Balance sheet'],
    ['cash-flow', 'Posted cash movements'],
    ['cash-bridge', 'Cash balance bridge'],
    ['cash-scenario', 'Cash scenario'],
    ['projects', 'Project returns'],
    ['ratios', 'Ratios'],
    ['postings', 'Postings'],
] as const;
const VIEW_IDS = REPORT_VIEWS.map(([id]) => id);

export type ReportView = (typeof VIEW_IDS)[number];

export function normalizeReportView(view: unknown): ReportView {
    return VIEW_IDS.find((id) => id === view) ?? 'income';
}

export function visitReportView(next: ReportView) {
    const target = new URL(window.location.href);
    // Remove malformed/duplicate view parameters so the next visit is canonical.
    for (const key of Array.from(target.searchParams.keys())) {
        if (key === 'view' || key.startsWith('view['))
            target.searchParams.delete(key);
    }
    if (next !== 'income') target.searchParams.set('view', next);
    // Fetch the authoritative view's props; never merge old legacy billing.
    router.get(
        target.pathname + target.search + target.hash,
        {},
        { preserveScroll: true },
    );
}

export function ReportNavigation({
    base,
    view,
}: {
    base: string;
    view: ReportView;
}) {
    const { t } = useT();

    return (
        <div className="fw-bar income-report-picker">
            <Segmented
                label={t('Report')}
                value={view}
                items={REPORT_VIEWS.map(([id, label]) => ({
                    id,
                    label: t(label),
                }))}
                onChange={(id) => {
                    const next = VIEW_IDS.find((candidate) => candidate === id);
                    if (next) visitReportView(next);
                }}
            />
            <div className="income-report-phone-picker">
                <Combobox
                    label={t('Report')}
                    value={view}
                    options={REPORT_VIEWS.map(([id, label]) => ({
                        value: id,
                        label: t(label),
                    }))}
                    onChange={(id) => {
                        const next = VIEW_IDS.find(
                            (candidate) => candidate === id,
                        );
                        if (next) visitReportView(next);
                    }}
                />
            </div>
            <Link
                href={`${base}/settings/reporting-rates`}
                className="fw-overview-link"
            >
                {t('Reporting rates')}
            </Link>
            <span className="fw-chip" data-tone="warn">
                {t('VAT returns and filings unavailable')}
                <HelpTip
                    label={t('Report scope')}
                    ariaLabel={t('Report scope')}
                >
                    {t(
                        'These reports support internal management. VAT returns and official filings must be prepared separately.',
                    )}
                </HelpTip>
            </span>
        </div>
    );
}
