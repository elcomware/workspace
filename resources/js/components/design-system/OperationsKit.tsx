import { Button } from '@/components/design-system/Button';
// Verbatim port of the shared building blocks at the top of the prototype's
// Operations.tsx (Metrics, Strip, Tag, Panel, Action, Editor) plus its money
// and date formatters. Render them inside a `.op` wrapper, as the prototype does.
import { router } from '@inertiajs/react';
import { X, type LucideIcon } from 'lucide-react';
import {
    useEffect,
    useRef,
    useState,
    type FormEvent,
    type ReactNode,
} from 'react';
import { HelpTip } from './HelpTip';
import { useT } from '@/lib/i18n';

export const money = (n: number) =>
    new Intl.NumberFormat(
        typeof document === 'undefined'
            ? 'fr-FR'
            : document.documentElement.dataset.region || 'fr-FR',
    ).format(Math.round(n)) + ' FCFA';

export const today = () => new Date().toISOString().slice(0, 10);

export const sum = (rows: number[]) => rows.reduce((total, n) => total + n, 0);

export const date = (iso: string | null | undefined) =>
    iso
        ? new Date(iso.slice(0, 10) + 'T12:00:00Z').toLocaleDateString(
              typeof document === 'undefined'
                  ? 'en-GB'
                  : document.documentElement.dataset.region || 'en-GB',
              {
                  day: 'numeric',
                  month: 'short',
                  year: 'numeric',
                  timeZone: 'UTC',
              },
          )
        : 'Unscheduled';

export const field = (d: FormData, key: string) => {
    const raw = d.get(key);

    return typeof raw === 'string' ? raw.trim() : '';
};

export function Metrics({
    items,
}: {
    items: [string, number | string, LucideIcon][];
}) {
    return (
        <div className="op-metrics">
            {items.map(([label, n, Icon]) => (
                <div key={label}>
                    <Icon size={19} />
                    <span>{label}</span>
                    <strong>{n}</strong>
                </div>
            ))}
        </div>
    );
}

export function Strip({
    children,
    caption,
    title,
}: {
    children: ReactNode;
    caption: string;
    title: string;
}) {
    return (
        <div className="op-strip">
            <p>
                <strong>{title}</strong>{' '}
                <HelpTip label={title}>{caption}</HelpTip>
            </p>
            {children}
        </div>
    );
}

export function Tag({ children }: { children: string }) {
    const good = ['Approved', 'Paid', 'Published', 'Complete', 'Done'].includes(
        children,
    );
    const warm = [
        'Pending',
        'Ready',
        'Issued',
        'Review',
        'In progress',
    ].includes(children);

    return (
        <span
            className={'op-tag ' + (good ? 'op-good' : warm ? 'op-warm' : '')}
        >
            {children}
        </span>
    );
}

export function Panel({
    title,
    tools,
    children,
}: {
    title: string;
    tools?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="op-panel">
            <header className="v-card-heading">
                <h2>{title}</h2>
                {tools}
            </header>
            {children}
        </section>
    );
}

export function Action({
    onClick,
    icon: Icon,
    children,
}: {
    onClick: () => void;
    icon: LucideIcon;
    children: string;
}) {
    return (
        <Button variant="primary" onClick={onClick}>
            <Icon size={16} />
            {children}
        </Button>
    );
}

/**
 * Sends an Inertia visit and resolves true on success. Validation errors
 * reject with the first message so the Editor can show it.
 */
export function submit(
    method: 'post' | 'put',
    url: string,
    data: Record<string, string | number | boolean | number[] | null>,
): Promise<boolean> {
    return new Promise((resolve, reject) => {
        router[method](url, data, {
            preserveScroll: true,
            preserveState: true,
            onSuccess: () => resolve(true),
            onError: (errors) =>
                reject(
                    new Error(
                        Object.values(errors)[0] ?? 'Check your entries.',
                    ),
                ),
            onCancel: () => resolve(false),
        });
    });
}

export function Editor({
    title,
    button,
    children,
    save,
    close,
}: {
    title: string;
    button: string;
    children: ReactNode;
    save: (f: FormData) => Promise<boolean>;
    close: () => void;
}) {
    const { t } = useT();
    const ref = useRef<HTMLDialogElement>(null);
    const [pending, setPending] = useState(false),
        [error, setError] = useState('');
    useEffect(() => {
        const modal = ref.current!;
        modal.showModal();

        return () => modal.close();
    }, []);
    async function send(e: FormEvent<HTMLFormElement>) {
        e.preventDefault();

        if (pending) {
            return;
        }

        setPending(true);
        setError('');

        try {
            if (await save(new FormData(e.currentTarget))) {
                close();
            } else {
                setError(t('Could not save.'));
            }
        } catch (err) {
            setError(
                err instanceof Error && err.message !== 'Check your entries.'
                    ? err.message
                    : t('Check your entries.'),
            );
        } finally {
            setPending(false);
        }
    }

    return (
        <dialog
            ref={ref}
            className="op-editor-dialog"
            aria-label={title}
            onCancel={(e) => {
                e.preventDefault();

                if (!pending) {
                    close();
                }
            }}
        >
            <form onSubmit={send}>
                <header>
                    <h2>{title}</h2>
                    <button
                        type="button"
                        aria-label={t('Close')}
                        disabled={pending}
                        onClick={close}
                    >
                        <X size={20} />
                    </button>
                </header>
                {children}
                {error && (
                    <p className="op-error" role="alert">
                        {error}
                    </p>
                )}
                <footer>
                    <Button type="button" onClick={close} disabled={pending}>
                        {t('Cancel')}
                    </Button>
                    <Button variant="primary" disabled={pending} type="submit">
                        {pending ? t('Saving…') : button}
                    </Button>
                </footer>
            </form>
        </dialog>
    );
}
