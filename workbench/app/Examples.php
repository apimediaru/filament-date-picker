<?php

namespace ApiMedia\FilamentDatePicker\Workbench;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\TimePicker;
use Carbon\Carbon;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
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

    #[Url]
    public bool $shortcutChecks = false;

    public array $data = [];

    #[Locked]
    public ?array $result = null;

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        if ($this->shortcutChecks) {
            return $schema->statePath('data')->components([
                Select::make('phase')->label('Порядок')
                    ->options(['first' => 'Исходный', 'reversed' => 'Обратный', 'limited' => 'Ограниченный']),
                TimePicker::make('draft_clock')->timezone('UTC')->minutesStep(15)
                    ->shortcuts(['Через час' => static fn (Carbon $date) => $date->addHour()], live: true, preview: 'H:i'),
                TimePicker::make('live_clock')->timezone('UTC')
                    ->minutesStep(fn (Get $get) => $get('phase') === 'limited' ? 15 : 1)
                    ->shortcuts(['10:07'], live: true),
                TimePicker::make('reorder_clock')->timezone('UTC')
                    ->shortcuts(function (Get $get): array {
                        $actions = ['08:00' => '09:00', '08:00'];

                        return $get('phase') === 'reversed' ? array_reverse($actions) : $actions;
                    }, live: true, preview: 'H:i'),
            ]);
        }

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
                            'Сегодня' => 'today',
                            'Завтра' => 'tomorrow',
                            '+3 дня' => '+3 days',
                        ]),
                    DateTimePicker::make('exact')->label('Точное время окончания')->seconds(),
                    DateTimePicker::make('reminder')->label('Напоминание')
                        ->shortcuts([
                            'Через час' => '+1 hour',
                            'В 18:00' => '18:00',
                            'Ночная смена' => '02:30',
                            'Продлить на день' => fn (Carbon $date) => $date->addDay(),
                            fn (Carbon $date) => $date->isWeekday() ? $date->setTime(12, 15) : null,
                        ], live: true, preview: true),
                    DateTimePicker::make('meeting')->label('Шаг 5 минут')->minutesStep(5)
                        ->shortcuts([
                            'Завтра в 10:00' => 'tomorrow 10:00',
                            'В 18:30' => '18:30',
                            'В 02:30' => '02:30',
                        ]),
                    DateTimePicker::make('berlin')->label('Переход на летнее время в Берлине')
                        ->timezone('Europe/Berlin')
                        ->minDate('2027-03-28 01:30')
                        ->maxDate('2027-03-28 03:30')
                        ->shortcuts([
                            '28 марта' => '2027-03-28',
                            '29 марта' => '2027-03-29',
                            'В 01:15' => '01:15',
                            'В 02:30' => '02:30',
                            'В 03:30' => '03:30',
                            '28 марта в 02:30' => '2027-03-28 02:30',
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
                        'Сегодня' => 'today',
                        'Завтра' => 'tomorrow',
                        '+3 дня' => '+3 days',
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
                        'Вчера' => 'yesterday',
                        'Сегодня' => 'today',
                        'Послезавтра' => '+2 days',
                        'Через неделю' => '+7 days',
                        'Через восемь дней' => '+8 days',
                    ], preview: 'd.m.Y'),
            ]),
            Section::make('Дата и время')->icon('heroicon-o-calendar')->schema([
                DateTimePicker::make('combined')
                    ->label('Готовый срок')
                    ->helperText('Одна кнопка задаёт и день, и время.')
                    ->shortcuts([
                        'Сегодня в 18:00' => 'today 18:00',
                        'Завтра в 10:00' => 'tomorrow 10:00',
                        'Через неделю в 09:30' => '+7 days 09:30',
                    ]),
                DateTimePicker::make('separate')
                    ->label('Раздельный выбор')
                    ->helperText('Выберите день и время в любом порядке.')
                    ->shortcuts([
                        'Сегодня' => 'today',
                        'Завтра' => 'tomorrow',
                        'В 10:00' => '10:00',
                        'В 18:00' => '18:00',
                        'Завтра в полночь' => 'tomorrow 00:00',
                        'Напоминание через два часа' => '+2 hours',
                    ], preview: true),
                DateTimePicker::make('midnight')
                    ->label('Переход через полночь')
                    ->helperText('Проверьте, на какой день попадёт срок в UTC.')
                    ->shortcuts([
                        'Сегодня в 23:59' => 'today 23:59',
                        'Завтра в 00:30' => 'tomorrow 00:30',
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
                    ->minDate('09:15')
                    ->maxDate('17:45')
                    ->shortcuts([
                        '09:15',
                        '08:45',
                        '12:00',
                        '17:45' => '17:45:59',
                        '18:00',
                        '12:01',
                    ]),
                TimePicker::make('precise')
                    ->label('С секундами')
                    ->helperText('Можно выбрать точное время до секунды.')
                    ->seconds()
                    ->shortcuts([
                        '12:30:45',
                        '23:59:59',
                    ]),
            ]),
            Section::make('Срок по приоритету')
                ->columnSpanFull()
                ->columns(['md' => 2])
                ->schema([
                    Select::make('priority')
                        ->label('Приоритет')
                        ->options(['normal' => 'Обычный', 'urgent' => 'Срочный'])
                        ->default('normal')
                        ->selectablePlaceholder(false)
                        ->live()
                        ->dehydrated(false),
                    DateTimePicker::make('priority_deadline')
                        ->label('Срок задачи')
                        ->helperText('Для срочной задачи доступен срок через 30 минут. Продление учитывает выбор в открытой панели.')
                        ->format('Y-m-d H:i:s')
                        ->shortcuts(
                            fn (Get $get) => [
                                'Завтра в 10:00' => 'tomorrow 10:00',
                                'Продлить выбранный срок на один день' => fn (Carbon $date) => $date->addDay(),
                                'Через 30 минут' => $get('priority') === 'urgent' ? '+30 minutes' : null,
                            ],
                            live: true,
                            preview: fn (Carbon $date) => $date->translatedFormat('d.m.Y, H:i'),
                        ),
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
