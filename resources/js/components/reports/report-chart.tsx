import { useId } from 'react';
import { formatCompact, formatMetric } from '@/lib/reporting';
import { cn } from '@/lib/utils';
import type { Visualization } from '@/types/reporting';

type Row = { label: string; value: number };

const palette = [
    'var(--chart-1)',
    'var(--chart-2)',
    'var(--chart-3)',
    'var(--chart-4)',
    'var(--chart-5)',
    '#8b5cf6',
    '#0ea5e9',
];

export function ReportChart({
    rows,
    visualization,
    format = 'number',
    className,
}: {
    rows: Row[];
    visualization: Visualization;
    format?: string;
    className?: string;
}) {
    if (rows.length === 0) {
        return (
            <div className="flex h-52 items-center justify-center rounded-lg border border-dashed border-border text-sm text-muted-foreground">
                No data for this configuration yet.
            </div>
        );
    }

    if (visualization === 'pie') {
        return <PieChart rows={rows} format={format} />;
    }

    if (visualization === 'line') {
        return <LineChart rows={rows} format={format} className={className} />;
    }

    return <BarChart rows={rows} format={format} className={className} />;
}

function BarChart({
    rows,
    format,
    className,
}: {
    rows: Row[];
    format: string;
    className?: string;
}) {
    const width = 720;
    const height = 280;
    const margin = { top: 16, right: 12, bottom: 48, left: 58 };
    const innerWidth = width - margin.left - margin.right;
    const innerHeight = height - margin.top - margin.bottom;
    const max = Math.max(...rows.map((row) => row.value), 1);
    const { ceiling, ticks } = buildTicks(max);
    const slot = innerWidth / rows.length;
    const barWidth = Math.min(44, Math.max(6, slot * 0.58));
    const labelStep = Math.max(1, Math.ceil(rows.length / 8));

    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className={cn('h-auto w-full', className)}
            role="img"
            aria-label="Bar chart"
        >
            {ticks.map((tick) => {
                const y =
                    margin.top + innerHeight - (tick / ceiling) * innerHeight;

                return (
                    <g key={tick}>
                        <line
                            x1={margin.left}
                            x2={width - margin.right}
                            y1={y}
                            y2={y}
                            className="stroke-border"
                            strokeWidth={1}
                            strokeDasharray={tick === 0 ? undefined : '4 6'}
                        />
                        <text
                            x={margin.left - 10}
                            y={y + 4}
                            textAnchor="end"
                            className="fill-muted-foreground text-[10px]"
                        >
                            {formatCompact(tick)}
                        </text>
                    </g>
                );
            })}

            {rows.map((row, index) => {
                const barHeight = (row.value / ceiling) * innerHeight;
                const x = margin.left + slot * index + (slot - barWidth) / 2;
                const y = margin.top + innerHeight - barHeight;

                return (
                    <g key={row.label} className="group">
                        <rect
                            x={x}
                            y={y}
                            width={barWidth}
                            height={Math.max(barHeight, 1)}
                            rx={Math.min(5, barWidth / 2)}
                            fill="var(--chart-1)"
                            opacity={0.9}
                            className="transition-opacity group-hover:opacity-100"
                        >
                            <title>{`${row.label}: ${formatMetric(row.value, format)}`}</title>
                        </rect>
                        {index % labelStep === 0 && (
                            <text
                                x={x + barWidth / 2}
                                y={height - margin.bottom + 18}
                                textAnchor="middle"
                                className="fill-muted-foreground text-[10px]"
                            >
                                {truncate(row.label, 12)}
                            </text>
                        )}
                    </g>
                );
            })}
        </svg>
    );
}

