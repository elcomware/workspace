import { TabList } from '@/components/design-system/TabList';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import {
    Copy,
    Download,
    FileText,
    Globe,
    Link2,
    LockKeyhole,
    MoreHorizontal,
    RotateCcw,
    Share2,
    ShieldAlert,
    X,
} from 'lucide-react';
import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { actionIcons } from '@/components/design-system/actionIcons';
import { formatBytes, shortDate, type InspectorPayload } from './types';

type Tab =
    | 'preview'
    | 'details'
    | 'versions'
    | 'usage'
    | 'permissions'
    | 'history';

/**
 * Right collapsible inspector. Fetches `/media/items/{id}/inspect` on demand
 * only when an item is selected — originals are never loaded in the grid.
 */
export function MediaInspector({
    itemId,
    onClose,
    onAction,
    refreshKey,
}: {
    itemId: number;
    onClose: () => void;
    onAction: (
        action: 'share' | 'publish' | 'withdraw' | 'trash' | 'restore',
        itemId: number,
    ) => void;
    refreshKey: number;
}) {
    const formatter = useFormat();
    const { t } = useT();
    const [payload, setData] = useState<InspectorPayload | null>(null);
    const data = payload?.id === itemId ? payload : null;
    const [loading, setLoading] = useState(true);
    const [tab, setTab] = useState<Tab>('preview');
    const [moreOpen, setMoreOpen] = useState(false);
    const [copied, setCopied] = useState(false);
    const [slotChoice, setSlotChoice] = useState('');
    const [slotNonce, setSlotNonce] = useState(0);
    const moreRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        let cancelled = false;
        setData(null);
        setLoading(true);
        setMoreOpen(false);
        void fetch(`/media/items/${itemId}/inspect`, {
            headers: { Accept: 'application/json' },
        })
            .then((r) => (r.ok ? r.json() : null))
            .then((json: InspectorPayload | null) => {
                if (!cancelled) {
                    setData(json);
                    setLoading(false);
                }
            })
            .catch(() => {
                if (!cancelled) setLoading(false);
            });
        return () => {
            cancelled = true;
        };
    }, [itemId, refreshKey, slotNonce]);

    useEffect(() => {
        if (!moreOpen) return;
        const onDocClick = (e: MouseEvent) => {
            if (!moreRef.current?.contains(e.target as Node)) {
                setMoreOpen(false);
            }
        };
        document.addEventListener('mousedown', onDocClick);
        return () => document.removeEventListener('mousedown', onDocClick);
    }, [moreOpen]);

    const tabs: { key: Tab; label: string }[] = [
        { key: 'preview', label: t('Preview') },
        { key: 'details', label: t('Details') },
        { key: 'versions', label: t('Versions') },
        { key: 'usage', label: t('Usage') },
        { key: 'permissions', label: t('Access') },
        { key: 'history', label: t('History') },
    ];

    const visibilityLabel = (value: string) =>
        value === 'public'
            ? t('Public')
            : value === 'public-capable'
              ? t('Public-capable space')
              : value === 'private'
                ? t('Private')
                : value;
    const TrashIcon = actionIcons.delete;
    const isSvg = data?.stored_at?.media_type.toLowerCase() === 'image/svg+xml';

    const copyPublicUrl = async () => {
        const url = data?.stored_at?.public_url;
        if (!url) return;
        try {
            await navigator.clipboard.writeText(
                url.startsWith('http') ? url : window.location.origin + url,
            );
            setCopied(true);
            setTimeout(() => setCopied(false), 1800);
        } catch {
            /* clipboard unavailable */
        }
        setMoreOpen(false);
    };

    return (
        <aside
            className="ml-plate ml-inspector"
            aria-label={t('Media inspector')}
        >
            <div className="ml-inspector-head">
                <div>
                    <h3>{data?.title ?? t('Loading…')}</h3>
                    {data && (
                        <small>
                            {data.library.title}
                            {data.folder ? ` / ${data.folder.name}` : ''}
                        </small>
                    )}
                </div>
                <button
                    type="button"
                    className="ml-btn ml-btn-sm ml-btn-icon"
                    aria-label={t('Close inspector')}
                    onClick={onClose}
                >
                    <X size={15} />
                </button>
            </div>

            <div className="ew-tab-frame ml-inspector-frame">
                <TabList
                    attached
                    id="media-inspector-tabs"
                    className="ml-inspector-tabs"
                    label={t('Inspector sections')}
                    items={tabs.map((item) => ({
                        id: item.key,
                        label: item.label,
                        panelId: 'media-inspector-panel',
                        icon: {
                            preview: actionIcons.preview,
                            details: actionIcons.document,
                            versions: actionIcons.duplicate,
                            usage: actionIcons.chart,
                            permissions: actionIcons.revoke,
                            history: actionIcons.reopen,
                        }[item.key],
                    }))}
                    value={tab}
                    onChange={setTab}
                />

                <div
                    id="media-inspector-panel"
                    className="ew-tab-panel ml-inspector-panel"
                    role="tabpanel"
                    aria-labelledby={`media-inspector-tabs-tab-${tab}`}
                >
                    {!loading && !data && (
                        <button
                            className="ml-btn ml-btn-sm"
                            type="button"
                            onClick={() => setSlotNonce((n) => n + 1)}
                        >
                            {t('Could not load files. Retry')}
                        </button>
                    )}
                    {loading && !data && (
                        <div className="ml-entry" role="status">
                            {t('Loading inspector details…')}
                        </div>
                    )}

                    {data && tab === 'preview' && (
                        <>
                            <div className="ml-preview-stage">
                                {data.preview_url && data.is_image ? (
                                    <img
                                        src={data.preview_url}
                                        alt={data.title}
                                        className={isSvg ? 'is-svg' : undefined}
                                    />
                                ) : data.preview_url && data.is_pdf ? (
                                    <iframe
                                        src={data.preview_url}
                                        title={data.title}
                                    />
                                ) : data.preview_url && data.is_video ? (
                                    <video src={data.preview_url} controls />
                                ) : (
                                    <div
                                        style={{
                                            padding: '1.5rem',
                                            textAlign: 'center',
                                            display: 'grid',
                                            gap: '0.35rem',
                                            justifyItems: 'center',
                                        }}
                                    >
                                        <FileText size={28} />
                                        <strong>
                                            {data.stored_at?.filename ??
                                                data.title}
                                        </strong>
                                        <small
                                            style={{ color: 'var(--quiet)' }}
                                        >
                                            {data.stored_at
                                                ? formatBytes(
                                                      formatter,
                                                      data.stored_at.bytes,
                                                  )
                                                : ''}
                                        </small>
                                    </div>
                                )}
                            </div>

                            <div className="ml-pills">
                                <span
                                    className={
                                        'ml-badge' +
                                        (data.status === 'ready'
                                            ? ' is-public'
                                            : '')
                                    }
                                >
                                    {t(
                                        data.status === 'ready'
                                            ? 'Ready'
                                            : data.status === 'processing'
                                              ? 'Processing'
                                              : data.status === 'draft'
                                                ? 'Draft'
                                                : data.status === 'blocked'
                                                  ? 'Blocked'
                                                  : data.status === 'trashed'
                                                    ? 'Trashed'
                                                    : data.status === 'archived'
                                                      ? 'Archived'
                                                      : 'Unknown status',
                                    )}
                                </span>
                                <span
                                    className={
                                        'ml-badge' +
                                        (data.published ? ' is-public' : '')
                                    }
                                >
                                    {data.published
                                        ? t('Published')
                                        : visibilityLabel(
                                              data.library.visibility,
                                          )}
                                </span>
                                {data.shared && (
                                    <span className="ml-badge is-public">
                                        {t('Client share')}
                                    </span>
                                )}
                                {data.stored_at?.deduplicated && (
                                    <span className="ml-badge">
                                        {t('Deduplicated')}
                                    </span>
                                )}
                                {data.tags.map((tag) => (
                                    <span key={tag} className="ml-badge">
                                        #{tag}
                                    </span>
                                ))}
                            </div>

                            {data.stored_at && (
                                <dl className="ml-preview-meta">
                                    <div>
                                        <dt>{t('Type')}</dt>
                                        <dd>{data.stored_at.media_type}</dd>
                                    </div>
                                    {data.stored_at.width_px &&
                                        data.stored_at.height_px && (
                                            <div>
                                                <dt>{t('Dimensions')}</dt>
                                                <dd>
                                                    {data.stored_at.width_px} ×{' '}
                                                    {data.stored_at.height_px}{' '}
                                                    px
                                                </dd>
                                            </div>
                                        )}
                                    <div>
                                        <dt>{t('Size')}</dt>
                                        <dd>
                                            {formatBytes(
                                                formatter,
                                                data.stored_at.bytes,
                                            )}
                                        </dd>
                                    </div>
                                    {data.versions[0]?.created_at && (
                                        <div>
                                            <dt>{t('Version date')}</dt>
                                            <dd>
                                                {shortDate(
                                                    formatter,
                                                    data.versions[0].created_at,
                                                )}
                                            </dd>
                                        </div>
                                    )}
                                    <div>
                                        <dt>{t('Folder')}</dt>
                                        <dd>
                                            {data.library.title}
                                            {data.folder
                                                ? ` / ${data.folder.name}`
                                                : ''}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{t('Visibility')}</dt>
                                        <dd>
                                            {visibilityLabel(
                                                data.stored_at.visibility,
                                            )}
                                        </dd>
                                    </div>
                                </dl>
                            )}

                            {data.slots &&
                                data.library.visibility ===
                                    'public-capable' && (
                                    <div className="ml-slots">
                                        <span className="ml-eyebrow">
                                            {t('Used as')}
                                        </span>
                                        {data.slots.assigned.length === 0 && (
                                            <small className="ml-slots-note">
                                                {data.slots.can_assign
                                                    ? t(
                                                          'Not used by any page yet.',
                                                      )
                                                    : data.slots.reason}
                                            </small>
                                        )}
                                        {data.slots.assigned.map((s) => (
                                            <span
                                                key={s.key}
                                                className="ml-badge"
                                            >
                                                {s.label}
                                                <button
                                                    type="button"
                                                    className="ml-slot-release"
                                                    aria-label={t(
                                                        'Stop using as :name',
                                                        { name: s.label },
                                                    )}
                                                    onClick={() =>
                                                        router.delete(
                                                            `/media/items/${data.id}/slots`,
                                                            {
                                                                data: {
                                                                    slot_key:
                                                                        s.key,
                                                                },
                                                                preserveScroll: true,
                                                                onSuccess: () =>
                                                                    setSlotNonce(
                                                                        (n) =>
                                                                            n +
                                                                            1,
                                                                    ),
                                                            },
                                                        )
                                                    }
                                                >
                                                    <X size={12} />
                                                </button>
                                            </span>
                                        ))}
                                        {data.slots.can_assign &&
                                            data.slots.options.length > 0 && (
                                                <div className="ml-slot-assign">
                                                    <select
                                                        className="kit-select"
                                                        aria-label={t(
                                                            'Use this item as',
                                                        )}
                                                        value={slotChoice}
                                                        onChange={(e) =>
                                                            setSlotChoice(
                                                                e.target.value,
                                                            )
                                                        }
                                                    >
                                                        <option value="">
                                                            {t('Use as…')}
                                                        </option>
                                                        {data.slots.options
                                                            .filter(
                                                                (o) =>
                                                                    !data.slots?.assigned.some(
                                                                        (a) =>
                                                                            a.key ===
                                                                            o.key,
                                                                    ),
                                                            )
                                                            .map((o) => (
                                                                <option
                                                                    key={o.key}
                                                                    value={
                                                                        o.key
                                                                    }
                                                                >
                                                                    {o.group}:{' '}
                                                                    {o.label}
                                                                    {o.taken_by
                                                                        ? ' (replaces ' +
                                                                          o.taken_by +
                                                                          ')'
                                                                        : ''}
                                                                </option>
                                                            ))}
                                                    </select>
                                                    <button
                                                        type="button"
                                                        className="ml-btn ml-btn-sm"
                                                        disabled={
                                                            slotChoice === ''
                                                        }
                                                        onClick={() =>
                                                            router.post(
                                                                `/media/items/${data.id}/slots`,
                                                                {
                                                                    slot_key:
                                                                        slotChoice,
                                                                },
                                                                {
                                                                    preserveScroll: true,
                                                                    onSuccess:
                                                                        () => {
                                                                            setSlotChoice(
                                                                                '',
                                                                            );
                                                                            setSlotNonce(
                                                                                (
                                                                                    n,
                                                                                ) =>
                                                                                    n +
                                                                                    1,
                                                                            );
                                                                        },
                                                                },
                                                            )
                                                        }
                                                    >
                                                        <span>
                                                            {t('Assign')}
                                                        </span>
                                                    </button>
                                                </div>
                                            )}
                                    </div>
                                )}

                            {data.has_hold && (
                                <div
                                    className="ml-entry"
                                    style={{ color: 'var(--danger)' }}
                                >
                                    <span
                                        style={{
                                            display: 'inline-flex',
                                            alignItems: 'center',
                                            gap: '0.35rem',
                                            fontWeight: 600,
                                        }}
                                    >
                                        <ShieldAlert size={14} /> Active legal
                                        hold
                                    </span>
                                    <small>
                                        {t(
                                            'Deletion is blocked until released.',
                                        )}
                                    </small>
                                </div>
                            )}

                            <div className="ml-inspector-actions">
                                {data.download_url && (
                                    <a
                                        className="ml-btn ml-btn-sm"
                                        href={data.download_url}
                                        download={data.stored_at?.filename}
                                    >
                                        <Download size={14} />
                                        <span>{t('Download')}</span>
                                    </a>
                                )}
                                {!data.trashed && (
                                    <button
                                        type="button"
                                        className="ml-btn ml-btn-sm ml-btn-main"
                                        onClick={() =>
                                            onAction('share', data.id)
                                        }
                                    >
                                        {data.shared ? (
                                            <LockKeyhole size={14} />
                                        ) : (
                                            <Share2 size={14} />
                                        )}
                                        <span>
                                            {data.shared
                                                ? t('Make private')
                                                : t('Share')}
                                        </span>
                                    </button>
                                )}
                                {!data.trashed &&
                                    data.library.visibility ===
                                        'public-capable' && (
                                        <button
                                            type="button"
                                            className="ml-btn ml-btn-sm"
                                            onClick={() =>
                                                onAction(
                                                    data.published
                                                        ? 'withdraw'
                                                        : 'publish',
                                                    data.id,
                                                )
                                            }
                                        >
                                            <Globe size={14} />
                                            <span>
                                                {data.published
                                                    ? t('Withdraw')
                                                    : t('Publish')}
                                            </span>
                                        </button>
                                    )}
                                {data.trashed && (
                                    <button
                                        type="button"
                                        className="ml-btn ml-btn-sm ml-btn-main"
                                        onClick={() =>
                                            onAction('restore', data.id)
                                        }
                                    >
                                        <RotateCcw size={14} />
                                        <span>{t('Restore')}</span>
                                    </button>
                                )}
                                {!data.trashed && (
                                    <div className="ml-more-wrap" ref={moreRef}>
                                        <button
                                            type="button"
                                            className="ml-btn ml-btn-sm ml-btn-icon"
                                            aria-label={t('More actions')}
                                            aria-haspopup="menu"
                                            aria-expanded={moreOpen}
                                            onClick={() =>
                                                setMoreOpen((v) => !v)
                                            }
                                        >
                                            <MoreHorizontal size={15} />
                                        </button>
                                        {moreOpen && (
                                            <div
                                                className="ml-more-menu"
                                                role="menu"
                                                aria-label={t(
                                                    'More item actions',
                                                )}
                                            >
                                                {data.stored_at?.public_url && (
                                                    <button
                                                        type="button"
                                                        role="menuitem"
                                                        onClick={() =>
                                                            void copyPublicUrl()
                                                        }
                                                    >
                                                        <Copy size={14} />
                                                        {copied
                                                            ? t('Copied URL')
                                                            : t(
                                                                  'Copy public URL',
                                                              )}
                                                    </button>
                                                )}
                                                <button
                                                    type="button"
                                                    role="menuitem"
                                                    className="is-danger"
                                                    disabled={data.has_hold}
                                                    onClick={() => {
                                                        setMoreOpen(false);
                                                        onAction(
                                                            'trash',
                                                            data.id,
                                                        );
                                                    }}
                                                >
                                                    <TrashIcon size={14} />
                                                    {t('Move to trash')}
                                                </button>
                                            </div>
                                        )}
                                    </div>
                                )}
                            </div>
                        </>
                    )}

                    {data && tab === 'details' && data.stored_at && (
                        <>
                            <div className="ml-stored">
                                <span className="ml-eyebrow">
                                    {t('Stored at')}
                                </span>
                                <dl>
                                    <div>
                                        <dt>{t('Disk')}</dt>
                                        <dd>{data.stored_at.disk}</dd>
                                    </div>
                                    <div>
                                        <dt>{t('Path')}</dt>
                                        <dd>{data.stored_at.object_key}</dd>
                                    </div>
                                    {data.stored_at.public_path && (
                                        <div>
                                            <dt>{t('Public copy')}</dt>
                                            <dd>
                                                {data.stored_at.public_path}
                                            </dd>
                                        </div>
                                    )}
                                    <div>
                                        <dt>{t('Visibility')}</dt>
                                        <dd>
                                            {visibilityLabel(
                                                data.stored_at.visibility,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{t('Size')}</dt>
                                        <dd>
                                            {formatBytes(
                                                formatter,
                                                data.stored_at.bytes,
                                            )}
                                        </dd>
                                    </div>
                                    <div>
                                        <dt>{t('MIME type')}</dt>
                                        <dd>{data.stored_at.media_type}</dd>
                                    </div>
                                    {data.stored_at.width_px &&
                                        data.stored_at.height_px && (
                                            <div>
                                                <dt>{t('Dimensions')}</dt>
                                                <dd>
                                                    {data.stored_at.width_px} ×{' '}
                                                    {data.stored_at.height_px}{' '}
                                                    px
                                                </dd>
                                            </div>
                                        )}
                                    <div>
                                        <dt>{t('SHA-256')}</dt>
                                        <dd>{data.stored_at.sha256}</dd>
                                    </div>
                                    <div>
                                        <dt>{t('Owner')}</dt>
                                        <dd>{data.owner}</dd>
                                    </div>
                                </dl>
                            </div>
                            {data.rights && (
                                <div className="ml-stored">
                                    <span className="ml-eyebrow">
                                        {t('Rights and licence')}
                                    </span>
                                    <small>
                                        {data.rights.rights_holder} ·{' '}
                                        {data.rights.license}
                                    </small>
                                    <small style={{ color: 'var(--quiet)' }}>
                                        {data.rights.permitted_use}
                                    </small>
                                </div>
                            )}
                        </>
                    )}

                    {data && tab === 'versions' && (
                        <div style={{ display: 'grid', gap: '0.4rem' }}>
                            {data.versions.map((v) => (
                                <div key={v.id} className="ml-entry">
                                    <div
                                        style={{
                                            display: 'flex',
                                            justifyContent: 'space-between',
                                            gap: '0.5rem',
                                        }}
                                    >
                                        <strong>
                                            v{v.revision} · {v.filename}
                                        </strong>
                                        <small
                                            style={{ color: 'var(--quiet)' }}
                                        >
                                            {formatBytes(formatter, v.bytes)}
                                        </small>
                                    </div>
                                    <small style={{ color: 'var(--quiet)' }}>
                                        {v.created_by} ·{' '}
                                        {shortDate(formatter, v.created_at)}
                                        {v.deduplicated
                                            ? ' · deduplicated'
                                            : ''}
                                    </small>
                                    {v.note && <small>{v.note}</small>}
                                </div>
                            ))}
                        </div>
                    )}

                    {data && tab === 'usage' && (
                        <div style={{ display: 'grid', gap: '0.4rem' }}>
                            {data.usages.length === 0 ? (
                                <div className="ml-entry">
                                    {t('Not attached to any record yet.')}
                                </div>
                            ) : (
                                data.usages.map((u, i) => (
                                    <div
                                        key={`${u.source_type}-${u.source_id}-${i}`}
                                        className="ml-entry"
                                    >
                                        <span
                                            style={{
                                                display: 'inline-flex',
                                                alignItems: 'center',
                                                gap: '0.35rem',
                                                fontWeight: 600,
                                            }}
                                        >
                                            <Link2 size={13} />
                                            {u.source_type.replace(/_/g, ' ')} #
                                            {u.source_id}
                                        </span>
                                        <small
                                            style={{ color: 'var(--quiet)' }}
                                        >
                                            slot: {u.slot}
                                        </small>
                                    </div>
                                ))
                            )}
                        </div>
                    )}

                    {data && tab === 'permissions' && (
                        <div style={{ display: 'grid', gap: '0.4rem' }}>
                            <div className="ml-entry">
                                <strong>
                                    Space policy: {data.library.classification}
                                </strong>
                                <small style={{ color: 'var(--quiet)' }}>
                                    {data.library.restricted_root
                                        ? t(
                                              'Restricted root — inherited grants stop at space boundary.',
                                          )
                                        : t(
                                              'Inherits space and parent folder grants.',
                                          )}
                                </small>
                            </div>
                            {data.grants.length === 0 ? (
                                <div className="ml-entry">
                                    <small style={{ color: 'var(--quiet)' }}>
                                        Accessible via active space ownership.
                                        No extra delegated grants.
                                    </small>
                                </div>
                            ) : (
                                data.grants.map((g) => (
                                    <div key={g.id} className="ml-entry">
                                        <strong>
                                            {g.principal} · {g.action}
                                        </strong>
                                        <small
                                            style={{
                                                color:
                                                    g.effect === 'deny'
                                                        ? 'var(--danger)'
                                                        : 'var(--success)',
                                            }}
                                        >
                                            {g.effect.toUpperCase()} ({g.scope})
                                        </small>
                                    </div>
                                ))
                            )}
                        </div>
                    )}

                    {data && tab === 'history' && (
                        <div style={{ display: 'grid', gap: '0.4rem' }}>
                            {data.events.length === 0 ? (
                                <div className="ml-entry">
                                    {t('No events recorded yet.')}
                                </div>
                            ) : (
                                data.events.map((ev) => (
                                    <div key={ev.id} className="ml-entry">
                                        <div
                                            style={{
                                                display: 'flex',
                                                justifyContent: 'space-between',
                                                gap: '0.5rem',
                                            }}
                                        >
                                            <strong>{ev.action}</strong>
                                            <small
                                                style={{
                                                    color: 'var(--quiet)',
                                                }}
                                            >
                                                {ev.outcome}
                                            </small>
                                        </div>
                                        <small
                                            style={{ color: 'var(--quiet)' }}
                                        >
                                            {ev.actor} ·{' '}
                                            {shortDate(
                                                formatter,
                                                ev.occurred_at,
                                            )}
                                        </small>
                                    </div>
                                ))
                            )}
                        </div>
                    )}
                </div>
            </div>
        </aside>
    );
}
