<?php

namespace ApiMedia\FilamentDatePicker\Tests;

use ApiMedia\FilamentDatePicker\Forms\Components\DatePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\DateTimePicker;
use ApiMedia\FilamentDatePicker\Forms\Components\TimePicker;
use Filament\Forms\Components\DateTimePicker as FilamentDateTimePicker;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema as DatabaseSchema;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Livewire;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

final class PickerTimezoneTest extends TestCase
{
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.timezone' => 'UTC', 'database.default' => 'sqlite']);
        config(['database.connections.sqlite.database' => ':memory:']);

        DatabaseSchema::create('picker_events', function (Blueprint $table): void {
            $table->id();
            $table->date('day')->nullable();
            $table->dateTime('deadline')->nullable();
            $table->time('clock')->nullable();
        });
    }

    #[Test]
    public function fields_use_the_configured_zone_before_the_dynamic_panel_and_app_zones(): void
    {
        $event = PickerEvent::create(['deadline' => '2027-01-14 21:30:00']);
        $parameters = ['eventId' => $event->id];
        $managerZone = 'Europe/Moscow';
        FilamentTimezone::set(function () use (&$managerZone): ?string {
            return $managerZone;
        });

        Livewire::test(TimezoneForm::class, $parameters)
            ->assertSet('data.deadline', '2027-01-15 00:30');
        Livewire::test(TimezoneForm::class, $parameters + ['fieldZone' => 'Asia/Tokyo'])
            ->assertSet('data.deadline', '2027-01-15 06:30');

        DateTimePicker::configureUsing(
            fn (DateTimePicker $picker) => $picker->timezone('Europe/Berlin'),
            function () use ($parameters): void {
                Livewire::test(TimezoneForm::class, $parameters)
                    ->assertSet('data.deadline', '2027-01-14 22:30');
                Livewire::test(TimezoneForm::class, $parameters + ['fieldZone' => 'Asia/Tokyo'])
                    ->assertSet('data.deadline', '2027-01-15 06:30');
            },
        );

        $managerZone = 'America/New_York';
        Livewire::test(TimezoneForm::class, $parameters)
            ->assertSet('data.deadline', '2027-01-14 16:30');

        $managerZone = null;
        Livewire::test(TimezoneForm::class, $parameters)
            ->assertSet('data.deadline', '2027-01-14 21:30');
    }

    #[Test]
    #[TestWith(['Europe/Moscow', '2027-01-15', '00:30', '2027-01-14 21:30:00'])]
    #[TestWith(['Europe/Moscow', '2027-07-15', '00:30', '2027-07-14 21:30:00'])]
    #[TestWith(['Europe/Moscow', '2027-01-01', '00:30', '2026-12-31 21:30:00'])]
    #[TestWith(['America/New_York', '2027-07-15', '23:30', '2027-07-16 03:30:00'])]
    public function an_eloquent_event_round_trips_an_instant_and_separate_civil_values(
        string $zone,
        string $day,
        string $clock,
        string $utc,
    ): void {
        FilamentTimezone::set($zone);
        $form = Livewire::test(TimezoneForm::class)
            ->set('data.day', $day)
            ->set('data.clock', $clock)
            ->set('data.deadline', "$day $clock")
            ->call('save')
            ->assertHasNoErrors();

        $id = $form->get('eventId');
        $stored = ['id' => $id, 'day' => $day, 'deadline' => $utc, 'clock' => $clock];
        $this->assertSame($stored, (array) DB::table('picker_events')->find($id));
        $event = PickerEvent::findOrFail($id);
        $this->assertInstanceOf(Carbon::class, $event->deadline);
        $this->assertSame("$utc +00:00", $event->deadline->format('Y-m-d H:i:s P'));

        Livewire::test(TimezoneForm::class, ['eventId' => $id])
            ->assertSet('data.day', $day)
            ->assertSet('data.clock', $clock)
            ->assertSet('data.deadline', "$day $clock")
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame($stored, (array) DB::table('picker_events')->find($id));
    }

    #[Test]
    public function two_managers_see_the_same_event_in_their_own_timezone(): void
    {
        $event = PickerEvent::create([
            'day' => '2027-01-15',
            'deadline' => '2027-01-14 21:30:00',
            'clock' => '00:30',
        ]);

        foreach (['Europe/Moscow' => '2027-01-15 00:30', 'America/New_York' => '2027-01-14 16:30'] as $zone => $local) {
            FilamentTimezone::set($zone);
            Livewire::test(TimezoneForm::class, ['eventId' => $event->id])
                ->assertSet('data.deadline', $local)
                ->assertSet('data.day', '2027-01-15')
                ->assertSet('data.clock', '00:30')
                ->call('save')
                ->assertHasNoErrors();

            $this->assertSame('2027-01-14 21:30:00', $event->refresh()->getRawOriginal('deadline'));
        }
    }

    #[Test]
    public function a_nonexistent_local_time_is_rejected_before_it_can_be_normalized(): void
    {
        FilamentTimezone::set('Europe/Berlin');

        Livewire::test(TimezoneForm::class)
            ->set('data.deadline', '2027-03-28 02:30')
            ->call('save')
            ->assertHasErrors(['data.deadline'])
            ->assertSet('eventId', null)
            ->assertSet('data.deadline', '2027-03-28 02:30')
            ->set('data.deadline', '2027-03-28 03:30')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('2027-03-28 01:30:00', PickerEvent::sole()->getRawOriginal('deadline'));
    }

    #[Test]
    public function the_repeated_berlin_hour_uses_the_standard_filament_and_carbon_offset(): void
    {
        $local = '2027-10-31 02:30';
        FilamentTimezone::set('Europe/Berlin');
        $stockPicker = FilamentDateTimePicker::make('deadline')->seconds(false)->format('Y-m-d H:i:s');

        $this->assertSame('+01:00', Carbon::parse($local, 'Europe/Berlin')->format('P'));
        $this->assertSame('2027-10-31 01:30:00', $stockPicker->getDefaultStateCasts()[0]->get($local.':00'));
        $form = Livewire::test(TimezoneForm::class)
            ->set('data.deadline', $local)
            ->call('save')
            ->assertHasNoErrors();

        $id = $form->get('eventId');
        $this->assertSame('2027-10-31 01:30:00', PickerEvent::findOrFail($id)->getRawOriginal('deadline'));

        Livewire::test(TimezoneForm::class, ['eventId' => $id])
            ->assertSet('data.deadline', $local)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame('2027-10-31 01:30:00', PickerEvent::findOrFail($id)->getRawOriginal('deadline'));
    }
}

