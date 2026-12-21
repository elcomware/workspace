import { Head } from '@inertiajs/react';
import { MediaWorkspace } from '../../Components/media/MediaWorkspace';
import type { MediaTablePayload } from '../../Components/media/documents';

type Props = {
    library: { id: number; title: string };
    parent: { id: number; name: string; parent_id: number | null } | null;
    mediaTable?: MediaTablePayload;
};

export default function MediaShow({ library, parent, mediaTable }: Props) {
    return (
        <>
            <Head title={parent?.name ?? library.title} />
            <MediaWorkspace
                initialLibraryId={library.id}
                initialFolderId={parent?.id ?? null}
                baseUrl={`/media/${library.id}${parent ? `/${parent.id}` : ''}`}
                mediaTable={mediaTable}
            />
        </>
    );
}
