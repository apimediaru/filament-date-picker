<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components;

use ApiMedia\FilamentDatePicker\Support\ShortcutResolver;
use Closure;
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

    /** @return list<array{label: string, parts: array{date?: string, time?: string}}> */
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
}
