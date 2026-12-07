<?php

namespace App\Support;

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Arr;

class ReportDataSource
{
    /**
     * The data sources a report can be built on.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function all(): array
    {
        return [
            'orders' => [
                'label' => 'Orders',
                'description' => 'Order volume, revenue and customer activity from the storefront.',
                'model' => Order::class,
                'date_field' => 'created_at',
                'fields' => [
                    ['key' => 'created_at', 'label' => 'Order date', 'type' => 'date'],
                    ['key' => 'status', 'label' => 'Status', 'type' => 'string'],
                    ['key' => 'country', 'label' => 'Country', 'type' => 'string'],
                    ['key' => 'customer_name', 'label' => 'Customer', 'type' => 'string'],
                    ['key' => 'total', 'label' => 'Order total', 'type' => 'number'],
                ],
                'metrics' => [
                    ['key' => 'count', 'label' => 'Order count', 'format' => 'number'],
                    ['key' => 'sum:total', 'label' => 'Revenue', 'format' => 'currency'],
                    ['key' => 'avg:total', 'label' => 'Average order value', 'format' => 'currency'],
                    ['key' => 'max:total', 'label' => 'Largest order', 'format' => 'currency'],
                    ['key' => 'min:total', 'label' => 'Smallest order', 'format' => 'currency'],
                ],
                'groupings' => [
                    ['key' => 'month:created_at', 'label' => 'Month'],
                    ['key' => 'week:created_at', 'label' => 'Week'],
                    ['key' => 'day:created_at', 'label' => 'Day'],
                    ['key' => 'weekday:created_at', 'label' => 'Day of week'],
                    ['key' => 'status', 'label' => 'Status'],
                    ['key' => 'country', 'label' => 'Country'],
                    ['key' => 'customer_name', 'label' => 'Customer'],
                ],
                'default_metric' => 'sum:total',
                'default_grouping' => 'month:created_at',
            ],

            'users' => [
                'label' => 'Users',
                'description' => 'Account signups and verification across your platform.',
                'model' => User::class,
                'date_field' => 'created_at',
                'fields' => [
                    ['key' => 'created_at', 'label' => 'Signed up', 'type' => 'date'],
                    ['key' => 'name', 'label' => 'Name', 'type' => 'string'],
                    ['key' => 'email', 'label' => 'Email', 'type' => 'string'],
                    ['key' => 'email_verified_at', 'label' => 'Verified on', 'type' => 'date'],
                ],
                'metrics' => [
                    ['key' => 'count', 'label' => 'User count', 'format' => 'number'],
                ],
                'groupings' => [
                    ['key' => 'month:created_at', 'label' => 'Month'],
                    ['key' => 'week:created_at', 'label' => 'Week'],
                    ['key' => 'day:created_at', 'label' => 'Day'],
                    ['key' => 'weekday:created_at', 'label' => 'Day of week'],
                    ['key' => 'verified', 'label' => 'Verification status'],
                ],
                'default_metric' => 'count',
                'default_grouping' => 'month:created_at',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /**
     * Source definitions that are safe to send to the frontend.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function options(): array
    {
        return collect(self::all())
            ->map(fn (array $source, string $key): array => [
                'key' => $key,
                'label' => $source['label'],
                'description' => $source['description'],
                'fields' => $source['fields'],
                'metrics' => $source['metrics'],
                'groupings' => $source['groupings'],
                'default_metric' => $source['default_metric'],
                'default_grouping' => $source['default_grouping'],
            ])
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    public static function metric(array $source, string $metric): array
    {
        return collect($source['metrics'])->firstWhere('key', $metric)
            ?? ['key' => 'count', 'label' => 'Count', 'format' => 'number'];
    }

    /**
     * @param  array<string, mixed>  $source
     */
    public static function groupingLabel(array $source, ?string $grouping): ?string
    {
        if ($grouping === null || $grouping === '') {
            return null;
        }

        return (string) (collect($source['groupings'])->firstWhere('key', $grouping)['label'] ?? $grouping);
    }

    /**
     * @return array<string, string>
     */
    public static function dateRanges(): array
    {
        return [
            'last_7_days' => 'Last 7 days',
            'last_30_days' => 'Last 30 days',
            'last_90_days' => 'Last 90 days',
            'last_12_months' => 'Last 12 months',
            'this_month' => 'This month',
            'this_year' => 'Year to date',
            'all_time' => 'All time',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function operators(): array
    {
        return [
            'equals' => 'is',
            'not_equals' => 'is not',
            'contains' => 'contains',
            'greater_than' => 'greater than',
            'less_than' => 'less than',
            'before' => 'before',
            'after' => 'after',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function frequencies(): array
    {
        return [
            'daily' => 'Daily',
            'weekly' => 'Weekly',
            'monthly' => 'Monthly',
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function visualizations(): array
    {
        return [
            'table' => 'Table',
            'bar' => 'Bar chart',
            'line' => 'Line chart',
            'pie' => 'Pie chart',
        ];
    }

    /**
     * All of the options needed to build a report, ready for Inertia.
     *
     * @return array<string, mixed>
     */
    public static function formOptions(): array
    {
        return [
            'sources' => self::options(),
            'dateRanges' => self::dateRanges(),
            'operators' => self::operators(),
            'frequencies' => self::frequencies(),
            'visualizations' => self::visualizations(),
        ];
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<int, string>
     */
    public static function fieldKeys(array $source): array
    {
        return array_map(fn (array $field): string => $field['key'], $source['fields']);
    }

    /**
     * @param  array<string, mixed>  $source
     */
    public static function fieldType(array $source, string $field): ?string
    {
        return Arr::get(collect($source['fields'])->keyBy('key')->all(), $field.'.type');
    }
}
