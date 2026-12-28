<?php

namespace ApiMedia\FilamentDatePicker\Workbench;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\TimePicker;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;

/**
 * @property-read Schema $form
 */
final class Examples extends Page
{
    protected static string $layout = 'filament-panels::components.layout.base';

    protected static ?string $title = 'Дата и время';

    protected string $view = 'date-picker-workbench::examples';

    #[Url]
    public bool $wheels = false;

    public array $data = [];

    #[Locked]
    public ?array $result = null;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        if ($this->wheels) {
            return $schema->statePath('data')->columns(['md' => 2])->components([
                Section::make('Время')->schema([
                    TimePicker::make('clock')->label('Часы и минуты'),
                    TimePicker::make('seconds')->label('С секундами')->seconds(),
                    TimePicker::make('quarter')->label('Шаг 15 минут')->minutesStep(15),
                ]),
                Section::make('Дата и время')->schema([
                    DateTimePicker::make('deadline')->label('Срок решения')
                        ->shortcuts([
                            'Сегодня' => ['days' => 0],
                            'Завтра' => ['days' => 1],
                            '+3 дня' => ['days' => 3],
                        ]),
                    DateTimePicker::make('exact')->label('Точное время окончания')->seconds(),
                    DateTimePicker::make('meeting')->label('Шаг 5 минут')->minutesStep(5)
                        ->shortcuts([
                            'Завтра в 10:00' => ['days' => 1, 'time' => '10:00'],
                            'В 18:30' => ['time' => '18:30'],
                        ]),
                ]),
            ]);
        }

        $today = now(FilamentTimezone::get())->toImmutable()->startOfDay();

        return $schema->statePath('data')->columns(['lg' => 3])->components([
            Section::make('Дата')->icon('heroicon-o-calendar-days')->schema([
                DatePicker::make('favorite')
                    ->label('Как в избранном')
                    ->helperText('Сегодня, завтра или через три дня.')
                    ->shortcuts([
                        'Сегодня' => ['days' => 0],
                        'Завтра' => ['days' => 1],
                        '+3 дня' => ['days' => 3],
                    ]),
                DatePicker::make('compact')
                    ->label('Компактный календарь')
                    ->helperText('Только дни месяца, без быстрых кнопок.')
                    ->showDaysOutsideCurrentMonth(false)
                    ->fixedWeekNumber(null),
                DatePicker::make('limited')
                    ->label('Ограниченный период')
                    ->helperText('Сегодня и ещё 7 дней, кроме послезавтра.')
                    ->minDate($today->toDateString())
                    ->maxDate($today->addWeek()->toDateString())
                    ->disabledDates([$today->addDays(2)->toDateString()])
                    ->shortcuts([
                        'Вчера' => ['days' => -1],
                        'Сегодня' => ['days' => 0],
                        'Послезавтра' => ['days' => 2],
                        'Через неделю' => ['days' => 7],
                    ]),
            ]),
            Section::make('Дата и время')->icon('heroicon-o-calendar')->schema([
                DateTimePicker::make('combined')
                    ->label('Готовый срок')
                    ->helperText('Одна кнопка задаёт и день, и время.')
                    ->shortcuts([
                        'Сегодня в 18:00' => ['days' => 0, 'time' => '18:00'],
                        'Завтра в 10:00' => ['days' => 1, 'time' => '10:00'],
                        'Через неделю в 09:30' => ['days' => 7, 'time' => '09:30'],
                    ]),
                DateTimePicker::make('separate')
                    ->label('Раздельный выбор')
                    ->helperText('Выберите день и время в любом порядке.')
                    ->shortcuts([
                        'Сегодня' => ['days' => 0],
                        'Завтра' => ['days' => 1],
                        'В 10:00' => ['time' => '10:00'],
                        'В 18:30' => ['time' => '18:30'],
                    ]),
                DateTimePicker::make('midnight')
                    ->label('Переход через полночь')
                    ->helperText('Проверьте, на какой день попадёт срок в UTC.')
                    ->shortcuts([
                        'Сегодня в 23:59' => ['days' => 0, 'time' => '23:59'],
                        'Завтра в 00:30' => ['days' => 1, 'time' => '00:30'],
                    ]),
            ]),
            Section::make('Время')->icon('heroicon-o-clock')->schema([
                TimePicker::make('plain')
                    ->label('Часы и минуты')
                    ->helperText('Введите четыре цифры или откройте часы.'),
                TimePicker::make('quarter')
                    ->label('Шаг 15 минут')
                    ->helperText('Прокрутите минуты с шагом в четверть часа.')
                    ->minutesStep(15)
                    ->shortcuts([
                        '09:15' => ['time' => '09:15'],
                        '12:00' => ['time' => '12:00'],
                        '17:45' => ['time' => '17:45'],
                    ]),
                TimePicker::make('precise')
                    ->label('С секундами')
                    ->helperText('Можно выбрать точное время до секунды.')
                    ->seconds()
                    ->shortcuts([
                        '12:30:45' => ['time' => '12:30:45'],
                        '23:59:59' => ['time' => '23:59:59'],
                    ]),
            ]),
        ]);
    }

    public function checkValues(): void
    {
        $this->result = null;
        $values = $this->form->getState();
        $this->result = [];

        foreach ($this->form->getFlatFields() as $field) {
            $value = $values[$field->getName()] ?? null;
            if (filled($value)) {
                $this->result[$field->getLabel()] = $value;
            }
        }
    }

    public function clearValues(): void
    {
        $this->form->fill();
        $this->result = null;
        $this->resetValidation();
    }
}
