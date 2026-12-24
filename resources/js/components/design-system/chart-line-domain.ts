/** A line chart shows variation, not magnitude against a zero baseline.
 * Include all actual/reference samples, use a small set of readable ticks,
 * and retain real negative and zero values. Area/bar defaults are independent.
 */
export function lineDomain(samples: readonly number[]) {
    const finite = samples.filter(Number.isFinite);
    if (finite.length === 0) return { min: -1, max: 1, ticks: [-1, 0, 1] };
    let low = Math.min(...finite);
    let high = Math.max(...finite);
    if (low === high) {
        const pad = Math.max(1e-6, Math.abs(low) * 0.1, low === 0 ? 1 : 0);
        low -= pad;
        high += pad;
    }
    const rawStep = (high - low) / 5;
    const magnitude = 10 ** Math.floor(Math.log10(rawStep));
    const step =
        ([1, 2, 2.5, 5, 10].find((n) => n * magnitude >= rawStep) ?? 10) *
        magnitude;
    const start = Math.floor(low / step);
    const end = Math.ceil(high / step);
    const ticks = Array.from({ length: end - start + 1 }, (_, i) =>
        Number(((start + i) * step).toPrecision(12)),
    );
    return {
        min: Math.min(low, ticks[0]),
        max: Math.max(high, ticks[ticks.length - 1]),
        ticks,
    };
}
