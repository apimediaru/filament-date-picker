<?php

namespace ApiMedia\FilamentDatePicker\Workbench;

use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Facades\FilamentTimezone;

final class WorkbenchPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'date-picker-workbench');
        FilamentTimezone::set('Europe/Moscow');
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('workbench')
            ->path('')
            ->brandName('Filament Date Picker')
            ->middleware(['web'])
            ->pages([Examples::class]);
    }
}
