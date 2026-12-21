import { Combobox } from './Controls';
import { Maximize, MoveHorizontal, ZoomIn, ZoomOut } from 'lucide-react';
import { Slider } from './Slider';
import '../../../css/v11/builders-kit.css';

export type ZoomMode = 'width' | 'page' | 'custom';

/**
 * Zoom toolbar for any canvas: Fit width / Fit page, a slider with step
 * buttons, and a preset menu. `percent` is the effective scale so the readout
 * is correct while a fit mode is active.
 */
export function ZoomControl({
    modern = false,
    mode,
    percent,
    onMode,
    onPercent,
    min = 50,
    max = 200,
    step = 10,
    presets = [50, 75, 100, 125, 150, 200],
}: {
    modern?: boolean;
    mode: ZoomMode;
    percent: number;
    /** Choose a fit mode. */
    onMode: (mode: 'width' | 'page') => void;
    onPercent: (percent: number) => void;
    min?: number;
    max?: number;
    step?: number;
    presets?: number[];
}) {
    const shown = Math.round(percent);
    return (
        <div className="kit-zoom" role="group" aria-label="Zoom">
            <div className="kit-seg" role="group" aria-label="Fit">
                <button
                    type="button"
                    aria-label="Fit width"
                    aria-pressed={mode === 'width'}
                    onClick={() => onMode('width')}
                >
                    <MoveHorizontal size={15} aria-hidden="true" />
                    <span>Fit width</span>
                </button>
                <button
                    type="button"
                    aria-label="Fit page"
                    aria-pressed={mode === 'page'}
                    onClick={() => onMode('page')}
                >
                    <Maximize size={15} aria-hidden="true" />
                    <span>Fit page</span>
                </button>
            </div>
            <div className="kit-zoom-steps">
                <button
                    type="button"
                    className="kit-icon-btn"
                    aria-label="Zoom out"
                    disabled={shown <= min}
                    onClick={() =>
                        onPercent(
                            Math.max(min, (Math.ceil(shown / step) - 1) * step),
                        )
                    }
                >
                    <ZoomOut size={16} />
                </button>
                <Slider
                    inline
                    label="Zoom"
                    min={min}
                    max={max}
                    step={step / 2}
                    largeStep={25}
                    value={shown}
                    marks={[100]}
                    format={(v) => v + '%'}
                    showValue={false}
                    onChange={onPercent}
                />
                <button
                    type="button"
                    className="kit-icon-btn"
                    aria-label="Zoom in"
                    disabled={shown >= max}
                    onClick={() =>
                        onPercent(
                            Math.min(
                                max,
                                (Math.floor(shown / step) + 1) * step,
                            ),
                        )
                    }
                >
                    <ZoomIn size={16} />
                </button>
            </div>
            {modern ? (
                <Combobox
                    label="Zoom level"
                    value={mode === 'custom' ? shown : mode}
                    options={[
                        { label: 'Fit width · ' + shown + '%', value: 'width' },
                        { label: 'Fit page · ' + shown + '%', value: 'page' },
                        ...[...new Set([...presets, shown])].map((v) => ({
                            label: v + '%',
                            value: v,
                        })),
                    ]}
                    onChange={(v) =>
                        v === 'width' || v === 'page'
                            ? onMode(v)
                            : onPercent(Number(v))
                    }
                />
            ) : (
                <select
                    className="kit-select kit-zoom-level"
                    aria-label="Zoom level"
                    value={
                        mode === 'custom' && presets.includes(shown)
                            ? String(shown)
                            : mode === 'custom'
                              ? 'custom'
                              : mode
                    }
                    onChange={(e) => {
                        const v = e.target.value;
                        if (v === 'width' || v === 'page') onMode(v);
                        else if (v !== 'custom') onPercent(Number(v));
                    }}
                >
                    <option value="width">Fit width · {shown}%</option>
                    <option value="page">Fit page · {shown}%</option>
                    {mode === 'custom' && !presets.includes(shown) && (
                        <option value="custom" disabled>
                            {shown}%
                        </option>
                    )}
                    {presets.map((p) => (
                        <option key={p} value={p}>
                            {p}%
                        </option>
                    ))}
                </select>
            )}
        </div>
    );
}
