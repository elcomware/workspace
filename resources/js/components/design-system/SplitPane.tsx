import { usePage } from '@inertiajs/react';
import { useT } from '@/lib/i18n';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import {
    useCallback,
    useEffect,
    useId,
    useLayoutEffect,
    useRef,
    useState,
    type CSSProperties,
    type KeyboardEvent,
    type PointerEvent,
    type ReactNode,
} from 'react';
import '@styles/design-system/builders-kit.css';
import { ResizeGrip } from './ResizeGrip';

type Saved = { size?: number; collapsed?: boolean; startCollapsed?: boolean };
const clamp = (n: number, lo: number, hi: number) =>
    Math.min(hi, Math.max(lo, n));

function read(key: string): Saved {
    try {
        const v = JSON.parse(localStorage.getItem(key) || '{}');
        return {
            size: Number.isFinite(v.size) ? v.size : undefined,
            collapsed: v.collapsed === true,
            startCollapsed: v.startCollapsed === true,
        };
    } catch {
        return {};
    }
}

/**
 * A real resizable split pane. The handle is a chiselled grip you can drag or
 * focus (ArrowLeft/ArrowRight, Shift for larger steps, Home/End, Enter to hide
 * or show the end pane, double-click to reset). The position is remembered per
 * user in localStorage. In a narrow container the panes stack and the handle
 * is not shown.
 */
