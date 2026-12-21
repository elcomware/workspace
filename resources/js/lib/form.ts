/** A text field from a submitted form (files and missing fields read as empty). */
export function field(data: FormData, key: string): string {
    const value = data.get(key);

    return typeof value === 'string' ? value : '';
}
