import { Panel } from '@/components/v11/Panel';
import { DataTable } from '@/components/v11/DataTable';
import { BookOpen, ChartNoAxesCombined, Package } from 'lucide-react';
import { HelpTip } from '@/components/v11/HelpTip';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { useMoney } from './books';
import type { FinanceShared } from './types';

type Props = {
    shared: FinanceShared;
    data: {
        assets: {
            id: number;
            tag: string;
            name: string;
            cost: string;
            acquiredOn: string;
            usefulMonths: number;
            monthly: string;
            depreciated: string;
            net: string;
        }[];
        cost: string;
        depreciated: string;
        net: string;
    };
};

export function AssetsSection({ shared, data }: Props) {
    const f = useFormat();
    const { t, tc } = useT();
    const money = useMoney(shared.entity.currency);

    return (
        <div className="fw-page fw-assets" data-workspace="finance">
            <dl className="fw-assets-summary">
                {[
                    {
                        label: t('Acquisition cost'),
                        amount: data.cost,
                        icon: Package,
                        tone: '',
                    },
                    {
                        label: t('Accumulated depreciation'),
                        amount: data.depreciated,
                        icon: ChartNoAxesCombined,
                        tone: 'tone-info',
                    },
                    {
                        label: t('Net book value'),
                        amount: data.net,
                        icon: BookOpen,
                        tone: '',
                    },
                ].map(({ label, amount, icon: Icon, tone }) => (
                    <div className="fw-assets-total" key={label}>
                        <dt>
                            <span className={'v-icon-tile is-sm ' + tone}>
                                <Icon size={15} aria-hidden="true" />
                            </span>
                            {label}
                        </dt>
                        <dd>{money(amount)}</dd>
                    </div>
                ))}
            </dl>
            <Panel
                title={t('Asset register')}
                actions={
                    <HelpTip
                        label={t('Net book value')}
                        ariaLabel={t('Help with net book value')}
                    >
                        {t('Acquisition cost less recorded depreciation.')}
                    </HelpTip>
                }
            >
                <DataTable
                    empty={t('No fixed assets are recorded for this entity.')}
                    rows={data.assets}
                    columns={[
                        {
                            key: 'tag',
                            label: t('Asset tag'),
                            value: (r) => r.tag,
                        },
                        {
                            key: 'name',
                            label: t('Asset'),
                            value: (r) => r.name,
                            phone: 'meta',
                        },
                        {
                            key: 'acquired',
                            label: t('Acquired'),
                            phone: 'meta',
                            value: (r) => r.acquiredOn,
                            render: (r) => f.date(r.acquiredOn),
                        },
                        {
                            key: 'life',
                            label: t('Useful life'),
                            value: (r) => r.usefulMonths,
                            render: (r) =>
                                tc(
                                    ':count month|:count months',
                                    r.usefulMonths,
                                    { count: f.number(r.usefulMonths) },
                                ),
                        },
                        {
                            key: 'cost',
                            label: t('Acquisition cost'),
                            value: (r) => Number(r.cost),
                            render: (r) => money(r.cost),
                            align: 'right',
                        },
                        {
                            key: 'monthly',
                            label: t('Monthly depreciation'),
                            value: (r) => Number(r.monthly),
                            render: (r) => money(r.monthly),
                            align: 'right',
                        },
                        {
                            key: 'net',
                            label: t('Net book value'),
                            phone: 'meta',
                            value: (r) => Number(r.net),
                            render: (r) => money(r.net),
                            align: 'right',
                        },
                    ]}
                />
            </Panel>
        </div>
    );
}
