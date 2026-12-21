import { Panel as SharedPanel } from '@/components/v11/Panel';
import { Link } from '@inertiajs/react';
export function RecordEmpty({
    current,
    filtered,
    fileView,
    path,
}: {
    current: string | null;
    filtered: boolean;
    fileView: boolean;
    path: string;
}) {
    return (
        <SharedPanel className="db-box cp-details">
            <h2>
                {current
                    ? 'Item unavailable'
                    : filtered
                      ? 'Nothing outstanding'
                      : fileView
                        ? 'No shared files yet'
                        : 'No support requests yet'}
            </h2>
            {current || filtered ? (
                <Link className="cp-text" href={path}>
                    Show all
                </Link>
            ) : (
                <p>
                    {fileView
                        ? 'Your team will share files here when they are ready.'
                        : 'Create a request to get help from the project team.'}
                </p>
            )}
        </SharedPanel>
    );
}
