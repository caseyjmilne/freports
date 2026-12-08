Project

Focus: This repository contains the entire Laravel project, but almost all work happens in app/Plugins/Freports. Treat everything outside that folder as the host app: read it for context, and change it only when a task explicitly says so, for example registering the plugin, or adding test models and data.

filament-reporter is a Laravel app used to develop freports, a Filament plugin that lets end users build their own reports in the browser, with no code. The goal is to sell it as a premium Filament plugin. It should match the main competitor (Padmission Data Lens) and then go beyond it.

The plugin currently lives inside the app at app/Plugins/Freports (namespace App\Plugins\Freports). It will later be extracted into a standalone Composer package, so keep the plugin self-contained: no plugin code outside app/Plugins/Freports, apart from registration in bootstrap/providers.php and AdminPanelProvider.

The rest of the app (Posts, Categories, the blog pages, the React/Inertia front end) exists only as test data and a demo host.

Stack
PHP 8.4, Laravel, Filament v5 (panel at /admin, panel ID admin)
Livewire 4 (used by Filament)
React + Inertia starter kit for the public front end
SQLite locally. The plugin must also support MySQL/MariaDB, PostgreSQL and SQL Server.
OpenSpout for CSV/XLSX export (already installed as a Filament dependency)
Local development on Windows with Laravel Herd
Plugin structure
app/Plugins/Freports/
├── FreportsPlugin.php            Filament panel plugin (registers resources)
├── FreportsServiceProvider.php   Loads migrations and views
├── database/migrations/          Plugin migrations (freports_* tables)
├── views/                        Blade views, namespace "freports::"
├── Models/Report.php             Saved report (table: freports_reports)
├── Sources/SourceDiscovery.php   Finds report sources from panel resources
├── Query/ReportQueryBuilder.php  Table reports: select, joins, filters, sorts
├── Query/SummaryBuilder.php      Summary reports: GROUP BY + aggregates
├── Query/ReportRunner.php        Runs a table report (paginated rows + totals)
├── Export/ReportExporter.php     Streams CSV/XLSX for both report types
├── Charts/ChartData.php          Summary results → chart labels/datasets (pure, no DB)
├── Widgets/ReportChartWidget.php Chart above a summary report on the View page
└── Resources/
    ├── ReportResource.php        Builder form, list table, form ↔ definition mapping
    └── ReportResource/Pages/     List, Create, Edit, View pages
Architecture

1. Sources (SourceDiscovery). Every Filament resource on the panel becomes a report source, except the plugin's own resources. For each source, discovery returns its model, table and fields:

The model's own columns, with types normalized to text, number, date, boolean or enum. Model casts take priority over raw column types.
Columns from BelongsTo and HasOne relationships, up to 2 levels deep, as dotted names (category.name) with labels like Category → Name. Relationships are found by reflecting on declared return types. MorphTo is skipped.
$hidden attributes are never exposed.

2. Report definition. Stored as JSON in freports_reports.definition:

php
[
    'type' => 'table' | 'summary',
    // table reports
    'columns' => [                               // old reports may store plain field names; read via ReportDefinition
        ['field' => 'title', 'label' => 'Post title'],
        ['field' => 'category.name', 'label' => null],   // null = the field's label
    ],
    'totals' => ['price'],                       // number fields only
    'group_by' => 'category.name' | null,
    'sorts' => [['field' => 'title', 'direction' => 'asc']],
    // summary reports
    'dimensions' => [['field' => 'published_at', 'period' => 'month' | null]],   // 1–2
    'measures' => [['function' => 'count' | 'sum' | 'avg' | 'min' | 'max', 'field' => ?string]],
    // both
    'filters' => [['field' => 'title', 'operator' => 'contains', 'value' => 'x']],
]

ReportResource::toRecordData() and toFormData() convert between form state and this shape. Any new definition key must be handled in both.

3. Query building (ReportQueryBuilder).

