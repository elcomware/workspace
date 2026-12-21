import type { BillingState } from './invoice-utils';
import { DataTable } from '@/components/v11/DataTable';
import { actionIcons } from '@/components/v11/actionIcons';
import { router } from '@inertiajs/react';

export function ProjectBalances({ b }: { b: BillingState }) {
    const {
        ctx,
        formatter,
        work,
        accounts,
        setScope,
        setBucket,
        setPage,
        goProject,
        open,
    } = b;

    return (
        <>
            <p>
                Compare accepted proposals with all invoices, including drafts.
                A negative amount remaining indicates a billing difference to
                review.
            </p>
            <DataTable
                title="Project balances"
                rows={accounts}
                columns={[
                    {
                        key: 'name',
                        label: 'Project',
                        value: (p) => p.name,
                        render: (p) => (
                            <button
                                className="op-link"
                                onClick={() => goProject(p.id)}
                            >
                                {p.name}
                            </button>
                        ),
                    },
                    {
                        key: 'client',
                        label: 'Client',
                        value: (p) => p.client,
                        filter: true,
                    },
                    {
                        key: 'contract',
                        label: 'Accepted',
                        value: (p) => p.contract,
                        render: (p) =>
                            p.agreed
                                ? formatter.money(p.contract)
                                : 'No proposal',
                    },
                    {
                        key: 'billed',
                        label: 'Invoiced',
                        value: (p) => p.billed,
                        render: (p) => formatter.money(p.billed),
                    },
                    {
                        key: 'gap',
                        label: 'Remaining',
                        value: (p) => p.remaining,
                        render: (p) =>
                            p.agreed ? (
                                <span
                                    className={
                                        p.remaining < 0 ? 'op-error' : ''
                                    }
                                >
                                    {formatter.money(p.remaining)}
                                </span>
                            ) : (
                                '—'
                            ),
                    },
                    {
                        key: 'open',
                        label: 'Outstanding',
                        value: (p) => p.open,
                        render: (p) => formatter.money(p.open),
                    },
                    {
                        key: 'paid',
                        label: 'Received',
                        value: (p) => p.paid,
                        render: (p) => formatter.money(p.paid),
                    },
                ]}
                actions={(p) => [
                    ...(ctx.canManage
                        ? [
                              {
                                  icon: actionIcons.draft,
                                  label: 'Draft project invoice',
                                  run: () => open(undefined, p.id),
                              },
                          ]
                        : []),
                    {
                        icon: actionIcons.invoice,
                        label: 'Review invoices',
                        run: () => {
                            setScope(p.id);
                            setBucket('');
                            setPage('Invoices');
                        },
                    },
                    ...(p.agreed
                        ? [
                              {
                                  icon: actionIcons.proposal,
                                  label: 'Accepted proposal',
                                  run: () =>
                                      router.visit(
                                          work + '/sales?view=proposals',
                                      ),
                              },
                          ]
                        : []),
                    {
                        icon: actionIcons.proposal,
                        label: 'View client brief',
                        run: () => router.visit(work + '/sales'),
                    },
                ]}
            />
        </>
    );
}
