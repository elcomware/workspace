import {
    ArrowDown,
    ArrowUp,
    Copy,
    Eye,
    EyeOff,
    FileDown,
    Lock,
    Trash2,
} from 'lucide-react';
import {
    useEffect,
    useLayoutEffect,
    useRef,
    useState,
    type CSSProperties,
    type MouseEvent,
} from 'react';
import { catalogueOfferAction, imageURL } from './site-pages';
import type { PageBlock, PageCopy, SectionSettings } from './site-pages';

export type CanvasBlock = PageBlock &
    SectionSettings & { section?: string | null };
export type Device = 'desktop' | 'tablet' | 'mobile';

export const deviceWidth: Record<Device, number> = {
    desktop: 1120,
    tablet: 768,
    mobile: 390,
};

/** Paragraphs and "- " lists, the way the website prints a section's text. */
function Copy_({ text }: { text: string }) {
    const groups = text.split(/\n{2,}/).filter((g) => g.trim());
    return (
        <>
            {groups.slice(0, 4).map((g, i) => {
                const lines = g.split('\n');
                return lines.every((l) => /^-\s/.test(l)) ? (
                    <ul key={i}>
                        {lines.map((l, j) => (
                            <li key={j}>{l.replace(/^-\s/, '')}</li>
                        ))}
                    </ul>
                ) : (
                    <p key={i}>{g}</p>
                );
            })}
        </>
    );
}

function Skeleton({ lines = 3 }: { lines?: number }) {
    return (
        <div className="pgc-skeleton" aria-hidden="true">
            {Array.from({ length: lines }, (_, i) => (
                <i key={i} style={{ width: 100 - i * 14 + '%' }} />
            ))}
        </div>
    );
}

/**
 * The builder's live canvas: every section of the draft laid out at the
 * chosen device width, reflecting unsaved edits. Click a section to select it;
 * the selected section carries a small toolbar. Hidden sections stay visible
 * (dimmed) so they can be found and shown again.
 */
