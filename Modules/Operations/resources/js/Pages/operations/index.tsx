import { Head, router } from '@inertiajs/react';
import { BadgeCheck, CircleDollarSign, Plus, ShoppingCart } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { Combobox } from '@/components/design-system/Controls';
import { HelpTip } from '@/components/design-system/HelpTip';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { DataTable } from '@/components/design-system/DataTable';
import {
    Editor,
    field,
    submit,
    today,
} from '@/components/design-system/OperationsKit';
import '@Modules/Operations/resources/css/procurement.css';

type Order = {
    id: number;
    reference: string;
    vendor_id: number;
    vendor_name: string;
    project_id: number | null;
    project_name: string;
    description: string;
    lines_count: number;
    currency: string;
    ordered_on: string;
    status: string;
    approval_status: string;
    total: string;
    canSubmit: boolean;
    canReview: boolean;
};

type Props = {
    organization: { id: number; name: string; slug: string; currency: string };
    orders: Order[];
    vendors: { id: number; name: string }[];
    projects: { id: number; name: string }[];
    canManage: boolean;
    reviewerChoices: { id: number; name: string }[];
};

const statusLabel = (s: string) =>
    s ? s.charAt(0).toUpperCase() + s.slice(1).replaceAll('_', ' ') : 'Draft';

