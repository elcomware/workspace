import { Link } from '@inertiajs/react';
import {
    Archive,
    ArrowLeft,
    ArrowRight,
    CheckCircle2,
    ChevronRight,
    Download,
    FileBox,
    ShieldCheck,
} from 'lucide-react';
import { ClientShell } from '../../Components/ClientShell';
import { Button } from '@/components/design-system/Button';
import { Panel } from '@/components/design-system/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import '@Modules/Portal/resources/css/commerce-buyer.css';

type Grant = {
    id: number;
    reference: string;
    titleEn: string;
    titleFr: string;
    fulfilment: 'software' | 'template';
    label: string;
    revision: number;
    startsAt: string;
    expiresAt: string | null;
    issuedAt: string;
};
type Props = {
    downloads: Grant[];
    page: number;
    hasMore: boolean;
    selected:
        | (Grant & {
              available: boolean;
              downloadUrl: string | null;
              csrf: string | null;
          })
        | null;
};

export default function CommerceDownloads({
    downloads,
    page,
    hasMore,
    selected,
}: Props) {
    const { t, locale } = useT();
    const f = useFormat();
    const fr = locale.startsWith('fr');
    const path = '/portal/commerce/downloads';
    return (
        <ClientShell
            title={t('Downloads')}
            projects={[]}
            commerceOrdersUrl="/portal/commerce/orders"
        >
            <div className="buyer-orders buyer-downloads">
                <Panel
                    title={
                        <>
                            <Download size={19} /> {t('Downloads')}
                        </>
                    }
                    actions={
                        <Link
                            href="/portal/commerce/orders"
                            className="buyer-link"
                        >
                            {t('My orders')} <ArrowRight size={15} />
                        </Link>
                    }
                >
                    {downloads.length === 0 ? (
                        <div className="buyer-empty">
                            <Archive size={32} />
                            <h3>{t('No file access issued')}</h3>
                            <p>
                                {t(
                                    'Your files appear here when access is issued.',
                                )}
                            </p>
                        </div>
                    ) : (
                        <ul className="buyer-download-list">
                            {downloads.map((item) => {
                                const active = selected?.id === item.id;
                                const Icon =
                                    item.fulfilment === 'software'
                                        ? Archive
                                        : FileBox;
                                return (
                                    <li key={item.id}>
                                        <Link
                                            href={
                                                path +
                                                '?page=' +
                                                page +
                                                '&grant=' +
                                                item.id
                                            }
                                            aria-current={
                                                active ? 'true' : undefined
                                            }
                                            preserveScroll
                                        >
                                            <span className="v-icon-tile">
                                                <Icon size={20} />
                                            </span>
                                            <span className="buyer-download-name">
                                                <strong>
                                                    {fr
                                                        ? item.titleFr
                                                        : item.titleEn}
                                                </strong>
                                                <small>
                                                    {item.reference} ·{' '}
                                                    {item.label}
                                                </small>
                                            </span>
                                            <span className="buyer-download-issued">
                                                {f.date(
                                                    item.issuedAt.slice(0, 10),
                                                )}
                                            </span>
                                            <ChevronRight size={16} />
                                        </Link>
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                    {(page > 1 || hasMore) && (
                        <div className="buyer-pagination">
                            {page > 1 && (
                                <Link href={path + '?page=' + (page - 1)}>
                                    <ArrowLeft size={16} /> {t('Previous')}
                                </Link>
                            )}
                            <span>
                                {t('Page')} {f.number(page)}
                            </span>
                            {hasMore && (
                                <Link href={path + '?page=' + (page + 1)}>
                                    {t('Next')} <ArrowRight size={16} />
                                </Link>
                            )}
                        </div>
                    )}
                </Panel>
                <Panel
                    title={
                        <>
                            <ShieldCheck size={19} /> {t('File access')}
                        </>
                    }
                    className="buyer-download-inspector"
                >
                    {selected ? (
                        <>
                            <div className="buyer-order-product">
                                <span className="v-icon-tile">
                                    <FileBox size={22} />
                                </span>
                                <div>
                                    <strong>
                                        {fr
                                            ? selected.titleFr
                                            : selected.titleEn}
                                    </strong>
                                    <small>{selected.reference}</small>
                                </div>
                            </div>
                            <dl className="buyer-download-facts">
                                <div>
                                    <dt>{t('Release')}</dt>
                                    <dd>{selected.label}</dd>
                                </div>
                                <div>
                                    <dt>{t('Revision')}</dt>
                                    <dd>{f.number(selected.revision)}</dd>
                                </div>
                                <div>
                                    <dt>{t('Access starts')}</dt>
                                    <dd>{f.dateTime(selected.startsAt)}</dd>
                                </div>
                                <div>
                                    <dt>{t('Access ends')}</dt>
                                    <dd>
                                        {selected.expiresAt
                                            ? f.dateTime(selected.expiresAt)
                                            : t('No expiry')}
                                    </dd>
                                </div>
                            </dl>
                            {selected.available &&
                            selected.downloadUrl &&
                            selected.csrf ? (
                                <>
                                    <p className="buyer-download-status">
                                        <CheckCircle2 size={16} />{' '}
                                        {t('Access verified')}
                                    </p>
                                    <form
                                        method="post"
                                        action={selected.downloadUrl}
                                    >
                                        <input
                                            type="hidden"
                                            name="_token"
                                            value={selected.csrf}
                                        />
                                        <Button
                                            type="submit"
                                            variant="primary"
                                            size="sm"
                                        >
                                            <Download size={16} />{' '}
                                            {t('Download')}
                                        </Button>
                                    </form>
                                </>
                            ) : (
                                <p className="buyer-download-status">
                                    <ShieldCheck size={16} />{' '}
                                    {t('File access currently unavailable')}
                                </p>
                            )}
                        </>
                    ) : (
                        <p className="buyer-download-status">
                            {t('Select a file to check access.')}
                        </p>
                    )}
                </Panel>
            </div>
        </ClientShell>
    );
}
