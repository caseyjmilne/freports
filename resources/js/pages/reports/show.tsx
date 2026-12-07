import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarClock,
    Copy,
    Download,
    Pencil,
    Play,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { ReportChart } from '@/components/reports/report-chart';
import {
    RunStatusBadge,
    ScheduleBadge,
    SourceBadge,
    VisualizationBadge,
} from '@/components/reports/report-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import {
    filterFieldLabel,
    formatDate,
    formatMetric,
    formatRelative,
    scheduleLabel,
} from '@/lib/reporting';
import { cn } from '@/lib/utils';
import type {
    ReportDetail,
    ReportFormOptions,
    ReportResult,
    ReportRunItem,
} from '@/types/reporting';

type PageProps = {
    report: ReportDetail;
    result: ReportResult | null;
    runs: ReportRunItem[];
    options: ReportFormOptions;
};

export default function ReportShow({
    report,
    result,
    runs,
    options,
}: PageProps) {
    const [running, setRunning] = useState(false);

    const source = options.sources.find(
        (item) => item.key === report.data_source,
    );
    const metric = source?.metrics.find((item) => item.key === report.metric);
    const grouping = source?.groupings.find(
        (item) => item.key === report.group_by,
    );
    const latestRun = runs[0];

    const run = () => {
        setRunning(true);
        router.post(
            `/reports/${report.id}/run`,
            {},
            {
                preserveScroll: true,
                onFinish: () => setRunning(false),
            },
        );
    };

    const duplicate = () => {
        router.post(
            `/reports/${report.id}/duplicate`,
            {},
            { preserveScroll: true },
        );
    };

    const destroy = () => {
        if (
            window.confirm(
                `Delete “${report.name}”? This also removes its run history.`,
            )
        ) {
            router.delete(`/reports/${report.id}`);
        }
    };

    return (
        <>
            <Head title={report.name} />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                    <div className="flex items-start gap-2">
                        <Button
                            variant="ghost"
                            size="icon"
                            asChild
                            className="mt-0.5"
                        >
                            <Link href="/reports">
                                <ArrowLeft className="size-4" />
                                <span className="sr-only">Back to reports</span>
                            </Link>
                        </Button>

                        <div className="min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                                <h1 className="text-2xl font-semibold tracking-tight">
                                    {report.name}
                                </h1>
                                {report.is_scheduled && (
                                    <ScheduleBadge
                                        frequency={report.schedule_frequency}
                                    />
                                )}
                            </div>

                            <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                                {report.description ??
                                    'No description for this report yet.'}
                            </p>

                            <div className="mt-3 flex flex-wrap items-center gap-1.5">
                                <SourceBadge
                                    label={source?.label ?? report.data_source}
                                />
                                <VisualizationBadge
                                    visualization={report.visualization}
                                />
                                <Badge
                                    variant="outline"
                                    className="font-normal"
                                >
                                    <CalendarClock className="size-3" />
                                    {options.dateRanges[report.date_range] ??
                                        report.date_range}
                                </Badge>
                            </div>
                        </div>
                    </div>

                    <div className="flex flex-wrap items-center gap-2 lg:shrink-0 lg:pt-1">
                        <Button variant="outline" asChild>
                            <a href={`/reports/${report.id}/export`}>
                                <Download className="size-4" />
                                Export CSV
                            </a>
                        </Button>
                        <Button variant="outline" asChild>
                            <Link href={`/reports/${report.id}/edit`}>
                                <Pencil className="size-4" />
                                Edit
                            </Link>
                        </Button>
                        <Button onClick={run} disabled={running}>
                            {running ? (
                                <Spinner className="size-4" />
                            ) : (
                                <Play className="size-4" />
                            )}
                            Run report
                        </Button>
                    </div>
                </div>

                <div className="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_360px]">
                    <section className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                        <div className="flex flex-col gap-2 border-b border-border/60 p-5 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <h2 className="text-sm font-semibold">
                                    Latest result
                                </h2>
                                <p className="mt-0.5 text-xs text-muted-foreground">
                                    {result
                                        ? `${result.meta.date_range} · ${result.meta.matched.toLocaleString()} records scanned`
                                        : 'This report has not produced a result yet.'}
                                </p>
                            </div>

                            <div className="flex items-center gap-2 text-xs text-muted-foreground">
                                <span>
                                    Last run{' '}
                                    {formatRelative(report.last_run_at)}
                                </span>
                                {latestRun && (
                                    <>
                                        <span className="text-border">•</span>
                                        <span>{latestRun.duration_ms} ms</span>
                                    </>
                                )}
                            </div>
                        </div>

                        {result ? (
                            <>
                                <div
                                    className={cn(
                                        'grid gap-6 p-5',
                                        report.visualization !== 'table' &&
                                            'lg:grid-cols-[230px_minmax(0,1fr)] lg:items-center',
                                    )}
                                >
                                    <div className="rounded-xl border border-amber-500/20 bg-gradient-to-br from-amber-500/15 via-amber-500/5 to-transparent p-5">
                                        <p className="text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
                                            {result.summary.label}
                                        </p>
                                        <p className="mt-2 text-3xl font-semibold tracking-tight">
                                            {formatMetric(
                                                result.summary.value,
                                                result.meta.format,
                                            )}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {result.meta.group
                                                ? `Grouped by ${result.meta.group.toLowerCase()}`
                                                : 'All matching records'}{' '}
                                            · {result.meta.source}
                                        </p>
                                    </div>

                                    {report.visualization !== 'table' && (
                                        <div className="min-w-0">
                                            <ReportChart
                                                rows={result.rows}
                                                visualization={
                                                    report.visualization
                                                }
                                                format={result.meta.format}
                                            />
                                        </div>
                                    )}
                                </div>

                                <div className="border-t border-border/60">
                                    <div className="flex items-center justify-between px-5 py-3">
                                        <h3 className="text-xs font-semibold tracking-wider text-muted-foreground uppercase">
                                            Breakdown
                                        </h3>
                                        <span className="text-xs text-muted-foreground">
                                            {result.rows.length} rows
                                        </span>
                                    </div>

                                    <ResultTable result={result} />
                                </div>
                            </>
                        ) : (
                            <div className="flex flex-col items-center justify-center px-6 py-16 text-center">
                                <p className="text-sm text-muted-foreground">
                                    Run this report to generate its first
                                    result.
                                </p>
                                <Button className="mt-4" onClick={run}>
                                    <Play className="size-4" />
                                    Run report
                                </Button>
                            </div>
                        )}
                    </section>

                    <aside className="space-y-4">
                        <section className="rounded-xl border border-border bg-card p-5 shadow-sm">
                            <h2 className="text-sm font-semibold">
                                Report settings
                            </h2>

                            <dl className="mt-4 space-y-3 text-sm">
                                <SettingRow
                                    label="Data source"
                                    value={source?.label ?? report.data_source}
                                />
                                <SettingRow
                                    label="Metric"
                                    value={metric?.label ?? report.metric}
                                />
                                <SettingRow
                                    label="Grouping"
                                    value={grouping?.label ?? 'No grouping'}
                                />
                                <SettingRow
                                    label="Date range"
                                    value={
                                        options.dateRanges[report.date_range] ??
                                        report.date_range
                                    }
                                />
                                <SettingRow
                                    label="Filters"
                                    value={
                                        report.filters.length === 0
                                            ? 'None'
                                            : `${report.filters.length} applied`
                                    }
                                />
                                <SettingRow
                                    label="Schedule"
                                    value={scheduleLabel(
                                        report.schedule_frequency,
                                    )}
                                />
                                {report.recipients && (
                                    <SettingRow
                                        label="Recipients"
                                        value={report.recipients}
                                    />
                                )}
                                <SettingRow
                                    label="Owner"
                                    value={report.owner ?? 'Unassigned'}
                                />
                                <SettingRow
                                    label="Created"
                                    value={formatDate(
                                        report.created_at ?? null,
                                    )}
                                />
                            </dl>

                            {report.filters.length > 0 && (
                                <div className="mt-4 space-y-2 border-t border-border/60 pt-4">
                                    <div className="flex items-center gap-1.5 text-xs font-medium text-muted-foreground">
                                        <SlidersHorizontal className="size-3.5" />
                                        Active filters
                                    </div>
                                    <div className="flex flex-wrap gap-1.5">
                                        {report.filters.map((filter, index) => (
                                            <Badge
                                                key={`${filter.field}-${index}`}
                                                variant="secondary"
                                                className="font-normal"
                                            >
                                                {filterFieldLabel(
                                                    source,
                                                    filter.field,
                                                )}{' '}
                                                {options.operators[
                                                    filter.operator
                                                ] ?? filter.operator}{' '}
                                                {filter.value}
                                            </Badge>
                                        ))}
                                    </div>
                                </div>
                            )}

                            <div className="mt-5 space-y-1 border-t border-border/60 pt-4">
                                <Button
                                    variant="ghost"
                                    className="w-full justify-start"
                                    onClick={duplicate}
                                >
                                    <Copy className="size-4" />
                                    Duplicate report
                                </Button>
                                <Button
                                    variant="ghost"
                                    className="w-full justify-start text-destructive hover:text-destructive"
                                    onClick={destroy}
                                >
                                    <Trash2 className="size-4" />
                                    Delete report
                                </Button>
                            </div>
                        </section>

                        <section className="rounded-xl border border-border bg-card p-5 shadow-sm">
                            <div className="flex items-center justify-between">
                                <h2 className="text-sm font-semibold">
                                    Recent runs
                                </h2>
                                <Link
                                    href="/runs"
                                    className="text-xs font-medium text-muted-foreground hover:text-foreground"
                                >
                                    View all
                                </Link>
                            </div>

                            {runs.length === 0 ? (
                                <p className="mt-4 text-sm text-muted-foreground">
                                    This report has not been run yet.
                                </p>
                            ) : (
                                <ul className="mt-4 space-y-4">
                                    {runs.map((run) => (
                                        <li
                                            key={run.id}
                                            className="flex items-start justify-between gap-3"
                                        >
                                            <div className="flex items-start gap-2">
                                                <span
                                                    className={cn(
                                                        'mt-1.5 size-2 shrink-0 rounded-full',
                                                        run.status === 'failed'
                                                            ? 'bg-red-500'
                                                            : 'bg-emerald-500',
                                                    )}
                                                />
                                                <div>
                                                    <p className="text-sm font-medium">
                                                        {formatRelative(
                                                            run.created_at,
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {run.row_count.toLocaleString()}{' '}
                                                        rows · {run.duration_ms}{' '}
                                                        ms
                                                    </p>
                                                </div>
                                            </div>
                                            <RunStatusBadge
                                                status={run.status}
                                            />
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                    </aside>
                </div>
            </div>
        </>
    );
}

function ResultTable({ result }: { result: ReportResult }) {
    const max = Math.max(...result.rows.map((row) => row.value), 1);

    return (
        <div className="max-h-[420px] overflow-y-auto">
            <div className="flex items-center gap-3 border-y border-border/50 bg-muted/30 px-5 py-2 text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
                <span className="w-6">#</span>
                <span className="flex-1">
                    {result.meta.group ?? 'All records'}
                </span>
                <span className="hidden w-32 sm:block">Distribution</span>
                <span className="w-28 text-right">{result.meta.metric}</span>
            </div>

            {result.rows.map((row, index) => (
                <div
                    key={`${row.label}-${index}`}
                    className="flex items-center gap-3 border-b border-border/40 px-5 py-2.5 text-sm last:border-b-0 hover:bg-muted/30"
                >
                    <span className="w-6 text-xs text-muted-foreground">
                        {index + 1}
                    </span>
                    <span className="min-w-0 flex-1 truncate font-medium">
                        {row.label}
                    </span>
                    <div className="hidden w-32 sm:block">
                        <div className="h-1.5 overflow-hidden rounded-full bg-muted">
                            <div
                                className="h-full rounded-full bg-amber-500"
                                style={{
                                    width: `${Math.max((row.value / max) * 100, row.value > 0 ? 4 : 0)}%`,
                                }}
                            />
                        </div>
                    </div>
                    <span className="w-28 text-right font-medium tabular-nums">
                        {formatMetric(row.value, result.meta.format)}
                    </span>
                </div>
            ))}
        </div>
    );
}

function SettingRow({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-start justify-between gap-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="max-w-[60%] text-right font-medium">{value}</dd>
        </div>
    );
}

ReportShow.layout = {
    breadcrumbs: [
        {
            title: 'Reports',
            href: '/reports',
        },
        {
            title: 'Report',
            href: '/reports',
        },
    ],
};
