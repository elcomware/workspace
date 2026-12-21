import { router, useForm } from '@inertiajs/react';
import { CheckCircle2, ClipboardCheck, XCircle } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { HelpTip } from '@/components/workspace/help-tip';
import type { AccessApprovalRequest, AccessMember } from './types';

type Props = {
    orgSlug: string;
    myMembershipId: number;
    members: AccessMember[];
    approvals: AccessApprovalRequest[];
    canRequestApproval: boolean;
};

export function ApprovalsPanel({
    orgSlug,
    myMembershipId,
    members,
    approvals,
    canRequestApproval,
}: Props) {
    const base = `/work/${orgSlug}/access`;
    const otherMembers = members.filter(
        (m) => m.status === 'active' && m.id !== myMembershipId,
    );
    const [reasons, setReasons] = useState<Record<number, string>>({});
    const form = useForm({
        subject: '',
        approver_id: otherMembers[0]?.id ? String(otherMembers[0].id) : '',
    });

    function memberName(id: number): string {
        return members.find((m) => m.id === id)?.name ?? `Member #${id}`;
    }

    function decide(
        requestId: number,
        stepId: number,
        decision: 'approved' | 'rejected',
    ) {
        router.post(
            `${base}/approvals/${requestId}/steps/${stepId}/decide`,
            { decision, reason: reasons[stepId] ?? '' },
            { preserveScroll: true },
        );
    }

    return (
        <div className="grid gap-4">
            {canRequestApproval && (
                <section className="ew-card grid gap-3">
                    <h2 className="flex items-center gap-2 text-base font-semibold">
                        <ClipboardCheck
                            aria-hidden
                            className="size-4 text-primary"
                        />
                        New approval request
                        <HelpTip label="Self-approval rule">
                            Requesters cannot approve their own submissions.
                            Every decision is recorded in the audit log.
                        </HelpTip>
                    </h2>
                    {otherMembers.length === 0 ? (
                        <p className="text-sm text-muted-foreground">
                            Invite another active member to route approvals.
                            Self-approval is disabled.
                        </p>
                    ) : (
                        <form
                            onSubmit={(e) => {
                                e.preventDefault();
                                form.transform((d) => ({
                                    subject: d.subject,
                                    approver_ids: [Number(d.approver_id)],
                                }));
                                form.post(`${base}/approvals`, {
                                    onSuccess: () => form.reset('subject'),
                                });
                            }}
                            className="grid gap-3 sm:grid-cols-[2fr_1fr_auto] sm:items-end"
                        >
                            <div className="grid gap-1.5">
                                <Label htmlFor="app-subject">Subject</Label>
                                <Input
                                    id="app-subject"
                                    value={form.data.subject}
                                    onChange={(e) =>
                                        form.setData('subject', e.target.value)
                                    }
                                    placeholder="Publish Q1 service schedule"
                                    required
                                    className="bg-[var(--ew-field)]"
                                />
                            </div>
                            <div className="grid gap-1.5">
                                <Label htmlFor="app-approver">Approver</Label>
                                <select
                                    id="app-approver"
                                    value={form.data.approver_id}
                                    onChange={(e) =>
                                        form.setData(
                                            'approver_id',
                                            e.target.value,
                                        )
                                    }
                                    className="h-9 rounded-md border border-[var(--ew-rule)] bg-[var(--ew-field)] px-2.5 text-sm"
                                >
                                    {otherMembers.map((m) => (
                                        <option key={m.id} value={m.id}>
                                            {m.name}
                                        </option>
                                    ))}
                                </select>
                            </div>
                            <Button type="submit" disabled={form.processing}>
                                Submit
                            </Button>
                        </form>
                    )}
                </section>
            )}

            <section className="ew-card grid gap-3">
                <h3 className="text-sm font-semibold">
                    Approval queue ({approvals.length})
                </h3>
                {approvals.length === 0 ? (
                    <p className="py-6 text-center text-sm text-muted-foreground">
                        No approval requests recorded yet.
                    </p>
                ) : (
                    <div className="grid gap-3">
                        {approvals.map((req) => (
                            <article
                                key={req.id}
                                className="rounded-lg border border-[var(--ew-rule)] bg-[var(--ew-field)] p-3.5"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <h4 className="text-sm font-semibold">
                                            {req.subject}
                                        </h4>
                                        <p className="text-xs text-muted-foreground">
                                            Requested by{' '}
                                            {memberName(req.requested_by)}
                                        </p>
                                    </div>
                                    <span
                                        className={`ew-pill ${
                                            req.status === 'approved'
                                                ? 'ew-pill-success'
                                                : req.status === 'rejected'
                                                  ? 'ew-pill-danger'
                                                  : ''
                                        }`}
                                    >
                                        {req.status}
                                    </span>
                                </div>

                                <div className="mt-3 grid gap-2">
                                    {req.steps.map((step) => (
                                        <div
                                            key={step.id}
                                            className="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--ew-rule)] pt-2 text-xs"
                                        >
                                            <span>
                                                Step {step.sequence}:{' '}
                                                <strong>
                                                    {memberName(
                                                        step.approver_id,
                                                    )}
                                                </strong>{' '}
                                                — {step.decision}
                                                {step.reason
                                                    ? ` (${step.reason})`
                                                    : ''}
                                            </span>
                                            {step.can_decide && (
                                                <div className="flex flex-wrap items-center gap-2">
                                                    <Input
                                                        value={
                                                            reasons[step.id] ??
                                                            ''
                                                        }
                                                        onChange={(e) =>
                                                            setReasons(
                                                                (prev) => ({
                                                                    ...prev,
                                                                    [step.id]:
                                                                        e.target
                                                                            .value,
                                                                }),
                                                            )
                                                        }
                                                        placeholder="Reason (optional)"
                                                        className="h-7 w-40 bg-[var(--ew-surface)] text-xs"
                                                    />
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        onClick={() =>
                                                            decide(
                                                                req.id,
                                                                step.id,
                                                                'approved',
                                                            )
                                                        }
                                                    >
                                                        <CheckCircle2 className="size-3.5" />
                                                        Approve
                                                    </Button>
                                                    <Button
                                                        type="button"
                                                        variant="destructive"
                                                        size="sm"
                                                        onClick={() =>
                                                            decide(
                                                                req.id,
                                                                step.id,
                                                                'rejected',
                                                            )
                                                        }
                                                    >
                                                        <XCircle className="size-3.5" />
                                                        Reject
                                                    </Button>
                                                </div>
                                            )}
                                        </div>
                                    ))}
                                </div>
                            </article>
                        ))}
                    </div>
                )}
            </section>
        </div>
    );
}
