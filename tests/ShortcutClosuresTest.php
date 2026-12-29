<?php

namespace ApiMedia\FilamentDatePicker\Tests;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\TimePicker;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use DateTime;
use DateTimeImmutable;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\Livewire;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

final class ShortcutClosuresTest extends TestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    #[Test]
    #[TestWith([DatePicker::class, ['date' => '2027-01-16']])]
    #[TestWith([TimePicker::class, ['time' => '00:30']])]
    #[TestWith([DateTimePicker::class, ['date' => '2027-01-16', 'time' => '00:30']])]
    public function date_objects_resolve_as_instants_without_mutating_the_source(string $component, array $parts): void
    {
        $picker = $component::make('deadline')->timezone('Europe/Moscow');

        foreach ([DateTime::class, DateTimeImmutable::class, Carbon::class, CarbonImmutable::class] as $class) {
            $date = new $class('2027-01-15 21:30:45 UTC');

            $this->assertSame([$parts], array_column($picker->shortcuts([$date])->getShortcuts(), 'parts'));
            $this->assertSame('2027-01-15 21:30:45 UTC', $date->format('Y-m-d H:i:s e'));
        }
    }

    #[Test]
    public function the_shortcut_list_and_its_values_receive_filament_dependencies(): void
    {
        $form = Livewire::test(ShortcutClosuresForm::class)
            ->assertSeeInOrder(['Normal deadline', 'Contract deadline'])
            ->set('data.priority', 'urgent')
            ->assertSeeInOrder(['Contract deadline', 'Urgent deadline'])
            ->assertDontSee('Normal deadline');

        $picker = $form->instance()->form->getComponent('deadline');

        $this->assertSame([
            ['date' => '2027-01-16', 'time' => '00:30'],
            ['time' => '09:00'],
        ], array_column($picker->getShortcuts(), 'parts'));
    }

    #[Test]
    public function unlabelled_objects_and_closure_results_share_localized_labels(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 20:30', 'UTC'));
        $instant = new DateTimeImmutable('2027-01-15 21:30 UTC');
        $picker = DateTimePicker::make('deadline')->timezone('Europe/Moscow')
            ->shortcuts([$instant, fn () => $instant, fn () => 'tomorrow', 'Contract' => fn () => $instant]);

        config(['app.locale' => 'de']);
        $this->assertSame(
            ['16. Januar 2027 00:30', '16. Januar 2027 00:30', 'Morgen', 'Contract'],
            array_column($picker->getShortcuts(), 'label'),
        );
    }

    #[Test]
    public function each_shortcut_gets_independent_carbon_values_and_strings_still_use_the_render_clock(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 20:30', 'UTC'));
        $form = Livewire::test(ShortcutClosuresForm::class, ['stored' => ['deadline' => '2027-01-20 15:45:00']]);
        $picker = $form->instance()->form->getComponent('deadline');

        $shortcuts = $picker->shortcuts([
            'Extend' => fn (Carbon $date) => $date->addDay(),
            fn (Carbon $now) => $now->addHours(2),
            'Current selection' => function (Carbon $now, Carbon $date): Carbon {
                $now->addWeek();

                return $date;
            },
            'Render clock' => function (Carbon $now, Carbon $date): Carbon {
                $date->addMonth();

                return $now;
            },
            fn () => 'tomorrow',
            'Clock only' => fn () => '18:00',
            fn () => '+2 hours',
        ])->getShortcuts();

        $this->assertSame([
            ['date' => '2027-01-21', 'time' => '18:45'],
            ['date' => '2027-01-16', 'time' => '01:30'],
            ['date' => '2027-01-20', 'time' => '18:45'],
            ['date' => '2027-01-15', 'time' => '23:30'],
            ['date' => '2027-01-16'],
            ['time' => '18:00'],
            ['date' => '2027-01-16', 'time' => '01:30'],
        ], array_column($shortcuts, 'parts'));
        $this->assertSame('Extend', $shortcuts[0]['label']);
        $this->assertNotSame('', $shortcuts[1]['label']);
        $this->assertNotSame('', $shortcuts[4]['label']);
    }

    #[Test]
    #[TestWith([null, '2027-01-15', '23:30'])]
    #[TestWith(['2027-01-20 _:15', '2027-01-20', '23:30'])]
    #[TestWith(['2027-01-_ 18:45', '2027-01-15', '18:45'])]
    public function a_partial_selection_borrows_missing_parts_without_filling_the_form(?string $state, string $day, string $time): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 20:30', 'UTC'));
        $form = Livewire::test(ShortcutClosuresForm::class)->set('data.deadline', $state);
        $picker = $form->instance()->form->getComponent('deadline');

        $shortcuts = $picker->shortcuts([function (Carbon $date, Carbon $now): Carbon {
            $now->addWeek();

            return $date;
        }])->getShortcuts();

        $this->assertSame([['date' => $day, 'time' => $time]], array_column($shortcuts, 'parts'));
        $form->assertSet('data.deadline', $state);
    }

    #[Test]
    public function null_values_hide_individual_actions_and_the_group_disappears_when_all_are_hidden(): void
    {
        Livewire::test(ShortcutClosuresForm::class)
            ->assertSee('Быстрый выбор')
            ->assertDontSee('No deadline')
            ->set('data.priority', 'none')
            ->assertDontSee('Быстрый выбор')
            ->assertDontSee('Contract deadline')
            ->assertDontSee('No deadline');
    }

    #[Test]
    #[TestWith([5, false, 'bool'])]
    #[TestWith(['Contract', ['days' => 1], 'array'])]
    public function a_bad_closure_result_identifies_the_field_key_and_type(string|int $key, mixed $result, string $type): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage("Shortcut [{$key}] for field [deadline] has unsupported value type [{$type}]");

        DateTimePicker::make('deadline')->shortcuts([$key => fn () => $result])->getShortcuts();
    }
}

final class ShortcutClosuresForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public array $data = [];

    public function mount(array $stored = []): void
    {
        $this->form->fill($stored);
    }

    public function form(Schema $schema): Schema
    {
        $record = new class extends Model
        {
            protected $attributes = ['contract_label' => 'Contract', 'deadline' => '2027-01-15 21:30:00'];
        };

        return $schema->record($record)->statePath('data')->components([
            TextInput::make('priority')->live(),
            DateTimePicker::make('deadline')->timezone('Europe/Moscow')
                ->shortcuts(function (Get $fields, $record, $component): array {
                    $contract = ["{$record->contract_label} {$component->getName()}" => fn ($record, Get $fields) => $fields('priority') === 'none'
                        ? null
                        : new DateTimeImmutable($record->deadline.' UTC')];
                    $hidden = ['No deadline' => null, fn () => null];

                    return match ($fields('priority')) {
                        'urgent' => $contract + ['Urgent deadline' => fn () => '09:00'] + $hidden,
                        'none' => $contract + $hidden,
                        default => ['Normal deadline' => 'tomorrow'] + $contract + $hidden,
                    };
                }),
        ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}
