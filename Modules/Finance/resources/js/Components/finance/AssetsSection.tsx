import { Panel } from '@/components/v11/Panel';
import { DataTable } from '@/components/v11/DataTable';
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
    const money = useMoney(shared.entity.currency);

    return (
        <div className="fw-page">
            <div className="fw-tiles">
                <div className="fw-tile">
                    <span>Cost</span>
                    <strong>{money(data.cost)}</strong>
                    <small>What the equipment was bought for</small>
                </div>
                <div className="fw-tile">
                    <span>Written off so far</span>
                    <strong>{money(data.depreciated)}</strong>
                    <small>Depreciation recorded</small>
                </div>
                <div className="fw-tile">
                    <span>Value today</span>
                    <strong>{money(data.net)}</strong>
                    <small>Cost minus depreciation</small>
                </div>
            </div>
            <Panel title="Equipment and other long-lived assets">
                <DataTable
                    empty="No fixed assets are recorded for this entity."
                    rows={data.assets}
                    columns={[
                        { key: 'tag', label: 'Tag', value: (r) => r.tag },
                        { key: 'name', label: 'Asset', value: (r) => r.name },
                        {
                            key: 'acquired',
                            label: 'Bought',
                            value: (r) => r.acquiredOn,
                            render: (r) => f.date(r.acquiredOn),
                        },
                        {
                            key: 'life',
                            label: 'Lifetime',
                            value: (r) => r.usefulMonths,
                            render: (r) => r.usefulMonths + ' months',
                        },
                        {
                            key: 'cost',
                            label: 'Cost',
                            value: (r) => Number(r.cost),
                            render: (r) => money(r.cost),
                            align: 'right',
                        },
                        {
                            key: 'monthly',
                            label: 'Per month',
                            value: (r) => Number(r.monthly),
                            render: (r) => money(r.monthly),
                            align: 'right',
                        },
                        {
                            key: 'net',
                            label: 'Value today',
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
