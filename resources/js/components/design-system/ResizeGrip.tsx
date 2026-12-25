import { Ellipsis, EllipsisVertical } from 'lucide-react';
import '@styles/design-system/resize-grip.css';

/** Visible grip only. The owning separator retains its full hit area and controls. */
export function ResizeGrip({
    orientation = 'vertical',
}: {
    orientation?: 'vertical' | 'horizontal';
}) {
    const Icon = orientation === 'vertical' ? EllipsisVertical : Ellipsis;
    return (
        <span
            className="ew-resize-grip"
            data-orientation={orientation}
            aria-hidden="true"
        >
            <Icon size={13} strokeWidth={2.5} />
        </span>
    );
}
