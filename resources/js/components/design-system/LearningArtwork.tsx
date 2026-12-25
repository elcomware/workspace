import { GraduationCap, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import '@styles/design-system/learning-artwork.css';

export function LearningArtwork({
    url,
    className = '',
    icon: Icon = GraduationCap,
}: {
    url?: string | null;
    className?: string;
    icon?: LucideIcon;
}) {
    const [failed, setFailed] = useState<string | null>(null);
    return (
        <span className={'learning-artwork ' + className} aria-hidden="true">
            {url && failed !== url ? (
                <img
                    src={url}
                    alt=""
                    loading="lazy"
                    decoding="async"
                    onError={() => setFailed(url)}
                />
            ) : (
                <Icon size={28} />
            )}
        </span>
    );
}