export function SplitPane({
    id,
    start,
    end,
    startLabel = 'Editor',
    endLabel = 'Preview',
    defaultSize = 50,
    min = 28,
    max = 72,
    stackBelow = 820,
    collapsibleEnd = false,
    collapsibleStart = false,
    startCollapsed,
    endCollapsed,
    onStartCollapsedChange,
    onEndCollapsedChange,
    className = '',
}: {
    /** Unique per screen; combined with the signed-in user for storage. */
    id: string;
    start: ReactNode;
    end: ReactNode;
    startLabel?: string;
    endLabel?: string;
    /** Width of the start pane as a percentage. */
    defaultSize?: number;
    min?: number;
    max?: number;
    /** Container width (px) below which the panes stack. */
    stackBelow?: number;
    /** Allow the end pane to be hidden from the handle. */
    collapsibleEnd?: boolean;
    collapsibleStart?: boolean;
    startCollapsed?: boolean;
    endCollapsed?: boolean;
    onStartCollapsedChange?: (value: boolean) => void;
    onEndCollapsedChange?: (value: boolean) => void;
    className?: string;
}) {
    const { t } = useT();
    const user =
        usePage<{ auth?: { user?: { id: number } | null } }>().props.auth?.user
            ?.id ?? 'guest';
    const key = `ew-split-v1:${user}:${id}`;
    const host = useRef<HTMLDivElement>(null);
    const [size, setSize] = useState(defaultSize);
    const [collapsed, setCollapsed] = useState(false);
    const [collapsedStart, setCollapsedStart] = useState(false);
    const [stacked, setStacked] = useState(false);
    const [dragging, setDragging] = useState(false);
    const [ready, setReady] = useState(false);
    const labelId = useId();
    const endId = useId();
    const startId = useId();

    useLayoutEffect(() => {
        const saved = read(key);
        if (saved.size !== undefined) setSize(clamp(saved.size, min, max));
        setCollapsed(!!saved.collapsed && collapsibleEnd);
        setCollapsedStart(!!saved.startCollapsed && collapsibleStart);
        setReady(true);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [key]);

    useEffect(() => {
        if (!ready || dragging) return;
        try {
            localStorage.setItem(
                key,
                JSON.stringify({
                    size,
                    collapsed,
                    startCollapsed: collapsedStart,
                }),
            );
        } catch {
            /* storage may be unavailable */
        }
    }, [size, collapsed, collapsedStart, dragging, ready, key]);

    useLayoutEffect(() => {
        const node = host.current;
        if (!node) return;
        const measure = () => setStacked(node.clientWidth < stackBelow);
        const observer = new ResizeObserver(measure);
        observer.observe(node);
        measure();
        return () => observer.disconnect();
    }, [stackBelow]);

    const set = useCallback(
        (n: number) => setSize(Math.round(clamp(n, min, max) * 10) / 10),
        [min, max],
    );

    function fromPointer(e: PointerEvent<HTMLDivElement>) {
        const box = host.current!.getBoundingClientRect();
        const rtl = getComputedStyle(host.current!).direction === 'rtl';
        const x = rtl ? box.right - e.clientX : e.clientX - box.left;
        set((x / Math.max(box.width, 1)) * 100);
    }
    function keys(e: KeyboardEvent<HTMLDivElement>) {
        const rtl = getComputedStyle(e.currentTarget).direction === 'rtl';
        const step = e.shiftKey ? 10 : 2;
        if (e.key === 'ArrowLeft') set(size + (rtl ? step : -step));
        else if (e.key === 'ArrowRight') set(size + (rtl ? -step : step));
        else if (e.key === 'Home') set(min);
        else if (e.key === 'End') set(max);
        else if (e.key === 'Enter' && collapsibleEnd) changeEnd(!hideEnd);
        else if (e.key === 'Enter' && collapsibleStart) changeStart(!hideStart);
        else return;
        e.preventDefault();
    }

    const hideStart =
        (startCollapsed ?? collapsedStart) &&
        collapsibleStart &&
        (!stacked || startCollapsed !== undefined);
    const hideEnd =
        (endCollapsed ?? collapsed) &&
        collapsibleEnd &&
        (!stacked || endCollapsed !== undefined);
    function changeStart(next: boolean) {
        if (startCollapsed === undefined) setCollapsedStart(next);
        onStartCollapsedChange?.(next);
    }
    function changeEnd(next: boolean) {
        if (endCollapsed === undefined) setCollapsed(next);
        onEndCollapsedChange?.(next);
    }
    const style = {
        '--kit-split': hideEnd ? 100 : hideStart ? 0 : size,
    } as CSSProperties;

    return (
        <div
            ref={host}
            className={
                'kit-split' +
                (stacked ? ' is-stacked' : '') +
                (dragging ? ' is-dragging' : '') +
                (hideEnd && !stacked ? ' is-collapsed' : '') +
                (hideStart && !stacked ? ' is-start-collapsed' : '') +
                (className ? ' ' + className : '')
            }
            style={style}
        >
            <div
                id={startId}
                hidden={hideStart}
                className="kit-split-pane kit-split-start"
                role="region"
                aria-label={startLabel}
            >
                {start}
            </div>
            {stacked && hideStart && (
                <button
                    type="button"
                    className="kit-split-restore"
                    onClick={() => changeStart(false)}
                >
                    {t('Show :pane', { pane: startLabel })}
                </button>
            )}
            {!stacked && (
                <div
                    role="separator"
                    tabIndex={0}
                    id={labelId}
                    className="kit-split-handle"
                    aria-label={t('Resize :start and :end', {
                        start: startLabel,
                        end: endLabel,
                    })}
                    aria-orientation="vertical"
                    aria-controls={
                        collapsibleStart && !collapsibleEnd ? startId : endId
                    }
                    aria-valuemin={min}
                    aria-valuemax={max}
                    aria-valuenow={Math.round(
                        hideEnd ? max : hideStart ? min : size,
                    )}
                    aria-valuetext={
                        hideEnd
                            ? t(':pane hidden', { pane: endLabel })
                            : hideStart
                              ? t(':pane hidden', { pane: startLabel })
                              : t(':pane :size percent', {
                                    pane: startLabel,
                                    size: Math.round(size),
                                })
                    }
                    onKeyDown={keys}
                    onDoubleClick={() => {
                        set(defaultSize);
                        if (collapsibleEnd) changeEnd(false);
                        if (collapsibleStart) changeStart(false);
                    }}
                    onPointerDown={(e) => {
                        if (
                            !e.isPrimary ||
                            e.button !== 0 ||
                            hideEnd ||
                            hideStart
                        )
                            return;
                        e.preventDefault();
                        e.currentTarget.focus({ preventScroll: true });
                        e.currentTarget.setPointerCapture(e.pointerId);
                        setDragging(true);
                    }}
                    onPointerMove={(e) => dragging && fromPointer(e)}
                    onPointerUp={() => setDragging(false)}
                    onPointerCancel={() => setDragging(false)}
                >
                    <ResizeGrip />
                    {collapsibleStart && (
                        <button
                            type="button"
                            className="kit-split-toggle"
                            tabIndex={-1}
                            aria-label={
                                hideStart
                                    ? t('Show :pane', { pane: startLabel })
                                    : t('Hide :pane', { pane: startLabel })
                            }
                            onPointerDown={(e) => e.stopPropagation()}
                            onClick={() => changeStart(!hideStart)}
                        >
                            {hideStart ? (
                                <ChevronRight size={13} />
                            ) : (
                                <ChevronLeft size={13} />
                            )}
                        </button>
                    )}
                    {collapsibleEnd && (
                        <button
                            type="button"
                            className="kit-split-toggle"
                            tabIndex={-1}
                            aria-label={
                                hideEnd
                                    ? t('Show :pane', { pane: endLabel })
                                    : t('Hide :pane', { pane: endLabel })
                            }
                            onPointerDown={(e) => e.stopPropagation()}
                            onClick={() => changeEnd(!hideEnd)}
                        >
                            {hideEnd ? (
                                <ChevronLeft size={13} />
                            ) : (
                                <ChevronRight size={13} />
                            )}
                        </button>
                    )}
                </div>
            )}
            <div
                id={endId}
                className="kit-split-pane kit-split-end"
                role="region"
                aria-label={endLabel}
                hidden={hideEnd}
            >
                {end}
            </div>
            {stacked && hideEnd && (
                <button
                    type="button"
                    className="kit-split-restore"
                    onClick={() => changeEnd(false)}
                >
                    {t('Show :pane', { pane: endLabel })}
                </button>
            )}
        </div>
    );
}
