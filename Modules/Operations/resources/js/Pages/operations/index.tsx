import { Head } from '@inertiajs/react';
import { BadgeCheck, CircleDollarSign, Plus, ShoppingCart } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/v11/DataTable';
import {
    Action,
    Editor,
    Metrics,
    Strip,
    Tag,
    date,
    field,
    money,
    submit,
    sum,
    today,
} from '@/components/v11/OperationsKit';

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
};

type Props = {
    organization: { id: number; name: string; slug: string; currency: string };
    orders: Order[];
    vendors: { id: number; name: string }[];
    projects: { id: number; name: string }[];
    canManage: boolean;
};

const statusLabel = (s: string) =>
    s ? s.charAt(0).toUpperCase() + s.slice(1).replaceAll('_', ' ') : 'Draft';

export default function OperationsIndex({
    organization,
    orders,
    vendors,
    projects,
    canManage,
}: Props) {
    const base = `/work/${organization.slug}/operations`;
    const [creating, setCreating] = useState(false);

    const approvedCount = orders.filter(
        (o) =>
            o.status.toLowerCase() === 'approved' ||
            o.approval_status.toLowerCase() === 'approved',
    ).length;
    const totalCommitted = sum(orders.map((o) => Number(o.total) || 0));

    const saveOrder = async (d: FormData) => {
        const description = field(d, 'description');
        if (!description) {
            throw new Error('Describe what is being ordered.');
        }

        return submit('post', `${base}/orders`, {
            vendor_id: Number(field(d, 'vendor_id')),
            project_id: field(d, 'project_id')
                ? Number(field(d, 'project_id'))
                : null,
            currency: field(d, 'currency') || organization.currency,
            ordered_on: field(d, 'ordered_on') || today(),
            description,
            quantity: Number(field(d, 'quantity')) || 1,
            unit_price: Number(field(d, 'unit_price')) || 0,
        });
    };

    return (
        <>
            <Head title={`Procurement — ${organization.name}`} />
            <div className="op">
                <Strip
                    title="Procurement & purchase orders"
                    caption="Track supplier orders, link spend to active projects, and route purchase commitments through approval."
                >
                    {canManage && vendors.length > 0 && (
                        <Action icon={Plus} onClick={() => setCreating(true)}>
                            New purchase order
                        </Action>
                    )}
                </Strip>

                <Metrics
                    items={[
                        ['Purchase orders', orders.length, ShoppingCart],
                        ['Approved', approvedCount, BadgeCheck],
                        [
                            'Total committed',
                            money(totalCommitted),
                            CircleDollarSign,
                        ],
                    ]}
                />

                <h2>Order register</h2>
                <DataTable
                    title="Purchase orders"
                    rows={orders.map((o) => ({ ...o, id: String(o.id) }))}
                    empty="No purchase orders recorded yet."
                    columns={[
                        {
                            key: 'reference',
                            label: 'Reference',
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
                            label: 'Vendor',
                            filter: true,
                            value: (o) => o.vendor_name,
                        },
                        {
                            key: 'project',
                            label: 'Project',
                            filter: true,
                            value: (o) => o.project_name || 'General',
                        },
                        {
                            key: 'ordered_on',
                            label: 'Ordered',
                            value: (o) => o.ordered_on,
                            render: (o) => date(o.ordered_on),
                        },
                        {
                            key: 'status',
                            label: 'Status',
                            filter: true,
                            value: (o) => statusLabel(o.status),
                            render: (o) => <Tag>{statusLabel(o.status)}</Tag>,
                        },
                        {
                            key: 'approval',
                            label: 'Approval',
                            filter: true,
                            value: (o) => statusLabel(o.approval_status),
                            render: (o) => (
                                <Tag>{statusLabel(o.approval_status)}</Tag>
                            ),
                        },
                        {
                            key: 'total',
                            label: 'Total',
                            align: 'right',
                            value: (o) => Number(o.total) || 0,
                            render: (o) => money(Number(o.total) || 0),
                        },
                    ]}
                />

                {creating && (
                    <Editor
                        title="New purchase order"
                        button="Submit purchase order"
                        save={saveOrder}
                        close={() => setCreating(false)}
                    >
                        <label>
                            Vendor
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
                            Project (optional)
                            <select name="project_id" defaultValue="">
                                <option value="">General overhead</option>
                                {projects.map((p) => (
                                    <option key={p.id} value={p.id}>
                                        {p.name}
                                    </option>
                                ))}
                            </select>
                        </label>
                        <div className="op-pair">
                            <small>
                                The order number is assigned when you save.
                            </small>
                            <label>
                                Ordered date
                                <input
                                    type="date"
                                    name="ordered_on"
                                    required
                                    defaultValue={today()}
                                />
                            </label>
                        </div>
                        <label>
                            Line description
                            <input
                                name="description"
                                required
                                maxLength={300}
                                placeholder="Studio supplies or external service"
                            />
                        </label>
                        <div className="op-pair">
                            <label>
                                Quantity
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
                                Unit price ({organization.currency})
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
