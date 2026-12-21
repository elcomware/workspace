import type { SVGAttributes } from 'react';
import { brandMark, useMediaSlots } from '@/lib/media-slots';
export default function AppLogoIcon({ className }: SVGAttributes<SVGElement>) {
    useMediaSlots();

    return (
        <svg className={className} viewBox="0 0 80 48" aria-hidden="true">
            <image href={brandMark()} width="80" height="48" />
        </svg>
    );
}
