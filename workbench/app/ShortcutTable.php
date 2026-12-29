<?php

namespace ApiMedia\FilamentDatePicker\Workbench;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

final class ShortcutTable extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string $layout = 'filament-panels::components.layout.base';

    protected string $view = 'date-picker-workbench::shortcut-table';

    public function table(Table $table): Table
    {
        return $table
            ->records(fn () => [1 => ['name' => 'Договор']])
            ->columns([TextColumn::make('name')])
            ->recordActions([
                Action::make('schedule')
                    ->label('Назначить дату')
                    ->schema([
                        DatePicker::make('our_date')
                            ->shortcuts(['Сегодня' => 'today', 'Завтра' => 'tomorrow', '+3 дня' => '+3 days'], live: true),
                    ]),
            ]);
    }
}
