export type Visualization = 'table' | 'bar' | 'line' | 'pie';

export type ReportSourceField = {
    key: string;
    label: string;
    type: 'string' | 'number' | 'date';
};

export type ReportMetric = {
    key: string;
    label: string;
    format: string;
};

export type ReportGrouping = {
    key: string;
    label: string;
};

export type ReportSource = {
    key: string;
    label: string;
    description: string;
    fields: ReportSourceField[];
    metrics: ReportMetric[];
    groupings: ReportGrouping[];
    default_metric: string;
    default_grouping: string | null;
};

export type ReportFormOptions = {
    sources: ReportSource[];
    dateRanges: Record<string, string>;
    operators: Record<string, string>;
    frequencies: Record<string, string>;
    visualizations: Record<string, string>;
};

export type ReportFilter = {
    field: string;
    operator: string;
    value: string;
};

export type ReportSummary = {
    value: number;
    label: string;
};

export type ReportMeta = {
    source: string;
    metric: string;
    group: string | null;
    format: string;
    date_range: string;
    matched: number;
    filters: number;
};

export type ReportResult = {
    rows: { label: string; value: number }[];
    summary: ReportSummary;
    meta: ReportMeta;
};

export type ReportItem = {
    id: number;
    name: string;
    description: string | null;
    data_source: string;
    visualization: Visualization;
    is_scheduled: boolean;
    schedule_frequency: string | null;
    last_run_at: string | null;
    updated_at?: string | null;
    runs_count: number;
    owner: string | null;
    summary: ReportSummary | null;
    meta: ReportMeta | null;
};

export type ReportDetail = ReportItem & {
    metric: string;
    group_by: string | null;
    date_range: string;
    filters: ReportFilter[];
    recipients: string | null;
    created_at?: string | null;
};

export type ReportRunItem = {
    id: number;
    status: string;
    duration_ms: number;
    row_count: number;
    error?: string | null;
    created_at: string | null;
};

export type RunHistoryItem = ReportRunItem & {
    report_id: number;
    report_name: string;
    data_source?: string | null;
    visualization?: Visualization | null;
    user?: string | null;
};

export type ReportStats = {
    reports: number;
    runs_7d: number;
    scheduled: number;
    success_rate: number;
};
