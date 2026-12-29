<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components;

use Filament\Forms\Components\DatePicker as FilamentDatePicker;

class DatePicker extends FilamentDatePicker
{
    use Concerns\HasDateEditor;
}
