import {
    FileArchive,
    FileSpreadsheet,
    FileText,
    Film,
    Image as ImageIcon,
} from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { useT } from '@/lib/i18n';
import type { GridItem } from './types';

function fileExt(item: GridItem): string {
    const fromName = item.filename.includes('.')
        ? item.filename.split('.').pop()
        : '';
    if (fromName && fromName.length <= 5) return fromName.toUpperCase();
    const fromMime = item.media_type.split('/').pop() ?? '';
    return (
        fromMime.replace(/[^a-z0-9]/gi, '').slice(0, 5) || 'FILE'
    ).toUpperCase();
}

function tileTone(item: GridItem): {
    cls: string;
    kind: 'pdf' | 'doc' | 'sheet' | 'video' | 'archive' | 'file';
} {
    const mime = item.media_type.toLowerCase();
    const ext = fileExt(item);
    if (mime === 'application/pdf' || ext === 'PDF') {
        return { cls: 'is-pdf', kind: 'pdf' };
    }
    if (
        mime.includes('spreadsheet') ||
        mime.includes('csv') ||
        ['XLS', 'XLSX', 'CSV', 'ODS'].includes(ext)
    ) {
        return { cls: 'is-sheet', kind: 'sheet' };
    }
    if (
        mime.startsWith('video/') ||
        item.kind === 'video' ||
        ['MP4', 'MOV', 'WEBM'].includes(ext)
    ) {
        return { cls: 'is-video', kind: 'video' };
    }
    if (
        mime.includes('zip') ||
        mime.includes('tar') ||
        mime.includes('gzip') ||
        ['ZIP', 'TAR', 'GZ', 'RAR'].includes(ext)
    ) {
        return { cls: 'is-archive', kind: 'archive' };
    }
    if (
        mime.includes('word') ||
        mime.includes('text') ||
        ['DOC', 'DOCX', 'TXT', 'MD', 'RTF'].includes(ext)
    ) {
        return { cls: 'is-doc', kind: 'doc' };
    }
    return { cls: 'is-file', kind: 'file' };
}

/**
 * Lazy-loading thumbnail component for grid cards.
 * Uses IntersectionObserver + loading="lazy" + srcset from WebP renditions.
 * Renders SVGs safely through `<img>` (server sends sandbox CSP).
 * Shows a type-coloured tile + extension badge for non-previewable files.
 * NEVER falls back to an original raster URL in the grid.
 */
export function LazyThumb({ item }: { item: GridItem }) {
    const { t } = useT();
    const ref = useRef<HTMLDivElement>(null);
    const [visible, setVisible] = useState(false);

    useEffect(() => {
        const el = ref.current;
        if (!el || visible) return;
        if (typeof IntersectionObserver === 'undefined') {
            setVisible(true);
            return;
        }
        const observer = new IntersectionObserver(
            (entries) => {
                if (entries.some((e) => e.isIntersecting)) {
                    setVisible(true);
                    observer.disconnect();
                }
            },
            { rootMargin: '120px' },
        );
        observer.observe(el);
        return () => observer.disconnect();
    }, [visible]);

    const t160 = item.thumbs['160'];
    const t320 = item.thumbs['320'];
    const t640 = item.thumbs['640'];
    const svgSrc = item.thumbs.svg;
    const rasterSrc = t320 || t160 || t640;
    const srcSet = [
        t160 ? `${t160} 160w` : null,
        t320 ? `${t320} 320w` : null,
        t640 ? `${t640} 640w` : null,
    ]
        .filter(Boolean)
        .join(', ');

    if (rasterSrc) {
        return (
            <div ref={ref} className="ml-thumb-frame">
                {visible ? (
                    <img
                        src={rasterSrc}
                        srcSet={srcSet || undefined}
                        sizes="(max-width: 960px) 92vw, 220px"
                        alt={item.title}
                        loading="lazy"
                        decoding="async"
                    />
                ) : (
                    <div className="ml-thumb-skeleton" aria-hidden="true" />
                )}
                <span className="ml-thumb-format">{fileExt(item)}</span>
            </div>
        );
    }

    if (svgSrc) {
        return (
            <div ref={ref} className="ml-thumb-frame">
                {visible ? (
                    <img
                        src={svgSrc}
                        alt={item.title}
                        className="is-svg"
                        loading="lazy"
                        decoding="async"
                    />
                ) : (
                    <div className="ml-thumb-skeleton" aria-hidden="true" />
                )}
                <span className="ml-thumb-format">{fileExt(item)}</span>
            </div>
        );
    }

    if (item.kind === 'image') {
        return (
            <div ref={ref} className="ml-thumb-frame">
                <div className="ml-thumb-skeleton">
                    <ImageIcon size={24} aria-hidden="true" />
                    <span>{t('Processing')}</span>
                </div>
            </div>
        );
    }

    const tone = tileTone(item);
    const ext = fileExt(item);
    return (
        <div ref={ref} className="ml-thumb-frame">
            <div className={`ml-type-tile ${tone.cls}`}>
                {tone.kind === 'video' ? (
                    <Film size={26} aria-hidden="true" />
                ) : tone.kind === 'sheet' ? (
                    <FileSpreadsheet size={26} aria-hidden="true" />
                ) : tone.kind === 'archive' ? (
                    <FileArchive size={26} aria-hidden="true" />
                ) : (
                    <FileText size={26} aria-hidden="true" />
                )}
                <span className="ml-type-ext">{ext}</span>
            </div>
        </div>
    );
}
