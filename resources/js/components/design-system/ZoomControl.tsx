import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Combobox } from './Controls';
import { Maximize, MoveHorizontal, ZoomIn, ZoomOut } from 'lucide-react';
import { Slider } from './Slider';
import '@styles/design-system/builders-kit.css';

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
    const { t } = useT();
    const formatter = useFormat();
    const formatPercent = (value: number) => formatter.percent(value / 100);
    const shown = Math.round(percent);
    const fitWidthLabel = t('Fit width');
    const fitPageLabel = t('Fit page');
    const zoomLabel = t('Zoom');
    const zoomLevelLabel = t('Zoom level');
    return (
        <div className="kit-zoom" role="group" aria-label={zoomLabel}>
            <div className="kit-seg" role="group" aria-label={t('Fit')}>
                <button
                    type="button"
                    aria-label={fitWidthLabel}
                    aria-pressed={mode === 'width'}
                    onClick={() => onMode('width')}
                >
                    <MoveHorizontal size={15} aria-hidden="true" />
                    <span>{fitWidthLabel}</span>
                </button>
                <button
                    type="button"
                    aria-label={fitPageLabel}
                    aria-pressed={mode === 'page'}
                    onClick={() => onMode('page')}
                >
                    <Maximize size={15} aria-hidden="true" />
                    <span>{fitPageLabel}</span>
                </button>
            </div>
            <div className="kit-zoom-steps">
                <button
                    type="button"
                    className="kit-icon-btn"
                    aria-label={t('Zoom out')}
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
                    label={zoomLabel}
                    min={min}
                    max={max}
                    step={step / 2}
                    largeStep={25}
                    value={shown}
                    marks={[100]}
                    format={formatPercent}
                    showValue={false}
                    onChange={onPercent}
                />
                <button
                    type="button"
                    className="kit-icon-btn"
                    aria-label={t('Zoom in')}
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
                    label={zoomLevelLabel}
                    value={mode === 'custom' ? shown : mode}
                    options={[
                        {
                            label: fitWidthLabel + ' · ' + formatPercent(shown),
                            value: 'width',
                        },
                        {
                            label: fitPageLabel + ' · ' + formatPercent(shown),
                            value: 'page',
                        },
                        ...[...new Set([...presets, shown])].map((v) => ({
                            label: formatPercent(v),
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
                    aria-label={zoomLevelLabel}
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
                    <option value="width">
                        {fitWidthLabel} · {formatPercent(shown)}
                    </option>
                    <option value="page">
                        {fitPageLabel} · {formatPercent(shown)}
                    </option>
                    {mode === 'custom' && !presets.includes(shown) && (
                        <option value="custom" disabled>
                            {formatPercent(shown)}
                        </option>
                    )}
                    {presets.map((p) => (
                        <option key={p} value={p}>
                            {formatPercent(p)}
                        </option>
                    ))}
                </select>
            )}
        </div>
    );
}