function LineChart({
    rows,
    format,
    className,
}: {
    rows: Row[];
    format: string;
    className?: string;
}) {
    const gradientId = useId().replace(/[^a-zA-Z0-9]/g, '');
    const width = 720;
    const height = 280;
    const margin = { top: 18, right: 16, bottom: 48, left: 58 };
    const innerWidth = width - margin.left - margin.right;
    const innerHeight = height - margin.top - margin.bottom;
    const max = Math.max(...rows.map((row) => row.value), 1);
    const { ceiling, ticks } = buildTicks(max);
    const baseline = margin.top + innerHeight;
    const labelStep = Math.max(1, Math.ceil(rows.length / 8));

    const points = rows.map((row, index) => {
        const x =
            rows.length === 1
                ? margin.left + innerWidth / 2
                : margin.left + (innerWidth / (rows.length - 1)) * index;
        const y = baseline - (row.value / ceiling) * innerHeight;

        return { ...row, x, y };
    });

    const linePath = points
        .map(
            (point, index) =>
                `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`,
        )
        .join(' ');
    const areaPath = `${linePath} L ${points[points.length - 1].x} ${baseline} L ${points[0].x} ${baseline} Z`;

    return (
        <svg
            viewBox={`0 0 ${width} ${height}`}
            className={cn('h-auto w-full', className)}
            role="img"
            aria-label="Line chart"
        >
            <defs>
                <linearGradient id={gradientId} x1="0" x2="0" y1="0" y2="1">
                    <stop
                        offset="0%"
                        stopColor="var(--chart-1)"
                        stopOpacity="0.28"
                    />
                    <stop
                        offset="100%"
                        stopColor="var(--chart-1)"
                        stopOpacity="0"
                    />
                </linearGradient>
            </defs>

            {ticks.map((tick) => {
                const y = baseline - (tick / ceiling) * innerHeight;

                return (
                    <g key={tick}>
                        <line
                            x1={margin.left}
                            x2={width - margin.right}
                            y1={y}
                            y2={y}
                            className="stroke-border"
                            strokeWidth={1}
                            strokeDasharray={tick === 0 ? undefined : '4 6'}
                        />
                        <text
                            x={margin.left - 10}
                            y={y + 4}
                            textAnchor="end"
                            className="fill-muted-foreground text-[10px]"
                        >
                            {formatCompact(tick)}
                        </text>
                    </g>
                );
            })}

            <path d={areaPath} fill={`url(#${gradientId})`} />
            <path
                d={linePath}
                fill="none"
                stroke="var(--chart-1)"
                strokeWidth={2.5}
                strokeLinecap="round"
                strokeLinejoin="round"
            />

            {points.map((point, index) => (
                <g key={point.label} className="group">
                    <circle
                        cx={point.x}
                        cy={point.y}
                        r={4}
                        fill="var(--background)"
                        stroke="var(--chart-1)"
                        strokeWidth={2.5}
                    >
                        <title>{`${point.label}: ${formatMetric(point.value, format)}`}</title>
                    </circle>
                    {index % labelStep === 0 && (
                        <text
                            x={point.x}
                            y={height - margin.bottom + 18}
                            textAnchor="middle"
                            className="fill-muted-foreground text-[10px]"
                        >
                            {truncate(point.label, 12)}
                        </text>
                    )}
                </g>
            ))}
        </svg>
    );
}

function PieChart({ rows, format }: { rows: Row[]; format: string }) {
    const total = rows.reduce((sum, row) => sum + Math.max(row.value, 0), 0);
    let cursor = 0;

    const segments = rows.map((row, index) => {
        const start = cursor;
        const share = total > 0 ? (Math.max(row.value, 0) / total) * 100 : 0;
        cursor += share;

        return `${palette[index % palette.length]} ${start}% ${cursor}%`;
    });

    return (
        <div className="flex flex-col items-center gap-6 py-2 sm:flex-row sm:justify-center">
            <div
                className="relative size-44 shrink-0 rounded-full shadow-inner"
                style={{
                    background:
                        total > 0
                            ? `conic-gradient(${segments.join(', ')})`
                            : 'var(--muted)',
                }}
            >
                <div className="absolute inset-7 flex flex-col items-center justify-center rounded-full bg-card text-center">
                    <span className="text-lg font-semibold tracking-tight">
                        {formatMetric(total, format)}
                    </span>
                    <span className="text-[10px] tracking-wide text-muted-foreground uppercase">
                        Total
                    </span>
                </div>
            </div>

            <ul className="w-full flex-1 space-y-2.5">
                {rows.map((row, index) => (
                    <li
                        key={row.label}
                        className="flex items-center gap-2 text-sm"
                    >
                        <span
                            className="size-2.5 shrink-0 rounded-full"
                            style={{
                                backgroundColor:
                                    palette[index % palette.length],
                            }}
                        />
                        <span className="truncate text-muted-foreground">
                            {row.label}
                        </span>
                        <span className="ml-auto font-medium whitespace-nowrap">
                            {formatMetric(row.value, format)}
                        </span>
                    </li>
                ))}
            </ul>
        </div>
    );
}

function buildTicks(max: number): { ceiling: number; ticks: number[] } {
    const safeMax = Math.max(max, 1);
    const rough = safeMax / 4;
    const magnitude = 10 ** Math.floor(Math.log10(rough));
    const normalized = rough / magnitude;
    const multiplier =
        normalized <= 1
            ? 1
            : normalized <= 2
              ? 2
              : normalized <= 2.5
                ? 2.5
                : normalized <= 5
                  ? 5
                  : 10;
    const step = multiplier * magnitude;
    const ceiling = Math.ceil(safeMax / step) * step;
    const ticks: number[] = [];

    for (let value = 0; value <= ceiling + step / 2; value += step) {
        ticks.push(Math.round(value * 100) / 100);
    }

    return { ceiling, ticks };
}

function truncate(value: string, length: number): string {
    return value.length > length ? `${value.slice(0, length - 1)}…` : value;
}
