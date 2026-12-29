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
    #[TestWith([DatePicker::class, 'January 16, 2027', ['date' => '2027-01-16']])]
    #[TestWith([TimePicker::class, '10:00 AM', ['time' => '10:00']])]
    #[TestWith([DateTimePicker::class, 'January 16, 2027 10:00 AM', ['date' => '2027-01-16', 'time' => '10:00']])]
    public function shortcuts_keep_mixed_order_and_duplicate_labels(string $component, string $label, array $parts): void
    {
        config(['app.locale' => 'en']);
        $this->travelTo(Carbon::parse('2027-01-15 23:30', 'Europe/Moscow'));
        $picker = $component::make('deadline')->timezone('Europe/Moscow');
        $this->assertSame([], $picker->getShortcuts());

        $picker->shortcuts(fn () => ['tomorrow 10:00', $label => 'tomorrow 10:00', 'Last' => 'tomorrow 10:00']);
        $this->assertSame([$label, $label, 'Last'], array_column($picker->getShortcuts(), 'label'));
        $this->assertSame([$parts, $parts, $parts], array_column($picker->getShortcuts(), 'parts'));

        $this->assertSame(['Replacement'], array_column($picker->shortcuts(['Replacement' => 'now'])->getShortcuts(), 'label'));
        $this->assertSame([], $picker->shortcuts([])->getShortcuts());
    }

    #[Test]
    public function a_live_form_can_replace_and_remove_shortcuts(): void
    {
        Livewire::test(DatePickerForm::class)
            ->assertDontSee('Быстрый выбор')
            ->set('shortcuts', ['Завтра в 10:00' => 'tomorrow 10:00'])
            ->assertSee('Завтра в 10:00')
            ->set('shortcuts', ['Вечером' => '18:00'])
            ->assertDontSee('Завтра в 10:00')
            ->assertSee('Вечером')
            ->set('shortcuts', [])
            ->assertDontSee('Быстрый выбор');
    }

    #[Test]
    public function a_server_rerender_updates_the_snapshot_after_field_midnight(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 20:59', 'UTC'));
        $form = Livewire::test(DatePickerForm::class)
            ->set('shortcuts', ['today'])
            ->assertSee('2027-01-15', false)
            ->assertDontSee('2027-01-16', false);

        $this->travelTo(Carbon::parse('2027-01-15 21:01', 'UTC'));
        $form->call('$refresh')
            ->assertSee('2027-01-16', false)
            ->assertDontSee('2027-01-15', false);
    }

    #[Test]
    #[TestWith(['today', ['date' => '2027-01-15']])]
    #[TestWith(['tomorrow', ['date' => '2027-01-16']])]
    #[TestWith(['+7 days', ['date' => '2027-01-22']])]
    #[TestWith(['next friday', ['date' => '2027-01-22']])]
    #[TestWith(['last day of next month', ['date' => '2027-02-28']])]
    #[TestWith(['18:00', ['time' => '18:00']])]
    #[TestWith(['now', ['date' => '2027-01-15', 'time' => '23:30']])]
    #[TestWith(['+2 hours', ['date' => '2027-01-16', 'time' => '01:30']])]
    #[TestWith(['tomorrow 00:00', ['date' => '2027-01-16', 'time' => '00:00']])]
    #[TestWith(['tomorrow midnight', ['date' => '2027-01-16', 'time' => '00:00']])]
    #[TestWith(['tomorrow 0000', ['date' => '2027-01-16', 'time' => '00:00']])]
    #[TestWith(['2027-02-05', ['date' => '2027-02-05']])]
    #[TestWith(['2027-02-05T00:00:00+05:00', ['date' => '2027-02-04', 'time' => '22:00']])]
    #[TestWith(['+0 days', ['date' => '2027-01-15']])]
    #[TestWith(['tomorrow +0 hours', ['date' => '2027-01-16', 'time' => '00:00']])]
    #[TestWith(['+0hour', ['date' => '2027-01-15', 'time' => '23:30']])]
    #[TestWith(['+0 hour', ['date' => '2027-01-15', 'time' => '23:30']])]
    #[TestWith(['@0', ['date' => '1970-01-01', 'time' => '03:00']])]
    #[TestWith(['@1', ['date' => '1970-01-01', 'time' => '03:00']])]
    public function strings_resolve_only_the_parts_they_specify(string $expression, array $parts): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 20:30', 'UTC'));
        $form = Livewire::test(DatePickerForm::class, ['stored' => ['deadline' => '2027-01-20 15:45:00']]);
        $form->assertSet('data.deadline', '2027-01-20 18:45');
        $picker = $form->instance()->form->getComponent('deadline');
        $this->assertSame([$parts], array_column($picker->shortcuts([$expression])->getShortcuts(), 'parts'));
    }

    #[Test]
    #[TestWith(['Срок', ['days' => 1, 'time' => '10:00']])]
    #[TestWith(['Time', ['time' => '18:00']])]
    #[TestWith([0, '  '])]
    #[TestWith([4, 'not a date'])]
    #[TestWith([0, '2027-02-29'])]
    #[TestWith(['Late', '24:00'])]
    #[TestWith([0, '2027-01-00'])]
    #[TestWith([' ', 'today'])]
    public function invalid_shortcuts_identify_the_field_and_item(string|int $key, mixed $shortcut): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Shortcut [{$key}] for field [deadline]");

        DateTimePicker::make('deadline')->shortcuts([$key => $shortcut])->getShortcuts();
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
