import { useFormat } from '@/lib/format';
import {
    AlertTriangle,
    CheckCircle2,
    Globe,
    HardDrive,
    Lock,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { formatBytes, type SpaceNode, type DoctorReport } from './types';

export function StorageOverview({
    space,
    prefix,
    disk,
}: {
    space?: SpaceNode;
    prefix?: string;
    disk?: string;
}) {
    const formatter = useFormat();
    const [report, setReport] = useState<DoctorReport | null>(null);
    const [loading, setLoading] = useState(true);

    useEffect(() => {
        let cancelled = false;
        void fetch(
            '/media/storage' + (space ? '?library_id=' + space.id : ''),
            {
                headers: { Accept: 'application/json' },
            },
        )
            .then((r) => (r.ok ? r.json() : null))
            .then((d: DoctorReport | null) => {
                if (!cancelled) {
                    setReport(d);
                    setLoading(false);
                }
            })
            .catch(() => {
                if (!cancelled) setLoading(false);
            });
        return () => {
            cancelled = true;
        };
    }, [space]);

    if (loading) {
        return (
            <div className="ml-plate" style={{ padding: '1rem' }}>
                Running storage audit…
            </div>
        );
    }

    if (!report) {
        return (
            <div className="ml-plate" style={{ padding: '1rem' }}>
                Storage metrics unavailable.
            </div>
        );
    }

    if (space)
        return (
            <div className="ml-storage-info">
                <strong>{space.title}</strong>
                <small>
                    Originals · {disk} / {prefix}
                </small>
                {space.visibility === 'public-capable' && (
                    <small>Public · public / media/{prefix}</small>
                )}
                <small>
                    Public symlink ·{' '}
                    {report.symlink_ok ? 'Connected' : 'Missing'}
                </small>
                <progress max={space.quota_bytes} value={space.total_bytes} />
                <small>
                    {formatBytes(formatter, space.total_bytes)} of{' '}
                    {formatBytes(formatter, space.quota_bytes)} ·{' '}
                    {space.item_count} files
                </small>
            </div>
        );
    return (
        <div style={{ display: 'grid', gap: '0.75rem' }}>
            <div className="ml-storage-grid">
                <div className="ml-plate ml-stat-card">
                    <small>Private disk usage</small>
                    <strong>
                        {formatBytes(formatter, report.totals.private_bytes)}
                    </strong>
                    <small>Originals + WebP renditions</small>
                </div>
                <div className="ml-plate ml-stat-card">
                    <small>Public website copies</small>
                    <strong>
                        {formatBytes(formatter, report.totals.public_bytes)}
                    </strong>
                    <small>Served via storage:link</small>
                </div>
                <div className="ml-plate ml-stat-card">
                    <small>Total active items</small>
                    <strong>{report.totals.items}</strong>
                    <small>{report.spaces.length} spaces configured</small>
                </div>
                <div className="ml-plate ml-stat-card">
                    <small>Doctor health</small>
                    <strong
                        style={{
                            display: 'inline-flex',
                            alignItems: 'center',
                            gap: '0.4rem',
                            color:
                                report.totals.issues === 0
                                    ? 'var(--success)'
                                    : 'var(--danger)',
                        }}
                    >
                        {report.totals.issues === null ? (
                            'Scoped'
                        ) : report.totals.issues === 0 ? (
                            <>
                                <CheckCircle2 size={22} /> Clean
                            </>
                        ) : (
                            <>
                                <AlertTriangle size={22} />{' '}
                                {report.totals.issues} issue(s)
                            </>
                        )}
                    </strong>
                    <small>
                        Symlink: {report.symlink_ok ? 'OK' : 'Missing'} ·
                        Orphans: {report.orphan_files?.length ?? 0} · Missing
                        renditions: {report.missing_renditions?.length ?? 0}
                    </small>
                </div>
            </div>

            <div className="ml-plate ml-storage-card">
                <div className="ml-storage-head">
                    <HardDrive size={17} />
                    <h3>Storage by space</h3>
                </div>
                {report.spaces.map((s) => {
                    const used = s.bytes + s.rendition_bytes;
                    const pct =
                        s.quota_bytes > 0
                            ? Math.min(
                                  100,
                                  Math.max(
                                      used > 0 ? 1 : 0,
                                      Math.round((used / s.quota_bytes) * 100),
                                  ),
                              )
                            : 0;
                    return (
                        <div
                            key={s.id}
                            className="ml-stored"
                            style={{ gap: '0.35rem' }}
                        >
                            <div
                                style={{
                                    display: 'flex',
                                    justifyContent: 'space-between',
                                    flexWrap: 'wrap',
                                    gap: '0.4rem',
                                    alignItems: 'center',
                                }}
                            >
                                <span
                                    style={{
                                        display: 'inline-flex',
                                        alignItems: 'center',
                                        gap: '0.4rem',
                                        fontWeight: 600,
                                    }}
                                >
                                    {s.restricted_root ? (
                                        <Lock size={14} />
                                    ) : s.visibility === 'public-capable' ? (
                                        <Globe size={14} />
                                    ) : null}
                                    {s.title}
                                    <span
                                        className={
                                            'ml-badge' +
                                            (s.visibility === 'public-capable'
                                                ? ' is-public'
                                                : s.restricted_root
                                                  ? ' is-restricted'
                                                  : '')
                                        }
                                    >
                                        {s.visibility}
                                    </span>
                                </span>
                                <small
                                    style={{
                                        color: 'var(--quiet)',
                                        fontVariantNumeric: 'tabular-nums',
                                    }}
                                >
                                    {s.items} {s.items === 1 ? 'item' : 'items'}{' '}
                                    · {formatBytes(formatter, used)} /{' '}
                                    {formatBytes(formatter, s.quota_bytes)} ·{' '}
                                    {s.published_copies} published
                                </small>
                            </div>
                            <div className="ml-meter">
                                <i style={{ width: `${pct}%` }} />
                            </div>
                        </div>
                    );
                })}
                <small style={{ color: 'var(--quiet)' }}>
                    Run <code>php artisan media:doctor --fix</code> to safely
                    repair symlinks, folder paths, missing renditions, broken
                    public links, or orphan files.
                </small>
            </div>
        </div>
    );
}
