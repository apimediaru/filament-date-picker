<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components;

use ApiMedia\FilamentDatePicker\Support\ShortcutResolver;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Filament\Support\Components\Attributes\Exposed;
use InvalidArgumentException;
use Livewire\Attributes\Renderless;
use PhpToken;
use ReflectionFunction;
use SplFileObject;
use Throwable;

trait HasShortcuts
{
    /** @var array<array-key, string|DateTimeInterface|Closure|null>|Closure */
    protected array|Closure $shortcuts = [];

    protected bool|Closure $hasLiveShortcuts = false;

    protected bool|string|Closure $shortcutPreview = false;

    /** @param array<array-key, string|DateTimeInterface|Closure|null>|Closure $shortcuts */
    public function shortcuts(
        array|Closure $shortcuts,
        bool|Closure $live = false,
        bool|string|Closure $preview = false,
    ): static {
        $this->shortcuts = $shortcuts;
        $this->hasLiveShortcuts = $live;
        $this->shortcutPreview = $preview;

        return $this;
    }

    public function hasLiveShortcuts(): bool
    {
        return (bool) $this->evaluate($this->hasLiveShortcuts);
    }

    #[Exposed]
    #[Renderless]
    public function resolveLiveShortcuts(?string $id = null, array $draft = []): array
    {
        if (! $this->hasLiveShortcuts() || $this->isDisabled() || $this->isReadOnly() || $this->isHidden()) {
            return ['shortcuts' => [], 'applied' => null];
        }

        $shortcuts = $this->resolveShortcuts($draft, live: true);
        $matches = $id === null ? [] : array_values(array_filter(
            $shortcuts,
            static fn (array $shortcut): bool => $shortcut['id'] === $id,
        ));
        $applied = count($matches) === 1 && ! $this->isShortcutDisabled($matches[0], $draft)
            ? $matches[0]
            : null;

        return [
            'shortcuts' => $shortcuts,
            'applied' => $applied,
            'limits' => [
                'min' => $this->getDateLimitForInput($this->getMinDate()),
                'max' => $this->getDateLimitForInput($this->getMaxDate(), isMaximum: true),
                'disabledDates' => $this->getDisabledDates(),
            ],
        ];
    }

    /** @return list<array{id?: ?string, label: string, preview: ?string, parts: array{date?: string, time?: string}, invalidLocalTime?: true}> */
    public function getShortcuts(): array
    {
        return $this->resolveShortcuts(null, $this->hasLiveShortcuts());
    }

    private function resolveShortcuts(?array $draft, bool $live): array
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
        $ids = $live ? $this->getShortcutIds($shortcuts) : [];

        foreach ($shortcuts as $key => $shortcut) {
            if ($shortcut instanceof Closure) {
                $date ??= $this->getShortcutSelection($now, $draft);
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
            $ids,
        );
    }

    private function getShortcutIds(array $shortcuts): array
    {
        $ids = array_map($this->getShortcutId(...), $shortcuts);
        $counts = array_count_values(array_filter($ids));
        foreach ($ids as $key => $id) {
            if ($id !== null && $counts[$id] > 1) {
                // Identical literals are interchangeable. An ambiguous closure may have a different bound object.
                $ids[$key] = $shortcuts[$key] instanceof Closure ? null : hash('sha256', serialize([$id, $key]));
            }
        }

        return $ids;
    }

    private function getShortcutId(mixed $shortcut): ?string
    {
        if ($shortcut instanceof Closure) {
            $definition = new ReflectionFunction($shortcut);
            if ($definition->isAnonymous() && ! $this->hasUniqueShortcutSource($definition)) {
                return null;
            }

            // Use the configured action, before its result changes with the clock or draft.
            $shortcut = [
                $definition->getClosureCalledClass()?->getName(),
                $definition->getFileName(),
                $definition->getName(),
                $definition->getStartLine(),
                $definition->getEndLine(),
                $definition->getClosureUsedVariables(),
            ];
        }

        try {
            return hash('sha256', serialize($shortcut));
        } catch (Throwable) {
            // A definition that cannot be identified across requests cannot be applied safely.
            return null;
        }
    }

    private function hasUniqueShortcutSource(ReflectionFunction $definition): bool
    {
        $file = $definition->getFileName();
        if ($file === false || ! is_readable($file)) {
            return false;
        }

        // Reflection gives line numbers without columns for anonymous functions.
        $source = new SplFileObject($file);
        $source->seek($definition->getStartLine() - 1);
        $tokens = array_values(array_filter(
            PhpToken::tokenize('<?php '.$source->current()),
            static fn (PhpToken $token): bool => ! $token->isIgnorable(),
        ));
        $functions = array_keys(array_filter($tokens, static fn (PhpToken $token): bool => $token->is([T_FN, T_FUNCTION])));

        if (count($functions) === 1) {
            return true;
        }

        // A selector that directly returns an array cannot also be a value action.
        // Allow its single nested closure, but leave siblings indistinguishable.
        if (count($functions) !== 2 || ! ($this->shortcuts instanceof Closure)) {
            return false;
        }

        $selector = new ReflectionFunction($this->shortcuts);
        if ($selector->getFileName() !== $file || $selector->getStartLine() !== $definition->getStartLine()
            || $selector->getEndLine() !== $definition->getStartLine()) {
            return false;
        }

        [$outer, $inner] = $functions;
        $arrow = $tokens[$outer]->is(T_FN);
        $depth = 0;
        for ($body = $outer + 1; $body < $inner; $body++) {
            $depth += (int) $tokens[$body]->is(ord('(')) - (int) $tokens[$body]->is(ord(')'));
            if ($depth === 0 && $tokens[$body]->is($arrow ? T_DOUBLE_ARROW : ord('{'))) {
                break;
            }
        }

        $array = $body + ($arrow ? 1 : 2);
        if ($array >= $inner || ! $tokens[$array]->is(ord('[')) || (! $arrow && ! $tokens[$body + 1]->is(T_RETURN))) {
            return false;
        }

        $depth = 1;
        for ($end = $array + 1; isset($tokens[$end]); $end++) {
            $depth += (int) $tokens[$end]->is([ord('['), T_ATTRIBUTE]) - (int) $tokens[$end]->is(ord(']'));
            if ($depth === 0) {
                return $end > $inner && ($arrow
                    ? ! isset($tokens[$end + 1]) || $tokens[$end + 1]->is([',', ')', ';', ']', '}'])
                    : ($tokens[$end + 1] ?? null)?->is(';') && ($tokens[$end + 2] ?? null)?->is('}'));
            }
        }

        return false;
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

    private function getShortcutSelection(CarbonImmutable $now, ?array $draft): CarbonImmutable
    {
        if ($draft === null) {
            // Raw state is civil time and may contain placeholders for incomplete input.
            $state = $this->hasContainer() ? $this->getRawState() : null;
            $parts = is_string($state) ? explode(' ', $state, 2) : [];
            $draft = ['date' => $parts[0] ?? null, 'time' => $parts[1] ?? $parts[0] ?? null];
        }

        $dayPart = $draft['date'] ?? null;
        $day = null;
        if ($this->hasDate() && is_string($dayPart) && preg_match('/^(\d{4})-(\d{2})-(\d{2})\z/', $dayPart, $date)
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1])) {
            $day = $date[0];
        }

        $timePart = $draft['time'] ?? null;
        $time = null;
        if ($this->hasTime() && is_string($timePart) && preg_match('/^((?:[01]\d|2[0-3]):[0-5]\d)(?::([0-5]\d))?\z/', $timePart, $clock)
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