export function PageCanvas({
    blocks,
    selectedId,
    lang,
    device,
    url,
    title,
    names,
    editable,
    atLimit,
    hasLiveOffer,
    onSelect,
    onMove,
    onDuplicate,
    onToggle,
    onRemove,
}: {
    blocks: CanvasBlock[];
    selectedId: string;
    lang: 'en' | 'fr';
    device: Device;
    url: string;
    title: string;
    /** Name of each section (template name, heading or type). */
    names: (block: CanvasBlock) => string;
    /** Custom sections can be duplicated or removed; template sections cannot. */
    editable: (block: CanvasBlock) => boolean;
    atLimit: boolean;
    hasLiveOffer: (code: string) => boolean;
    onSelect: (id: string) => void;
    onMove: (id: string, direction: -1 | 1) => void;
    onDuplicate: (id: string) => void;
    onToggle: (id: string) => void;
    onRemove: (id: string) => void;
}) {
    const desk = useRef<HTMLDivElement>(null);
    const [room, setRoom] = useState(0);
    useLayoutEffect(() => {
        const node = desk.current;
        if (!node) return;
        const measure = () => {
            const style = getComputedStyle(node);
            setRoom(
                node.clientWidth -
                    parseFloat(style.paddingLeft) -
                    parseFloat(style.paddingRight),
            );
        };
        const observer = new ResizeObserver(measure);
        observer.observe(node);
        measure();
        return () => observer.disconnect();
    }, []);
    // Tablet and mobile keep their true width and shrink to fit the desk.
    const scale =
        device === 'desktop' || !room
            ? 1
            : Math.min(1, room / deviceWidth[device]);
    // Bring the selected section into view when it is chosen elsewhere.
    useEffect(() => {
        const node = desk.current?.querySelector<HTMLElement>(
            '[data-block="' + CSS.escape(selectedId) + '"]',
        );
        node?.scrollIntoView({ block: 'nearest' });
    }, [selectedId]);
    const stop =
        (fn: () => void) =>
        (e: MouseEvent): void => {
            e.stopPropagation();
            fn();
        };

    return (
        <div className="pgc-desk" ref={desk}>
            <div
                className="pgc-frame"
                data-device={device}
                style={
                    {
                        width:
                            device === 'desktop' ? '100%' : deviceWidth[device],
                        maxWidth: deviceWidth[device],
                        zoom: scale < 1 ? scale : undefined,
                    } as CSSProperties
                }
            >
                <div className="pgc-chrome">
                    <span className="pgc-dots" aria-hidden="true">
                        <i />
                        <i />
                        <i />
                    </span>
                    <span className="pgc-url">{url}</span>
                </div>
                <div className="pgc-page" lang={lang}>
                    {blocks.length === 0 && (
                        <p className="pgc-empty">
                            This page has no sections yet. Add one from the
                            outline.
                        </p>
                    )}
                    {blocks.map((b, i) => {
                        const authoredAction = b[lang].action || b.en.action;
                        const action = b.offerCode
                            ? b.kind === 'callout' && hasLiveOffer(b.offerCode)
                                ? authoredAction || catalogueOfferAction(lang)
                                : ''
                            : authoredAction;
                        const copy: PageCopy = {
                            marker: b[lang].marker || b.en.marker,
                            title: b[lang].title || b.en.title,
                            text: b[lang].text || b.en.text,
                            action,
                            alt: b[lang].alt || b.en.alt,
                        };
                        const custom = editable(b);
                        const selected = b.id === selectedId;
                        const image =
                            b.media?.[0]?.url ??
                            (b.kind === 'feature' && b.image
                                ? imageURL(b.image, true)
                                : '');
                        const name = names(b);
                        return (
                            <section
                                key={b.id}
                                data-block={b.id}
                                className={
                                    'pgc-block pgc-' +
                                    (custom ? b.kind : 'built-in') +
                                    ' tone-' +
                                    (custom ? b.tone : 'paper') +
                                    ' pat-' +
                                    (custom ? b.pattern : 'none') +
                                    ' sp-' +
                                    b.spacing +
                                    ' al-' +
                                    b.align +
                                    (b.flipped ? ' is-flipped' : '') +
                                    (selected ? ' is-selected' : '') +
                                    (b.visible ? '' : ' is-hidden')
                                }
                                tabIndex={0}
                                aria-label={name}
                                aria-current={selected || undefined}
                                onClick={() => onSelect(b.id)}
                                onKeyDown={(e) => {
                                    if (e.target !== e.currentTarget) return;
                                    if (e.key === 'Enter' || e.key === ' ') {
                                        e.preventDefault();
                                        onSelect(b.id);
                                    } else if (
                                        e.altKey &&
                                        (e.key === 'ArrowUp' ||
                                            e.key === 'ArrowDown')
                                    ) {
                                        e.preventDefault();
                                        onMove(
                                            b.id,
                                            e.key === 'ArrowUp' ? -1 : 1,
                                        );
                                    }
                                }}
                            >
                                <span className="pgc-tag">
                                    {name}
                                    {!custom && (
                                        <Lock
                                            size={11}
                                            aria-label="Template section"
                                        />
                                    )}
                                    {!b.visible && (
                                        <b>
                                            <EyeOff size={11} /> Hidden
                                        </b>
                                    )}
                                </span>
                                <div
                                    className="pgc-tools"
                                    role="toolbar"
                                    aria-label={name + ' actions'}
                                >
                                    <button
                                        type="button"
                                        title="Move up"
                                        aria-label={'Move ' + name + ' up'}
                                        disabled={i === 0}
                                        onClick={stop(() => onMove(b.id, -1))}
                                    >
                                        <ArrowUp size={14} />
                                    </button>
                                    <button
                                        type="button"
                                        title="Move down"
                                        aria-label={'Move ' + name + ' down'}
                                        disabled={i === blocks.length - 1}
                                        onClick={stop(() => onMove(b.id, 1))}
                                    >
                                        <ArrowDown size={14} />
                                    </button>
                                    <button
                                        type="button"
                                        title={b.visible ? 'Hide' : 'Show'}
                                        aria-label={
                                            (b.visible ? 'Hide ' : 'Show ') +
                                            name
                                        }
                                        onClick={stop(() => onToggle(b.id))}
                                    >
                                        {b.visible ? (
                                            <Eye size={14} />
                                        ) : (
                                            <EyeOff size={14} />
                                        )}
                                    </button>
                                    {custom && (
                                        <>
                                            <button
                                                type="button"
                                                title="Duplicate"
                                                aria-label={'Duplicate ' + name}
                                                disabled={atLimit}
                                                onClick={stop(() =>
                                                    onDuplicate(b.id),
                                                )}
                                            >
                                                <Copy size={14} />
                                            </button>
                                            <button
                                                type="button"
                                                title="Remove"
                                                aria-label={'Remove ' + name}
                                                onClick={stop(() =>
                                                    onRemove(b.id),
                                                )}
                                            >
                                                <Trash2 size={14} />
                                            </button>
                                        </>
                                    )}
                                </div>
                                <div className="pgc-inner">
                                    {image && (
                                        <figure className="pgc-media">
                                            <img
                                                src={image}
                                                alt={copy.alt}
                                                loading="lazy"
                                            />
                                        </figure>
                                    )}
                                    <div className="pgc-copy">
                                        {custom && b.kind === 'download' && (
                                            <FileDown
                                                size={26}
                                                className="pgc-file"
                                            />
                                        )}
                                        {copy.marker && (
                                            <small>{copy.marker}</small>
                                        )}
                                        {copy.title ? (
                                            <h3>{copy.title}</h3>
                                        ) : !custom ||
                                          (!copy.text && !image) ? (
                                            custom ? (
                                                <h3 className="is-placeholder">
                                                    Add a heading
                                                </h3>
                                            ) : (
                                                <h3 className="is-placeholder">
                                                    {name}
                                                </h3>
                                            )
                                        ) : null}
                                        {copy.text ? (
                                            <Copy_ text={copy.text} />
                                        ) : (
                                            !custom && (
                                                <Skeleton
                                                    lines={
                                                        b.section === 'hero'
                                                            ? 2
                                                            : 3
                                                    }
                                                />
                                            )
                                        )}
                                        {copy.action && (
                                            <span className="pgc-btn">
                                                {copy.action}
                                            </span>
                                        )}
                                    </div>
                                </div>
                            </section>
                        );
                    })}
                    <p className="pgc-foot" aria-hidden="true">
                        {title}
                    </p>
                </div>
            </div>
            <p className="pgc-size" aria-live="polite">
                {device === 'desktop'
                    ? 'Desktop'
                    : device === 'tablet'
                      ? 'Tablet'
                      : 'Mobile'}
                {device !== 'desktop' &&
                    ` · ${deviceWidth[device]} px${scale < 1 ? ` · shown at ${Math.round(scale * 100)}%` : ''}`}
            </p>
        </div>
    );
}
