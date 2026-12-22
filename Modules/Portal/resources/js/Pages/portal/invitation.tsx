import { Button } from '@/components/v11/Button';
import { Panel } from '@/components/v11/Panel';
import { useFormat } from '@/lib/format';
import { useT } from '@/lib/i18n';
import { Head, useForm } from '@inertiajs/react';

type Props = {
    invitation: {
        id: number;
        project: string;
        canApprove: boolean;
        expiresAt: string;
    };
};

export default function ClientInvitation({ invitation }: Props) {
    const { t } = useT();
    const format = useFormat();
    const form = useForm({ invitation_id: invitation.id });
    return (
        <main className="mx-auto max-w-lg p-6">
            <Head title={t('Client invitation')} />
            <Panel title={t('Client invitation')}>
                <h2>{invitation.project}</h2>
                <p>
                    {invitation.canApprove
                        ? t('Read updates and approve work')
                        : t('Read project updates')}
                </p>
                <p>
                    {t('Link expires :date', {
                        date: format.dateTime(invitation.expiresAt),
                    })}
                </p>
                <Button
                    variant="primary"
                    loading={form.processing}
                    onClick={() => form.post('/portal/invitation')}
                >
                    {t('Accept invitation')}
                </Button>
            </Panel>
        </main>
    );
}
