import { Combobox, InlineText } from '@/components/design-system/Controls';
import { fields, type Props } from './model';
export function RecordFields({
    p,
    kind,
    data,
    set,
    locked,
}: {
    p: Props;
    kind: string;
    data: Record<string, string>;
    set: (k: string, v: string) => void;
    locked: boolean;
}) {
    const unlinked = { value: '', label: 'Unlinked' };
    const names: Record<string, string> = {
        cost: 'Cost (' + p.organization.currency + ')',
        task: 'Response task',
        residual: 'Residual score',
        days: 'Schedule (days)',
        notes: 'Internal notes',
        reason: 'Reason for exclusion',
    };

    const options: Record<string, string[]> = {
        strategy: [
            'Avoid',
            'Transfer',
            'Mitigate',
            'Accept',
            'Escalate',
            'Exploit',
            'Share',
            'Enhance',
        ],
        ...Object.fromEntries(
            ['probability', 'impact', 'power', 'interest'].map((k) => [
                k,
                ['1', '2', '3', '4', '5'],
            ]),
        ),
    };
    return (
        <section>
            <h3>
                {kind === 'Risk' ? 'Assessment & response' : kind + ' details'}
            </h3>
            <div className="rg-fields">
                {' '}
                {fields[kind].map((k) => {
                    const label = names[k] ?? k[0].toUpperCase() + k.slice(1);
                    const choices =
                        k === 'task'
                            ? p.tasks
                                  .filter((t) => t.projectId === p.project.id)
                                  .map((t) => ({
                                      value: t.id,
                                      label: t.title,
                                  }))
                            : options[k];
                    const required = ['impact', 'probability'].includes(k);
                    const props = {
                        label,
                        value: data[k] ?? '',
                        disabled: locked,
                        onChange: (v: string) => set(k, v),
                    };
                    return (
                        <label key={k}>
                            {label}
                            {choices ? (
                                <Combobox
                                    {...props}
                                    options={
                                        required
                                            ? choices
                                            : [unlinked, ...choices]
                                    }
                                    required={required}
                                />
                            ) : (
                                <InlineText
                                    {...props}
                                    type={
                                        ['residual', 'days', 'cost'].includes(k)
                                            ? 'number'
                                            : 'text'
                                    }
                                />
                            )}
                        </label>
                    );
                })}
            </div>
        </section>
    );
}
