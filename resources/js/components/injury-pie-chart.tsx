export type InjurySlice = {
    name: string;
    count: number;
    percent: number;
};

/** Slice palette, kept stable so a legend colour always means the same injury. */
const SLICE_COLORS = [
    '#c8102e',
    '#ea580c',
    '#ca8a04',
    '#9f1239',
    '#15803d',
    '#0f766e',
    '#b45309',
    '#1d4ed8',
    '#7c3aed',
    '#be185d',
    '#0369a1',
];

function colorAt(index: number): string {
    return SLICE_COLORS[index % SLICE_COLORS.length];
}

export function InjuryPieChart({ slices }: { slices: InjurySlice[] }) {
    const total = slices.reduce((sum, slice) => sum + slice.count, 0);

    let cursor = 0;
    const stops = slices.flatMap((slice, index) => {
        if (slice.count === 0) {
            return [];
        }

        const start = cursor;
        const end = cursor + (slice.count / total) * 100;
        cursor = end;

        return `${colorAt(index)} ${start}% ${end}%`;
    });

    return (
        <div className="flex flex-col items-center gap-5 text-sm">
            {total === 0 ? (
                <svg
                    viewBox="0 0 160 160"
                    width="176"
                    height="176"
                    role="img"
                    aria-label="No road accident injuries recorded this month"
                >
                    <circle
                        cx="80"
                        cy="80"
                        r="79"
                        fill="none"
                        stroke="currentColor"
                        strokeWidth="2"
                        strokeDasharray="6 5"
                        className="text-border"
                    />
                    <text
                        x="80"
                        y="85"
                        fontSize="13"
                        fontWeight="600"
                        textAnchor="middle"
                        fill="currentColor"
                        className="text-muted-foreground"
                    >
                        No data yet
                    </text>
                </svg>
            ) : (
                <div
                    role="img"
                    aria-label={`Injuries recorded this month: ${slices
                        .filter((slice) => slice.count > 0)
                        .map((slice) => `${slice.name} ${slice.percent}%`)
                        .join(', ')}`}
                    className="size-44 rounded-full border border-border"
                    style={{
                        background: `conic-gradient(${stops.join(', ')})`,
                    }}
                />
            )}

            <div className="flex w-full flex-col gap-1.5">
                <div className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                    Legend
                </div>
                {slices.map((slice, index) => (
                    <div
                        key={slice.name}
                        className="flex items-center gap-2 text-[13px]"
                    >
                        <span
                            aria-hidden="true"
                            className="size-3 shrink-0 rounded-sm"
                            style={{ background: colorAt(index) }}
                        />
                        <span className="flex-1 truncate">{slice.name}</span>
                        <span className="text-muted-foreground tabular-nums">
                            {slice.count}
                        </span>
                        <span className="w-10 text-right font-semibold tabular-nums">
                            {slice.percent}%
                        </span>
                    </div>
                ))}
            </div>
        </div>
    );
}
