// Astro's class:list for ported templates: strings, arrays and { name: condition } maps.
type ClassValue =
    | string
    | false
    | null
    | undefined
    | ClassValue[]
    | Record<string, unknown>;

export function cx(...values: ClassValue[]): string {
    const out: string[] = [];

    for (const value of values) {
        if (!value) {
            continue;
        }

        if (typeof value === 'string') {
            out.push(value);
        } else if (Array.isArray(value)) {
            out.push(cx(...value));
        } else {
            for (const [name, on] of Object.entries(value)) {
                if (on) {
                    out.push(name);
                }
            }
        }
    }

    return out.filter(Boolean).join(' ');
}
