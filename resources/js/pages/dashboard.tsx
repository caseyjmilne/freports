import { Head, Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    CalendarClock,
    ChartNoAxesColumn,
    CircleCheck,
    History,
    Play,
    Plus,
    RefreshCw,
    Sparkles,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { ReportChart } from '@/components/reports/report-chart';
import {
    RunStatusBadge,
    visualizationIcons,
} from '@/components/reports/report-badges';
import { StatCard } from '@/components/reports/stat-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatMetric, formatRelative, scheduleLabel } from '@/lib/reporting';
import type {
    ReportMeta,
    ReportStats,
    ReportSummary,
    Visualization,
} from '@/types/reporting';

type RecentReport = {
    id: number;
    name: string;
    description: string | null;
    data_source: string;
    visualization: Visualization;
    is_scheduled: boolean;
    schedule_frequency: string | null;
    last_run_at: string | null;
    runs_count: number;
    summary: ReportSummary | null;
    meta: ReportMeta | null;
};

type RecentRun = {
    id: number;
    report_id: number;
    report_name: string | null;
    data_source: string | null;
    status: string;
    duration_ms: number;
    row_count: number;
    created_at: string | null;
};

type ScheduledReport = {
    id: number;
    name: string;
    schedule_frequency: string | null;
    recipients: string | null;
    last_run_at: string | null;
};

type PageProps = {
    stats: ReportStats;
    activity: { date: string; label: string; count: number }[];
    recentReports: RecentReport[];
    recentRuns: RecentRun[];
    scheduledReports: ScheduledReport[];
    totals: { runs: number; orders: number };
};

export default function Dashboard({
    stats,
    activity,
    recentReports,
    recentRuns,
    scheduledReports,
    totals,
}: PageProps) {
    const totalActivity = activity.reduce((sum, day) => sum + day.count, 0);

    return (
        <>
            <Head title="Dashboard" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <section className="relative overflow-hidden rounded-2xl border border-amber-500/20 bg-gradient-to-br from-amber-500/15 via-card to-card p-6 shadow-sm sm:p-8">
                    <div className="pointer-events-none absolute -top-16 -right-16 size-56 rounded-full bg-amber-500/10 blur-2xl" />
                    <div className="pointer-events-none absolute right-24 -bottom-24 size-40 rounded-full bg-amber-500/10 blur-2xl" />

                    <div className="relative flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                        <div className="max-w-2xl">
                            <div className="flex flex-wrap items-center gap-2">
                                <Badge
                                    variant="outline"
                                    className="gap-1.5 border-amber-500/40 bg-amber-500/10 font-normal text-amber-700 dark:text-amber-400"
                                >
                                    <Sparkles className="size-3" />
                                    Filament Reporter
                                </Badge>
                                <span className="text-xs text-muted-foreground">
                                    {totals.runs.toLocaleString()} runs ·{' '}
                                    {stats.reports} reports
                                </span>
                            </div>

                            <h1 className="mt-4 text-3xl font-semibold tracking-tight">
                                Reports that answer questions.
                            </h1>
                            <p className="mt-2 text-sm text-muted-foreground sm:text-base">
                                Build a report from any data source, choose how
                                it is grouped and visualised, then run it on
                                demand or on a schedule.
                            </p>

                            <div className="mt-5 flex flex-wrap items-center gap-2">
                                <Button asChild>
                                    <Link href="/reports/create">
                                        <Plus className="size-4" />
                                        New report
                                    </Link>
                                </Button>
                                <Button variant="outline" asChild>
                                    <Link href="/reports">
                                        <ChartNoAxesColumn className="size-4" />
                                        Browse reports
                                    </Link>
                                </Button>
                                <Button variant="ghost" asChild>
                                    <Link href="/runs">
                                        <History className="size-4" />
                                        Run history
                                    </Link>
                                </Button>
                            </div>
                        </div>

                        <div className="grid grid-cols-2 gap-3 sm:flex lg:shrink-0">
                            <div className="rounded-xl border border-border/60 bg-background/60 px-4 py-3 backdrop-blur">
                                <p className="text-[10px] tracking-wider text-muted-foreground uppercase">
                                    Runs / 14 days
                                </p>
                                <p className="mt-1 text-xl font-semibold">
                                    {totalActivity}
                                </p>
                            </div>
                            <div className="rounded-xl border border-border/60 bg-background/60 px-4 py-3 backdrop-blur">
                                <p className="text-[10px] tracking-wider text-muted-foreground uppercase">
                                    Records scanned
                                </p>
                                <p className="mt-1 text-xl font-semibold">
                                    {totals.orders.toLocaleString()}
                                </p>
                            </div>
                        </div>
                    </div>
                </section>

                <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <StatCard
                        label="Saved reports"
                        value={stats.reports}
                        hint={`${stats.scheduled} on a schedule`}
                        icon={ChartNoAxesColumn}
                        tone="amber"
                    />
                    <StatCard
                        label="Runs this week"
                        value={stats.runs_7d}
                        hint="Across all reports"
                        icon={RefreshCw}
                        tone="violet"
                    />
                    <StatCard
                        label="Scheduled"
                        value={stats.scheduled}
                        hint="Recurring deliveries"
                        icon={CalendarClock}
                        tone="sky"
                    />
                    <StatCard
                        label="Success rate"
                        value={`${stats.success_rate}%`}
                        hint="Last 30 days"
                        icon={CircleCheck}
                        tone="emerald"
                    />
                </div>

                <div className="grid items-start gap-4 lg:grid-cols-3">
                    <Panel
                        title="Run activity"
                        description="Report executions over the last 14 days."
                        className="lg:col-span-2"
                        action={
                            <Link
                                href="/runs"
                                className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground"
                            >
                                View history
                                <ArrowUpRight className="size-3" />
                            </Link>
                        }
                    >
                        <ReportChart
                            rows={activity.map((day) => ({
                                label: day.label,
                                value: day.count,
                            }))}
                            visualization="bar"
                            format="number"
                            className="max-h-64"
                        />
                    </Panel>

                    <Panel
                        title="Recent reports"
                        description="Jump back into your latest work."
                        action={
                            <Link
                                href="/reports"
                                className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground"
                            >
                                All reports
                                <ArrowUpRight className="size-3" />
                            </Link>
                        }
                    >
                        {recentReports.length === 0 ? (
                            <EmptyRow text="No reports yet." />
                        ) : (
                            <ul className="space-y-1">
                                {recentReports.map((report) => {
                                    const Icon =
                                        visualizationIcons[
                                            report.visualization
                                        ] ?? visualizationIcons.table;

                                    return (
                                        <li key={report.id}>
                                            <Link
                                                href={`/reports/${report.id}`}
                                                className="-mx-2 flex items-center gap-3 rounded-lg px-2 py-2 transition-colors hover:bg-muted/60"
                                            >
                                                <span className="flex size-9 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground">
                                                    <Icon className="size-4" />
                                                </span>
                                                <div className="min-w-0 flex-1">
                                                    <p className="truncate text-sm font-medium">
                                                        {report.name}
                                                    </p>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {report.meta?.source ??
                                                            report.data_source}{' '}
                                                        ·{' '}
                                                        {formatRelative(
                                                            report.last_run_at,
                                                        )}
                                                    </p>
                                                </div>
                                                <span className="text-sm font-medium whitespace-nowrap">
                                                    {report.summary
                                                        ? formatMetric(
                                                              report.summary
                                                                  .value,
                                                              report.meta
                                                                  ?.format,
                                                          )
                                                        : '—'}
                                                </span>
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Panel>

                    <Panel
                        title="Recent runs"
                        description="The latest executions across all reports."
                        className="lg:col-span-2"
                        action={
                            <Link
                                href="/runs"
                                className="inline-flex items-center gap-1 text-xs font-medium text-muted-foreground hover:text-foreground"
                            >
                                View all
                                <ArrowUpRight className="size-3" />
                            </Link>
                        }
                    >
                        {recentRuns.length === 0 ? (
                            <EmptyRow text="No runs yet. Run a report to get started." />
                        ) : (
                            <ul className="divide-y divide-border/60">
                                {recentRuns.map((run) => (
                                    <li
                                        key={run.id}
                                        className="flex items-center gap-3 py-3 first:pt-0 last:pb-0"
                                    >
                                        <span
                                            className={
                                                run.status === 'failed'
                                                    ? 'size-2 shrink-0 rounded-full bg-red-500'
                                                    : 'size-2 shrink-0 rounded-full bg-emerald-500'
                                            }
                                        />
                                        <div className="min-w-0 flex-1">
                                            <Link
                                                href={`/reports/${run.report_id}`}
                                                className="block truncate text-sm font-medium hover:underline"
                                            >
                                                {run.report_name ??
                                                    'Deleted report'}
                                            </Link>
                                            <p className="text-xs text-muted-foreground">
                                                {run.row_count.toLocaleString()}{' '}
                                                rows · {run.duration_ms} ms ·{' '}
                                                {run.data_source ?? 'data'}
                                            </p>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-3">
                                            <RunStatusBadge
                                                status={run.status}
                                            />
                                            <span className="hidden w-16 text-right text-xs text-muted-foreground sm:block">
                                                {formatRelative(run.created_at)}
                                            </span>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>

                    <Panel
                        title="Scheduled"
                        description="Reports delivered automatically."
                        action={
                            <Badge
                                variant="outline"
                                className="font-normal text-muted-foreground"
                            >
                                {scheduledReports.length}
                            </Badge>
                        }
                    >
                        {scheduledReports.length === 0 ? (
                            <EmptyRow text="Nothing scheduled yet." />
                        ) : (
                            <ul className="space-y-2">
                                {scheduledReports.map((report) => (
                                    <li key={report.id}>
                                        <Link
                                            href={`/reports/${report.id}`}
                                            className="-mx-2 flex items-start gap-3 rounded-lg px-2 py-2 transition-colors hover:bg-muted/60"
                                        >
                                            <span className="mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-md bg-amber-500/10 text-amber-600 dark:text-amber-400">
                                                <CalendarClock className="size-4" />
                                            </span>
                                            <div className="min-w-0 flex-1">
                                                <p className="truncate text-sm font-medium">
                                                    {report.name}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {scheduleLabel(
                                                        report.schedule_frequency,
                                                    )}
                                                    {report.recipients
                                                        ? ` · ${report.recipients}`
                                                        : ''}
                                                </p>
                                            </div>
                                        </Link>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </Panel>
                </div>
            </div>
        </>
    );
}

function Panel({
    title,
    description,
    action,
    className,
    children,
}: {
    title: string;
    description: string;
    action?: ReactNode;
    className?: string;
    children: ReactNode;
}) {
    return (
        <section
            className={`rounded-xl border border-border bg-card p-5 shadow-sm ${className ?? ''}`}
        >
            <div className="mb-4 flex items-start justify-between gap-3">
                <div>
                    <h2 className="text-sm font-semibold">{title}</h2>
                    <p className="mt-0.5 text-xs text-muted-foreground">
                        {description}
                    </p>
                </div>
                {action}
            </div>
            {children}
        </section>
    );
}

function EmptyRow({ text }: { text: string }) {
    return (
        <div className="flex flex-col items-center justify-center rounded-lg border border-dashed border-border px-4 py-8 text-center">
            <Play className="size-5 text-muted-foreground" />
            <p className="mt-2 text-sm text-muted-foreground">{text}</p>
        </div>
    );
}

Dashboard.layout = {
    breadcrumbs: [
        {
            title: 'Dashboard',
            href: '/dashboard',
        },
    ],
};
