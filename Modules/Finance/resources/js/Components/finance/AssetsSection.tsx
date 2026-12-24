import { Panel } from '@/components/design-system/Panel';
import {
    DataTable,
    type DataQuery,
    type DataServerState,
} from '@/components/design-system/DataTable';
import { router } from '@inertiajs/react';
import { BookOpen, ChartNoAxesCombined, Package } from 'lucide-react';
import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { financeUrl } from './books';
import type { FinanceShared } from './types';

type Props = {
    shared: FinanceShared;
    data:
        | { state: 'unavailable'; reason: 'inconsistent_scope' }
        | {
              state: 'available';
              serverState: DataServerState;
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
    const money = (value: string) =>
        f.decimal(value) + ' ' + shared.entity.currency;
    function visit(q: DataQuery) {
        router.get(
            financeUrl(
                '/work/' + shared.organization.slug + '/finance',
                shared.entity.id,
                'assets',
                {
                    page: q.page,
                    per_page: q.perPage,
                    search: q.search,
                    sort: q.sort?.key,
                    dir: q.sort?.dir,
                },
            ),
            {},
            {
                only: ['data'],
                preserveScroll: true,
                preserveState: true,
                replace: true,
            },
        );
    }
    if (data.state === 'unavailable')
        return (
            <Panel title={t('Asset values unavailable')}>
                <p role="alert">
                    {t(
                        'Asset records or linked posted depreciation are inconsistent. No combined amounts are shown.',
                    )}
                </p>
            </Panel>
        );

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
            <DataTable
                key={shared.entity.id}
                id="finance-assets"
                title={t('Asset register')}
                help={t(
                    'Totals cover the entire entity. Net book value uses recorded depreciation. Monthly estimate divides cost by useful life; it does not post depreciation.',
                )}
                empty={
                    data.serverState.search
                        ? t('No records match.')
                        : t('No fixed assets are recorded for this entity.')
                }
                rows={data.assets}
                serverState={data.serverState}
                onQueryChange={visit}
                pageSize={25}
                pageSizes={[10, 25, 50]}
                maxPageSize={50}
                exportCurrentPage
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
                            tc(':count month|:count months', r.usefulMonths, {
                                count: f.number(r.usefulMonths),
                            }),
                    },
                    {
                        key: 'cost',
                        label: t('Acquisition cost'),
                        value: (r) => r.cost,
                        decimalExport: true,
                        render: (r) => money(r.cost),
                        align: 'right',
                    },
                    {
                        key: 'monthly',
                        label: t('Monthly estimate'),
                        value: (r) => r.monthly,
                        decimalExport: true,
                        sortable: false,
                        render: (r) => money(r.monthly),
                        align: 'right',
                    },
                    {
                        key: 'net',
                        label: t('Net book value'),
                        phone: 'meta',
                        value: (r) => r.net,
                        decimalExport: true,
                        sortable: false,
                        render: (r) => money(r.net),
                        align: 'right',
                    },
                ]}
            />
        </div>
    );
}
