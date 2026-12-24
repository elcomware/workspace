/** <PersonAvatar id={membershipId} name={fallback} size={26}/> or pass person={{name,avatar,id}} for a contact. */
import { usePage } from '@inertiajs/react';
import { useState } from 'react';
export type Person = {
    id?: number | string;
    name: string;
    avatar?: string | null;
};
export type PersonProps = {
    id?: Person['id'];
    name?: string;
    avatar?: string | null;
    size?: number;
    person?: Person;
};
export function usePerson({ id, name, person, avatar }: PersonProps) {
    const people = usePage().props.people as Record<string, Person> | undefined;
    return (
        person ??
        people?.[String(id)] ?? { id, name: name || 'Unassigned', avatar }
    );
}
export function PersonAvatar(props: PersonProps) {
    const { name, id, avatar } = usePerson(props);
    const [failed, set] = useState('');
    const size = props.size ?? 26;
    const seed = Array.from(String(id || name)).reduce(
        (n, c) => (n * 31 + c.charCodeAt(0)) | 0,
        0,
    );
    return (
        <span
            className="v-avatar"
            title={name}
            role="img"
            aria-label={name}
            style={{
                width: size,
                height: size,
                background:
                    'color-mix(in srgb, var(--chart-' +
                    ((Math.abs(seed) % 2) + 1) +
                    ') ' +
                    (16 + (Math.abs(seed) % 20)) +
                    '%, var(--surface))',
            }}
        >
            {avatar && avatar !== failed ? (
                <img
                    alt=""
                    src={avatar}
                    loading="lazy"
                    onError={() => set(avatar)}
                />
            ) : (
                name
                    .trim()
                    .split(/\s+/)
                    .slice(0, 2)
                    .map((x) => x[0])
                    .join('')
                    .toUpperCase()
            )}
        </span>
    );
}
