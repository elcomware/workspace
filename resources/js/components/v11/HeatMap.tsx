const scale = [1, 2, 3, 4, 5];
export function HeatMap({
    x,
    y,
    counts,
    selected,
    onSelect,
}: {
    x: string;
    y: string;
    counts: Record<string, number>;
    selected: string;
    onSelect: (cell: string) => void;
}) {
    return (
        <div className="rg-axes">
            <b>{y}</b>
            <div className="rg-heat" role="group" aria-label={y + ' by ' + x}>
                {[...scale].reverse().map((i) => (
                    <div key={i}>
                        <small>{i}</small>
                        {scale.map((j) => {
                            const key = i + '-' + j;
                            const label =
                                y +
                                ' ' +
                                i +
                                ', ' +
                                x +
                                ' ' +
                                j +
                                ' · ' +
                                (counts[key] ?? 0);
                            return (
                                <button
                                    key={j}
                                    title={label}
                                    aria-label={label}
                                    aria-pressed={key === selected}
                                    onClick={() =>
                                        onSelect(selected === key ? '' : key)
                                    }
                                    style={{
                                        background:
                                            'color-mix(in srgb, var(' +
                                            (i * j >= 15
                                                ? '--danger'
                                                : i * j >= 6
                                                  ? '--accent'
                                                  : '--success') +
                                            ') ' +
                                            (10 + i * j) +
                                            '%, var(--field))',
                                    }}
                                >
                                    {counts[key] || ''}
                                </button>
                            );
                        })}
                    </div>
                ))}
                <div>
                    <span />
                    {scale.map((i) => (
                        <small key={i}>{i}</small>
                    ))}
                </div>
            </div>
            <b>{x}</b>
        </div>
    );
}
