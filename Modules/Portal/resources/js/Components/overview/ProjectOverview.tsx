import { useT } from '@/lib/i18n';
import { useEffect, useState } from 'react';
import { useFormat } from '@/lib/format';
import { Link } from '@inertiajs/react';
import { Panel } from '@/components/design-system/Panel';
import { LifeBuoy, Plus, ReceiptText, ChevronRight } from 'lucide-react';
import { NeedsAction } from './NeedsAction';
import { ProjectProgress } from './ProjectProgress';
import { WhatsNew } from './WhatsNew';
import { OpenPoints } from './OpenPoints';
import { actionItems, newsItems, openPoints } from './model';
import type { Props } from '../project/types';
import { hasAvailableAmounts } from '../billingDocument';
import './overview.css';
export function ProjectOverview(props: Props & { url: string }) {
    const { t } = useT();
    const { updates, project, invoices, tickets, url } = props;
    const f = useFormat();
    const actions = actionItems(props);
    const points = openPoints(updates);
    const news = newsItems(updates.news ?? [], points);
    const [active, setActive] = useState<string | null>(null);
    useEffect(() => {
        const sync = () => {
            const hash = window.location.hash.slice(1);
            const key = hash.startsWith('action-')
                ? hash.slice(7)
                : hash.startsWith('gate-')
                  ? 'phase-' + hash.slice(5)
                  : hash.startsWith('change-')
                    ? 'record-' + hash.slice(7)
                    : null;
            setActive(key);
        };
        sync();
        window.addEventListener('hashchange', sync);
        return () => window.removeEventListener('hashchange', sync);
    }, []);
    function select(key: string | null) {
        setActive(key);
        const target = new URL(window.location.href);
        target.hash = key ? 'action-' + key : '';
        history.replaceState(history.state, '', target);
    }
    function review(key: string) {
        select(key);
        requestAnimationFrame(() => {
            const row = document.getElementById('action-' + key);
            row?.scrollIntoView({
                block: 'start',
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)')
                    .matches
                    ? 'auto'
                    : 'smooth',
            });
            row?.querySelector<HTMLElement>('button,a')?.focus({
                preventScroll: true,
            });
        });
    }
    const open = tickets
        .filter((t) => t.status !== 'Resolved')
        .sort((a, b) => Date.parse(b.at) - Date.parse(a.at));
    const outstanding = invoices.filter(
        (i) => !hasAvailableAmounts(i) || i.balance > 0,
    );
    const billing = (
        outstanding.length
            ? [...outstanding].sort((a, b) => a.due.localeCompare(b.due))
            : invoices
    ).slice(0, 2);
    return (
        <div className="co-overview v-enter">
            <NeedsAction
                items={actions}
                url={url}
                active={active}
                onSelect={select}
                canApprove={props.access.canApprove}
            />
            <div className="co-main-grid">
                <div className="co-left-stack">
                    <ProjectProgress
                        project={project}
                        updates={updates}
                        url={url}
                        canApprove={props.access.canApprove}
                    />
                    <OpenPoints items={points} />
                </div>
                <WhatsNew
                    items={news}
                    canApprove={props.access.canApprove}
                    actions={actions}
                    onReview={review}
                    url={url}
                    files={props.files}
                />
            </div>
            <div className="co-summary-grid">
                <Panel
                    title={
                        <span className="co-panel-title">
                            <span className="v-icon-tile">
                                <ReceiptText size={18} />
                            </span>
                            {t('Invoices')}
                        </span>
                    }
                    actions={
                        <Link
                            href={url + '?view=invoices'}
                            className="v-button v-ghost v-size-sm"
                        >
                            {t('All invoices')}
                        </Link>
                    }
                >
                    {billing.length ? (
                        <ul className="co-compact-list">
                            {billing.map((invoice) => (
                                <li key={invoice.id}>
                                    <Link
                                        className="co-summary-link"
                                        href={
                                            url +
                                            '?view=invoices&open=' +
                                            invoice.id
                                        }
                                    >
                                        <span>
                                            <strong>{invoice.reference}</strong>
                                            <small>
                                                {!hasAvailableAmounts(invoice)
                                                    ? t('Unavailable')
                                                    : invoice.status === 'Paid'
                                                      ? t('Paid')
                                                      : t('Due :date', {
                                                            date: f.date(
                                                                invoice.due,
                                                            ),
                                                        })}
                                            </small>
                                        </span>
                                        <strong>
                                            {hasAvailableAmounts(invoice)
                                                ? f.money(
                                                      invoice.balance ||
                                                          invoice.amount,
                                                      invoice.currency,
                                                  )
                                                : t('Amount unavailable')}
                                        </strong>
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="co-quiet">
                            {t('No invoices issued for this project.')}
                        </p>
                    )}
                </Panel>
                <Panel
                    title={
                        <span className="co-panel-title">
                            <span className="v-icon-tile">
                                <LifeBuoy size={18} />
                            </span>
                            {t('Support · :count open', {
                                count: f.number(open.length),
                            })}
                        </span>
                    }
                    actions={
                        <Link
                            className="v-button v-ghost v-size-sm"
                            href={url + '?view=support&open=new'}
                        >
                            <Plus size={14} />
                            {t('New request')}
                        </Link>
                    }
                >
                    {open.length ? (
                        <ul className="co-compact-list">
                            {open.slice(0, 1).map((ticket) => (
                                <li key={ticket.id}>
                                    <Link
                                        className="co-summary-link"
                                        href={
                                            url +
                                            '?view=support&open=' +
                                            ticket.id
                                        }
                                    >
                                        <span>
                                            <strong>
                                                {ticket.reference && (
                                                    <small>
                                                        {ticket.reference}{' '}
                                                        ·{' '}
                                                    </small>
                                                )}
                                                {ticket.title}
                                            </strong>
                                            <small>
                                                {t(
                                                    ticket.status === 'Open'
                                                        ? 'Open status'
                                                        : ticket.status,
                                                )}{' '}
                                                · {f.date(ticket.at)}
                                            </small>
                                        </span>
                                        <ChevronRight size={16} />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p className="co-quiet">
                            {t('No open support requests.')}
                        </p>
                    )}
                </Panel>
            </div>
        </div>
    );
}
