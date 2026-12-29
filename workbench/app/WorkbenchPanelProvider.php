<?php

namespace ApiMedia\FilamentDatePicker\Workbench;

use Carbon\Factory;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Facades\Date;

final class WorkbenchPanelProvider extends PanelProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'date-picker-workbench');
        FilamentTimezone::set('Europe/Moscow');

        // Freeze the server clock only for Workbench browser fixtures.
        if ($this->app->environment('local', 'testing') && ! $this->app->runningInConsole()) {
            $clock = request()->header('X-Workbench-Shortcut-Clock');
            if ($clock === 'midnight' || $clock === 'wheels') {
                $dates = new Factory;
                $dates->setTestNow($clock === 'midnight' ? '2027-01-15 21:15 UTC' : '2027-01-15 10:14:47 UTC');
                Date::useFactory($dates);
            }
        }
    }

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('workbench')
            ->path('')
            ->brandName('Filament Date Picker')
            ->middleware(['web'])
            ->pages([Examples::class, ShortcutTable::class]);
    }
}
