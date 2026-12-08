<x-filament-panels::page>
    @if ($unavailableFields = $this->getUnavailableFields())
        <x-filament::section icon="heroicon-o-lock-closed" icon-color="warning">
            <x-slot name="heading">This report can't be shown</x-slot>

            <p>
                It uses fields you no longer have access to:
                <strong>{{ implode(', ', $unavailableFields) }}</strong>.
            </p>

            <p class="mt-2">
                Edit the report to remove them, or ask an administrator for access.
            </p>
        </x-filament::section>
    @else
        {{ $this->table }}
    @endif
</x-filament-panels::page>
