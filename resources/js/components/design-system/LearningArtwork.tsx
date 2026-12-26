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
    const [loaded, setLoaded] = useState<string | null>(null);
    const ready = url != null && loaded === url && failed !== url;
    return (
        <span className={'learning-artwork ' + className} aria-hidden="true">
            {!ready && <Icon size={28} />}
            {url && failed !== url && (
                <img
                    src={url}
                    alt=""
                    loading="lazy"
                    decoding="async"
                    data-ready={ready}
                    ref={(node) => {
                        if (node?.complete && node.naturalWidth > 0)
                            setLoaded(url);
                    }}
                    onLoad={() => setLoaded(url)}
                    onError={() => setFailed(url)}
                />
            )}
        </span>
    );
}
