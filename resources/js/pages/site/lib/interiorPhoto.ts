import { siteImageSet } from '@/lib/media-slots';

export function interiorPhoto(id: string, name: string, cover?: string | null) {
    if (cover) return { src: cover, srcSet: undefined };

    const preferred = siteImageSet(name, 1024);
    if (preferred.src) return preferred;

    // Original editorial diagrams, not images of a client or a claimed project.
    const guides = ['brand-guide', 'handoffs', 'shared-desk'];
    return {
        src: guides.includes(id) ? '/editorial/' + id + '.svg' : undefined,
        srcSet: undefined,
    };
}
