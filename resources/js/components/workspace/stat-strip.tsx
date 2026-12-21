import { HelpTip } from '@/components/workspace/help-tip';

export type StatItem = {
    label: string;
    value: string | number;
    hint?: string;
    help?: string;
};

export function StatStrip({ items }: { items: StatItem[] }) {
    return (
        <div
            className="grid gap-3"
            style={{
                gridTemplateColumns: `repeat(auto-fit, minmax(min(100%, 200px), 1fr))`,
            }}
        >
            {items.map((item) => (
                <div
                    key={item.label}
                    className="db-box flex flex-col justify-between gap-1.5 px-4 py-3"
                >
                    <span className="flex items-center justify-between gap-2 text-xs font-medium text-[var(--quiet)]">
                        {item.label}
                        {item.help && (
                            <HelpTip label={item.label}>{item.help}</HelpTip>
                        )}
                    </span>
                    <strong className="text-xl font-semibold tracking-tight text-[var(--ink)] tabular-nums">
                        {item.value}
                    </strong>
                    {item.hint && (
                        <small className="text-xs leading-snug text-[var(--quiet)]">
                            {item.hint}
                        </small>
                    )}
                </div>
            ))}
        </div>
    );
}
