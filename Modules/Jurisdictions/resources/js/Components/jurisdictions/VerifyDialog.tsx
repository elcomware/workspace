import { Button } from '@/components/design-system/Button';
import { useT } from '@/lib/i18n';
import { useForm } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useEffect, useRef, type FormEvent } from 'react';
import type { Pack, ReviewEntity } from './types';

export function VerifyDialog({
    selected,
    entity,
    base,
    onClose,
}: {
    selected: Pack;
    entity: ReviewEntity;
    base: string;
    onClose: () => void;
}) {
    const { t } = useT();
    const dialog = useRef<HTMLDialogElement>(null);
    const form = useForm({
        legal_entity_id: entity.id,
        source_reference: '',
        effective_from: '',
        effective_to: '',
    });
    const error = Object.values(form.errors)[0];

    useEffect(() => {
        const element = dialog.current;
        element?.showModal();
        return () => element?.close();
    }, []);

    function submitReview(event: FormEvent) {
        event.preventDefault();
        if (form.processing) return;
        form.post(`${base}/${encodeURIComponent(selected.code)}/verify`, {
            preserveScroll: true,
            onSuccess: onClose,
        });
    }

    return (
        <dialog
            ref={dialog}
            className="jpk-dialog"
            aria-labelledby="jpk-review-title"
            onCancel={(event) => {
                event.preventDefault();
                if (!form.processing) onClose();
            }}
        >
            <header className="jpk-dialog-head">
                <h2 id="jpk-review-title">{t('Record a review')}</h2>
                <Button
                    variant="icon"
                    size="sm"
                    aria-label={t('Close')}
                    disabled={form.processing}
                    onClick={onClose}
                >
                    <X size={15} />
                </Button>
            </header>
            <form className="jpk-form" onSubmit={submitReview}>
                <p className="jpk-muted">
                    {entity.name} · {selected.name}
                </p>
                <p className="jpk-muted">
                    {t('This review is recorded under your account.')}
                </p>
                <label className="jpk-field">
                    {t('Source citation')}
                    <input
                        className="jpk-input"
                        required
                        maxLength={320}
                        autoFocus
                        aria-describedby="jpk-source-hint"
                        aria-invalid={Boolean(form.errors.source_reference)}
                        value={form.data.source_reference}
                        onChange={(event) =>
                            form.setData('source_reference', event.target.value)
                        }
                    />
                    <small id="jpk-source-hint">
                        {t(
                            'Use a short citation or an HTTPS link without tracking details.',
                        )}
                    </small>
                </label>
                <div className="jpk-review-dates">
                    <label className="jpk-field">
                        {t('Effective from')}
                        <input
                            className="jpk-input"
                            required
                            type="date"
                            min="0001-01-01"
                            aria-invalid={Boolean(form.errors.effective_from)}
                            value={form.data.effective_from}
                            onChange={(event) =>
                                form.setData(
                                    'effective_from',
                                    event.target.value,
                                )
                            }
                        />
                    </label>
                    <label className="jpk-field">
                        {t('Effective to (optional)')}
                        <input
                            className="jpk-input"
                            type="date"
                            min={form.data.effective_from || '0001-01-01'}
                            aria-invalid={Boolean(form.errors.effective_to)}
                            value={form.data.effective_to}
                            onChange={(event) =>
                                form.setData('effective_to', event.target.value)
                            }
                        />
                    </label>
                </div>
                {error && (
                    <p className="jpk-error" role="alert">
                        {error}
                    </p>
                )}
                <footer className="jpk-dialog-foot">
                    <Button disabled={form.processing} onClick={onClose}>
                        {t('Cancel')}
                    </Button>
                    <Button
                        type="submit"
                        variant="primary"
                        loading={form.processing}
                    >
                        {t('Record a review')}
                    </Button>
                </footer>
            </form>
        </dialog>
    );
}
