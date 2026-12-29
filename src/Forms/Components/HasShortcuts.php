<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components;

use ApiMedia\FilamentDatePicker\Support\ShortcutResolver;
use Closure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

trait HasShortcuts
{
    /** @var array<array-key, string>|Closure */
    protected array|Closure $shortcuts = [];

    /** @param array<array-key, string>|Closure $shortcuts */
    public function shortcuts(array|Closure $shortcuts): static
    {
        $this->shortcuts = $shortcuts;

        return $this;
    }

    /** @return list<array{label: string, parts: array{date?: string, time?: string}, invalidLocalTime?: true}> */
    public function getShortcuts(): array
    {
        $shortcuts = $this->evaluate($this->shortcuts);
        if (! is_array($shortcuts)) {
            throw new InvalidArgumentException("Shortcuts for field [{$this->getName()}] must be an array.");
        }

        if ($shortcuts === []) {
            return [];
        }

        return (new ShortcutResolver(app()->getLocale()))->resolve(
            $shortcuts,
            $this->getName(),
            now($this->editorTimezone())->toImmutable(),
            $this->hasDate(),
            $this->hasTime(),
            $this->hasSeconds(),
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
}
