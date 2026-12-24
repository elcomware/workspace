import { Download, Printer } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import { useT } from '@/lib/i18n';
import '@Modules/Finance/resources/css/management-report-print.css';

export function ManagementReportActions({
    csv,
    xlsx,
}: {
    csv: string;
    xlsx?: string;
}) {
    const { t } = useT();
    return (
        <div className="finance-report-actions">
            <Button size="md" onClick={() => window.print()}>
                <Printer size={15} aria-hidden="true" />
                {t('Print / Save as PDF')}
            </Button>
            <a className="v-button v-secondary v-size-md" href={csv} download>
                <Download size={15} aria-hidden="true" />
                {t('Download CSV')}
            </a>
            {xlsx && (
                <a
                    className="v-button v-secondary v-size-md"
                    href={xlsx}
                    download
                >
                    <Download size={15} aria-hidden="true" />
                    {t('Download XLSX')}
                </a>
            )}
        </div>
    );
}

type Fact = { label: string; value: string };
export function ManagementReportPrintHeader({
    title,
    context,
    entity,
    currency,
    period,
    comparison,
}: {
    title: string;
    context: string;
    entity: string;
    currency: string;
    period: Fact;
    comparison?: Fact;
}) {
    const { t } = useT();
    const facts = [
        { label: t('Legal entity'), value: entity },
        { label: t('Currency'), value: currency },
        period,
        ...(comparison ? [comparison] : []),
    ];
    return (
        <header className="finance-report-print-header">
            <p className="finance-report-print-brand">Elcomware</p>
            <h1>{title}</h1>
            <p>{context}</p>
            <dl>
                {facts.map(({ label, value }) => (
                    <div key={label}>
                        <dt>{label}</dt>
                        <dd>{value}</dd>
                    </div>
                ))}
            </dl>
        </header>
    );
}
