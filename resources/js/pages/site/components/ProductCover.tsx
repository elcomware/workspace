import { useState } from 'react';
import { siteImageSet } from '@/lib/media-slots';
import { Glyph } from './Glyph';

export function ProductCover({
    image,
    icon,
    priority = false,
}: {
    image: string | null;
    icon: string;
    priority?: boolean;
}) {
    const picture = image ? siteImageSet(image, 640) : null;
    const [failed, setFailed] = useState('');
    return (
        <div className="pc-cover">
            {picture?.src && failed !== picture.src ? (
                <img
                    src={picture.src}
                    srcSet={picture.srcSet}
                    sizes={
                        priority
                            ? '(max-width: 800px) 100vw, 50vw'
                            : '(max-width: 600px) 100vw, (max-width: 1000px) 48vw, 30vw'
                    }
                    width={640}
                    height={432}
                    alt=""
                    loading={priority ? 'eager' : 'lazy'}
                    fetchPriority={priority ? 'high' : 'auto'}
                    onError={() => setFailed(picture.src ?? '')}
                />
            ) : (
                <Glyph name={icon} size={54} />
            )}
        </div>
    );
}
