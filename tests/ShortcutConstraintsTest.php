<?php

namespace ApiMedia\FilamentDatePicker\Tests;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\TimePicker;
use Illuminate\Support\Carbon;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

final class ShortcutConstraintsTest extends TestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    #[Test]
    #[TestWith(['2027-03-28 09:59', true])]
    #[TestWith(['2027-03-28 10:00', false])]
    #[TestWith(['2027-03-29 12:00', true])]
    #[TestWith(['2027-03-30 18:00', false])]
    #[TestWith(['2027-03-30 18:01', true])]
    public function deadlines_respect_inclusive_limits_and_blocked_days_in_the_field_zone(string $expression, bool $disabled): void
    {
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Berlin')
            ->minDate('2027-03-28 10:00')->maxDate('2027-03-30 18:00')
            ->disabledDates([Carbon::parse('2027-03-28 22:30', 'UTC')]);

        $this->assertSame($disabled, $picker->isShortcutDisabled($picker->shortcuts([$expression])->getShortcuts()[0]));
    }

    #[Test]
    public function partial_deadlines_check_every_constraint_that_has_enough_information(): void
    {
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Berlin')
            ->minDate('2027-03-28 10:00')->maxDate('2027-03-30 18:00')->minutesStep(15)
            ->shortcuts(['2027-03-27', '2027-03-28', '09:45', '10:01', '10:00']);
        [$outside, $day, $early, $offStep, $boundary] = $picker->getShortcuts();

        $this->assertTrue($picker->isShortcutDisabled($outside));
        $this->assertTrue($picker->isShortcutDisabled($offStep));
        $this->assertFalse($picker->isShortcutDisabled($day));
        $this->assertFalse($picker->isShortcutDisabled($early));
        $this->assertTrue($picker->isShortcutDisabled($day, $early['parts']));
        $this->assertTrue($picker->isShortcutDisabled($early, $day['parts']));
        $this->assertFalse($picker->isShortcutDisabled($day, $boundary['parts']));
        $this->assertFalse($picker->isShortcutDisabled($boundary, $day['parts']));
    }

    #[Test]
    public function the_server_rechecks_a_resolved_action_against_the_current_limit(): void
    {
        $minimum = '2027-03-28 10:00';
        $picker = DateTimePicker::make('deadline')->shortcuts(['2027-03-28 10:00'])
            ->minDate(function () use (&$minimum): string {
                return $minimum;
            });
        $shortcut = $picker->getShortcuts()[0];

        $this->assertFalse($picker->isShortcutDisabled($shortcut));
        $minimum = '2027-03-28 10:01';
        $this->assertTrue($picker->isShortcutDisabled($shortcut));
    }

    #[Test]
    public function direct_and_assembled_berlin_gaps_are_disabled_but_relative_and_repeated_times_work(): void
    {
        $this->travelTo(Carbon::parse('2027-03-28 01:30', 'Europe/Berlin'));
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Berlin')->shortcuts([
            '2027-03-28 02:30', '2027-03-28', '02:30', '+1 hour',
            '2027-10-31 02:30', '2027-03-28T02:30:00+01:00',
        ]);
        [$explicit, $day, $time, $shift, $repeated, $withOffset] = $picker->getShortcuts();

        $this->assertTrue($picker->isShortcutDisabled($explicit));
        $this->assertSame(['date' => '2027-03-28', 'time' => '02:30'], $explicit['parts']);
        $this->assertFalse($picker->isShortcutDisabled($time));
        $this->assertSame(['time' => '02:30'], $time['parts']);
        $this->assertTrue($picker->isShortcutDisabled($time, $day['parts']));
        $this->assertTrue($picker->isShortcutDisabled($day, $time['parts']));
        $this->assertFalse($picker->isShortcutDisabled($shift));
        $this->assertSame(['date' => '2027-03-28', 'time' => '03:30'], $shift['parts']);
        $this->assertFalse($picker->isShortcutDisabled($repeated));
        $this->assertSame(['date' => '2027-10-31', 'time' => '02:30'], $repeated['parts']);
        $this->assertFalse($picker->isShortcutDisabled($withOffset));
        $this->assertSame($shift['parts'], $withOffset['parts']);
    }

    #[Test]
    public function date_only_shortcuts_respect_the_calendar_year_range(): void
    {
        $picker = DatePicker::make('day')->shortcuts(['0000-12-31', '0001-01-01', '9999-12-31', '9999-12-31 +1 day']);
        $this->assertSame([true, false, false, true], array_map($picker->isShortcutDisabled(...), $picker->getShortcuts()));
    }

    #[Test]
    public function closure_results_use_the_same_gap_and_step_rules(): void
    {
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Berlin')->minutesStep(15)
            ->shortcuts([
                fn () => '2027-03-28 02:30',
                fn () => Carbon::parse('2027-03-28 01:30', 'UTC'),
                fn () => Carbon::parse('2027-03-28 01:31', 'UTC'),
            ]);

        $this->assertSame([true, false, true], array_map($picker->isShortcutDisabled(...), $picker->getShortcuts()));
    }

    #[Test]
    public function time_only_shortcuts_validate_each_step_and_truncate_hidden_seconds(): void
    {
        $picker = TimePicker::make('clock')->seconds()->hoursStep(2)->minutesStep(15)->secondsStep(10)
            ->minDate('08:15:20')->maxDate('18:45:40')
            ->shortcuts(['08:15:20', '09:15:20', '08:16:20', '08:15:21', '18:45:40', '18:45:50']);
        $this->assertSame([false, true, true, true, false, true], array_map($picker->isShortcutDisabled(...), $picker->getShortcuts()));

        $picker->seconds(false)->shortcuts(['18:45:59']);
        $shortcut = $picker->getShortcuts()[0];
        $this->assertSame(['time' => '18:45'], $shortcut['parts']);
        $this->assertFalse($picker->isShortcutDisabled($shortcut));
    }
}