export default function OperationsIndex({
    organization,
    orders,
    vendors,
    projects,
    canManage,
    reviewerChoices,
}: Props) {
    const formatter = useFormat();
    const { t } = useT();
    const base = `/work/${organization.slug}/operations`;
    const [creating, setCreating] = useState(false);
    const [reviewOrder, setReviewOrder] = useState<string | null>(null);

    const approvedCount = orders.filter(
        (o) =>
            o.status.toLowerCase() === 'approved' ||
            o.approval_status.toLowerCase() === 'approved',
    ).length;
    const totals = new Map<string, number>();
    for (const order of orders) {
        const currency = order.currency || organization.currency;
        totals.set(
            currency,
            (totals.get(currency) ?? 0) + (Number(order.total) || 0),
        );
    }

    const orderTag = (status: string) => {
        const label = statusLabel(status);
        const tone =
            label === 'Approved'
                ? 'op-good'
                : label === 'Pending'
                  ? 'op-warm'
                  : '';
        return <span className={`op-tag ${tone}`}>{t(label)}</span>;
    };

    const amount = (o: Pick<Order, 'total' | 'currency'>) =>
        formatter.money(
            Number(o.total) || 0,
            o.currency || organization.currency,
        );

    const saveOrder = async (d: FormData) => {
        const description = field(d, 'description');
        if (!description) {
            throw new Error(t('Describe what is being ordered.'));
        }

        return submit('post', `${base}/orders`, {
            vendor_id: Number(field(d, 'vendor_id')),
            project_id: field(d, 'project_id')
                ? Number(field(d, 'project_id'))
                : null,
            currency: field(d, 'currency') || organization.currency,
            ordered_on: field(d, 'ordered_on') || today(),
            description,
            quantity: field(d, 'quantity'),
            unit_price: field(d, 'unit_price'),
        });
    };

    return (
        <>
            <Head title={`${t('Procurement')} — ${organization.name}`} />
            <div
                className="op procurement-overview"
                data-workspace="operations"
            >
                <header className="procurement-head">
                    <div>
                        <span className="v-icon-tile">
                            <ShoppingCart size={22} aria-hidden="true" />
                        </span>
                        <h1>{t('Purchase orders')}</h1>
                        <HelpTip label={t('Purchase orders')}>
                            {t(
                                'Track supplier orders and link spending to the project it supports.',
                            )}
                        </HelpTip>
                    </div>
                    {canManage && vendors.length > 0 && (
                        <Button
                            variant="primary"
                            onClick={() => setCreating(true)}
                        >
                            <Plus size={16} aria-hidden="true" />
                            {t('New purchase order')}
                        </Button>
                    )}
                </header>
                <div className="procurement-metrics">
                    {[
                        {
                            label: t('Purchase orders'),
                            icon: ShoppingCart,
                            values: [formatter.number(orders.length)],
                        },
                        {
                            label: t('Approved'),
                            icon: BadgeCheck,
                            values: [formatter.number(approvedCount)],
                            tone: 'tone-success',
                        },
                        {
                            label: t('Order total'),
                            icon: CircleDollarSign,
                            values: totals.size
                                ? Array.from(totals, ([currency, total]) =>
                                      formatter.money(total, currency),
                                  )
                                : ['—'],
                        },
                    ].map(({ label, icon: Icon, values, tone }) => (
                        <div key={label} className="procurement-metric">
                            <span className={`v-icon-tile is-sm ${tone ?? ''}`}>
                                <Icon size={17} aria-hidden="true" />
                            </span>
                            <div>
                                <p>{label}</p>
                                {values.map((value, index) => (
                                    <strong key={index}>{value}</strong>
                                ))}
                            </div>
                        </div>
                    ))}
                </div>

                <DataTable
                    title={t('Order register')}
                    rows={orders.map((o) => ({ ...o, id: String(o.id) }))}
                    empty={t('No purchase orders recorded yet.')}
                    actions={(row) => [
                        ...(row.canSubmit
                            ? [
                                  {
                                      label: t('Submit for review'),
                                      run: () => setReviewOrder(row.id),
                                  },
                              ]
                            : []),
                        ...(row.canReview
                            ? [
                                  {
                                      label: t('Review order'),
                                      run: () =>
                                          router.visit(
                                              `${base}/orders/${row.id}/review`,
                                          ),
                                  },
                              ]
                            : []),
                    ]}
                    columns={[
                        {
                            key: 'reference',
                            phone: 'title',
                            label: t('Reference'),
                            value: (o) => o.reference,
                            render: (o) => (
                                <div>
                                    <strong>{o.reference}</strong>
                                    {o.description && (
                                        <small>{o.description}</small>
                                    )}
                                </div>
                            ),
                        },
                        {
                            key: 'vendor',
                            label: t('Vendor'),
                            filter: true,
                            value: (o) => o.vendor_name,
                        },
                        {
                            key: 'project',
                            label: t('Project'),
                            filter: true,
                            value: (o) => o.project_name || t('General'),
                        },
                        {
                            key: 'ordered_on',
                            label: t('Ordered'),
                            value: (o) => o.ordered_on,
                            render: (o) => formatter.date(o.ordered_on),
                        },
                        {
                            key: 'status',
                            phone: 'meta',
                            label: t('Status'),
                            filter: true,
                            value: (o) => t(statusLabel(o.status)),
                            render: (o) => orderTag(o.status),
                        },
                        {
                            key: 'approval',
                            phone: 'meta',
                            label: t('Approval'),
                            filter: true,
                            value: (o) => t(statusLabel(o.approval_status)),
                            render: (o) => orderTag(o.approval_status),
                        },
                        {
                            key: 'total',
                            phone: 'meta',
                            label: t('Total'),
                            align: 'right',
                            value: (o) => Number(o.total) || 0,
                            render: amount,
                        },
                    ]}
                />

                {reviewOrder !== null && (
                    <Editor
                        title={t('Submit for review')}
                        button={t('Submit for review')}
                        close={() => setReviewOrder(null)}
                        save={async (d) => {
                            const reviewer = field(d, 'reviewer_id');
                            if (!reviewer)
                                throw new Error(
                                    t(
                                        'Choose an independent eligible reviewer.',
                                    ),
                                );
                            return submit(
                                'post',
                                `${base}/orders/${reviewOrder}/submit-for-review`,
                                { reviewer_id: Number(reviewer) },
                            );
                        }}
                    >
                        <label>
                            {t('Reviewer')}
                            <Combobox
                                name="reviewer_id"
                                label={t('Reviewer')}
                                required
                                defaultValue=""
                                placeholder={t('Choose reviewer')}
                                options={reviewerChoices.map((reviewer) => ({
                                    label: reviewer.name,
                                    value: String(reviewer.id),
                                }))}
                            />
                        </label>
                        {!reviewerChoices.length && (
                            <p>
                                {t(
                                    'No independent reviewer is available. Ask an access administrator.',
                                )}
                            </p>
                        )}
                    </Editor>
                )}

                {creating && (
                    <Editor
                        title={t('New purchase order')}
                        button={t('Save draft')}
                        save={saveOrder}
                        close={() => setCreating(false)}
                    >
                        <label>
                            {t('Vendor')}
                            <select
                                name="vendor_id"
                                required
                                defaultValue={
                                    vendors[0]?.id ? String(vendors[0].id) : ''
                                }
                            >
                                {vendors.map((v) => (
                                    <option key={v.id} value={v.id}>
                                        {v.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <label>
                            {t('Project (optional)')}
                            <select name="project_id" defaultValue="">
                                <option value="">
                                    {t('General overhead')}
                                </option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="op-pair">
                            <small>
                                {t(
                                    'The order number is assigned when you save.',
                                )}
                            </small>
                            <label>
                                {t('Ordered date')}
                                <input
                                    type="date"
                                    name="ordered_on"
                                    required
                                    defaultValue={today()}
                                />
                            </label>
                        </div>
                        <label>
                            {t('Line description')}
                            <input
                                name="description"
                                required
                                maxLength={300}
                                placeholder={t(
                                    'Studio supplies or external service',
                                )}
                            />
                        </label>
                        <div className="op-pair">
                            <label>
                                {t('Quantity')}
                                <input
                                    type="number"
                                    name="quantity"
                                    min="0.01"
                                    step="0.01"
                                    required
                                    defaultValue="1"
                                />
                            </label>
                            <label>
                                {t('Unit price')} ({organization.currency})
                                <input
                                    type="number"
                                    name="unit_price"
                                    min="0"
                                    step="1"
                                    required
                                    defaultValue="0"
                                />
                            </label>
                        </div>
                        <input
                            type="hidden"
                            name="currency"
                            value={organization.currency}
                        />
                    </Editor>
                )}
            </div>
        </>
    );
}
