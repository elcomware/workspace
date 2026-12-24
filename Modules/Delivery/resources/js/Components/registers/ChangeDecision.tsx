import { Button } from '@/components/design-system/Button';
import type { Props, Entry } from './model';
export function ChangeDecision({
    change,
    p,
    busy,
    send,
}: {
    change: Entry;
    p: Props;
    busy: boolean;
    send: (body: Record<string, unknown>, endpoint: string) => Promise<void>;
}) {
    const data = change.data;
    return (
        <>
            <p>
                {change.status} · {data.clientComment}
            </p>
            {p.canManage &&
                ['Client approved', 'Awaiting sponsor'].includes(
                    change.status,
                ) && (
                    <div className="rg-bar">
                        {[true, false].map((a) => (
                            <Button
                                key={String(a)}
                                disabled={busy}
                                onClick={() =>
                                    void send(
                                        {
                                            id: change.change_id,
                                            approve: a,
                                        },
                                        '/projects/' +
                                            p.project.id +
                                            '/control/decide',
                                    )
                                }
                            >
                                {a ? 'Approve as sponsor' : 'Decline'}
                            </Button>
                        ))}
                    </div>
                )}
        </>
    );
}
