<?php

namespace ApiMedia\FilamentDatePicker\Tests;

use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use Carbon\Carbon;
use DateTimeImmutable;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;

final class ShortcutPreviewTest extends TestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    #[Test]
    public function automatic_previews_show_only_changed_parts_at_field_precision(): void
    {
        $this->travelTo(Carbon::parse('2027-12-30 23:30', 'Europe/Moscow'));
        config(['app.locale' => 'de']);
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Moscow');
        $shortcuts = ['tomorrow', '18:07:45', 'Delivery' => '2028-01-02 18:07:45'];

        $this->assertSame([null, null, null], array_column($picker->shortcuts($shortcuts)->getShortcuts(), 'preview'));
        $this->assertSame(
            ['31 Dez', null, '2 Jan 2028 18:07'],
            array_column($picker->shortcuts($shortcuts, preview: true)->getShortcuts(), 'preview'),
        );
        $this->assertSame(
            ['31 Dez', null, '2 Jan 2028 18:07:45'],
            array_column($picker->seconds()->getShortcuts(), 'preview'),
        );
    }

    #[Test]
    public function custom_previews_format_the_resolved_result_in_the_field_zone_and_locale(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00', 'Europe/Moscow'));
        config(['app.locale' => 'ru']);
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Moscow');
        $shortcuts = ['<b>Delivery</b>' => new DateTimeImmutable('2027-01-17 23:30:45 UTC')];

        $this->assertSame(
            '18 января 02:30',
            $picker->shortcuts($shortcuts, preview: 'j F H:i')->getShortcuts()[0]['preview'],
        );
        $this->assertSame(
            '18:00 MSK',
            $picker->shortcuts(['18:00'], preview: 'H:i T')->getShortcuts()[0]['preview'],
        );

        $resolved = $picker->shortcuts($shortcuts, preview: fn (Carbon $date): string => '<i>'.$date->translatedFormat('l H:i T').'</i>')
            ->getShortcuts();
        $this->assertSame('<i>понедельник 02:30 MSK</i>', $resolved[0]['preview']);

        $html = view('filament-date-picker::shortcuts', ['shortcuts' => $resolved, 'id' => 'deadline'])->render();
        $this->assertStringContainsString('&lt;b&gt;Delivery&lt;/b&gt;', $html);
        $this->assertStringContainsString('&lt;i&gt;понедельник 02:30 MSK&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('<i>понедельник', $html);
    }

    #[Test]
    public function unkeyed_objects_and_closures_have_localized_labels_and_previews(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00', 'Europe/Moscow'));
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Moscow')->shortcuts([
            new DateTimeImmutable('2027-01-16 15:07:45 UTC'),
            fn (Carbon $date): Carbon => $date->addDay()->setTime(18, 7, 45),
        ], preview: true);

        foreach ([
            'ru' => ['16 января 2027 г. 18:07', '16 янв 18:07'],
            'en' => ['January 16, 2027 6:07 PM', '16 Jan 6:07 PM'],
            'de' => ['16. Januar 2027 18:07', '16 Jan 18:07'],
        ] as $locale => [$label, $preview]) {
            config(['app.locale' => $locale]);
            $resolved = $picker->getShortcuts();
            $this->assertSame([$label, $label], array_column($resolved, 'label'));
            $this->assertSame([$preview, $preview], array_column($resolved, 'preview'));
        }
    }
}
