import { useT } from '@/lib/i18n';
import { useFormat } from '@/lib/format';
import { Button } from '@/components/design-system/Button';
import { Form } from '@inertiajs/react';
import { Send } from 'lucide-react';
import { date, initials } from '../ClientShell';
import type { Activity } from './types';
export function Discussion({
    items,
    endpoint,
    label,
    limit = 1400,
}: {
    items: Activity[];
    endpoint: string;
    label: string;
    limit?: number;
}) {
    const { t } = useT();
    const formatter = useFormat();
    return (
        <>
            <div className="cp-thread">
                {items.map((item) => (
                    <article key={item.id}>
                        <div className="cp-row">
                            <span
                                className={
                                    'cp-avatar' +
                                    (item.fromClient ? ' cp-gilt' : '')
                                }
                            >
                                {initials(item.author)}
                            </span>
                            <strong>{item.author}</strong>
                            <time dateTime={item.at}>
                                {date(formatter, item.at, true)}
                            </time>
                        </div>
                        <p>{item.body}</p>
                    </article>
                ))}
            </div>
            <Form
                action={endpoint}
                method="post"
                resetOnSuccess
                options={{ preserveScroll: true }}
                className="cp-stack"
            >
                {({ processing, errors, recentlySuccessful }) => (
                    <>
                        <label>
                            {label}
                            <textarea
                                name="body"
                                rows={3}
                                required
                                maxLength={limit}
                                placeholder={t('Write to the project team…')}
                            />
                        </label>
                        {errors.body && <p role="alert">{errors.body}</p>}
                        <div className="cp-split">
                            <small role="status">
                                {t(
                                    recentlySuccessful
                                        ? 'Sent'
                                        : 'Visible to the team and clients with project access',
                                )}
                            </small>
                            <Button
                                variant="primary"
                                type="submit"
                                disabled={processing}
                            >
                                <Send />
                                {t(processing ? 'Sending…' : 'Send')}
                            </Button>
                        </div>
                    </>
                )}
            </Form>
        </>
    );
}
