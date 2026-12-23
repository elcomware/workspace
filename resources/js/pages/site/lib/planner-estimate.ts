// Indicate only positive, exact whole FCFA amounts. Missing is not free.
export function startingPrice(value: unknown): number | null {
    return typeof value === 'number' && Number.isSafeInteger(value) && value > 0
        ? value
        : null;
}

export function plannerEstimate(values: readonly unknown[]): number | null {
    if (values.length === 0) return null;
    let total = 0;
    for (const value of values) {
        const price = startingPrice(value);
        if (price === null || !Number.isSafeInteger(total + price)) return null;
        total += price;
    }
    return total;
}
