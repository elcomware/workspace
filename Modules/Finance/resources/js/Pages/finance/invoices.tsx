import {
    FinanceFrame,
    financeBase,
    financeContext,
    type FinancePageProps,
} from '../../Components/finance/FinanceFrame';
import { usePage } from '@inertiajs/react';
import { FinancialConfigurationReview } from '@/components/design-system/FinancialConfigurationReview';
import {
    closeReviewTarget,
    reviewTarget,
} from '@/lib/configuration-review-target';
import { InvoicesSection } from '../../Components/finance/InvoicesSection';
import { OrderIncomeMappings } from '../../Components/finance/OrderIncomeMappings';

export default function FinanceInvoices(props: FinancePageProps) {
    const base = financeBase(props);
    const ctx = financeContext(props);
    const { url } = usePage();
    const linkedReview = reviewTarget(url);
    const { entity } = props;
    return (
        <FinanceFrame props={props}>
            {props.data?.invoiceView === 'order-income-policies' && (
                <OrderIncomeMappings
                    key={entity.id}
                    base={base}
                    entity={entity.id}
                />
            )}
            {ctx && <InvoicesSection ctx={ctx} entity={entity} />}
            {ctx?.canManage && linkedReview?.entityId === entity.id && (
                <FinancialConfigurationReview
                    key={entity.id + ':' + linkedReview.versionId}
                    endpoint={
                        base +
                        '/tax-estimate-policies/' +
                        linkedReview.versionId +
                        '/review'
                    }
                    entity={entity}
                    versionId={linkedReview.versionId}
                    today={props.today}
                    close={() => closeReviewTarget(url)}
                />
            )}
        </FinanceFrame>
    );
}
