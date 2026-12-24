import type { BillingState } from './invoice-utils';
import { DataTable } from '@/components/design-system/DataTable';
import { actionIcons } from '@/components/design-system/actionIcons';
import { router } from '@inertiajs/react';
import { useT } from '@/lib/i18n';
import { billingReadCell, billingReadLabel } from './billing-read-totals';

export function ProjectBalances({ b }: { b: BillingState }) {
    const { t } = useT();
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

    const hasReviewed = accounts.some(
        (account) => account.readTotals !== undefined,
    );

    return (
        <>
            <p>
                {t(
                    'Compare accepted proposals with all invoices, including drafts. A negative amount remaining indicates a billing difference to review.',
                )}
            </p>
            <DataTable
                title={t('Project balances')}
                rows={accounts}
                columns={[
                    {
                        key: 'name',
                        label: t('Project'),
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
                        label: t('Client'),
                        value: (p) => p.client,
                        filter: true,
                    },
                    {
                        key: 'contract',
                        label: t('Accepted'),
                        value: (p) => p.contract,
                        render: (p) =>
                            p.agreed
                                ? formatter.money(p.contract)
                                : t('No proposal'),
                    },
                    {
                        key: 'billed',
                        phone: hasReviewed ? ('meta' as const) : undefined,
                        label: t('Invoiced'),
                        value: (p) =>
                            p.readTotals
                                ? billingReadCell(p.readTotals.billed)
                                : p.billed,
                        sortable: !hasReviewed,
                        render: (p) =>
                            p.readTotals
                                ? billingReadLabel(
                                      formatter,
                                      p.readTotals.billed,
                                      t,
                                  )
                                : formatter.money(p.billed),
                    },
                    {
                        key: 'gap',
                        label: t('Remaining'),
                        value: (p) => (p.readTotals ? '' : p.remaining),
                        sortable: !hasReviewed,
                        render: (p) =>
                            p.readTotals && p.agreed ? (
                                t('Exact proposal comparison unavailable')
                            ) : p.agreed ? (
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
                        phone: hasReviewed ? ('meta' as const) : undefined,
                        label: t('Outstanding'),
                        value: (p) =>
                            p.readTotals
                                ? billingReadCell(p.readTotals.open)
                                : p.open,
                        sortable: !hasReviewed,
                        render: (p) =>
                            p.readTotals
                                ? billingReadLabel(
                                      formatter,
                                      p.readTotals.open,
                                      t,
                                  )
                                : formatter.money(p.open),
                    },
                    {
                        key: 'paid',
                        phone: hasReviewed ? ('meta' as const) : undefined,
                        label: t('Received'),
                        value: (p) =>
                            p.readTotals
                                ? billingReadCell(p.readTotals.paid)
                                : p.paid,
                        sortable: !hasReviewed,
                        render: (p) =>
                            p.readTotals
                                ? billingReadLabel(
                                      formatter,
                                      p.readTotals.paid,
                                      t,
                                  )
                                : formatter.money(p.paid),
                    },
                ]}
                actions={(p) => [
                    ...(ctx.canManage
                        ? [
                              {
                                  icon: actionIcons.draft,
                                  label: t('Draft project invoice'),
                                  run: () => open(undefined, p.id),
                              },
                          ]
                        : []),
                    {
                        icon: actionIcons.invoice,
                        label: t('Review invoices'),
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
                                  label: t('Accepted proposal'),
                                  run: () =>
                                      router.visit(
                                          work + '/sales?view=proposals',
                                      ),
                              },
                          ]
                        : []),
                    {
                        icon: actionIcons.proposal,
                        label: t('View client brief'),
                        run: () => router.visit(work + '/sales'),
                    },
                ]}
            />
        </>
    );
}
