<?php

namespace ApiMedia\FilamentDatePicker\Tests;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use Carbon\Carbon;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Livewire\Component;
use Livewire\Livewire;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

final class LiveShortcutsTest extends TestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    #[Test]
    public function opening_resolves_the_list_again_in_the_field_timezone(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 17:00 UTC'));
        $form = Livewire::test(LiveShortcutsForm::class);
        $field = $form->instance()->form->getComponent('deadline');
        $this->assertSame(['date' => '2027-01-15', 'time' => '21:00'], $field->getShortcuts()[0]['parts']);

        $opened = [];
        $this->travelTo(Carbon::parse('2027-01-15 20:30 UTC'));
        $form->call('callSchemaComponentMethod', $field->getKey(), 'resolveLiveShortcuts')
            ->assertReturned(function ($result) use (&$opened) {
                $opened = $result['shortcuts'][0];

                return $opened['parts'] === ['date' => '2027-01-16', 'time' => '00:30'];
            });

        $this->travelTo(Carbon::parse('2027-01-15 21:05 UTC'));
        $form->call('callSchemaComponentMethod', $field->getKey(), 'resolveLiveShortcuts', ['id' => $opened['id']])
            ->assertReturned(fn ($result) => $result['applied']['parts'] === ['date' => '2027-01-16', 'time' => '01:05'])
            ->assertSet('data.deadline', null);
    }

    #[Test]
    #[TestWith(['20:45', '2027-01-15', '2027-01-14', '2027-01-16', '2027-01-17'])]
    #[TestWith(['21:15', '2027-01-16', '2027-01-15', '2027-01-17', '2027-01-18'])]
    public function relative_bounds_agree_with_shortcuts_and_form_validation_at_field_midnight(
        string $utcClock, string $today, string $yesterday, string $tomorrow, string $afterTomorrow,
    ): void {
        config(['app.timezone' => 'UTC']);
        $this->travelTo(Carbon::parse("2027-01-15 {$utcClock} UTC"));
        $form = Livewire::test(LiveShortcutsForm::class);

        foreach (['bounded day' => '', 'bounded deadline' => ' 23:59'] as $name => $clock) {
            $field = $form->instance()->form->getComponent($name);
            $yesterdayAction = $field->getShortcuts()[0];
            $this->assertTrue($field->isShortcutDisabled($yesterdayAction));

            $form->call('callSchemaComponentMethod', $field->getKey(), 'resolveLiveShortcuts', ['id' => $yesterdayAction['id']])
                ->assertReturned(fn ($result) => $result['applied'] === null
                    && $result['limits']['min'] === "{$today} 00:00:00"
                    && $result['limits']['max'] === "{$tomorrow} 23:59:59")
                ->set("data.{$name}", $yesterday.$clock)
                ->call('validateDates')->assertHasErrors(["data.{$name}" => 'after_or_equal'])
                ->set("data.{$name}", $afterTomorrow.$clock)
                ->call('validateDates')->assertHasErrors(["data.{$name}" => 'before_or_equal'])
                ->set("data.{$name}", $today.$clock)
                ->call('validateDates')->assertHasNoErrors()
                ->set("data.{$name}", $tomorrow.$clock)
                ->call('validateDates')->assertHasNoErrors();
        }
    }

    #[Test]
    public function clicking_recalculates_relative_time_and_uses_the_incomplete_draft_without_writing_state(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 10:00 Europe/Moscow'));
        $form = Livewire::test(LiveShortcutsForm::class);
        $field = $form->instance()->form->getComponent('deadline');
        $this->assertSame('11:00', $field->getShortcuts()[0]['preview']);
        $this->assertSame('11:00', $form->instance()->form->getComponent('static')->getShortcuts()[0]['preview']);

        $opened = [];
        $this->travelTo(Carbon::parse('2027-01-15 12:00 Europe/Moscow'));
        $form->call('callSchemaComponentMethod', $field->getKey(), 'resolveLiveShortcuts')
            ->assertReturned(function ($result) use (&$opened) {
                $opened = $result['shortcuts'];

                return $opened[0]['preview'] === '13:00';
            });

        $this->travelTo(Carbon::parse('2027-01-15 12:05 Europe/Moscow'));
        $form->call('callSchemaComponentMethod', $field->getKey(), 'resolveLiveShortcuts', [
            'id' => $opened[0]['id'], 'draft' => ['date' => null, 'time' => null],
        ])->assertReturned(fn ($result) => $result['applied']['parts'] === ['date' => '2027-01-15', 'time' => '13:05']
            && $result['applied']['preview'] === '13:05');

        $form->call('callSchemaComponentMethod', $field->getKey(), 'resolveLiveShortcuts', [
            'id' => $opened[1]['id'], 'draft' => ['date' => '2027-01-20', 'time' => null],
        ])->assertReturned(fn ($result) => $result['applied']['parts'] === ['date' => '2027-01-21', 'time' => '12:05'])
            ->assertSet('data.deadline', null);
    }

    #[Test]
    public function a_stale_action_is_never_replaced_by_a_neighbour_with_the_same_label(): void
    {
        $this->travelTo(Carbon::parse('2027-01-15 12:00 Europe/Moscow'));
        $form = Livewire::test(LiveShortcutsForm::class);
        $key = $form->instance()->form->getComponent('deadline')->getKey();
        $opened = [];
        $form->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts')
            ->assertReturned(function ($result) use (&$opened) {
                $opened = $result['shortcuts'];

                return $opened[0]['label'] === $opened[2]['label'];
            });

        $click = ['id' => $opened[0]['id'], 'draft' => ['date' => null, 'time' => null]];
        $form->set('data.phase', 'reordered')
            ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', $click)
            ->assertReturned(fn ($result) => $result['applied']['id'] === $click['id']
                && $result['shortcuts'][1]['id'] === $click['id']);

        $form->set('data.phase', 'removed')
            ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', $click)
            ->assertReturned(fn ($result) => $result['applied'] === null && count($result['shortcuts']) === 1);

        $form->set('data.phase', 'limited')
            ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', $click)
            ->assertReturned(fn ($result) => $result['applied'] === null && $result['shortcuts'][0]['id'] === $click['id']);

        $form->set('data.phase', 'null')
            ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', ['id' => $opened[1]['id']])
            ->assertReturned(fn ($result) => $result['applied'] === null && count($result['shortcuts']) === 2)
            ->assertSet('data.deadline', null);

        $form->set('data.phase', 'ambiguous')
            ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', ['id' => $opened[1]['id']])
            ->assertReturned(fn ($result) => $result['applied'] === null && array_column($result['shortcuts'], 'id') === [null, null]);

        $form->set('data.enabled', false)
            ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', $click)
            ->assertReturned(['shortcuts' => [], 'applied' => null]);
    }

    #[Test]
    public function a_replacement_closure_on_the_same_source_line_cannot_reuse_an_identity(): void
    {
        $form = Livewire::test(LiveShortcutsForm::class)->set('data.phase', 'first closure');
        $key = $form->instance()->form->getComponent('deadline')->getKey();
        $id = null;
        $form->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts')
            ->assertReturned(function ($result) use (&$id) {
                $id = $result['shortcuts'][0]['id'];

                return is_string($id) && $result['shortcuts'][0]['parts'] === ['time' => '08:00'];
            });

        $form->set('data.phase', 'second closure')
            ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', ['id' => $id])
            ->assertReturned(fn ($result) => $result['applied'] === null && $result['shortcuts'][0]['parts'] === ['time' => '09:00']);
    }

    #[Test]
    public function distinct_actions_on_one_line_can_both_be_clicked(): void
    {
        $form = Livewire::test(LiveShortcutsForm::class)->set('data.phase', 'same line');
        $key = $form->instance()->form->getComponent('deadline')->getKey();
        $opened = [];
        $form->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts')
            ->assertReturned(function ($result) use (&$opened) {
                $opened = $result['shortcuts'];

                return count(array_unique(array_filter(array_column($opened, 'id')))) === 2;
            });

        foreach (['08:00', '09:00'] as $index => $time) {
            $form->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', ['id' => $opened[$index]['id']])
                ->assertReturned(fn ($result) => $result['applied']['parts'] === ['time' => $time]);
        }
    }

    #[Test]
    public function unidentifiable_receivers_cannot_apply_a_replacement(): void
    {
        $form = Livewire::test(LiveShortcutsForm::class)->set('data.phase', 'first owner');

        foreach (['factory', 'callable'] as $name) {
            $key = $form->instance()->form->getComponent($name)->getKey();
            $form->set('data.phase', 'first owner')
                ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts')
                ->assertReturned(fn ($result) => $result['shortcuts'][0]['id'] === null
                    && $result['shortcuts'][0]['parts'] === ['time' => '08:00']);

            $form->set('data.phase', 'second owner')
                ->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', ['id' => null])
                ->assertReturned(fn ($result) => $result['applied'] === null
                    && $result['shortcuts'][0]['parts'] === ['time' => '09:00']);
        }
    }

    #[Test]
    public function inline_and_livewire_bound_actions_keep_their_identity_across_drafts(): void
    {
        $form = Livewire::test(LiveShortcutsForm::class);

        foreach (['inline', 'inline block', 'bound method'] as $name) {
            $key = $form->instance()->form->getComponent($name)->getKey();
            $id = null;
            $form->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', [
                'draft' => ['date' => '2027-01-15', 'time' => '12:00'],
            ])->assertReturned(function ($result) use (&$id) {
                $id = $result['shortcuts'][0]['id'];

                return is_string($id) && $result['shortcuts'][0]['parts']['date'] === '2027-01-16';
            });

            $form->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', [
                'id' => $id,
                'draft' => ['date' => '2027-01-20', 'time' => '12:00'],
            ])->assertReturned(fn ($result) => $result['applied']['parts'] === ['date' => '2027-01-21', 'time' => '12:00']);
        }
    }

    #[Test]
    public function identical_literal_actions_can_be_selected_individually(): void
    {
        $form = Livewire::test(LiveShortcutsForm::class)->set('data.phase', 'duplicates');
        $key = $form->instance()->form->getComponent('deadline')->getKey();
        $id = null;
        $form->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts')
            ->assertReturned(function ($result) use (&$id) {
                $id = $result['shortcuts'][1]['id'];

                return $id !== $result['shortcuts'][0]['id'];
            });

        $form->call('callSchemaComponentMethod', $key, 'resolveLiveShortcuts', ['id' => $id])
            ->assertReturned(fn ($result) => $result['applied']['label'] === 'Afternoon');
    }
}

