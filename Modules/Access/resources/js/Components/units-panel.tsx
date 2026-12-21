import { useForm } from '@inertiajs/react';
import { Building2, MapPin, Network, Plus, Users } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { HelpTip } from '@/components/workspace/help-tip';
import type {
    AccessLocation,
    AccessMember,
    AccessTeam,
    AccessUnit,
} from './types';

type Props = {
    orgSlug: string;
    locations: AccessLocation[];
    units: AccessUnit[];
    teams: AccessTeam[];
    members: AccessMember[];
    canManageUnits: boolean;
    canManageTeams: boolean;
};

function memberName(members: AccessMember[], id: number | null): string {
    if (!id) return 'Unassigned';
    return members.find((m) => m.id === id)?.name ?? `Member #${id}`;
}

export function UnitsPanel({
    orgSlug,
    locations,
    units,
    teams,
    members,
    canManageUnits,
    canManageTeams,
}: Props) {
    const base = `/work/${orgSlug}/access`;
    const locationForm = useForm({
        name: '',
        country: 'TG',
        city: '',
        address: '',
        timezone: 'Africa/Lome',
    });
    const unitForm = useForm({
        code: '',
        name: '',
        parent_id: '',
        location_id: '',
        lead_id: '',
    });
    const teamForm = useForm({
        unit_id: units[0]?.id ? String(units[0].id) : '',
        name: '',
        lead_id: '',
    });
    const teamMemberForm = useForm({
        team_id: teams[0]?.id ? String(teams[0].id) : '',
        member_id: members[0]?.id ? String(members[0].id) : '',
        starts: new Date().toISOString().slice(0, 10),
        ends: '',
    });

    const roots = units.filter((u) => u.parent_id === null);

    function renderNode(unit: AccessUnit, depth: number) {
        const children = units.filter((u) => u.parent_id === unit.id);
        const unitTeams = teams.filter((t) => t.unit_id === unit.id);
        const loc = locations.find((l) => l.id === unit.location_id);

        return (
            <li
                key={unit.id}
                className={
                    depth > 0
                        ? 'ml-5 border-l border-[var(--ew-rule)] pl-4'
                        : ''
                }
            >
                <div className="mb-2 rounded-lg border border-[var(--ew-rule)] bg-[var(--ew-field)] p-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <div className="flex items-center gap-2">
                            <span className="ew-pill font-mono">
                                {unit.code}
                            </span>
                            <strong className="text-sm font-semibold">
                                {unit.name}
                            </strong>
                        </div>
                        <div className="flex flex-wrap items-center gap-2 text-xs text-muted-foreground">
                            {loc && (
                                <span className="inline-flex items-center gap-1">
                                    <MapPin aria-hidden className="size-3" />
                                    {loc.city}
                                </span>
                            )}
                            <span>
                                Lead: {memberName(members, unit.lead_id)}
                            </span>
                        </div>
                    </div>

                    {unitTeams.length > 0 && (
                        <div className="mt-2.5 flex flex-wrap gap-2">
                            {unitTeams.map((team) => (
                                <span
                                    key={team.id}
                                    className="inline-flex items-center gap-1.5 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-surface)] px-2.5 py-1 text-xs"
                                >
                                    <Users
                                        aria-hidden
                                        className="size-3 text-primary"
                                    />
                                    <span className="font-medium">
                                        {team.name}
                                    </span>
                                    <span className="text-muted-foreground">
                                        ({team.members.length})
                                    </span>
                                </span>
                            ))}
                        </div>
                    )}
                </div>

                {children.length > 0 && (
                    <ul className="grid gap-1">
                        {children.map((child) => renderNode(child, depth + 1))}
                    </ul>
                )}
            </li>
        );
    }

    return (
        <div className="grid gap-4">
            <section className="ew-card grid gap-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <h2 className="flex items-center gap-2 text-base font-semibold">
                        <Network aria-hidden className="size-4 text-primary" />
                        Organisation chart
                        <HelpTip label="Hierarchy rules">
                            Units can nest across offices. Moving a unit under
                            itself or a descendant is rejected automatically.
                        </HelpTip>
                    </h2>
                    <span className="ew-pill">
                        {units.length} units · {teams.length} teams
                    </span>
                </div>

                {roots.length > 0 ? (
                    <ul className="grid gap-1">
                        {roots.map((root) => renderNode(root, 0))}
                    </ul>
                ) : (
                    <p className="rounded-lg border border-dashed border-[var(--ew-rule)] py-8 text-center text-sm text-muted-foreground">
                        No business units yet. Add your first unit below to
                        shape the organisation chart.
                    </p>
                )}
            </section>

            <div className="grid gap-4 lg:grid-cols-2">
                {canManageUnits && (
                    <section className="ew-card grid gap-3">
                        <h3 className="flex items-center gap-2 text-sm font-semibold">
                            <Building2
                                aria-hidden
                                className="size-4 text-primary"
                            />
                            Add business unit
                        </h3>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                unitForm.transform((d) => ({
                                    ...d,
                                    parent_id: d.parent_id
                                        ? Number(d.parent_id)
                                        : null,
                                    location_id: d.location_id
                                        ? Number(d.location_id)
                                        : null,
                                    lead_id: d.lead_id
                                        ? Number(d.lead_id)
                                        : null,
                                }));
                                unitForm.post(`${base}/units`, {
                                    onSuccess: () => unitForm.reset(),
                                });
                            }}
                            className="grid gap-3 sm:grid-cols-2"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="unit-code">Code</Label>
                                <Input
                                    id="unit-code"
                                    value={unitForm.data.code}
                                    onChange={(e) =>
                                        unitForm.setData('code', e.target.value)
                                    }
                                    placeholder="OPS"
                                    maxLength={24}
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                                {unitForm.errors.code && (
                                    <p className="text-xs text-destructive">
                                        {unitForm.errors.code}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="unit-name">Name</Label>
                                <Input
                                    id="unit-name"
                                    value={unitForm.data.name}
                                    onChange={(e) =>
                                        unitForm.setData('name', e.target.value)
                                    }
                                    placeholder="Operations"
                                    maxLength={140}
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                                {unitForm.errors.name && (
                                    <p className="text-xs text-destructive">
                                        {unitForm.errors.name}
                                    </p>
                                )}
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="unit-parent">Parent unit</Label>
                                <select
                                    id="unit-parent"
                                    value={unitForm.data.parent_id}
                                    onChange={(e) =>
                                        unitForm.setData(
                                            'parent_id',
                                            e.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2.5 text-sm"
                                >
                                    <option value="">Top-level unit</option>
                                    {units.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.code} — {u.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="unit-location">Location</Label>
                                <select
                                    id="unit-location"
                                    value={unitForm.data.location_id}
                                    onChange={(e) =>
                                        unitForm.setData(
                                            'location_id',
                                            e.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2.5 text-sm"
                                >
                                    <option value="">Unspecified</option>
                                    {locations.map((l) => (
                                        <option key={l.id} value={l.id}>
                                            {l.name} ({l.city})
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5 sm:col-span-2">
                                <Label htmlFor="unit-lead">Unit lead</Label>
                                <select
                                    id="unit-lead"
                                    value={unitForm.data.lead_id}
                                    onChange={(e) =>
                                        unitForm.setData(
                                            'lead_id',
                                            e.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2.5 text-sm"
                                >
                                    <option value="">Unassigned</option>
                                    {members.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name} ({m.email})
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="sm:col-span-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={unitForm.processing}
                                >
                                    <Plus aria-hidden className="size-4" />
                                    Create unit
                                </Button>
                            </div>
                        </form>
                    </section>
                )}

                {canManageUnits && (
                    <section className="ew-card grid gap-3">
                        <h3 className="flex items-center gap-2 text-sm font-semibold">
                            <MapPin
                                aria-hidden
                                className="size-4 text-primary"
                            />
                            Add office location
                        </h3>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                locationForm.post(`${base}/locations`, {
                                    onSuccess: () => locationForm.reset(),
                                });
                            }}
                            className="grid gap-3 sm:grid-cols-2"
                        >
                            <div className="grid gap-1.5 sm:col-span-2">
                                <Label htmlFor="loc-name">Location name</Label>
                                <Input
                                    id="loc-name"
                                    value={locationForm.data.name}
                                    onChange={(e) =>
                                        locationForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Lomé Headquarters"
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="loc-city">City</Label>
                                <Input
                                    id="loc-city"
                                    value={locationForm.data.city}
                                    onChange={(e) =>
                                        locationForm.setData(
                                            'city',
                                            e.target.value,
                                        )
                                    }
                                    placeholder="Lomé"
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="loc-country">
                                    Country (ISO-2)
                                </Label>
                                <Input
                                    id="loc-country"
                                    value={locationForm.data.country}
                                    onChange={(e) =>
                                        locationForm.setData(
                                            'country',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    maxLength={2}
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                            </div>
                            <div className="grid gap-1.5 sm:col-span-2">
                                <Label htmlFor="loc-tz">Timezone</Label>
                                <Input
                                    id="loc-tz"
                                    value={locationForm.data.timezone}
                                    onChange={(e) =>
                                        locationForm.setData(
                                            'timezone',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={locationForm.processing}
                                >
                                    <Plus aria-hidden className="size-4" />
                                    Add location
                                </Button>
                            </div>
                        </form>
                    </section>
                )}

                {canManageTeams && units.length > 0 && (
                    <section className="ew-card grid gap-3">
                        <h3 className="flex items-center gap-2 text-sm font-semibold">
                            <Users
                                aria-hidden
                                className="size-4 text-primary"
                            />
                            Create team
                        </h3>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                teamForm.transform((d) => ({
                                    unit_id: Number(d.unit_id),
                                    name: d.name,
                                    lead_id: d.lead_id
                                        ? Number(d.lead_id)
                                        : null,
                                }));
                                teamForm.post(`${base}/teams`, {
                                    onSuccess: () => teamForm.reset('name'),
                                });
                            }}
                            className="grid gap-3 sm:grid-cols-2"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="team-unit">Unit</Label>
                                <select
                                    id="team-unit"
                                    value={teamForm.data.unit_id}
                                    onChange={(e) =>
                                        teamForm.setData(
                                            'unit_id',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    className="h-9 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2.5 text-sm"
                                >
                                    {units.map((u) => (
                                        <option key={u.id} value={u.id}>
                                            {u.code} — {u.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="team-name">Team name</Label>
                                <Input
                                    id="team-name"
                                    value={teamForm.data.name}
                                    onChange={(e) =>
                                        teamForm.setData('name', e.target.value)
                                    }
                                    placeholder="Product Delivery"
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                            </div>
                            <div className="grid gap-1.5 sm:col-span-2">
                                <Label htmlFor="team-lead">Team lead</Label>
                                <select
                                    id="team-lead"
                                    value={teamForm.data.lead_id}
                                    onChange={(e) =>
                                        teamForm.setData(
                                            'lead_id',
                                            e.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2.5 text-sm"
                                >
                                    <option value="">Unassigned</option>
                                    {members.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="sm:col-span-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={teamForm.processing}
                                >
                                    <Plus aria-hidden className="size-4" />
                                    Add team
                                </Button>
                            </div>
                        </form>
                    </section>
                )}

                {canManageTeams && teams.length > 0 && (
                    <section className="ew-card grid gap-3">
                        <h3 className="text-sm font-semibold">
                            Assign member to team
                        </h3>
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                if (!teamMemberForm.data.team_id) return;
                                teamMemberForm.transform((d) => ({
                                    member_id: Number(d.member_id),
                                    starts: d.starts,
                                    ends: d.ends || null,
                                }));
                                teamMemberForm.post(
                                    `${base}/teams/${teamMemberForm.data.team_id}/members`,
                                );
                            }}
                            className="grid gap-3 sm:grid-cols-2"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="tm-team">Team</Label>
                                <select
                                    id="tm-team"
                                    value={teamMemberForm.data.team_id}
                                    onChange={(e) =>
                                        teamMemberForm.setData(
                                            'team_id',
                                            e.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2.5 text-sm"
                                >
                                    {teams.map((t) => (
                                        <option key={t.id} value={t.id}>
                                            {t.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="tm-member">Member</Label>
                                <select
                                    id="tm-member"
                                    value={teamMemberForm.data.member_id}
                                    onChange={(e) =>
                                        teamMemberForm.setData(
                                            'member_id',
                                            e.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2.5 text-sm"
                                >
                                    {members.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="tm-starts">Starts</Label>
                                <Input
                                    id="tm-starts"
                                    type="date"
                                    value={teamMemberForm.data.starts}
                                    onChange={(e) =>
                                        teamMemberForm.setData(
                                            'starts',
                                            e.target.value,
                                        )
                                    }
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="tm-ends">Ends (optional)</Label>
                                <Input
                                    id="tm-ends"
                                    type="date"
                                    value={teamMemberForm.data.ends}
                                    onChange={(e) =>
                                        teamMemberForm.setData(
                                            'ends',
                                            e.target.value,
                                        )
                                    }
                                    className="bg-[var(--ew-field)]"
                                />
                            </div>
                            <div className="sm:col-span-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={teamMemberForm.processing}
                                >
                                    Assign member
                                </Button>
                            </div>
                        </form>
                    </section>
                )}
            </div>
        </div>
    );
}
