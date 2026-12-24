import { X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/design-system/Button';
import { useSend } from './books';
import type { ChartAccount } from './types';

type Props = {
    parent: ChartAccount;
    base: string;
    entityId: number;
    close: () => void;
};

export function AccountDialog({ parent, base, entityId, close }: Props) {
    const ref = useRef<HTMLDialogElement>(null);
    const { send, busy, error } = useSend(base, entityId);
    const [code, setCode] = useState(parent.code);
    const [name, setName] = useState('');

    useEffect(() => {
        const modal = ref.current!;
        modal.showModal();

        return () => modal.close();
    }, []);

    return (
        <dialog
            ref={ref}
            aria-label="Add a sub-account"
            onCancel={(e) => {
                e.preventDefault();
                if (!busy) close();
            }}
        >
            <form
                className="fw-form"
                onSubmit={(e) => {
                    e.preventDefault();
                    send(
                        'post',
                        '/accounts',
                        { parent_id: parent.id, code, name },
                        close,
                    );
                }}
            >
                <header>
                    <h2>Add a sub-account</h2>
                    <button type="button" aria-label="Close" onClick={close}>
                        <X size={20} />
                    </button>
                </header>
                <p>
                    Under{' '}
                    <strong>
                        {parent.code} · {parent.name}
                    </strong>
                    . The number must start with {parent.code} and be longer,
                    for example {parent.code}1.
                </p>
                <label className="fw-field">
                    <span>Number</span>
                    <input
                        value={code}
                        onChange={(e) => setCode(e.target.value)}
                        maxLength={32}
                        required
                    />
                </label>
                <label className="fw-field">
                    <span>Name</span>
                    <input
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                        maxLength={160}
                        required
                        placeholder="For example, T-Money wallet"
                    />
                </label>
                {error && (
                    <p className="fw-error" role="alert">
                        {error}
                    </p>
                )}
                <footer>
                    <Button onClick={close} disabled={busy}>
                        Cancel
                    </Button>
                    <Button
                        variant="primary"
                        type="submit"
                        loading={busy}
                        disabled={
                            code.length <= parent.code.length ||
                            name.trim() === ''
                        }
                    >
                        Add account
                    </Button>
                </footer>
            </form>
        </dialog>
    );
}
