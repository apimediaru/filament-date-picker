<?php

namespace ApiMedia\FilamentDatePicker\Forms\Components\Concerns;

use ApiMedia\FilamentDatePicker\Support\ShortcutResolver;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Filament\Schemas\Components\Component as SchemaComponent;
use Filament\Support\Components\Attributes\Exposed;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Livewire\Attributes\Renderless;
use Livewire\Component as LivewireComponent;
use PhpToken;
use ReflectionFunction;
use SplFileObject;
use UnitEnum;

/** @internal */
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
        $limits = $this->getShortcutLimits();
        $matches = $id === null ? [] : array_values(array_filter(
            $shortcuts,
            static fn (array $shortcut): bool => $shortcut['id'] === $id,
        ));
        $applied = count($matches) === 1 && ! $this->shortcutViolatesLimits($matches[0], $draft, $limits)
            ? $matches[0]
            : null;

        return [
            'shortcuts' => $shortcuts,
            'applied' => $applied,
            'limits' => $limits,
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
        $definitions = $shortcuts;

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
            $live ? $this->getShortcutIds($definitions, $shortcuts) : [],
        );
    }

    private function getShortcutIds(array $definitions, array $values): array
    {
        $ids = [];
        foreach ($definitions as $key => $definition) {
            $ids[$key] = $this->getShortcutId($definition, $values[$key]);
        }

        $counts = array_count_values(array_filter($ids));
        foreach ($ids as $key => $id) {
            if ($id !== null && $counts[$id] > 1) {
                // Identical literals are interchangeable. Indistinguishable closures are not.
                $ids[$key] = $definitions[$key] instanceof Closure ? null : hash('sha256', serialize([$id, $key]));
            }
        }

        return $ids;
    }

    private function getShortcutId(mixed $shortcut, mixed $value): ?string
    {
        try {
            if (! ($shortcut instanceof Closure)) {
                return hash('sha256', serialize(['literal', $this->shortcutIdentityValue($shortcut)]));
            }

            $definition = new ReflectionFunction($shortcut);
            $identity = [
                'closure',
                $definition->getClosureCalledClass()?->getName(),
                $definition->getClosureScopeClass()?->getName(),
                $definition->getFileName(),
                $definition->getName(),
                $definition->getStartLine(),
                $definition->getEndLine(),
                $this->shortcutIdentityValue($definition->getClosureThis()),
                $this->shortcutIdentityValue($definition->getClosureUsedVariables()),
            ];

            if ($definition->isAnonymous() && $this->sharesShortcutSource($definition)) {
                // PHP exposes no column. Require the same returned expression or instant
                // when the source span alone cannot distinguish the action.
                $identity[] = $this->shortcutIdentityValue($value);
            }

            return hash('sha256', serialize($identity));
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    private function sharesShortcutSource(ReflectionFunction $definition): bool
    {
        $file = $definition->getFileName();
        if ($file === false || ! is_readable($file)) {
            return true;
        }

        $source = new SplFileObject($file);
        $source->seek($definition->getStartLine() - 1);
        $count = count(array_filter(
            PhpToken::tokenize('<?php '.$source->current()),
            static fn (PhpToken $token): bool => $token->is([T_FN, T_FUNCTION]),
        ));

        // The list closure cannot itself be a value action. Ignore its declaration
        // if it starts on the same line.
        if ($this->shortcuts instanceof Closure) {
            $selector = new ReflectionFunction($this->shortcuts);
            if ($selector->isAnonymous() && $selector->getFileName() === $file
                && $selector->getStartLine() === $definition->getStartLine()) {
                $count--;
            }
        }

        return $count !== 1;
    }

    private function shortcutIdentityValue(mixed $value, int $depth = 0): mixed
    {
        if (is_scalar($value) || $value === null) {
            return $value;
        }

        // Bound receivers and captures must have an identity across Livewire requests.
        return match (true) {
            is_array($value) && $depth < 32 => ['array', array_map(
                fn (mixed $item): mixed => $this->shortcutIdentityValue($item, $depth + 1),
                $value,
            )],
            $value instanceof DateTimeInterface => ['datetime', $value->format('U.u e')],
            $value instanceof UnitEnum => ['enum', $value::class, $value->name],
            $value instanceof LivewireComponent => ['livewire', $value::class, $value->getId()],
            $value instanceof SchemaComponent && $value->hasContainer() && ($key = $value->getKey()) !== null => [
                'schema', $value::class, $value->getLivewire()->getId(), $key,
            ],
            $value instanceof Model && $value->exists && is_scalar($key = $value->getKey()) => [
                'model', $value::class, $value->getConnectionName(), $value->getTable(), $key,
            ],
            default => throw new InvalidArgumentException('Shortcut definition lacks a stable identity.'),
        };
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
        return $this->shortcutViolatesLimits($shortcut, $draft, $this->getShortcutLimits());
    }

    private function getShortcutLimits(): array
    {
        return [
            'min' => $this->getDateLimitForInput($this->getMinDate()),
            'max' => $this->getDateLimitForInput($this->getMaxDate(), isMaximum: true),
            'disabledDates' => $this->getDisabledDates(),
            'steps' => $this->getEditorSteps(),
        ];
    }

    private function shortcutViolatesLimits(array $shortcut, array $draft, array $limits): bool
    {
        if ($shortcut['invalidLocalTime'] ?? false) {
            return true;
        }

        $parts = $shortcut['parts'];
        $day = $this->hasDate() ? ($parts['date'] ?? $draft['date'] ?? null) : null;
        $time = $this->hasTime() ? ($parts['time'] ?? $draft['time'] ?? null) : null;
        ['min' => $min, 'max' => $max, 'disabledDates' => $disabledDates, 'steps' => $steps] = $limits;

        if ($day !== null) {
            if ($this->parseShortcutDay($day) === null) {
                return true;
            }

            if (in_array($day, $disabledDates, true)
                || ($min && $day < substr($min, 0, 10)) || ($max && $day > substr($max, 0, 10))) {
                return true;
            }
        }

        if ($time === null) {
            return false;
        }

        $time = $this->parseShortcutTime($time);
        if ($time === null) {
            return true;
        }

        [$hour, $minute, $second] = explode(':', $time);
        if ((int) $hour % $steps['H'] || (int) $minute % $steps['i'] || (int) $second % $steps['s']) {
            return true;
        }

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

    private function parseShortcutDay(mixed $day): ?string
    {
        return is_string($day) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $date)
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]) ? $day : null;
    }

    private function parseShortcutTime(mixed $time): ?string
    {
        if (! is_string($time) || ! preg_match('/^((?:[01]\d|2[0-3]):[0-5]\d)(?::([0-5]\d))?$/D', $time, $clock)
            || ($this->hasSeconds() && ! isset($clock[2]))) {
            return null;
        }

        return $clock[1].':'.($this->hasSeconds() ? $clock[2] : '00');
    }

    private function getShortcutSelection(CarbonImmutable $now, ?array $draft): CarbonImmutable
    {
        if ($draft === null) {
            // Raw state is civil time and may contain placeholders for incomplete input.
            $state = $this->hasContainer() ? $this->getRawState() : null;
            $parts = is_string($state) ? explode(' ', $state, 2) : [];
            $draft = ['date' => $parts[0] ?? null, 'time' => $parts[1] ?? $parts[0] ?? null];
        }

        $day = $this->hasDate() ? $this->parseShortcutDay($draft['date'] ?? null) : null;
        $time = $this->hasTime() ? $this->parseShortcutTime($draft['time'] ?? null) : null;

        if ($day === null && $time === null) {
            return $now;
        }

        $day ??= $now->toDateString();
        $time = $time === null ? $now->format('H:i:s.u') : $time.'.000000';

        return CarbonImmutable::createFromFormat('!Y-m-d H:i:s.u', "{$day} {$time}", $now->getTimezone());
    }
}
