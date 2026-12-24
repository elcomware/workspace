import { useT } from '@/lib/i18n';
import { Panel as SharedPanel } from '@/components/design-system/Panel';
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
    const { t } = useT();
    return (
        <SharedPanel className="db-box cp-details">
            <h2>
                {t(
                    current
                        ? 'Item unavailable'
                        : filtered
                          ? 'Nothing outstanding'
                          : fileView
                            ? 'No shared files yet'
                            : 'No support requests yet',
                )}
            </h2>
            {current || filtered ? (
                <Link className="cp-text" href={path}>
                    {t('Show all')}
                </Link>
            ) : (
                <p>
                    {t(
                        fileView
                            ? 'Your team will share files here when they are ready.'
                            : 'Create a request to get help from the project team.',
                    )}
                </p>
            )}
        </SharedPanel>
    );
}
