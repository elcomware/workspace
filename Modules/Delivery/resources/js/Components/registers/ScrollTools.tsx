import { useEffect, useState, type RefObject } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';

export function ScrollTools({
    target,
    find,
    label = 'columns',
}: {
    target: RefObject<HTMLElement | null>;
    find?: string;
    label?: string;
}) {
    const [visible, set] = useState({ left: false, right: false });
    const element = () =>
        find
            ? target.current?.querySelector<HTMLElement>(find)
            : target.current;
    useEffect(() => {
        const el = element();
        if (!el) return;
        const check = () =>
            set({
                left: el.scrollLeft > 1,
                right: el.scrollWidth - el.clientWidth - el.scrollLeft > 1,
            });
        const observer = new ResizeObserver(check);
        observer.observe(el);
        if (el.firstElementChild) observer.observe(el.firstElementChild);
        el.addEventListener('scroll', check);
        return () => {
            el.removeEventListener('scroll', check);
            observer.disconnect();
        };
    }, [target, find]);
    if (!visible.left && !visible.right) return null;
    function scroll(dir: number) {
        const el = element();
        if (el)
            el.scrollBy({
                left: dir * el.clientWidth * 0.65,
                behavior: 'smooth',
            });
    }
    return (
        <span className="rg-arrows" role="group" aria-label={'Scroll ' + label}>
            <button
                disabled={!visible.left}
                aria-label={'Previous ' + label}
                onClick={() => scroll(-1)}
            >
                <ChevronLeft size={15} />
            </button>
            <button
                disabled={!visible.right}
                aria-label={'Next ' + label}
                onClick={() => scroll(1)}
            >
                <ChevronRight size={15} />
            </button>
        </span>
    );
}