final class TimezoneForm extends Component implements HasSchemas
{
    use InteractsWithSchemas;

    public array $data = [];

    #[Locked]
    public ?int $eventId = null;

    #[Locked]
    public ?string $fieldZone = null;

    public function mount(?int $eventId = null, ?string $fieldZone = null): void
    {
        $this->eventId = $eventId;
        $this->fieldZone = $fieldZone;
        $this->form->fill($eventId === null ? null : PickerEvent::findOrFail($eventId)->only(['day', 'deadline', 'clock']));
    }

    public function form(Schema $schema): Schema
    {
        $deadline = DateTimePicker::make('deadline')->format('Y-m-d H:i:s');
        if ($this->fieldZone !== null) {
            $deadline->timezone(fn () => $this->fieldZone);
        }

        return $schema->statePath('data')->components([
            DatePicker::make('day'),
            $deadline,
            TimePicker::make('clock'),
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();
        $event = $this->eventId === null ? new PickerEvent : PickerEvent::findOrFail($this->eventId);
        $event->fill($data)->save();
        $this->eventId = $event->id;
    }

    public function render(): string
    {
        return '<div>{{ $this->form }}</div>';
    }
}

final class PickerEvent extends Model
{
    public $timestamps = false;

    protected $fillable = ['day', 'deadline', 'clock'];

    protected $casts = ['deadline' => 'datetime'];
}
