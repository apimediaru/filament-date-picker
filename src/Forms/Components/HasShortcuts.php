<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components;

use ApiMedia\FilamentDatePicker\Support\ShortcutResolver;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use InvalidArgumentException;

trait HasShortcuts
{
    /** @var array<array-key, string|DateTimeInterface|Closure|null>|Closure */
    protected array|Closure $shortcuts = [];

    protected bool|string|Closure $shortcutPreview = false;

    /** @param array<array-key, string|DateTimeInterface|Closure|null>|Closure $shortcuts */
    public function shortcuts(
        array|Closure $shortcuts,
        bool|Closure $live = false,
        bool|string|Closure $preview = false,
    ): static {
        $this->shortcuts = $shortcuts;
        $this->shortcutPreview = $preview;

        return $this;
    }

    /** @return list<array{label: string, preview: ?string, parts: array{date?: string, time?: string}, invalidLocalTime?: true}> */
    public function getShortcuts(): array
    {
        $shortcuts = $this->evaluate($this->shortcuts);
        if (! is_array($shortcuts)) {
            throw new InvalidArgumentException("Shortcuts for field [{$this->getName()}] must be an array.");
        }

        if ($shortcuts === []) {
            return [];
        }

        $now = now($this->editorTimezone())->toImmutable();
        $date = null;

        foreach ($shortcuts as $key => $shortcut) {
            if ($shortcut instanceof Closure) {
                $date ??= $this->getShortcutSelection($now);
                $shortcuts[$key] = $this->evaluate($shortcut, [
                    'now' => $now->toMutable(),
                    'date' => $date->toMutable(),
                ]);
            }
        }

        $preview = $this->shortcutPreview;

        return (new ShortcutResolver(app()->getLocale()))->resolve(
            $shortcuts,
            $this->getName(),
            $now,
            $this->hasDate(),
            $this->hasTime(),
            $this->hasSeconds(),
            $preview instanceof Closure ? fn (Carbon $date) => $this->evaluate($preview, ['date' => $date]) : $preview,
        );
    }

    /**
     * Check a server-resolved action against the latest draft and field configuration.
     * Omit a draft part (or pass null) until the user has selected it.
     *
     * @param  array{parts: array{date?: string, time?: string}, invalidLocalTime?: bool}  $shortcut
     * @param  array{date?: ?string, time?: ?string}  $draft
     */
    public function isShortcutDisabled(array $shortcut, array $draft = []): bool
    {
        if ($shortcut['invalidLocalTime'] ?? false) {
            return true;
        }

        $parts = $shortcut['parts'];
        $day = $this->hasDate() ? ($parts['date'] ?? $draft['date'] ?? null) : null;
        $time = $this->hasTime() ? ($parts['time'] ?? $draft['time'] ?? null) : null;
        $min = $this->getDateLimitForInput($this->getMinDate());
        $max = $this->getDateLimitForInput($this->getMaxDate(), isMaximum: true);

        if ($day !== null) {
            if (! is_string($day) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $date)
                || ! checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
                return true;
            }

            if (in_array($day, $this->getDisabledDates(), true)
                || ($min && $day < substr($min, 0, 10)) || ($max && $day > substr($max, 0, 10))) {
                return true;
            }
        }

        if ($time === null) {
            return false;
        }

        if (! is_string($time) || ! preg_match('/^([01]\d|2[0-3]):([0-5]\d)(?::([0-5]\d))?$/D', $time, $clock)
            || ($this->hasSeconds() && ! isset($clock[3]))) {
            return true;
        }

        if ((int) $clock[1] % max(1, $this->getHoursStep())
            || (int) $clock[2] % max(1, $this->getMinutesStep())
            || ($this->hasSeconds() && (int) $clock[3] % max(1, $this->getSecondsStep()))) {
            return true;
        }

        $time = $clock[1].':'.$clock[2].':'.($this->hasSeconds() ? $clock[3] : '00');
        if (! $this->hasDate()) {
            return ($min && $time < substr($min, -8)) || ($max && $time > substr($max, -8));
        }

        if ($day === null) {
            return false;
        }

        $stamp = $day.' '.$time;
        $local = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $stamp, new DateTimeZone($this->editorTimezone()));

        return $local->format('Y-m-d H:i:s') !== $stamp || ($min && $stamp < $min) || ($max && $stamp > $max);
    }

    private function getShortcutSelection(CarbonImmutable $now): CarbonImmutable
    {
        // The editor stores civil values, including placeholders for incomplete input.
        // getState() casts them to the storage timezone and expects a complete value.
        $state = $this->hasContainer() ? $this->getRawState() : null;
        if (! is_string($state)) {
            return $now;
        }

        $day = null;
        if ($this->hasDate() && preg_match('/^(\d{4})-(\d{2})-(\d{2})(?= |\z)/', $state, $date)
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            $day = $date[0];
        }

        $time = null;
        if ($this->hasTime() && preg_match('/(?:^| )((?:[01]\d|2[0-3]):[0-5]\d)(?::([0-5]\d))?\z/', $state, $clock)
            && (! $this->hasSeconds() || isset($clock[2]))) {
            $time = $clock[1].':'.($clock[2] ?? '00').'.000000';
        }

        if ($day === null && $time === null) {
            return $now;
        }

        $day ??= $now->toDateString();
        $time ??= $now->format('H:i:s.u');

        return CarbonImmutable::createFromFormat('!Y-m-d H:i:s.u', "{$day} {$time}", $now->getTimezone());
    }
}
