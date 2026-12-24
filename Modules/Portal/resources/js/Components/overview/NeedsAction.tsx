import { useT } from '@/lib/i18n';
import { Panel } from '@/components/design-system/Panel';
import { Button } from '@/components/design-system/Button';
import { Link } from '@inertiajs/react';
import {
    CheckCheck,
    ClipboardCheck,
    FileText,
    GitPullRequest,
    ArrowUpRight,
} from 'lucide-react';
import { useFormat } from '@/lib/format';
import { GateScope, UpdateResponse } from '../ProjectUpdates';
import type { ActionItem } from './model';
export function NeedsAction({
    items,
    url,
    active,
    onSelect,
    canApprove,
}: {
    items: ActionItem[];
    url: string;
    active: string | null;
    onSelect: (key: string | null) => void;
    canApprove: boolean;
}) {
    const { t } = useT();
    const f = useFormat();
    return (
        <Panel
            className="co-needs"
            title={
                <span className="co-panel-title">
                    <span className="v-icon-tile">
                        <ClipboardCheck size={18} />
                    </span>
                    {t(canApprove ? 'Needs your action' : 'Files to view')}
                </span>
            }
        >
            {items.length ? (
                <ul className="co-actions">
                    {items.map((item) => {
                        const Icon =
                            item.type === 'phase'
                                ? ClipboardCheck
                                : item.type === 'file'
                                  ? FileText
                                  : GitPullRequest;
                        const expanded = active === item.key;
                        return (
                            <li
                                key={item.key}
                                id={'action-' + item.key}
                                className="co-action-row"
                                data-open={expanded}
                            >
                                <span className="v-icon-tile">
                                    <Icon size={18} />
                                </span>
                                <div className="co-action-label">
                                    <strong>{item.title}</strong>
                                    <small>
                                        {t(
                                            !canApprove && item.type === 'file'
                                                ? 'Shared file'
                                                : item.kind,
                                        )}
                                        {item.due
                                            ? ' · ' +
                                              t('Due :date', {
                                                  date: f.date(item.due),
                                              })
                                            : ''}
                                    </small>
                                </div>
                                {item.type === 'file' ? (
                                    <Link
                                        className="v-button v-secondary v-size-sm"
                                        href={
                                            url +
                                            '?view=files&open=' +
                                            item.file.id
                                        }
                                    >
                                        {t(
                                            canApprove
                                                ? 'Review file'
                                                : 'View file',
                                        )}{' '}
                                        <ArrowUpRight size={14} />
                                    </Link>
                                ) : (
                                    <Button
                                        size="sm"
                                        aria-expanded={expanded}
                                        aria-controls={'review-' + item.key}
                                        onClick={() =>
                                            onSelect(expanded ? null : item.key)
                                        }
                                    >
                                        {t(
                                            expanded
                                                ? 'Close review'
                                                : 'Review',
                                        )}
                                    </Button>
                                )}
                                {expanded && item.type !== 'file' && (
                                    <div
                                        className="co-action-form"
                                        id={'review-' + item.key}
                                    >
                                        {item.type === 'phase' ? (
                                            <>
                                                <GateScope gate={item.gate} />
                                                <UpdateResponse
                                                    key={
                                                        item.key +
                                                        '-' +
                                                        item.gate.revision
                                                    }
                                                    url={
                                                        url +
                                                        '/updates/gate/' +
                                                        item.gate.id
                                                    }
                                                    revision={
                                                        item.gate.revision
                                                    }
                                                />
                                            </>
                                        ) : (
                                            <>
                                                <p>{item.record.summary}</p>
                                                <UpdateResponse
                                                    key={
                                                        item.key +
                                                        '-' +
                                                        item.record.revision
                                                    }
                                                    url={
                                                        url +
                                                        '/updates/change/' +
                                                        item.record.id
                                                    }
                                                    revision={
                                                        item.record.revision
                                                    }
                                                />
                                            </>
                                        )}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
            ) : (
                <p className="co-quiet co-up-to-date">
                    <CheckCheck size={18} />
                    {t("You're up to date")}
                </p>
            )}
        </Panel>
    );
}
