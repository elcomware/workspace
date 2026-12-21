import { useT } from '@/lib/i18n';
import { router } from '@inertiajs/react';
import { X } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/v11/Button';
import type { Pack } from './types';

export function VerifyDialog({
    selected,
    base,
    onClose,
}: {
    selected: Pack;
    base: string;
    onClose: () => void;
}) {
    const { t } = useT();
    const [verifier, setVerifier] = useState(selected.verified_by ?? '');
    const [verifyError, setVerifyError] = useState<string | null>(null);
    const [verifying, setVerifying] = useState(false);

    function submitVerify(event: FormEvent) {
        event.preventDefault();
        const name = verifier.trim();
        if (!name) {
            setVerifyError(
                t('Enter the name of the accountant who checked these rules.'),
            );
            return;
        }
        setVerifying(true);
        router.post(
            `${base}/${selected.code}/verify`,
            { verified_by: name },
            {
                preserveScroll: true,
                onSuccess: () => {
                    onClose();
                    setVerifyError(null);
                },
                onError: (errors) =>
                    setVerifyError(
                        errors.verified_by ??
                            Object.values(errors)[0] ??
                            t('The check could not be saved.'),
                    ),
                onFinish: () => setVerifying(false),
            },
        );
    }

    return (
        <div className="jpk-modal-wrap">
            <button
                type="button"
                className="jpk-backdrop"
                aria-label={t('Close')}
                onClick={onClose}
            />
            <div
                className="jpk-dialog"
                role="dialog"
                aria-modal="true"
                aria-label={t('Mark country rules as checked')}
            >
                <header className="jpk-dialog-head">
                    <h2>{t('Mark as checked')}</h2>
                    <Button
                        variant="icon"
                        size="sm"
                        aria-label={t('Close')}
                        onClick={onClose}
                    >
                        <X size={15} />
                    </Button>
                </header>
                <form className="jpk-form" onSubmit={submitVerify}>
                    <p className="jpk-muted">
                        {t(
                            'Enter the name of the accountant who checked :pack. This is recorded in the audit history.',
                            { pack: selected.name },
                        )}
                    </p>
                    <label className="jpk-field">
                        {t("Accountant's name")}
                        <input
                            className="jpk-input"
                            required
                            maxLength={160}
                            autoFocus
                            value={verifier}
                            onChange={(e) => setVerifier(e.target.value)}
                        />
                    </label>
                    {verifyError && (
                        <p className="jpk-error" role="alert">
                            {verifyError}
                        </p>
                    )}
                    <footer className="jpk-dialog-foot">
                        <Button onClick={onClose}>{t('Cancel')}</Button>
                        <Button
                            type="submit"
                            variant="primary"
                            loading={verifying}
                        >
                            {t('Mark as checked')}
                        </Button>
                    </footer>
                </form>
            </div>
        </div>
    );
}
