import {
    ChartBar,
    ChartLine,
    ChartPie,
    CircleCheck,
    CircleX,
    Clock,
    Database,
    Table2,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { scheduleLabel, visualizationLabel } from '@/lib/reporting';
import { cn } from '@/lib/utils';
import type { Visualization } from '@/types/reporting';

export const visualizationIcons = {
    table: Table2,
    bar: ChartBar,
    line: ChartLine,
    pie: ChartPie,
} satisfies Record<Visualization, typeof Table2>;

export function VisualizationBadge({
    visualization,
    className,
}: {
    visualization: Visualization;
    className?: string;
}) {
    const Icon = visualizationIcons[visualization];

    return (
        <Badge variant="outline" className={cn('gap-1.5', className)}>
            <Icon className="size-3" />
            {visualizationLabel(visualization)}
        </Badge>
    );
}

export function SourceBadge({
    label,
    className,
}: {
    label: string;
    className?: string;
}) {
    return (
        <Badge
            variant="secondary"
            className={cn('gap-1.5 font-normal', className)}
        >
            <Database className="size-3" />
            {label}
        </Badge>
    );
}

export function ScheduleBadge({
    frequency,
    className,
}: {
    frequency: string | null;
    className?: string;
}) {
    return (
        <Badge
            variant="outline"
            className={cn(
                'gap-1.5 border-amber-500/40 bg-amber-500/10 font-normal text-amber-700 dark:text-amber-400',
                className,
            )}
        >
            <Clock className="size-3" />
            {scheduleLabel(frequency)}
        </Badge>
    );
}

export function RunStatusBadge({ status }: { status: string }) {
    if (status === 'failed') {
        return (
            <Badge
                variant="outline"
                className="gap-1 border-red-500/40 bg-red-500/10 font-normal text-red-600 dark:text-red-400"
            >
                <CircleX className="size-3" />
                Failed
            </Badge>
        );
    }

    return (
        <Badge
            variant="outline"
            className="gap-1 border-emerald-500/40 bg-emerald-500/10 font-normal text-emerald-600 dark:text-emerald-400"
        >
            <CircleCheck className="size-3" />
            Completed
        </Badge>
    );
}
