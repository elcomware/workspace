import { useT } from '@/lib/i18n';
import { Button } from '@/components/design-system/Button';
import { useFormat, type Formatter } from '@/lib/format';
import { Diamond } from 'lucide-react';
import type { Gate, Updates } from '../ProjectUpdates';
function phaseState(
    gate: Gate,
    canApprove: boolean,
    f: Formatter,
    t: ReturnType<typeof useT>['t'],
) {
    if (gate.decision && gate.decision !== 'Go') return t(gate.decision);
    if (gate.response === 'Approved')
        return gate.responded_at
            ? t('Agreed :date', { date: f.date(gate.responded_at) })
            : t('Agreed');
    if (gate.approval && !gate.response)
        return t(canApprove ? 'Awaiting you' : 'Awaiting approval');
    return t(gate.response || gate.decision || 'For information');
}
// Keep the shared strip's existing scheduled-date rule for the current phase.
function currentPhase(phases: Updates['phases']) {
    const now = new Date();
    const today = Date.UTC(now.getFullYear(), now.getMonth(), now.getDate());
    return phases.find(
        ([gate]) =>
            gate &&
            Date.parse(gate.starts.slice(0, 10)) <= today &&
            Date.parse(gate.ends.slice(0, 10)) + 86400000 > today,
    )?.[0].id;
}
export function ProjectPhases({
    phases,
    selected,
    onSelect,
    canApprove,
}: {
    phases: Updates['phases'];
    selected: number | null;
    onSelect: (id: number | null) => void;
    canApprove: boolean;
}) {
    const { t } = useT();
    const f = useFormat();
    const current = currentPhase(phases);
    return (
        <ul className="co-phases">
            {phases.flatMap(([gate]) => {
                if (!gate) return [];
                const state = phaseState(gate, canApprove, f, t);
                const tone =
                    gate.decision === 'Stop' ||
                    gate.response === 'Changes requested'
                        ? 'danger'
                        : gate.response === 'Approved'
                          ? 'success'
                          : gate.approval && !gate.response
                            ? 'pending'
                            : 'neutral';
                return [
                    <li key={gate.id}>
                        <Button
                            variant="ghost"
                            className="co-phase-row"
                            data-current={current === gate.id}
                            aria-current={
                                current === gate.id ? 'step' : undefined
                            }
                            aria-expanded={selected === gate.id}
                            aria-controls={
                                selected === gate.id
                                    ? 'phase-details-' + gate.id
                                    : undefined
                            }
                            onClick={() =>
                                onSelect(selected === gate.id ? null : gate.id)
                            }
                        >
                            <Diamond
                                size={12}
                                fill="currentColor"
                                className="co-phase-marker"
                                data-tone={tone}
                                aria-hidden="true"
                            />
                            <span className="co-phase-label">
                                <strong>{gate.name}</strong>
                                <small>
                                    {f.date(gate.starts)} – {f.date(gate.ends)}
                                </small>
                                {current === gate.id && (
                                    <small className="co-current-phase">
                                        {t('Current phase')}
                                    </small>
                                )}
                            </span>
                            <span className="co-phase-state">{state}</span>
                        </Button>
                    </li>,
                ];
            })}
        </ul>
    );
}
