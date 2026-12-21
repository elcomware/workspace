import { Head } from '@inertiajs/react';
import { MediaWorkspace } from '../../Components/media/MediaWorkspace';
import type { MediaTablePayload } from '../../Components/media/documents';

type Props = {
    libraries: { id: number; title: string }[];
    mediaTable?: MediaTablePayload;
};

export default function MediaIndex({ mediaTable }: Props) {
    return (
        <>
            <Head title="Media library" />
            <MediaWorkspace baseUrl="/media" mediaTable={mediaTable} />
        </>
    );
}