final class LiveShortcutsForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public array $data = ['deadline' => null, 'enabled' => true, 'phase' => null];

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            DateTimePicker::make('deadline')->timezone('Europe/Moscow')
                ->maxDate(fn (Get $get) => $get('phase') === 'limited' ? '2027-01-15 12:30' : null)
                ->shortcuts(function (Get $get): array {
                    $extend = fn (Carbon $date, Get $get) => $get('phase') === 'null' ? null : $date->addDay();

                    return match ($get('phase')) {
                        'duplicates' => ['Office time' => '18:00', 'Afternoon' => '18:00'],
                        'first closure', 'second closure' => [$get('phase') === 'first closure' ? fn () => '08:00' : fn () => '09:00'],
                        'same line' => ['First' => fn () => '08:00', 'Second' => fn () => '09:00'],
                        'reordered' => ['+01 hour', '+1 hour', 'Extend' => $extend],
                        'removed' => ['+01 hour'],
                        'ambiguous' => [$extend, $extend],
                        default => ['+1 hour', 'Extend' => $extend, '+01 hour'],
                    };
                }, live: fn (Get $get) => $get('enabled'), preview: 'H:i'),
            DateTimePicker::make('static')->timezone('Europe/Moscow')->shortcuts(['+1 hour'], preview: 'H:i'),
            DateTimePicker::make('inline')->shortcuts(fn () => ['Extend' => fn (Carbon $date) => $date->addDay()], live: true),
            DateTimePicker::make('inline block')->shortcuts(function () { return ['Extend' => fn (Carbon $date) => $date->addDay()]; }, live: true),
            DateTimePicker::make('bound method')->shortcuts([$this->extendDate(...)], live: true),
            DatePicker::make('bounded day')->timezone('Europe/Moscow')->minDate('today')->maxDate('tomorrow')
                ->shortcuts(['yesterday', 'today'], live: true),
            DateTimePicker::make('bounded deadline')->timezone('Europe/Moscow')->minDate(fn () => 'today')->maxDate('tomorrow 23:59')
                ->shortcuts(['yesterday 23:59', 'today'], live: true),
            DateTimePicker::make('factory')->shortcuts(static function (Get $get): array {
                $owner = new ShiftAction($get('phase') === 'first owner' ? '08:00' : '09:00');

                return [$owner->action()];
            }, live: true),
            DateTimePicker::make('callable')->shortcuts(static function (Get $get): array {
                $owner = new ShiftAction($get('phase') === 'first owner' ? '08:00' : '09:00');

                return [$owner->startsAt(...)];
            }, live: true),
        ]);
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }

    public function validateDates(): void
    {
        $this->form->validate();
    }

    protected function extendDate(Carbon $date): Carbon
    {
        return $date->addDay();
    }
}

final class ShiftAction
{
    public function __construct(private string $start) {}

    public function startsAt(): string
    {
        return $this->start;
    }

    public function action(): \Closure
    {
        return fn () => $this->start;
    }
}
