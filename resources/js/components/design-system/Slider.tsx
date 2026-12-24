import {
    useId,
    useRef,
    useState,
    type KeyboardEvent,
    type PointerEvent,
} from 'react';
import '@styles/design-system/builders-kit.css';

export type SliderProps = {
    /** Visible name; also the accessible name unless `hideLabel` is set. */
    label: string;
    value: number;
    min: number;
    max: number;
    step?: number;
    /** PageUp / PageDown step. Defaults to ten steps. */
    largeStep?: number;
    onChange: (value: number) => void;
    /** Text for the readout and `aria-valuetext`, e.g. (v) => v + '%'. */
    format?: (value: number) => string;
    /** Tick positions drawn under the track and snapped to by Home/End-less dragging. */
    marks?: number[];
    /** Compact one-line variant for toolbars: track and readout only. */
    inline?: boolean;
    hideLabel?: boolean;
    showValue?: boolean;
    disabled?: boolean;
    className?: string;
};

const clamp = (n: number, lo: number, hi: number) =>
    Math.min(hi, Math.max(lo, n));

/**
 * The one slider for the whole workspace: a recessed channel with a raised
 * thumb, a value readout and full keyboard steps (arrows, PageUp/PageDown,
 * Home/End). It replaces raw range inputs.
 */
export function Slider({
    label,
    value,
    min,
    max,
    step = 1,
    largeStep,
    onChange,
    format = (v) => String(v),
    marks,
    inline,
    hideLabel,
    showValue = true,
    disabled,
    className = '',
}: SliderProps) {
    const id = useId();
    const track = useRef<HTMLDivElement>(null);
    const [dragging, setDragging] = useState(false);
    const big = largeStep ?? step * 10;
    const safe = clamp(value, min, max);
    const percent = max === min ? 0 : ((safe - min) / (max - min)) * 100;

    function commit(next: number) {
        const snapped = Math.round((next - min) / step) * step + min;
        const decimals = (String(step).split('.')[1] ?? '').length;
        const result = clamp(Number(snapped.toFixed(decimals)), min, max);
        if (result !== safe) onChange(result);
    }
    function fromPointer(e: PointerEvent<HTMLDivElement>) {
        const box = track.current!.getBoundingClientRect();
        const rtl = getComputedStyle(track.current!).direction === 'rtl';
        const ratio = clamp(
            (e.clientX - box.left) / Math.max(box.width, 1),
            0,
            1,
        );
        commit(min + (rtl ? 1 - ratio : ratio) * (max - min));
    }
    function keys(e: KeyboardEvent<HTMLDivElement>) {
        const rtl = getComputedStyle(e.currentTarget).direction === 'rtl';
        let next: number;
        if (e.key === 'ArrowRight') next = safe + (rtl ? -step : step);
        else if (e.key === 'ArrowLeft') next = safe + (rtl ? step : -step);
        else if (e.key === 'ArrowUp') next = safe + step;
        else if (e.key === 'ArrowDown') next = safe - step;
        else if (e.key === 'PageUp') next = safe + big;
        else if (e.key === 'PageDown') next = safe - big;
        else if (e.key === 'Home') next = min;
        else if (e.key === 'End') next = max;
        else return;
        e.preventDefault();
        commit(next);
    }
    const text = format(safe);

    return (
        <div
            className={
                'kit-slider' +
                (inline ? ' kit-slider--inline' : '') +
                (disabled ? ' is-disabled' : '') +
                (dragging ? ' is-dragging' : '') +
                (className ? ' ' + className : '')
            }
        >
            {!inline && !hideLabel && (
                <span className="kit-slider-label" id={id + '-label'}>
                    {label}
                </span>
            )}
            <div
                ref={track}
                className="kit-slider-track"
                style={{ '--kit-fill': percent + '%' } as React.CSSProperties}
                onPointerDown={(e) => {
                    if (disabled || !e.isPrimary || e.button !== 0) return;
                    e.preventDefault();
                    e.currentTarget.setPointerCapture(e.pointerId);
                    setDragging(true);
                    fromPointer(e);
                    e.currentTarget
                        .querySelector<HTMLElement>('[role=slider]')
                        ?.focus({ preventScroll: true });
                }}
                onPointerMove={(e) => dragging && fromPointer(e)}
                onPointerUp={() => setDragging(false)}
                onPointerCancel={() => setDragging(false)}
            >
                <span className="kit-slider-rail" aria-hidden="true">
                    <span className="kit-slider-fill" />
                </span>
                {marks?.map((m) => (
                    <i
                        key={m}
                        className="kit-slider-mark"
                        aria-hidden="true"
                        style={{
                            insetInlineStart:
                                ((m - min) / (max - min)) * 100 + '%',
                        }}
                    />
                ))}
                <div
                    role="slider"
                    tabIndex={disabled ? -1 : 0}
                    className="kit-slider-thumb"
                    style={{ insetInlineStart: percent + '%' }}
                    aria-label={hideLabel || inline ? label : undefined}
                    aria-labelledby={
                        hideLabel || inline ? undefined : id + '-label'
                    }
                    aria-valuemin={min}
                    aria-valuemax={max}
                    aria-valuenow={safe}
                    aria-valuetext={text}
                    aria-disabled={disabled || undefined}
                    onKeyDown={disabled ? undefined : keys}
                />
            </div>
            {showValue && (
                <output className="kit-slider-value" aria-hidden="true">
                    {text}
                </output>
            )}
        </div>
    );
}
