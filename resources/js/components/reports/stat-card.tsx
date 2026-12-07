import type { LucideIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

const tones = {
    amber: 'bg-amber-500/10 text-amber-600 dark:text-amber-400',
    emerald: 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400',
    violet: 'bg-violet-500/10 text-violet-600 dark:text-violet-400',
    sky: 'bg-sky-500/10 text-sky-600 dark:text-sky-400',
    neutral: 'bg-muted text-muted-foreground',
} as const;

export function StatCard({
    label,
    value,
    hint,
    icon: Icon,
    tone = 'amber',
}: {
    label: string;
    value: string | number;
    hint?: string;
    icon: LucideIcon;
    tone?: keyof typeof tones;
}) {
    return (
        <div className="rounded-xl border border-border bg-card p-5 shadow-sm">
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-[11px] font-medium tracking-wider text-muted-foreground uppercase">
                        {label}
                    </p>
                    <p className="mt-2 truncate text-2xl font-semibold tracking-tight">
                        {value}
                    </p>
                    {hint && (
                        <p className="mt-1 truncate text-xs text-muted-foreground">
                            {hint}
                        </p>
                    )}
                </div>
                <span
                    className={cn(
                        'flex size-10 shrink-0 items-center justify-center rounded-lg',
                        tones[tone],
                    )}
                >
                    <Icon className="size-5" />
                </span>
            </div>
        </div>
    );
}
