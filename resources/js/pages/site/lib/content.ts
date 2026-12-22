import { usePage } from '@inertiajs/react';
import data from '../content/entries.json';
import type { PublicEntry } from './model';

// Bundled editorial copy is available only to explicit authored fallbacks.
export const entries = data as unknown as PublicEntry[];

const empty: PublicEntry[] = [];

export function useEntries() {
    const live = usePage<{ entries?: PublicEntry[] }>().props.entries;
    // An empty published catalogue is authoritative, not a demo preview.
    return live ?? empty;
}
