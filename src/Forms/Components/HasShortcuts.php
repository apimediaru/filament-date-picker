<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components;

use ApiMedia\FilamentDatePicker\Support\ShortcutResolver;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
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

    /** @return list<array{label: string, preview: ?string, parts: array{date?: string, time?: string}}> */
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