Every field and operator is checked against the source's whitelist. Unknown values throw InvalidArgumentException. Never pass user input to SQL without going through qualify().
Dotted fields become LEFT JOINs, with table aliases prefixed fr_ (fr_category, fr_category__parent). Joins are added once per path, and soft-deleted related rows are excluded in the join condition.
Selected columns are aliased with __ instead of . (category__name) using ReportQueryBuilder::alias(). Never use a dotted column name in Filament columns, because Filament treats dots as relationships and lazy-loads them.
ReportQueryBuilder::columnFor() returns the qualified column for a field, without needing a query.
Each ReportQueryBuilder instance tracks its joins, and newQuery() resets them. Don't reuse a qualified column from one instance's query in another instance's query.

4. Summaries (SummaryBuilder). Reuses ReportQueryBuilder for joins and filters, then adds GROUP BY and aggregate expressions. Date periods (day, week, month, quarter, year) use database-specific SQL in periodExpression(), so every supported driver must be handled. Output keys are d__<field>[__<period>] and m__<function>__<field> (or m__count). Results are capped at ROW_LIMIT.

5. Viewing (ViewReport).

Table reports use a normal Filament table built on the report query, plus the model's primary key.
Grouping uses Filament's Group. Filament's built-in per-group summarizers don't work with these aliased, joined queries, so group counts are computed with a separate GROUP BY query (groupCounts()) and shown as the group description. Overall Sum totals still use Filament's summarizer.
Summary reports use Filament's custom-data table (->records()) with arrays, plus a bold grand total row.

6. Export (ReportExporter). Streams with OpenSpout through response()->streamDownload(). Table exports iterate with lazy(1000), always ordered by the key last for stable chunking, and write per-group summary rows plus a grand total, all calculated while streaming. Summary exports write the summary rows plus a total row.

7. Security. Reports are scoped to their owner (Report::scopeOwnedBy, applied in ReportResource::getEloquentQuery()). The plugin's own resources are excluded from sources.

Conventions
One thing at a time. Make only the change that was asked for. Don't bundle adjacent refactors, future features or new abstractions.
Always include explicit use statements in PHP code. Keep imports sorted.
Tests: PHPUnit class-style tests (class FooTest extends TestCase), not Pest's test() functions.
Shell commands must work in Windows PowerShell. Use Select-String instead of grep, Get-ChildItem instead of ls/find, and New-Item for files and folders.
Seeders: use explicit existence checks (if it exists, skip it), not firstOrCreate.
Routes: prefer Route::get() with a controller over Route::view().
Front end (non-Filament): plain controller-backed views. No Livewire unless specifically requested.
Blade layout components use the :: namespace separator (e.g. <x-filament-panels::page>).
When troubleshooting, consider several possible causes before settling on one.
Use strict, typed PHP: return types, typed closures, match over switch.
Use Filament v5 APIs: Filament\Schemas\Schema for forms, Filament\Schemas\Components\Utilities\Get/Set, Filament\Actions\* for actions, ->recordActions() on tables, and a non-static protected string $view on pages.
Inside a Repeater item, reach top-level form state with $get('../../field').
Plugin database tables are prefixed freports_.
Testing locally

A scratch file freports-test.php in the project root can be run with:

powershell
php artisan tinker freports-test.php

Use it to dump generated SQL (->toRawSql()) and results for a saved report. Don't commit it.

After changes to the plugin, run:

powershell
php artisan optimize:clear
Roadmap

Done: source discovery with relationships; table reports with filters, sorting, totals and grouping; summary reports with date periods; CSV/XLSX export; ownership.

Next, roughly in order:

Charts (bar, line, pie) from summary reports, built on Filament ChartWidget
Nested AND/OR filter groups, relative date filters ("last 30 days", "this quarter"), custom periods (fiscal year)
Runtime parameters (filter values asked for when the report runs)
Pivot tables
Resource-aware sources: build on $resource::getEloquentQuery() and only offer sources the user can view (canViewAny()). Detect sensitive columns. Multi-tenancy.
Sharing with audiences (private, organisation, roles), system reports defined in code
Scheduled delivery (email, Slack, webhook), alerts, run archive, queued exports
Calculated fields (safe expression language compiled to SQL), conditional formatting, PDF with print layouts and branding, dashboards, drill-down, has-many aggregates (e.g. "Posts → Count")