import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, CircleX, Clock, History, RefreshCw } from 'lucide-react';
import {
    RunStatusBadge,
    visualizationIcons,
} from '@/components/reports/report-badges';
import { StatCard } from '@/components/reports/stat-card';
import { Button } from '@/components/ui/button';
import { formatDateTime, formatRelative } from '@/lib/reporting';
import type { RunHistoryItem, Visualization } from '@/types/reporting';

type PageProps = {
    runs: RunHistoryItem[];
    stats: {
        total: number;
        today: number;
        failed: number;
        avg_duration: number;
    };
};

export default function ReportRuns({ runs, stats }: PageProps) {
    return (
        <>
            <Head title="Run history" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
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
                        <div>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                Run history
                            </h1>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Every report execution, newest first.
                            </p>
                        </div>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/reports">All reports</Link>
                        </Button>
                        <Button asChild>
                            <Link href="/reports/create">New report</Link>
                        </Button>
                    </div>
                </div>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Total runs"
                        value={stats.total}
                        hint="All time"
                        icon={History}
                        tone="amber"
                    />
                    <StatCard
                        label="Runs today"
                        value={stats.today}
                        hint="Since midnight"
                        icon={RefreshCw}
                        tone="violet"
                    />
                    <StatCard
                        label="Failures"
                        value={stats.failed}
                        hint="Last 30 days"
                        icon={CircleX}
                        tone="sky"
                    />
                    <StatCard
                        label="Avg duration"
                        value={`${stats.avg_duration} ms`}
                        hint="Per execution"
                        icon={Clock}
                        tone="emerald"
                    />
                </div>

                <div className="overflow-hidden rounded-xl border border-border bg-card shadow-sm">
                    <div className="hidden grid-cols-[minmax(0,2fr)_1fr_1fr_0.8fr_0.8fr_1fr] gap-4 border-b border-border/60 bg-muted/30 px-5 py-3 text-[11px] font-medium tracking-wider text-muted-foreground uppercase md:grid">
                        <span>Report</span>
                        <span>Status</span>
                        <span>Rows</span>
                        <span>Duration</span>
                        <span>Run by</span>
                        <span className="text-right">When</span>
                    </div>

                    {runs.length === 0 ? (
                        <div className="flex flex-col items-center justify-center px-6 py-16 text-center">
                            <History className="size-8 text-muted-foreground" />
                            <h2 className="mt-3 text-sm font-semibold">
                                No runs yet
                            </h2>
                            <p className="mt-1 text-sm text-muted-foreground">
                                Run a report to see its execution history here.
                            </p>
                        </div>
                    ) : (
                        <ul className="divide-y divide-border/60">
                            {runs.map((run) => {
                                const Icon =
                                    visualizationIcons[
                                        (run.visualization ??
                                            'table') as Visualization
                                    ] ?? visualizationIcons.table;

                                return (
                                    <li
                                        key={run.id}
                                        className="grid gap-3 px-5 py-4 text-sm transition-colors hover:bg-muted/30 md:grid-cols-[minmax(0,2fr)_1fr_1fr_0.8fr_0.8fr_1fr] md:items-center md:gap-4"
                                    >
                                        <div className="flex min-w-0 items-center gap-3">
                                            <span className="flex size-8 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                                <Icon className="size-4" />
                                            </span>
                                            <div className="min-w-0">
                                                <Link
                                                    href={`/reports/${run.report_id}`}
                                                    className="block truncate font-medium hover:underline"
                                                >
                                                    {run.report_name}
                                                </Link>
                                                <span className="text-xs text-muted-foreground capitalize">
                                                    {run.data_source?.replace(
                                                        /_/g,
                                                        ' ',
                                                    ) ?? 'Data source'}
                                                </span>
                                            </div>
                                        </div>

                                        <div className="flex items-center gap-2 md:block">
                                            <span className="text-xs text-muted-foreground md:hidden">
                                                Status
                                            </span>
                                            <RunStatusBadge
                                                status={run.status}
                                            />
                                        </div>

                                        <div>
                                            <span className="text-xs text-muted-foreground md:hidden">
                                                Rows ·{' '}
                                            </span>
                                            {run.row_count.toLocaleString()}
                                        </div>

                                        <div>
                                            <span className="text-xs text-muted-foreground md:hidden">
                                                Duration ·{' '}
                                            </span>
                                            {run.duration_ms} ms
                                        </div>

                                        <div className="truncate text-muted-foreground">
                                            {run.user ?? 'System'}
                                        </div>

                                        <div
                                            className="text-left text-muted-foreground md:text-right"
                                            title={formatDateTime(
                                                run.created_at,
                                            )}
                                        >
                                            {formatRelative(run.created_at)}
                                        </div>

                                        {run.error && (
                                            <div className="rounded-md bg-red-500/10 px-3 py-2 text-xs text-red-600 md:col-span-6 dark:text-red-400">
                                                {run.error}
                                            </div>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )}
                </div>
            </div>
        </>
    );
}

ReportRuns.layout = {
    breadcrumbs: [
        {
            title: 'Reports',
            href: '/reports',
        },
        {
            title: 'Run history',
            href: '/runs',
        },
    ],
};
