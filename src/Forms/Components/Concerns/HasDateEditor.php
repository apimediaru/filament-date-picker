<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components\Concerns;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Filament\Support\Enums\VerticalAlignment;
use Filament\Support\Facades\FilamentTimezone;
use InvalidArgumentException;

/** @internal */
trait HasDateEditor
{
    use HasShortcuts;

    protected bool|Closure $shouldShowDaysOutsideCurrentMonth = true;

    protected int|Closure|null $fixedWeekNumber = 6;

    protected function setUp(): void
    {
        parent::setUp();

        $this->native(false)
            ->seconds(false)
            ->defaultDateDisplayFormat('d.m.Y')
            ->defaultDateTimeDisplayFormat('d.m.Y H:i')
            ->defaultDateTimeWithSecondsDisplayFormat('d.m.Y H:i:s')
            ->closeOnDateSelection()
            ->rule(fn (): string => 'date_format:'.$this->getInternalFormat(), fn (): bool => $this->usesEditor())
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || str_contains($value, "\0")) {
                    return;
                }

                $format = $this->getInternalFormat();
                $local = DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone($this->editorTimezone()));

                // PHP accepts DST gaps and advances the clock without a parse warning.
                if ($local && DateTimeImmutable::getLastErrors() === false && $local->format($format) !== $value) {
                    $fail('Такого местного времени нет. Выберите другое время.');
                }
            }, fn (): bool => $this->hasDate() && $this->hasTime() && $this->usesEditor())
            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && in_array(substr($value, 0, 10), $this->getDisabledDates(), true)) {
                    $fail('Эту дату выбрать нельзя.');
                }
            }, fn (): bool => $this->hasDate() && $this->usesEditor() && $this->getDisabledDates() !== [])
            ->validationMessages([
                'date' => 'Проверьте дату.',
                'date_format' => 'Заполните поле полностью и проверьте введённое значение.',
            ]);
    }

    private function editorTimezone(): string
    {
        return $this->evaluate($this->timezone) ?? FilamentTimezone::get();
    }

    public function getMinDate(): ?string
    {
        return $this->usesEditor()
            ? $this->getEditorDateLimit($this->evaluate($this->minDate), '00:00:00')
            : parent::getMinDate();
    }

    public function getMaxDate(): ?string
    {
        return $this->usesEditor()
            ? $this->getEditorDateLimit($this->evaluate($this->maxDate), '23:59:59')
            : parent::getMaxDate();
    }

    private function getEditorDateLimit(CarbonInterface|string|null $date, string $dayBoundary): ?string
    {
        if (is_string($date) && filled($date) && CarbonImmutable::hasRelativeKeywords($date)) {
            $zone = $this->editorTimezone();
            $date = CarbonImmutable::parse($date, $zone)->setTimezone($zone)->format('Y-m-d H:i:s');
        }

        if ($this->hasTime() || blank($date)) {
            return $date;
        }

        $day = $date instanceof CarbonInterface ? $date : CarbonImmutable::parse($date, 'UTC');

        return $day->toDateString().' '.$dayBoundary;
    }

    /** @return array<DateTimeInterface|string> */
    public function getDisabledDates(): array
    {
        $dates = parent::getDisabledDates();
        if (! $dates || ! $this->hasDate() || ! $this->usesEditor()) {
            return $dates;
        }

        // Send the same civil dates to Filament's grid and to manual input validation.
        $zone = $this->editorTimezone();

        return array_map(
            static fn (DateTimeInterface|string $date): string => CarbonImmutable::parse($date, $zone)
                ->setTimezone($zone)->toDateString(),
            array_values($dates),
        );
    }

    public function showDaysOutsideCurrentMonth(bool|Closure $condition = true): static
    {
        $this->shouldShowDaysOutsideCurrentMonth = $condition;

        return $this;
    }

    public function shouldShowDaysOutsideCurrentMonth(): bool
    {
        return (bool) $this->evaluate($this->shouldShowDaysOutsideCurrentMonth);
    }

    /** Reserve rows without cutting off a longer month. Pass null for natural height. */
    public function fixedWeekNumber(int|Closure|null $number = 6): static
    {
        $this->fixedWeekNumber = $number;

        return $this;
    }

    public function getFixedWeekNumber(): ?int
    {
        $number = $this->evaluate($this->fixedWeekNumber);

        if (! in_array($number, [null, 4, 5, 6], true)) {
            throw new InvalidArgumentException('The calendar week count must be 4, 5, 6 or null.');
        }

        return $number;
    }

    // Textual months, meridiems and other non-numeric formats keep the stock picker.
    private function usesEditor(): bool
    {
        if ($this->isNative()) {
            return false;
        }

        $format = $this->getDisplayFormat();
        $tokens = str_replace(['.', '/', '-', ' ', ':'], '', $format);
        $expected = ($this->hasDate() ? 'dmY' : '').($this->hasTime() ? ($this->hasSeconds() ? 'His' : 'Hi') : '');

        return count_chars($tokens) === count_chars($expected);
    }

    // Only a date together with a time denotes an instant. A standalone
    // calendar day or wall clock must round-trip without a zone conversion.
    protected function getStateCastTimezone(): ?string
    {
        return $this->hasDate() || ! $this->usesEditor() ? parent::getStateCastTimezone() : null;
    }

    public function getInternalFormat(): string
    {
        if (! $this->usesEditor()) {
            return parent::getInternalFormat();
        }

        return trim(($this->hasDate() ? 'Y-m-d' : '').($this->hasTime() ? ($this->hasSeconds() ? ' H:i:s' : ' H:i') : ''));
    }

    private function getEditorSteps(): array
    {
        return ['H' => max(1, $this->getHoursStep()), 'i' => max(1, $this->getMinutesStep()), 's' => max(1, $this->getSecondsStep())];
    }

    public function toEmbeddedHtml(): string
    {
        if (! $this->usesEditor()) {
            return parent::toEmbeddedHtml();
        }

        $html = view('filament-date-picker::editor', [
            'field' => $this,
            'timezone' => $this->editorTimezone(),
            ...$this->getShortcutLimits(),
        ])->render();

        return $this->wrapEmbeddedHtml(
            $this->wrapInputHtml($html, attributes: $this->getExtraAttributeBag()->class(['fi-fo-date-time-picker'])),
            inlineLabelVerticalAlignment: VerticalAlignment::Center,
        );
    }
}
