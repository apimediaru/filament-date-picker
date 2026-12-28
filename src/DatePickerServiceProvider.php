<?php

namespace ApiMedia\FilamentDatePicker;

use Filament\Support\Assets\AlpineComponent;
use Filament\Support\Assets\Css;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Support\ServiceProvider;

class DatePickerServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'filament-date-picker');

        FilamentAsset::register([
            Css::make('time-wheels', __DIR__.'/../resources/css/time-wheels.css'),
            AlpineComponent::make('time-wheels', __DIR__.'/../resources/js/time-wheels.js'),
            AlpineComponent::make('date-editor', __DIR__.'/../resources/js/date-editor.js'),
        ], package: 'apimediaru/filament-date-picker');
    }
}
