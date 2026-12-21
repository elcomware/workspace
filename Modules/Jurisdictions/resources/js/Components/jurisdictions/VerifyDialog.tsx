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
    const [verifier, setVerifier] = useState(selected.verified_by ?? '');
    const [verifyError, setVerifyError] = useState<string | null>(null);
    const [verifying, setVerifying] = useState(false);

    function submitVerify(event: FormEvent) {
        event.preventDefault();
        const name = verifier.trim();
        if (!name) {
            setVerifyError(
                'Enter the name of the accountant who checked these rules.',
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
                            'The check could not be saved.',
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
                aria-label="Close"
                onClick={onClose}
            />
            <div
                className="jpk-dialog"
                role="dialog"
                aria-modal="true"
                aria-label="Mark country rules as checked"
            >
                <header className="jpk-dialog-head">
                    <h2>Mark as checked</h2>
                    <Button
                        variant="icon"
                        size="sm"
                        aria-label="Close"
                        onClick={onClose}
                    >
                        <X size={15} />
                    </Button>
                </header>
                <form className="jpk-form" onSubmit={submitVerify}>
                    <p className="jpk-muted">
                        Enter the name of the accountant who checked{' '}
                        {selected.name}. This is recorded in the audit history.
                    </p>
                    <label className="jpk-field">
                        Accountant&apos;s name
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
                        <Button onClick={onClose}>Cancel</Button>
                        <Button
                            type="submit"
                            variant="primary"
                            loading={verifying}
                        >
                            Mark as checked
                        </Button>
                    </footer>
                </form>
            </div>
        </div>
    );
}
