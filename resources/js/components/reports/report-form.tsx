import { Link, useForm } from '@inertiajs/react';
import {
    ArrowLeft,
    CalendarClock,
    Plus,
    SlidersHorizontal,
    Trash2,
} from 'lucide-react';
import type { FormEvent, ReactNode } from 'react';
import InputError from '@/components/input-error';
import { visualizationIcons } from '@/components/reports/report-badges';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { scheduleLabel } from '@/lib/reporting';
import { cn } from '@/lib/utils';
import type {
    ReportDetail,
    ReportFilter,
    ReportFormOptions,
    Visualization,
} from '@/types/reporting';

const selectClass =
    'h-9 w-full rounded-md border border-input bg-transparent px-3 text-sm shadow-xs outline-none transition-[color,box-shadow] focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-input/30';

type FormData = {
    name: string;
    description: string;
    data_source: string;
    visualization: Visualization;
    metric: string;
    group_by: string;
    date_range: string;
    filters: ReportFilter[];
    is_scheduled: boolean;
    schedule_frequency: string;
    recipients: string;
};

export default function ReportForm({
    options,
    report,
}: {
    options: ReportFormOptions;
    report?: ReportDetail;
}) {
    const defaultSource = options.sources[0];

    const form = useForm<FormData>(
        report
            ? {
                  name: report.name,
                  description: report.description ?? '',
                  data_source: report.data_source,
                  visualization: report.visualization,
                  metric: report.metric,
                  group_by: report.group_by ?? 'none',
                  date_range: report.date_range,
                  filters: report.filters ?? [],
                  is_scheduled: report.is_scheduled,
                  schedule_frequency: report.schedule_frequency ?? 'weekly',
                  recipients: report.recipients ?? '',
              }
            : {
                  name: '',
                  description: '',
                  data_source: defaultSource.key,
                  visualization: 'line',
                  metric: defaultSource.default_metric,
                  group_by: defaultSource.default_grouping ?? 'none',
                  date_range: 'last_30_days',
                  filters: [],
                  is_scheduled: false,
                  schedule_frequency: 'weekly',
                  recipients: '',
              },
    );

    const source =
        options.sources.find((item) => item.key === form.data.data_source) ??
        defaultSource;
    const fieldErrors = form.errors as Record<string, string | undefined>;

    const metric = source.metrics.find((item) => item.key === form.data.metric);
    const grouping = source.groupings.find(
        (item) => item.key === form.data.group_by,
    );

    const changeSource = (key: string) => {
        const next =
            options.sources.find((item) => item.key === key) ?? defaultSource;

        form.setData({
            ...form.data,
            data_source: next.key,
            metric: next.default_metric,
            group_by: next.default_grouping ?? 'none',
            filters: [],
        });
    };

    const addFilter = () => {
        form.setData('filters', [
            ...form.data.filters,
            {
                field: source.fields[0]?.key ?? 'status',
                operator: 'equals',
                value: '',
            },
        ]);
    };

    const updateFilter = (index: number, patch: Partial<ReportFilter>) => {
        form.setData(
            'filters',
            form.data.filters.map((filter, filterIndex) =>
                filterIndex === index ? { ...filter, ...patch } : filter,
            ),
        );
    };

    const removeFilter = (index: number) => {
        form.setData(
            'filters',
            form.data.filters.filter((_, filterIndex) => filterIndex !== index),
        );
    };

    const submit = (event: FormEvent) => {
        event.preventDefault();

        form.transform((data) => ({
            ...data,
            description:
                data.description.trim() === '' ? null : data.description,
            group_by: data.group_by === 'none' ? null : data.group_by,
        }));

        if (report) {
            form.patch(`/reports/${report.id}`, { preserveScroll: true });
        } else {
            form.post('/reports', { preserveScroll: true });
        }
    };

    return (
        <div className="flex flex-1 flex-col gap-6 p-4 md:p-6">
            <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div className="flex items-start gap-2">
                    <Button
                        variant="ghost"
                        size="icon"
                        asChild
                        className="mt-0.5"
                    >
                        <Link
                            href={report ? `/reports/${report.id}` : '/reports'}
                        >
                            <ArrowLeft className="size-4" />
                            <span className="sr-only">Back</span>
                        </Link>
                    </Button>
                    <div>
                        <p className="text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
                            Report builder
                        </p>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            {report ? 'Edit report' : 'New report'}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {report
                                ? 'Adjust the data, filters or schedule. Saving re-runs the report.'
                                : 'Pick a data source, choose a metric and decide how the result should be visualised.'}
                        </p>
                    </div>
                </div>

                <div className="flex items-center gap-2 sm:shrink-0">
                    <Button variant="outline" asChild>
                        <Link
                            href={report ? `/reports/${report.id}` : '/reports'}
                        >
                            Cancel
                        </Link>
                    </Button>
                    <Button
                        type="submit"
                        form="report-form"
                        disabled={form.processing}
                    >
                        {report ? 'Save changes' : 'Create report'}
                    </Button>
                </div>
            </div>

            <form
                id="report-form"
                onSubmit={submit}
                className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_340px]"
            >
                <div className="space-y-6">
                    <Section
                        title="Report details"
                        description="Give the report a clear name so your team knows what it measures."
                    >
                        <div className="grid gap-2">
                            <Label htmlFor="name">Name</Label>
                            <Input
                                id="name"
                                value={form.data.name}
                                onChange={(event) =>
                                    form.setData('name', event.target.value)
                                }
                                placeholder="e.g. Monthly revenue by country"
                                autoFocus
                            />
                            <InputError message={form.errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="description">
                                Description{' '}
                                <span className="font-normal text-muted-foreground">
                                    (optional)
                                </span>
                            </Label>
                            <textarea
                                id="description"
                                value={form.data.description}
                                onChange={(event) =>
                                    form.setData(
                                        'description',
                                        event.target.value,
                                    )
                                }
                                rows={2}
                                placeholder="What should the reader take away from this report?"
                                className="w-full resize-none rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs transition-[color,box-shadow] outline-none focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50 dark:bg-input/30"
                            />
                            <InputError message={form.errors.description} />
                        </div>
                    </Section>

                    <Section
                        title="Data"
                        description="Reports aggregate a data source into a single metric, optionally grouped."
                    >
                        <div className="grid gap-4 sm:grid-cols-2">
                            <div className="grid gap-2">
                                <Label htmlFor="data_source">Data source</Label>
                                <select
                                    id="data_source"
                                    value={form.data.data_source}
                                    onChange={(event) =>
                                        changeSource(event.target.value)
                                    }
                                    className={selectClass}
                                >
                                    {options.sources.map((item) => (
                                        <option key={item.key} value={item.key}>
                                            {item.label}
                                        </option>
                                    ))}
                                </select>
                                <p className="text-xs text-muted-foreground">
                                    {source.description}
                                </p>
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="metric">Metric</Label>
                                <select
                                    id="metric"
                                    value={form.data.metric}
                                    onChange={(event) =>
                                        form.setData(
                                            'metric',
                                            event.target.value,
                                        )
                                    }
                                    className={selectClass}
                                >
                                    {source.metrics.map((item) => (
                                        <option key={item.key} value={item.key}>
                                            {item.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.metric} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="group_by">Group by</Label>
                                <select
                                    id="group_by"
                                    value={form.data.group_by}
                                    onChange={(event) =>
                                        form.setData(
                                            'group_by',
                                            event.target.value,
                                        )
                                    }
                                    className={selectClass}
                                >
                                    <option value="none">No grouping</option>
                                    {source.groupings.map((item) => (
                                        <option key={item.key} value={item.key}>
                                            {item.label}
                                        </option>
                                    ))}
                                </select>
                                <InputError message={form.errors.group_by} />
                            </div>

                            <div className="grid gap-2">
                                <Label htmlFor="date_range">Date range</Label>
                                <select
                                    id="date_range"
                                    value={form.data.date_range}
                                    onChange={(event) =>
                                        form.setData(
                                            'date_range',
                                            event.target.value,
                                        )
                                    }
                                    className={selectClass}
                                >
                                    {Object.entries(options.dateRanges).map(
                                        ([key, label]) => (
                                            <option key={key} value={key}>
                                                {label}
                                            </option>
                                        ),
                                    )}
                                </select>
                                <InputError message={form.errors.date_range} />
                            </div>
                        </div>
                    </Section>

                    <Section
                        title="Visualisation"
                        description="Choose how the grouped result should be displayed."
                    >
                        <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                            {Object.entries(options.visualizations).map(
                                ([key, label]) => {
                                    const Icon =
                                        visualizationIcons[
                                            key as Visualization
                                        ];
                                    const selected =
                                        form.data.visualization === key;

                                    return (
                                        <button
                                            key={key}
                                            type="button"
                                            onClick={() =>
                                                form.setData(
                                                    'visualization',
                                                    key as Visualization,
                                                )
                                            }
                                            className={cn(
                                                'flex flex-col items-start gap-2 rounded-lg border p-3 text-left text-sm transition-colors',
                                                selected
                                                    ? 'border-amber-500/60 bg-amber-500/10 ring-1 ring-amber-500/30'
                                                    : 'border-border hover:bg-accent/60',
                                            )}
                                        >
                                            <Icon
                                                className={cn(
                                                    'size-4',
                                                    selected
                                                        ? 'text-amber-600 dark:text-amber-400'
                                                        : 'text-muted-foreground',
                                                )}
                                            />
                                            <span className="font-medium">
                                                {label}
                                            </span>
                                        </button>
                                    );
                                },
                            )}
                        </div>
                        <InputError message={form.errors.visualization} />
                    </Section>

                    <Section
                        title="Filters"
                        description="Narrow the records before the metric is calculated. Filters are optional."
                    >
                        {form.data.filters.length === 0 ? (
                            <div className="flex flex-col items-start gap-3 rounded-lg border border-dashed border-border p-4 sm:flex-row sm:items-center sm:justify-between">
                                <div className="flex items-start gap-2 text-sm text-muted-foreground">
                                    <SlidersHorizontal className="mt-0.5 size-4" />
                                    <span>
                                        No filters. Every record in the date
                                        range is included.
                                    </span>
                                </div>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addFilter}
                                >
                                    <Plus className="size-4" />
                                    Add filter
                                </Button>
                            </div>
                        ) : (
                            <div className="space-y-3">
                                {form.data.filters.map((filter, index) => (
                                    <div
                                        key={index}
                                        className="rounded-lg border border-border bg-muted/30 p-3"
                                    >
                                        <div className="grid gap-2 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-center">
                                            <select
                                                value={filter.field}
                                                onChange={(event) =>
                                                    updateFilter(index, {
                                                        field: event.target
                                                            .value,
                                                    })
                                                }
                                                className={selectClass}
                                                aria-label="Filter field"
                                            >
                                                {source.fields.map((field) => (
                                                    <option
                                                        key={field.key}
                                                        value={field.key}
                                                    >
                                                        {field.label}
                                                    </option>
                                                ))}
                                            </select>
                                            <select
                                                value={filter.operator}
                                                onChange={(event) =>
                                                    updateFilter(index, {
                                                        operator:
                                                            event.target.value,
                                                    })
                                                }
                                                className={selectClass}
                                                aria-label="Filter operator"
                                            >
                                                {Object.entries(
                                                    options.operators,
                                                ).map(([key, label]) => (
                                                    <option
                                                        key={key}
                                                        value={key}
                                                    >
                                                        {label}
                                                    </option>
                                                ))}
                                            </select>
                                            <Input
                                                value={filter.value}
                                                onChange={(event) =>
                                                    updateFilter(index, {
                                                        value: event.target
                                                            .value,
                                                    })
                                                }
                                                placeholder="Value"
                                                aria-label="Filter value"
                                            />
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                onClick={() =>
                                                    removeFilter(index)
                                                }
                                                aria-label="Remove filter"
                                            >
                                                <Trash2 className="size-4" />
                                            </Button>
                                        </div>
                                        <InputError
                                            message={
                                                fieldErrors[
                                                    `filters.${index}.value`
                                                ]
                                            }
                                        />
                                    </div>
                                ))}

                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={addFilter}
                                >
                                    <Plus className="size-4" />
                                    Add filter
                                </Button>
                            </div>
                        )}
                        <InputError message={form.errors.filters} />
                    </Section>

                    <Section
                        title="Schedule"
                        description="Deliver this report to your team on a recurring cadence."
                        icon={<CalendarClock className="size-4" />}
                    >
                        <label className="flex cursor-pointer items-start gap-3 rounded-lg border border-border p-4">
                            <Checkbox
                                checked={form.data.is_scheduled}
                                onCheckedChange={(checked) =>
                                    form.setData(
                                        'is_scheduled',
                                        checked === true,
                                    )
                                }
                                className="mt-0.5"
                            />
                            <span>
                                <span className="block text-sm font-medium">
                                    Schedule this report
                                </span>
                                <span className="block text-xs text-muted-foreground">
                                    {form.data.is_scheduled
                                        ? scheduleLabel(
                                              form.data.schedule_frequency,
                                          )
                                        : 'Unscheduled reports are run on demand.'}
                                </span>
                            </span>
                        </label>

                        {form.data.is_scheduled && (
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label htmlFor="schedule_frequency">
                                        Frequency
                                    </Label>
                                    <select
                                        id="schedule_frequency"
                                        value={form.data.schedule_frequency}
                                        onChange={(event) =>
                                            form.setData(
                                                'schedule_frequency',
                                                event.target.value,
                                            )
                                        }
                                        className={selectClass}
                                    >
                                        {Object.entries(
                                            options.frequencies,
                                        ).map(([key, label]) => (
                                            <option key={key} value={key}>
                                                {label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError
                                        message={form.errors.schedule_frequency}
                                    />
                                </div>

                                <div className="grid gap-2">
                                    <Label htmlFor="recipients">
                                        Recipients
                                    </Label>
                                    <Input
                                        id="recipients"
                                        value={form.data.recipients}
                                        onChange={(event) =>
                                            form.setData(
                                                'recipients',
                                                event.target.value,
                                            )
                                        }
                                        placeholder="finance@acme.test"
                                    />
                                    <InputError
                                        message={form.errors.recipients}
                                    />
                                </div>
                            </div>
                        )}
                    </Section>
                </div>

                <aside className="space-y-4 lg:sticky lg:top-6">
                    <div className="rounded-xl border border-border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold">
                            Report summary
                        </h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            How the finished report is configured.
                        </p>

                        <dl className="mt-4 space-y-3 text-sm">
                            <SummaryRow label="Source" value={source.label} />
                            <SummaryRow
                                label="Metric"
                                value={metric?.label ?? '—'}
                            />
                            <SummaryRow
                                label="Grouping"
                                value={grouping?.label ?? 'No grouping'}
                            />
                            <SummaryRow
                                label="Date range"
                                value={
                                    options.dateRanges[form.data.date_range] ??
                                    form.data.date_range
                                }
                            />
                            <SummaryRow
                                label="Visualisation"
                                value={
                                    options.visualizations[
                                        form.data.visualization
                                    ] ?? form.data.visualization
                                }
                            />
                            <SummaryRow
                                label="Schedule"
                                value={
                                    form.data.is_scheduled
                                        ? scheduleLabel(
                                              form.data.schedule_frequency,
                                          )
                                        : 'On demand'
                                }
                            />
                        </dl>

                        <div className="mt-4 rounded-lg bg-muted/60 p-3 text-xs text-muted-foreground">
                            The report runs immediately when saved, so results
                            are ready the moment you open it.
                        </div>
                    </div>

                    <div className="rounded-xl border border-border bg-card p-5 shadow-sm">
                        <h2 className="text-sm font-semibold">
                            Available fields
                        </h2>
                        <p className="mt-1 text-xs text-muted-foreground">
                            Fields in the {source.label.toLowerCase()} source
                            that can be filtered on.
                        </p>
                        <div className="mt-3 flex flex-wrap gap-1.5">
                            {source.fields.map((field) => (
                                <Badge
                                    key={field.key}
                                    variant="secondary"
                                    className="font-normal"
                                >
                                    {field.label}
                                </Badge>
                            ))}
                        </div>
                    </div>

                    {form.hasErrors && (
                        <div className="rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm text-destructive">
                            Please fix the highlighted fields before saving.
                        </div>
                    )}
                </aside>
            </form>
        </div>
    );
}

function Section({
    title,
    description,
    icon,
    children,
}: {
    title: string;
    description: string;
    icon?: ReactNode;
    children: ReactNode;
}) {
    return (
        <section className="rounded-xl border border-border bg-card p-5 shadow-sm sm:p-6">
            <div className="mb-5 flex items-start gap-2">
                {icon && (
                    <span className="mt-0.5 text-muted-foreground">{icon}</span>
                )}
                <div>
                    <h2 className="text-sm font-semibold">{title}</h2>
                    <p className="mt-1 text-xs text-muted-foreground">
                        {description}
                    </p>
                </div>
            </div>
            <div className="space-y-4">{children}</div>
        </section>
    );
}

function SummaryRow({ label, value }: { label: string; value: string }) {
    return (
        <div className="flex items-start justify-between gap-3">
            <dt className="text-muted-foreground">{label}</dt>
            <dd className="text-right font-medium">{value}</dd>
        </div>
    );
}
