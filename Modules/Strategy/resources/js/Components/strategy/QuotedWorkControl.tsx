import { Link } from '@inertiajs/react';
import { FileText } from 'lucide-react';
import { Button } from '@/components/design-system/Button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { DirectionData } from './types';

export function QuotedWorkControl({
    data,
}: {
    data: NonNullable<DirectionData['companyQuotedWork']>;
}) {
    const { t } = useT();
    const formatter = useFormat();

    if (!data.period) {
        return data.setupHref ? (
            <Link
                className="v-button v-secondary v-size-sm"
                href={data.setupHref}
            >
                <FileText size={14} aria-hidden="true" />
                {t('Set reporting year')}
            </Link>
        ) : null;
    }

    return (
        <Dialog>
            <DialogTrigger asChild>
                <Button size="sm">
                    <FileText size={14} aria-hidden="true" />
                    {t('Quoted work')}
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{t('Quoted work')}</DialogTitle>
                    <DialogDescription>
                        {formatter.date(data.period.start)} –{' '}
                        {formatter.date(data.period.end)}
                        <br />
                        {t(
                            'Includes non-draft proposals with quoted lines created in these dates. Values exclude tax.',
                        )}
                    </DialogDescription>
                </DialogHeader>
                {data.totals === null ? (
                    <p>{t('Quoted work unavailable')}</p>
                ) : data.totals.length === 0 ? (
                    <p>{t('No qualifying proposals in this period.')}</p>
                ) : (
                    <dl className="dir-quoted-totals">
                        {data.totals.map((row) => (
                            <div key={row.currency}>
                                <dt>
                                    <strong>{row.currency}</strong>
                                    <small>
                                        {t(':count proposals', {
                                            count: formatter.number(
                                                row.proposals,
                                            ),
                                        })}
                                    </small>
                                </dt>
                                <dd className="dir-num">
                                    {row.quotedValue === null
                                        ? t('Quoted value unavailable')
                                        : `${formatter.decimal(row.quotedValue)} ${row.currency}`}
                                </dd>
                            </div>
                        ))}
                    </dl>
                )}
                {data.setupHref && (
                    <Link
                        className="v-button v-secondary v-size-sm"
                        href={data.setupHref}
                    >
                        {t('Set reporting year')}
                    </Link>
                )}
            </DialogContent>
        </Dialog>
    );
}
