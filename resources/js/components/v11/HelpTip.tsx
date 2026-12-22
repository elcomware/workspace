import {
    useEffect,
    useRef,
    useState,
    useId,
    useLayoutEffect,
    type ReactNode,
} from 'react';
import { createPortal } from 'react-dom';
import { CircleHelp } from 'lucide-react';

type Anchor = { anchor: HTMLElement; text: ReactNode };
function FloatingTip({
    anchor,
    text,
    id,
    leave,
    enter,
}: { id?: string; leave?: () => void; enter?: () => void } & Anchor) {
    const box = useRef<HTMLDivElement>(null);
    useLayoutEffect(() => {
        const node = box.current!;
        // A manual popover can sit above a modal dialog or an overflowing table.
        node.showPopover?.();
        function position() {
            const r = anchor.getBoundingClientRect();
            const b = node.getBoundingClientRect();
            const w = document.documentElement.clientWidth;
            const h = window.innerHeight;
            const edge = 10;
            const x = Math.max(
                edge,
                Math.min(w - b.width - edge, r.left + (r.width - b.width) / 2),
            );
            const above = r.top > b.height + edge + 8;
            const y = above ? r.top - b.height - 7 : r.bottom + 7;
            node.style.left = x + 'px';
            node.style.top =
                Math.max(edge, Math.min(h - b.height - edge, y)) + 'px';
            node.style.visibility =
                r.bottom < 0 || r.top > h || r.right < 0 || r.left > w
                    ? 'hidden'
                    : 'visible';
            node.style.setProperty(
                '--pointer',
                Math.max(14, Math.min(r.left + r.width / 2 - x, b.width - 14)) +
                    'px',
            );
            node.dataset.side = above ? 'above' : 'below';
        }
        position();
        const resize = new ResizeObserver(position);
        resize.observe(node);
        resize.observe(anchor);
        window.addEventListener('resize', position);
        document.addEventListener('scroll', position, true);
        return () => {
            resize.disconnect();
            window.removeEventListener('resize', position);
            document.removeEventListener('scroll', position, true);
            if (node.hidePopover && node.matches(':popover-open'))
                node.hidePopover();
        };
    }, [anchor]);
    const parent = anchor.closest('dialog[open]') || document.body;
    return createPortal(
        <div
            ref={box}
            role="tooltip"
            id={id}
            popover="manual"
            className={'ew-tip-float' + (!id ? ' ew-short-tip' : '')}
            onMouseEnter={enter}
            onMouseLeave={leave}
        >
            {text}
        </div>,
        parent,
    );
}

export function HelpTip({
    label,
    ariaLabel,
    children,
}: {
    label: string;
    ariaLabel?: string;
    children: ReactNode;
}) {
    const trigger = useRef<HTMLButtonElement>(null);
    const id = useId();
    const [opened, show] = useState(false);
    const pinned = useRef(false);
    const timer = useRef<number>(0);
    function cancel() {
        window.clearTimeout(timer.current);
    }
    function open() {
        cancel();
        show(true);
    }
    function close() {
        cancel();
        pinned.current = false;
        show(false);
    }
    function leave() {
        cancel();
        if (!pinned.current) timer.current = window.setTimeout(close, 170);
    }
    useEffect(() => {
        if (!opened) return;
        const outside = (e: Event) => {
            const target = e.target as Node;
            if (
                !trigger.current?.contains(target) &&
                !document.getElementById(id)?.contains(target)
            )
                close();
        };
        const escape = (e: KeyboardEvent) => {
            if (e.key === 'Escape') {
                e.preventDefault();
                e.stopPropagation();
                close();
            }
        };
        document.addEventListener('pointerdown', outside, true);
        document.addEventListener('focusin', outside, true);
        document.addEventListener('keydown', escape, true);
        return () => {
            cancel();
            document.removeEventListener('pointerdown', outside, true);
            document.removeEventListener('focusin', outside, true);
            document.removeEventListener('keydown', escape, true);
        };
    }, [opened, id]);
    return (
        <>
            <button
                ref={trigger}
                type="button"
                className="ew-help-tip"
                aria-label={ariaLabel ?? 'Help with ' + label}
                aria-expanded={opened}
                aria-describedby={opened ? id : undefined}
                onMouseEnter={open}
                onMouseLeave={leave}
                onFocus={open}
                onBlur={close}
                onClick={(e) => {
                    e.preventDefault();
                    e.stopPropagation();
                    if (pinned.current) close();
                    else {
                        pinned.current = true;
                        open();
                    }
                }}
            >
                <CircleHelp size={16} strokeWidth={1.9} aria-hidden="true" />
            </button>
            {opened && trigger.current && (
                <FloatingTip
                    anchor={trigger.current}
                    text={children}
                    id={id}
                    enter={cancel}
                    leave={leave}
                />
            )}
        </>
    );
}

// Use the existing accessible names as hover and keyboard hints on icon-only actions.
export function WorkspaceTooltips() {
    const [tip, setTip] = useState<Anchor | null>(null);
    useEffect(() => {
        let pending = 0;
        let active: HTMLElement | undefined;
        function reset() {
            if (!active) return;
            window.clearTimeout(pending);
            active = undefined;
            setTip(null);
        }
        function locate(e: Event) {
            const node =
                e.target instanceof Element
                    ? e.target.closest<HTMLElement>(
                          'button[aria-label],a[aria-label],[data-tip]',
                      )
                    : null;
            if (active === node) return;
            reset();
            if (
                !node ||
                !node.closest(
                    '.ws-root,.ws-portal-root,.ew-menu,.ew-editor,dialog',
                ) ||
                node.matches('.ew-help-tip,[disabled]') ||
                node.title
            )
                return;
            const text = node.dataset.tip || node.getAttribute('aria-label');
            if (
                !text ||
                (!node.dataset.tip && node.innerText.trim()) ||
                !node.querySelector('svg')
            )
                return;
            active = node;
            pending = window.setTimeout(
                () => {
                    if (active === node && node.isConnected)
                        setTip({ anchor: node, text });
                },
                e.type === 'focusin' ? 120 : 420,
            );
        }
        function leaving(e: MouseEvent) {
            if (
                active &&
                (!(e.relatedTarget instanceof Node) ||
                    !active.contains(e.relatedTarget))
            )
                reset();
        }
        document.addEventListener('mouseover', locate, true);
        document.addEventListener('mouseout', leaving, true);
        document.addEventListener('focusin', locate, true);
        document.addEventListener('focusout', reset, true);
        document.addEventListener('pointerdown', reset, true);
        document.addEventListener('keydown', reset, true);
        document.addEventListener('scroll', reset, true);
        return () => {
            window.clearTimeout(pending);
            document.removeEventListener('mouseover', locate, true);
            document.removeEventListener('mouseout', leaving, true);
            document.removeEventListener('focusin', locate, true);
            document.removeEventListener('focusout', reset, true);
            document.removeEventListener('pointerdown', reset, true);
            document.removeEventListener('keydown', reset, true);
            document.removeEventListener('scroll', reset, true);
        };
    }, []);
    return tip && tip.anchor.isConnected ? <FloatingTip {...tip} /> : null;
}
