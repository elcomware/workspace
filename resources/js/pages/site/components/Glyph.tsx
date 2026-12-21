import { icons } from '../lib/icons';
export function Glyph({
    name,
    size = 22,
    className,
}: {
    name?: string;
    size?: number;
    className?: string;
}) {
    return (
        <svg
            aria-hidden="true"
            className={className}
            width={size}
            height={size}
            viewBox="0 0 24 24"
            fill="none"
            stroke="currentColor"
            strokeWidth={1.65}
            strokeLinecap="round"
            strokeLinejoin="round"
        >
            <path d={icons[name || ''] ?? icons.layers} />
        </svg>
    );
}
