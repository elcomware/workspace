import { Panel } from '@/components/design-system/Panel';
import { StatusChip } from '@/components/design-system/Controls';
import { reviewTargetHref } from '@/lib/configuration-review-target';
import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { ArrowUpRight } from 'lucide-react';
import type { AccessApprovalRequest } from '../types';

export function ProtectedConfigurationReviews({
    work,
    approvals,
}: {
    work: string;
    approvals: AccessApprovalRequest[];
}) {
    const { t } = useT();
    const items = approvals.flatMap((record) =>
        record.configurationReview
            ? [{ record, target: record.configurationReview }]
            : [],
    );
    if (items.length === 0) return null;

    const state = (status: string) => {
        switch (status) {
            case 'pending':
                return t('Review pending');
            case 'approved':
                return t('Review approved');
            case 'rejected':
                return t('Review rejected');
            default:
                return t('Review unavailable');
        }
    };

    return (
        <Panel
            className="ws-configuration-reviews"
            title={t('Configuration reviews')}
        >
            <ul>
                {items.map(({ record, target }) => {
                    const label =
                        target.kind === 'tax'
                            ? t('Tax estimate setting')
                            : t('Payroll estimate parameter');
                    const version = t('Version :version', {
                        version: target.versionId,
                    });
                    return (
                        <li key={record.id}>
                            <div>
                                <strong>{label}</strong>
                                <small>{version}</small>
                            </div>
                            <StatusChip value={state(record.status)} />
                            <Link
                                className="v-button v-secondary v-size-sm"
                                href={reviewTargetHref(work, target)}
                                aria-label={t('Open :label review, :version', {
                                    label,
                                    version,
                                })}
                            >
                                {t('Open review')}
                                <ArrowUpRight size={14} aria-hidden="true" />
                            </Link>
                        </li>
                    );
                })}
            </ul>
        </Panel>
    );
}
