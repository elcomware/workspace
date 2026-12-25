import { GraduationCap } from 'lucide-react';
import { useState } from 'react';
import '@styles/design-system/learning-artwork.css';

export function LearningArtwork({
    url,
    className = '',
}: {
    url?: string | null;
    className?: string;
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
                <GraduationCap size={28} />
            )}
        </span>
    );
}
