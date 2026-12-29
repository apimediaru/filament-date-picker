<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components;

use Filament\Forms\Components\TimePicker as FilamentTimePicker;

class TimePicker extends FilamentTimePicker
{
    use Concerns\HasDateEditor;
}
