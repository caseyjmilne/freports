import type { ReportSource, Visualization } from '@/types/reporting';

export function formatMetric(value: number, format: string = 'number'): string {
    if (format === 'currency') {
        return new Intl.NumberFormat('en-US', {
            style: 'currency',
            currency: 'USD',
            maximumFractionDigits: 0,
        }).format(value);
    }

    return new Intl.NumberFormat('en-US', {
        maximumFractionDigits: value % 1 === 0 ? 0 : 1,
    }).format(value);
}

export function formatCompact(value: number): string {
    return new Intl.NumberFormat('en-US', {
        notation: 'compact',
        maximumFractionDigits: 1,
    }).format(value);
}

export function formatDateTime(value: string | null): string {
    if (!value) {
        return 'Never';
    }

    return new Date(value).toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
    });
}

export function formatDate(value: string | null): string {
    if (!value) {
        return '—';
    }

    return new Date(value).toLocaleDateString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
    });
}

export function formatRelative(value: string | null): string {
    if (!value) {
        return 'Never run';
    }

    const diff = Date.now() - new Date(value).getTime();
    const minutes = Math.round(diff / 60_000);

    if (minutes < 1) {
        return 'just now';
    }

    if (minutes < 60) {
        return `${minutes}m ago`;
    }

    const hours = Math.round(minutes / 60);

    if (hours < 24) {
        return `${hours}h ago`;
    }

    const days = Math.round(hours / 24);

    if (days < 30) {
        return `${days}d ago`;
    }

    return formatDate(value);
}

export function visualizationLabel(visualization: Visualization): string {
    return {
        table: 'Table',
        bar: 'Bar chart',
        line: 'Line chart',
        pie: 'Pie chart',
    }[visualization];
}

export function sourceLabel(
    sources: ReportSource[],
    key: string | null | undefined,
): string {
    return sources.find((source) => source.key === key)?.label ?? 'Data';
}

export function filterFieldLabel(
    source: ReportSource | undefined,
    field: string,
): string {
    return source?.fields.find((item) => item.key === field)?.label ?? field;
}

export function scheduleLabel(frequency: string | null): string {
    if (!frequency) {
        return 'Not scheduled';
    }

    return (
        {
            daily: 'Runs daily',
            weekly: 'Runs weekly',
            monthly: 'Runs monthly',
        }[frequency] ?? `Runs ${frequency}`
    );
}
