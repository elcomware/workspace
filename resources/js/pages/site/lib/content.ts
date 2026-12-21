import { usePage } from '@inertiajs/react';
import data from '../content/entries.json';
import type { PublicEntry } from './model';

// The bundled copy also supplies artwork and a preview before a site is configured.
export const entries = data as unknown as PublicEntry[];

export function useEntries() {
    const live = usePage<{ entries: PublicEntry[] }>().props.entries;
    return live?.length ? live : entries;
}
