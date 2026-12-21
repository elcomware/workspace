import { Head, Link, useForm } from '@inertiajs/react';
import { MailCheck, ShieldAlert } from 'lucide-react';
import { Button } from '@/components/ui/button';

type Props = {
    token: string;
    status: 'valid' | 'invalid' | 'expired' | 'accepted';
    invitation: {
        organization_name: string;
        role_title: string;
        email: string;
        expires_at: string;
    } | null;
    emailMatches: boolean;
};

export default function Invitation({
    token,
    status,
    invitation,
    emailMatches,
}: Props) {
    const form = useForm({});

    return (
        <>
            <Head title="Organisation invitation" />
            <main className="mx-auto grid w-full max-w-xl gap-5 p-6 md:p-10">
                <section className="ew-card grid gap-4">
                    {status === 'valid' && invitation ? (
                        <>
                            <header className="flex items-center gap-3">
                                <MailCheck
                                    aria-hidden
                                    className="size-7 text-primary"
                                />
                                <div>
                                    <h1 className="text-xl font-semibold">
                                        Invitation to{' '}
                                        {invitation.organization_name}
                                    </h1>
                                    <p className="text-sm text-muted-foreground">
                                        Role:{' '}
                                        <strong>{invitation.role_title}</strong>
                                    </p>
                                </div>
                            </header>
                            <p className="text-sm text-muted-foreground">
                                This invitation is reserved for{' '}
                                <strong>{invitation.email}</strong>.
                            </p>
                            {emailMatches ? (
                                <Button
                                    type="button"
                                    disabled={form.processing}
                                    onClick={() =>
                                        form.post(
                                            `/invitations/${token}/accept`,
                                        )
                                    }
                                >
                                    {form.processing
                                        ? 'Accepting…'
                                        : 'Accept invitation'}
                                </Button>
                            ) : (
                                <p className="rounded-md bg-[var(--ew-danger-tint)] px-3 py-2 text-xs text-[var(--ew-danger)]">
                                    Sign in with {invitation.email} to redeem
                                    this invitation.
                                </p>
                            )}
                            {Object.values(form.errors).length > 0 && (
                                <p className="text-xs text-destructive">
                                    {String(Object.values(form.errors)[0])}
                                </p>
                            )}
                        </>
                    ) : (
                        <div className="grid gap-3">
                            <div className="flex items-center gap-2.5 text-[var(--ew-danger)]">
                                <ShieldAlert aria-hidden className="size-6" />
                                <h1 className="text-lg font-semibold">
                                    Invitation {status}
                                </h1>
                            </div>
                            <p className="text-sm text-muted-foreground">
                                This invitation link cannot be redeemed. Ask an
                                organisation administrator for a fresh link.
                            </p>
                            <Link href="/work" className="text-sm underline">
                                Back to organisations
                            </Link>
                        </div>
                    )}
                </section>
            </main>
        </>
    );
}
