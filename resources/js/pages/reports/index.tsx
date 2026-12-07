import { Head, Link, router } from '@inertiajs/react';
import {
    CalendarClock,
    ChartNoAxesColumn,
    CircleCheck,
    History,
    Plus,
    RefreshCw,
    Search,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import {
    ScheduleBadge,
    SourceBadge,
    VisualizationBadge,
    visualizationIcons,
} from '@/components/reports/report-badges';
import { StatCard } from '@/components/reports/stat-card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import { formatMetric, formatRelative } from '@/lib/reporting';
import type {
    ReportItem,
    ReportSource,
    ReportStats,
    Visualization,
} from '@/types/reporting';

type PageProps = {
    reports: ReportItem[];
    stats: ReportStats;
    sources: ReportSource[];
};

export default function ReportsIndex({ reports, stats, sources }: PageProps) {
    const [search, setSearch] = useState('');
    const [sourceFilter, setSourceFilter] = useState('all');

    const filtered = useMemo(() => {
        const term = search.trim().toLowerCase();

        return reports.filter((report) => {
            if (sourceFilter !== 'all' && report.data_source !== sourceFilter) {
                return false;
            }

            if (term === '') {
                return true;
            }

            return (
                report.name.toLowerCase().includes(term) ||
                (report.description ?? '').toLowerCase().includes(term)
            );
        });
    }, [reports, search, sourceFilter]);

    return (
        <>
            <Head title="Reports" />

            <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="flex items-center gap-2">
                            <span className="flex size-9 items-center justify-center rounded-lg bg-amber-500/10 text-amber-600 dark:text-amber-400">
                                <ChartNoAxesColumn className="size-5" />
                            </span>
                            <h1 className="text-2xl font-semibold tracking-tight">
                                Reports
                            </h1>
                        </div>
                        <p className="mt-2 text-sm text-muted-foreground">
                            Build, run and schedule reports across your
                            application&apos;s data sources.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <Button variant="outline" asChild>
                            <Link href="/runs">
                                <History className="size-4" />
                                Run history
                            </Link>
                        </Button>
                        <Button asChild>
                            <Link href="/reports/create">
                                <Plus className="size-4" />
                                New report
                            </Link>
                        </Button>
                    </div>
                </div>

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

                <div className="flex flex-col gap-3 rounded-xl border border-border bg-card p-3 shadow-sm sm:flex-row sm:items-center">
                    <div className="relative flex-1">
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder="Search reports…"
                            className="border-0 bg-transparent pl-9 shadow-none focus-visible:ring-0"
                        />
                    </div>

                    <div className="flex items-center gap-2 sm:border-l sm:border-border sm:pl-3">
                        <span className="text-xs whitespace-nowrap text-muted-foreground">
                            Data source
                        </span>
                        <select
                            value={sourceFilter}
                            onChange={(event) =>
                                setSourceFilter(event.target.value)
                            }
                            className="h-8 rounded-md border border-input bg-transparent px-2 text-sm outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                        >
                            <option value="all">All sources</option>
                            {sources.map((source) => (
                                <option key={source.key} value={source.key}>
                                    {source.label}
                                </option>
                            ))}
                        </select>
                    </div>
                </div>

                <div className="flex items-center justify-between text-xs text-muted-foreground">
                    <span>
                        Showing {filtered.length} of {reports.length} reports
                    </span>
                    <span>Sorted by recently updated</span>
                </div>

                {filtered.length === 0 ? (
                    <div className="flex flex-col items-center justify-center rounded-xl border border-dashed border-border bg-card/50 px-6 py-16 text-center">
                        <span className="flex size-12 items-center justify-center rounded-full bg-amber-500/10 text-amber-600 dark:text-amber-400">
                            <ChartNoAxesColumn className="size-6" />
                        </span>
                        <h2 className="mt-4 text-base font-semibold">
                            {reports.length === 0
                                ? 'No reports yet'
                                : 'No reports match your filters'}
                        </h2>
                        <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                            {reports.length === 0
                                ? 'Create your first report to start turning raw data into answers.'
                                : 'Try a different search term or data source.'}
                        </p>
                        {reports.length === 0 ? (
                            <Button asChild className="mt-5">
                                <Link href="/reports/create">
                                    <Plus className="size-4" />
                                    Create a report
                                </Link>
                            </Button>
                        ) : (
                            <Button
                                variant="outline"
                                className="mt-5"
                                onClick={() => {
                                    setSearch('');
                                    setSourceFilter('all');
                                }}
                            >
                                Clear filters
                            </Button>
                        )}
                    </div>
                ) : (
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {filtered.map((report) => (
                            <ReportCard
                                key={report.id}
                                report={report}
                                sources={sources}
                            />
                        ))}
                    </div>
                )}
            </div>
        </>
    );
}

function ReportCard({
    report,
    sources,
}: {
    report: ReportItem;
    sources: ReportSource[];
}) {
    const [running, setRunning] = useState(false);
    const source = sources.find((item) => item.key === report.data_source);
    const Icon =
        visualizationIcons[report.visualization as Visualization] ??
        visualizationIcons.table;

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

    return (
        <div className="flex flex-col rounded-xl border border-border bg-card shadow-sm transition-colors hover:border-amber-500/40">
            <div className="flex items-start justify-between gap-3 p-5 pb-3">
                <div className="flex min-w-0 items-start gap-3">
                    <span className="flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted text-muted-foreground">
                        <Icon className="size-5" />
                    </span>
                    <div className="min-w-0">
                        <Link
                            href={`/reports/${report.id}`}
                            className="line-clamp-1 font-semibold hover:underline"
                        >
                            {report.name}
                        </Link>
                        <p className="mt-1 line-clamp-2 text-xs text-muted-foreground">
                            {report.description ?? 'No description'}
                        </p>
                    </div>
                </div>
                {report.is_scheduled && (
                    <ScheduleBadge
                        frequency={report.schedule_frequency}
                        className="hidden shrink-0 lg:inline-flex"
                    />
                )}
            </div>

            <div className="px-5">
                <div className="rounded-lg border border-border/60 bg-muted/40 p-3">
                    <p className="text-[10px] font-medium tracking-wider text-muted-foreground uppercase">
                        {report.summary?.label ?? 'Latest value'}
                    </p>
                    <p className="mt-1 text-xl font-semibold tracking-tight">
                        {report.summary
                            ? formatMetric(
                                  report.summary.value,
                                  report.meta?.format,
                              )
                            : 'Not run yet'}
                    </p>
                    <p className="mt-0.5 text-[11px] text-muted-foreground">
                        {report.meta
                            ? `${report.meta.date_range} · ${report.meta.matched.toLocaleString()} records`
                            : 'Run this report to see results'}
                    </p>
                </div>
            </div>

            <div className="mt-4 flex flex-wrap items-center gap-1.5 px-5">
                <SourceBadge label={source?.label ?? report.data_source} />
                <VisualizationBadge visualization={report.visualization} />
            </div>

            <div className="mt-auto flex items-center justify-between gap-2 border-t border-border/60 p-3 px-4">
                <span className="text-xs text-muted-foreground">
                    {formatRelative(report.last_run_at)}
                </span>
                <div className="flex items-center gap-1">
                    <Button
                        variant="ghost"
                        size="sm"
                        onClick={run}
                        disabled={running}
                    >
                        {running ? (
                            <Spinner className="size-3.5" />
                        ) : (
                            <RefreshCw className="size-3.5" />
                        )}
                        Run
                    </Button>
                    <Button variant="outline" size="sm" asChild>
                        <Link href={`/reports/${report.id}`}>Open</Link>
                    </Button>
                </div>
            </div>
        </div>
    );
}

ReportsIndex.layout = {
    breadcrumbs: [
        {
            title: 'Reports',
            href: '/reports',
        },
    ],
};
