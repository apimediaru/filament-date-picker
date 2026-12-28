<?php

namespace ApiMedia\FilamentDatePicker\Tests;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\TimePicker;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Livewire;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

final class DatePickerTest extends TestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    #[Test]
    public function both_time_fields_use_wheels_alongside_the_editable_input(): void
    {
        Livewire::test(DatePickerForm::class)
            ->assertSeeHtml('id="form.deadline-wheels"')
            ->assertSeeHtml('id="form.clock-wheels"')
            ->assertSeeHtml('role="spinbutton"')
            ->assertSeeHtml('inputmode="numeric"')
            ->assertDontSeeHtml('id="form.day-wheels"')
            ->assertDontSeeHtml('<select');
    }

    #[Test]
    public function shortcuts_are_optional_and_evaluated_for_each_field(): void
    {
        $picker = DateTimePicker::make('deadline');
        $this->assertSame([], $picker->getShortcuts());

        $shortcuts = [
            'Вчера' => ['days' => -1],
            'В полдень' => ['time' => '12:00'],
            'Завтра в 10:00' => ['days' => 1, 'time' => '10:00'],
        ];
        $picker->shortcuts(fn (DateTimePicker $component) => $component->hasTime() ? $shortcuts : []);
        $this->assertSame($shortcuts, $picker->getShortcuts());
        $this->assertSame([], $picker->shortcuts([])->getShortcuts());
    }

    #[Test]
    public function a_live_form_can_replace_and_remove_shortcuts(): void
    {
        Livewire::test(DatePickerForm::class)
            ->assertDontSee('Быстрый выбор')
            ->set('shortcuts', ['Завтра в 10:00' => ['days' => 1, 'time' => '10:00']])
            ->assertSee('Завтра в 10:00')
            ->set('shortcuts', ['Вечером' => ['time' => '18:00']])
            ->assertDontSee('Завтра в 10:00')
            ->assertSee('Вечером')
            ->set('shortcuts', [])
            ->assertDontSee('Быстрый выбор');
    }

    #[Test]
    #[TestWith([DatePicker::class, ['time' => '10:00']])]
    #[TestWith([TimePicker::class, ['days' => 1]])]
    #[TestWith([DateTimePicker::class, ['time' => '24:00']])]
    #[TestWith([DateTimePicker::class, ['days' => 1.5]])]
    #[TestWith([DateTimePicker::class, ['day' => 1]])]
    #[TestWith([DateTimePicker::class, []])]
    public function invalid_shortcuts_are_rejected(string $component, array $shortcut): void
    {
        $this->expectException(InvalidArgumentException::class);
        $component::make('value')->shortcuts(['Срок' => $shortcut])->getShortcuts();
    }

    #[Test]
    public function outside_days_and_week_count_are_independent_calendar_options(): void
    {
        foreach ([DatePicker::make('day'), DateTimePicker::make('deadline')] as $picker) {
            $this->assertTrue($picker->shouldShowDaysOutsideCurrentMonth());
            $this->assertSame(6, $picker->getFixedWeekNumber());

            $picker->showDaysOutsideCurrentMonth(false);
            $this->assertFalse($picker->shouldShowDaysOutsideCurrentMonth());
            $this->assertSame(6, $picker->getFixedWeekNumber());

            $picker->fixedWeekNumber(null)->showDaysOutsideCurrentMonth(fn () => true);
            $this->assertNull($picker->getFixedWeekNumber());
            $this->assertTrue($picker->shouldShowDaysOutsideCurrentMonth());

            $picker->fixedWeekNumber(fn () => 6);
            $this->assertSame(6, $picker->getFixedWeekNumber());
        }
    }

    #[Test]
    #[TestWith(['2027-01-15', '2027-01-14 21:30:00', '2027-01-15 00:30'])]
    #[TestWith(['2027-07-15', '2027-07-14 21:30:00', '2027-07-15 00:30'])]
    public function only_an_instant_crosses_the_storage_timezone(string $day, string $utc, string $local): void
    {
        FilamentTimezone::set('Europe/Moscow');
        $stored = ['day' => $day, 'deadline' => $utc, 'clock' => '00:30'];
        Livewire::test(DatePickerForm::class, ['stored' => $stored])
            ->assertSet('data.day', $day)
            ->assertSet('data.deadline', $local)
            ->assertSet('data.clock', '00:30')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('saved', $stored);
    }

    #[Test]
    public function typed_dates_respect_disabled_datetimes_in_the_field_timezone(): void
    {
        FilamentTimezone::set('Europe/Moscow');

        Livewire::test(DatePickerForm::class)
            ->set('data.day', '2027-01-21')
            ->set('data.deadline', '2027-01-22 12:00')
            ->call('save')
            ->assertHasErrors(['data.day', 'data.deadline'])
            ->assertSet('saved', null)
            ->set('data.day', '2027-01-22')
            ->set('data.deadline', '2027-01-21 12:00')
            ->call('save')
            ->assertHasNoErrors();
    }

    #[Test]
    public function calendar_validation_does_not_normalize_or_clear_incomplete_values(): void
    {
        Livewire::test(DatePickerForm::class)
            ->set('data.day', '2027-01-_')
            ->call('save')
            ->assertHasErrors(['data.day'])
            ->set('data.day', '2027-01-20')
            ->call('save')
            ->assertHasErrors(['data.day'])
            ->set('data.day', '2027-02-29')
            ->set('data.deadline', '2027-01-15')
            ->set('data.clock', '25:30')
            ->call('save')
            ->assertHasErrors(['data.day', 'data.deadline', 'data.clock'])
            ->assertSet('saved', null)
            ->set('data.day', '2028-02-29')
            ->set('data.deadline', null)
            ->set('data.clock', null)
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('saved.day', '2028-02-29');
    }
}

final class DatePickerForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public array $data = [];

    public array $shortcuts = [];

    public ?array $saved = null;

    public function mount(array $stored = []): void
    {
        $this->form->fill($stored);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            DatePicker::make('day')->disabledDates(['2027-01-20', '2027-01-21 00:00:00']),
            DateTimePicker::make('deadline')->seconds(false)->format('Y-m-d H:i:s')
                ->disabledDates([Carbon::parse('2027-01-21 22:30:00', 'UTC')])
                ->shortcuts(fn () => $this->shortcuts),
            TimePicker::make('clock'),
        ]);
    }

    public function save(): void
    {
        $this->saved = $this->form->getState();
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
