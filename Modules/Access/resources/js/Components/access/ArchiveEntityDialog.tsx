import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { Archive, X } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { NativeModalFrame } from '@/components/design-system/NativeModalFrame';
import type { Entity } from './types';

export function ArchiveEntityDialog({
    target,
    base,
    onClose,
}: {
    target: Entity;
    base: string;
    onClose: () => void;
}) {
    const { t } = useT();
    const [archiveError, setArchiveError] = useState<string | null>(null);
    const [archiving, setArchiving] = useState(false);

    function archiveEntity() {
        setArchiving(true);
        router.post(
            `${base}/entities/${target.id}/archive`,
            {},
            {
                preserveScroll: true,
                onSuccess: () => {
                    onClose();
                    setArchiveError(null);
                },
                onError: (errors) =>
                    setArchiveError(
                        errors.entity ??
                            Object.values(errors)[0] ??
                            t('The entity could not be archived.'),
                    ),
                onFinish: () => setArchiving(false),
            },
        );
    }

    return (
        <NativeModalFrame
            className="le-dialog"
            aria-label={t('Archive :name?', { name: target.name })}
            onRequestClose={() => {
                if (!archiving) onClose();
            }}
        >
            <header className="le-dialog-head">
                <h2 className="ew-modal-title">
                    <Archive size={18} aria-hidden />
                    {t('Archive :name?', { name: target.name })}
                </h2>
                <Button
                    variant="icon"
                    size="sm"
                    aria-label={t('Close')}
                    onClick={onClose}
                >
                    <X size={15} />
                </Button>
            </header>
            <p className="le-sentence">
                {t(
                    'This entity will be hidden from the working list. Its details and history are kept. The primary legal entity cannot be archived.',
                )}
            </p>
            {archiveError && (
                <p className="le-error" role="alert">
                    {archiveError}
                </p>
            )}
            <footer className="le-dialog-foot">
                <Button
                    data-dialog-initial-focus
                    disabled={archiving}
                    onClick={onClose}
                >
                    {t('Keep entity')}
                </Button>
                <Button
                    variant="danger"
                    loading={archiving}
                    onClick={archiveEntity}
                >
                    {t('Archive entity')}
                </Button>
            </footer>
        </NativeModalFrame>
    );
}
