import { useT } from '@/lib/i18n';
import { Link } from '@inertiajs/react';
import { RichText } from '@/components/design-system/RichEditor';
import type { SharedFile } from '../project/types';
import { useState } from 'react';
import { useFormat } from '@/lib/format';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { StatusChip } from '@/components/design-system/Controls';
import { PersonAvatar } from '@/components/design-system/PersonAvatar';
import { Newspaper, ArrowUp } from 'lucide-react';
import { refKey, type ActionItem, type FeedItem } from './model';
export function WhatsNew({
    items,
    actions,
    onReview,
    url,
    files,
    canApprove,
}: {
    items: FeedItem[];
    actions: ActionItem[];
    onReview: (key: string) => void;
    url: string;
    files: SharedFile[];
    canApprove: boolean;
}) {
    const { t } = useT();
    const f = useFormat();
    const [all, showAll] = useState(false);
    const actionKeys = new Set(actions.map((a) => a.key));
    const recent = items.filter((item) => !actionKeys.has(refKey(item.ref)));
    const visible = all ? items : recent.slice(0, 6);
    return (
        <Panel
            title={
                <span className="co-panel-title">
                    <span className="v-icon-tile">
                        <Newspaper size={18} />
                    </span>
                    {t("What's new")}
                </span>
            }
            actions={
                items.length > 0 && (
                    <Button
                        variant="ghost"
                        size="sm"
                        aria-expanded={all}
                        onClick={() => showAll(!all)}
                    >
                        {t(all ? 'Show recent' : 'See all')}
                    </Button>
                )
            }
        >
            {visible.length ? (
                <ol className="co-feed">
                    {visible.map((item) => {
                        const key = refKey(item.ref);
                        const needsYou = actionKeys.has(key);
                        const meaningful =
                            /^(approved|accepted|changes requested|rejected)$/i.test(
                                item.state,
                            );
                        return (
                            <li key={key} className="co-feed-entry">
                                <PersonAvatar
                                    name={item.by || t('Project team')}
                                    size={28}
                                />
                                <div className="co-feed-content">
                                    <div className="co-feed-meta">
                                        <strong>
                                            {item.by || t('Project team')}
                                        </strong>
                                        <time dateTime={item.at}>
                                            {f.dateShort(item.at)}
                                        </time>
                                        <span>{t(item.kind)}</span>
                                    </div>
                                    {item.ref.type === 'file' ? (
                                        <Link
                                            className="co-feed-title"
                                            href={
                                                url +
                                                '?view=files&open=' +
                                                item.ref.id
                                            }
                                        >
                                            {item.title}
                                        </Link>
                                    ) : (
                                        <strong className="co-feed-title">
                                            {item.title}
                                        </strong>
                                    )}
                                    {item.summary && (
                                        <p
                                            className={
                                                all ? 'co-quiet' : 'co-snippet'
                                            }
                                            title={
                                                all ? undefined : item.summary
                                            }
                                        >
                                            {item.summary}
                                        </p>
                                    )}
                                    {all && item.body && (
                                        <RichText value={item.body} />
                                    )}{' '}
                                    {all &&
                                        item.ref.type === 'post' &&
                                        files
                                            .filter((file) =>
                                                item.files?.includes(file.id),
                                            )
                                            .map((file) => (
                                                <Link
                                                    key={file.id}
                                                    className="cp-text"
                                                    href={
                                                        url +
                                                        '?view=files&open=' +
                                                        file.id
                                                    }
                                                >
                                                    {file.title}
                                                </Link>
                                            ))}
                                    <div className="co-feed-footer">
                                        {meaningful && (
                                            <StatusChip value={t(item.state)} />
                                        )}{' '}
                                        {needsYou && canApprove && (
                                            <>
                                                <StatusChip
                                                    value={t('Needs you')}
                                                />
                                                <Button
                                                    variant="ghost"
                                                    size="sm"
                                                    onClick={() =>
                                                        onReview(key)
                                                    }
                                                    aria-label={t(
                                                        'Review :title',
                                                        { title: item.title },
                                                    )}
                                                >
                                                    <ArrowUp size={13} />
                                                    {t('Review')}
                                                </Button>
                                            </>
                                        )}
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ol>
            ) : (
                <p className="co-quiet">
                    {t(
                        items.length
                            ? canApprove
                                ? 'No other project news yet. Your reviews are listed above.'
                                : 'No other project news yet. Shared files are listed above.'
                            : 'The team will share project news here.',
                    )}
                </p>
            )}
        </Panel>
    );
}
