<?php

namespace Database\Seeders;

use App\Models\Order;
use App\Models\Report;
use App\Models\User;
use App\Services\ReportRunner;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $demo = User::query()->firstOrCreate(
            ['email' => 'test@example.com'],
            [
                'name' => 'Test User',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ],
        );

        $demo->forceFill([
            'name' => 'Test User',
            'password' => Hash::make('password'),
            'email_verified_at' => $demo->email_verified_at ?? now(),
        ])->save();

        if (User::query()->count() < 40) {
            foreach (User::factory()->count(64)->create() as $user) {
                DB::table('users')->where('id', $user->id)->update([
                    'created_at' => now()
                        ->subDays(fake()->numberBetween(0, 360))
                        ->subMinutes(fake()->numberBetween(0, 1439)),
                    'email_verified_at' => fake()->boolean(72)
                        ? now()->subDays(fake()->numberBetween(0, 340))
                        : null,
                ]);
            }
        }

        if (Order::query()->count() === 0) {
            Order::factory()->count(520)->create();
        }

        $runner = app(ReportRunner::class);

        foreach ($this->reportDefinitions() as $definition) {
            $report = Report::query()->updateOrCreate(
                ['name' => $definition['name']],
                [...$definition, 'user_id' => $demo->id],
            );

            $report->runs()->delete();

            $result = $runner->buildResult($report);

            foreach ([21, 14, 7, 3] as $daysAgo) {
                $run = $report->runs()->create([
                    'user_id' => $demo->id,
                    'status' => 'completed',
                    'duration_ms' => fake()->numberBetween(18, 240),
                    'row_count' => $result['meta']['matched'],
                    'result' => $result,
                ]);

                DB::table('report_runs')->where('id', $run->id)->update([
                    'created_at' => now()->subDays($daysAgo)->subMinutes(fake()->numberBetween(0, 600)),
                    'updated_at' => now()->subDays($daysAgo),
                ]);
            }

            $runner->run($report, $demo->id);
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function reportDefinitions(): array
    {
        return [
            [
                'name' => 'Monthly revenue',
                'description' => 'Revenue collected across every order, grouped by month.',
                'data_source' => 'orders',
                'visualization' => 'line',
                'metric' => 'sum:total',
                'group_by' => 'month:created_at',
                'date_range' => 'last_12_months',
                'filters' => [],
                'is_scheduled' => true,
                'schedule_frequency' => 'monthly',
                'recipients' => 'finance@acme.test',
            ],
            [
                'name' => 'Revenue by country',
                'description' => 'Where orders come from, ranked by total revenue.',
                'data_source' => 'orders',
                'visualization' => 'pie',
                'metric' => 'sum:total',
                'group_by' => 'country',
                'date_range' => 'last_90_days',
                'filters' => [],
                'is_scheduled' => false,
                'schedule_frequency' => null,
                'recipients' => null,
            ],
            [
                'name' => 'Order status mix',
                'description' => 'Order volume split by payment status.',
                'data_source' => 'orders',
                'visualization' => 'bar',
                'metric' => 'count',
                'group_by' => 'status',
                'date_range' => 'last_30_days',
                'filters' => [],
                'is_scheduled' => false,
                'schedule_frequency' => null,
                'recipients' => null,
            ],
            [
                'name' => 'Average order value',
                'description' => 'Average basket size over the trailing twelve months.',
                'data_source' => 'orders',
                'visualization' => 'line',
                'metric' => 'avg:total',
                'group_by' => 'month:created_at',
                'date_range' => 'last_12_months',
                'filters' => [],
                'is_scheduled' => false,
                'schedule_frequency' => null,
                'recipients' => null,
            ],
            [
                'name' => 'Daily order volume',
                'description' => 'How many orders were placed each day this month.',
                'data_source' => 'orders',
                'visualization' => 'bar',
                'metric' => 'count',
                'group_by' => 'day:created_at',
                'date_range' => 'last_30_days',
                'filters' => [],
                'is_scheduled' => false,
                'schedule_frequency' => null,
                'recipients' => null,
            ],
            [
                'name' => 'Top customers',
                'description' => 'Largest customers by revenue over the last quarter.',
                'data_source' => 'orders',
                'visualization' => 'table',
                'metric' => 'sum:total',
                'group_by' => 'customer_name',
                'date_range' => 'last_90_days',
                'filters' => [],
                'is_scheduled' => false,
                'schedule_frequency' => null,
                'recipients' => null,
            ],
            [
                'name' => 'Pending orders',
                'description' => 'Orders that are still awaiting payment.',
                'data_source' => 'orders',
                'visualization' => 'table',
                'metric' => 'count',
                'group_by' => 'status',
                'date_range' => 'last_30_days',
                'filters' => [
                    ['field' => 'status', 'operator' => 'equals', 'value' => 'pending'],
                ],
                'is_scheduled' => false,
                'schedule_frequency' => null,
                'recipients' => null,
            ],
            [
                'name' => 'New signups',
                'description' => 'Monthly account signups across the platform.',
                'data_source' => 'users',
                'visualization' => 'line',
                'metric' => 'count',
                'group_by' => 'month:created_at',
                'date_range' => 'last_12_months',
                'filters' => [],
                'is_scheduled' => true,
                'schedule_frequency' => 'weekly',
                'recipients' => 'growth@acme.test',
            ],
            [
                'name' => 'Verification status',
                'description' => 'How many accounts have verified their email address.',
                'data_source' => 'users',
                'visualization' => 'pie',
                'metric' => 'count',
                'group_by' => 'verified',
                'date_range' => 'all_time',
                'filters' => [],
                'is_scheduled' => false,
                'schedule_frequency' => null,
                'recipients' => null,
            ],
        ];
    }
}
