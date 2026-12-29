<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components;

use Filament\Forms\Components\DateTimePicker as FilamentDateTimePicker;

class DateTimePicker extends FilamentDateTimePicker
{
    use Concerns\HasDateEditor;
}
