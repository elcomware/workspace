import { Head, Link, useForm } from '@inertiajs/react';
import { Building2, ChevronRight, Plus, ShieldCheck } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { StatStrip } from '@/components/workspace/stat-strip';

type OrgRow = {
    id: number;
    name: string;
    slug: string;
    currency: string;
    active_members_count: number;
    permissions_count: number;
};

type Props = {
    organizations: OrgRow[];
    canCreateOrganization: boolean;
};

export default function Organizations({
    organizations,
    canCreateOrganization,
}: Props) {
    const form = useForm({
        name: '',
        slug: '',
        currency: 'XOF',
    });

    return (
        <>
            <Head title="Organisations" />
            <main className="ew-suite mx-auto w-full max-w-6xl p-4 md:p-6">
                <header className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-xs font-semibold tracking-widest text-primary uppercase">
                            Workspace
                        </p>
                        <h1 className="mt-1 flex items-center gap-2.5 text-2xl font-semibold tracking-tight">
                            <Building2 aria-hidden className="text-primary" />
                            Organisations
                        </h1>
                    </div>
                </header>

                <StatStrip
                    items={[
                        {
                            label: 'Active organisations',
                            value: organizations.length,
                            hint: 'Workspaces you belong to',
                        },
                        {
                            label: 'Total members',
                            value: organizations.reduce(
                                (sum, o) => sum + o.active_members_count,
                                0,
                            ),
                            hint: 'Across active workspaces',
                        },
                    ]}
                />

                <div
                    className={
                        canCreateOrganization
                            ? 'grid gap-4 lg:grid-cols-[3fr_2fr]'
                            : 'grid gap-4'
                    }
                >
                    <section className="ew-card grid gap-3">
                        <h2 className="text-base font-semibold">
                            Your workspaces
                        </h2>
                        {organizations.length === 0 ? (
                            <p className="rounded-lg border border-dashed border-[var(--ew-rule)] py-10 text-center text-sm text-muted-foreground">
                                {canCreateOrganization
                                    ? 'You do not belong to any active organisation yet. Bootstrap one on the right or accept an invitation link.'
                                    : 'You do not belong to any active organisation yet.'}
                            </p>
                        ) : (
                            <div className="grid gap-2.5">
                                {organizations.map((org) => (
                                    <Link
                                        key={org.id}
                                        href={`/work/${org.slug}/access`}
                                        className="flex items-center justify-between gap-4 rounded-lg border border-[var(--ew-rule)] bg-[var(--ew-field)] p-3.5 transition hover:border-primary"
                                    >
                                        <div className="grid gap-1">
                                            <div className="flex items-center gap-2">
                                                <ShieldCheck
                                                    aria-hidden
                                                    className="size-4 text-primary"
                                                />
                                                <strong className="font-semibold">
                                                    {org.name}
                                                </strong>
                                                <span className="ew-pill font-mono">
                                                    {org.currency}
                                                </span>
                                            </div>
                                            <span className="text-xs text-muted-foreground">
                                                /work/{org.slug}/access ·{' '}
                                                {org.active_members_count}{' '}
                                                active member(s) ·{' '}
                                                {org.permissions_count}{' '}
                                                permission(s)
                                            </span>
                                        </div>
                                        <ChevronRight
                                            aria-hidden
                                            className="size-4 text-muted-foreground"
                                        />
                                    </Link>
                                ))}
                            </div>
                        )}
                    </section>

                    {canCreateOrganization && (
                        <section className="ew-card grid h-fit gap-3">
                            <h2 className="flex items-center gap-2 text-base font-semibold">
                                <Plus
                                    aria-hidden
                                    className="size-4 text-primary"
                                />
                                Bootstrap organisation
                            </h2>
                            <p className="text-xs text-muted-foreground">
                                Creates an isolated organisation with baseline
                                roles, permissions, your founding Executive
                                Director assignment, and an audit entry.
                            </p>
                            <form
                                onSubmit={(e) => {
                                    e.preventDefault();
                                    form.post('/work/organizations');
                                }}
                                className="grid gap-3"
                            >
                                <div className="grid gap-1.5">
                                    <Label htmlFor="org-name">Name</Label>
                                    <Input
                                        id="org-name"
                                        value={form.data.name}
                                        onChange={(e) =>
                                            form.setData('name', e.target.value)
                                        }
                                        placeholder="Elcomware Studio"
                                        required
                                        className="bg-[var(--ew-field)]"
                                    />
                                    {form.errors.name && (
                                        <p className="text-xs text-destructive">
                                            {form.errors.name}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="org-slug">
                                        URL slug (optional)
                                    </Label>
                                    <Input
                                        id="org-slug"
                                        value={form.data.slug}
                                        onChange={(e) =>
                                            form.setData('slug', e.target.value)
                                        }
                                        placeholder="elcomware-studio"
                                        className="bg-[var(--ew-field)] font-mono text-sm"
                                    />
                                    {form.errors.slug && (
                                        <p className="text-xs text-destructive">
                                            {form.errors.slug}
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-1.5">
                                    <Label htmlFor="org-currency">
                                        Currency (ISO-3)
                                    </Label>
                                    <Input
                                        id="org-currency"
                                        value={form.data.currency}
                                        onChange={(e) =>
                                            form.setData(
                                                'currency',
                                                e.target.value.toUpperCase(),
                                            )
                                        }
                                        maxLength={3}
                                        required
                                        className="bg-[var(--ew-field)] font-mono uppercase"
                                    />
                                    {form.errors.currency && (
                                        <p className="text-xs text-destructive">
                                            {form.errors.currency}
                                        </p>
                                    )}
                                </div>
                                <Button
                                    type="submit"
                                    disabled={form.processing}
                                >
                                    {form.processing
                                        ? 'Creating…'
                                        : 'Create organisation'}
                                </Button>
                            </form>
                        </section>
                    )}
                </div>
            </main>
        </>
    );
}

Organizations.layout = {
    breadcrumbs: [{ title: 'Organisations', href: '/work' }],
};
