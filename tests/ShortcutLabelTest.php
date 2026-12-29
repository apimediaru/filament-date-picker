<?php

namespace ApiMedia\FilamentDatePicker\Tests;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterval;
use InvalidArgumentException;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class ShortcutLabelTest extends TestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    #[Test]
    public function calendar_words_follow_the_application_locale_even_just_before_midnight(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 23:30', 'Europe/Moscow'));
        $picker = DatePicker::make('deadline')->timezone('Europe/Moscow')
            ->shortcuts(['today', 'tomorrow', 'yesterday']);
        $globalLocales = [Carbon::getLocale(), CarbonImmutable::getLocale(), CarbonInterval::getLocale()];

        foreach ([
            'ru' => ['Сегодня', 'завтра', 'вчера'],
            'en' => ['today', 'tomorrow', 'yesterday'],
            'de' => ['heute', 'Morgen', 'Gestern'],
        ] as $locale => $labels) {
            // Carbon's Laravel listener can itself change the globals on LocaleUpdated.
            config(['app.locale' => $locale]);
            $shortcuts = $picker->getShortcuts();

            $this->assertSame($labels, array_column($shortcuts, 'label'));
            $this->assertSame([
                ['date' => '2027-01-15'],
                ['date' => '2027-01-16'],
                ['date' => '2027-01-14'],
            ], array_column($shortcuts, 'parts'));
            $this->assertSame($globalLocales, [Carbon::getLocale(), CarbonImmutable::getLocale(), CarbonInterval::getLocale()]);
        }
    }

    #[Test]
    public function simple_shifts_use_the_requested_unit_and_direction_in_each_locale(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 23:30', 'Europe/Moscow'));
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Moscow')
            ->shortcuts(['+30 minutes', '-2 hours', '+1 week', '2 hours ago', '+30 mins']);
        $globalLocale = CarbonInterval::getLocale();

        foreach ([
            'ru' => ['через 30 минут', '2 часа назад', 'через 1 неделю', '2 часа назад', 'через 30 минут'],
            'en' => ['30 minutes from now', '2 hours ago', '1 week from now', '2 hours ago', '30 minutes from now'],
            'de' => ['in 30 Minuten', 'vor 2 Stunden', 'in 1 Woche', 'vor 2 Stunden', 'in 30 Minuten'],
        ] as $locale => $labels) {
            config(['app.locale' => $locale]);

            $this->assertSame($labels, array_column($picker->getShortcuts(), 'label'));
            $this->assertSame($globalLocale, CarbonInterval::getLocale());
        }
    }

    #[Test]
    public function clock_labels_follow_field_precision_and_other_expressions_show_the_localized_result(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 23:30', 'Europe/Moscow'));
        config(['app.locale' => 'de']);
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Moscow')
            ->shortcuts(['18:00:51', 'tomorrow 09:00:51', 'next friday']);

        $this->assertSame(
            ['18:00', '16. Januar 2027 09:00', '22. Januar 2027'],
            array_column($picker->seconds(false)->getShortcuts(), 'label'),
        );
        $this->assertSame(
            ['18:00:51', '16. Januar 2027 09:00:51', '22. Januar 2027'],
            array_column($picker->seconds(true)->getShortcuts(), 'label'),
        );
    }

    #[Test]
    public function explicit_labels_are_rendered_as_escaped_text_without_retranslation(): void
    {
        $translator = app('translator');
        $translator->addLines([
            'dates.tomorrow' => '<b>Planned.date</b>',
            '<b>Planned.date</b>' => 'Unwanted translation',
        ], $translator->getLocale());

        $label = __('dates.tomorrow');
        $picker = DatePicker::make('deadline')->shortcuts([$label => 'tomorrow']);
        $shortcuts = $picker->getShortcuts();
        $html = view('filament-date-picker::shortcuts', ['shortcuts' => $shortcuts])->render();

        $this->assertSame('Unwanted translation', __($label));
        $this->assertSame('<b>Planned.date</b>', $shortcuts[0]['label']);
        $this->assertStringContainsString('&lt;b&gt;Planned.date&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>Planned.date</b>', $html);
        $this->assertStringNotContainsString('Unwanted translation', $html);
    }

    #[Test]
    public function whitespace_only_labels_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('for field [deadline] requires a non-empty label');

        DatePicker::make('deadline')->shortcuts([" \t" => 'tomorrow'])->getShortcuts();
    }
}
