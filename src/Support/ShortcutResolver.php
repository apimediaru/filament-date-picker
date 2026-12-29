<?php

namespace ApiMedia\FilamentDatePicker\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use Carbon\CarbonTimeZone;
use Closure;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;

final class ShortcutResolver
{
    private const CLOCK_EXPRESSION = '/^\d{2}:\d{2}(?::\d{2})?$/D';

    public function __construct(private readonly string $locale) {}

    /** @return list<array{id?: ?string, label: string, preview: ?string, parts: array{date?: string, time?: string}, invalidLocalTime?: true}> */
    public function resolve(
        array $shortcuts,
        string $field,
        CarbonImmutable $now,
        bool $hasDate,
        bool $hasTime,
        bool $hasSeconds,
        bool|string|Closure $preview = false,
        array $ids = [],
    ): array {
        $resolved = [];
        foreach ($shortcuts as $key => $shortcut) {
            $error = "Shortcut [{$key}] for field [{$field}]";
            if (is_string($key) && trim($key) === '') {
                throw new InvalidArgumentException("{$error} requires a non-empty label.");
            }
            if ($shortcut === null) {
                continue;
            }

            $timeOnly = false;
            $gap = null;
            if ($shortcut instanceof DateTimeInterface) {
                $expression = null;
                $value = CarbonImmutable::instance($shortcut)->setTimezone($now->getTimezone());
            } else {
                if (! is_string($shortcut)) {
                    throw new InvalidArgumentException("{$error} has unsupported value type [".get_debug_type($shortcut).']. Expected a Carbon expression, DateTimeInterface object, or null.');
                }

                $expression = trim($shortcut);
                if ($expression === '') {
                    throw new InvalidArgumentException("{$error} requires a non-empty Carbon expression.");
                }
                $parsed = date_parse($expression);
                if ($parsed['error_count'] || $this->hasInvalidDateOrTime($parsed, $now)) {
                    throw new InvalidArgumentException("{$error} has an invalid Carbon expression [{$expression}].");
                }

                $timeOnly = preg_match(self::CLOCK_EXPRESSION, $expression) === 1;
                try {
                    [$value, $gap] = $this->parse($expression, $parsed, $now, $timeOnly);
                } catch (Exception $exception) {
                    throw new InvalidArgumentException("{$error} has an invalid Carbon expression [{$expression}].", previous: $exception);
                }
            }

            $invalidLocalTime = $hasTime && $gap !== null;
            if ($invalidLocalTime) {
                $value = $gap;
            }
            if ($timeOnly && ! $hasTime && $value->toDateString() !== $now->toDateString()) {
                // A calendar-only action still uses the original anchor day.
                $value = $now->startOfDay();
            }
            if ($hasTime && ! $hasSeconds) {
                $value = $value->startOfMinute();
            }

            $parts = [];
            if ($hasDate && (! $hasTime || ! $timeOnly)) {
                $parts['date'] = $value->toDateString();
            }
            if ($hasTime && (! $hasDate || $expression === null || ! $this->isDateOnly($expression, $parsed))) {
                $parts['time'] = $value->format($hasSeconds ? 'H:i:s' : 'H:i');
            }
            $value = $value->locale($this->locale);
            $label = is_string($key) ? $key : $this->automaticLabel($expression, $value, $parts, $hasSeconds);
            $previewLabel = match (true) {
                $preview === false => null,
                $preview === true => $this->formatParts($value, $parts, $value->year !== $now->year ? 'D MMM YYYY' : 'D MMM', $hasSeconds),
                $preview instanceof Closure => $preview($value->toMutable()),
                default => $value->translatedFormat($preview),
            };
            $resolved[] = [
                ...(array_key_exists($key, $ids) ? ['id' => $ids[$key]] : []),
                'label' => $label,
                'preview' => $preview === true && $previewLabel === $label ? null : $previewLabel,
                'parts' => $parts,
                ...($invalidLocalTime ? ['invalidLocalTime' => true] : []),
            ];
        }

        return $resolved;
    }

    private function automaticLabel(?string $expression, CarbonImmutable $value, array $parts, bool $hasSeconds): string
    {
        $word = strtolower($expression ?? '');
        if (in_array($word, ['today', 'tomorrow', 'yesterday'], true)) {
            $label = $value->getTranslationMessage("diff_{$word}");
            if ($label !== null) {
                return rtrim($label, ',');
            }
        }

        if (preg_match('/^([+-]?)\s*(\d+)\s*(year|month|week|day|hour|minute|second|min|sec)s?(\s+ago)?$/D', $word, $shift)) {
            $unit = match ($shift[3]) {
                'min' => 'minute',
                'sec' => 'second',
                default => $shift[3],
            };
            $interval = CarbonInterval::fromString("{$shift[2]} {$unit}")->locale($this->locale);
            $interval->invert = (int) (($shift[1] !== '-') !== isset($shift[4]));

            return $interval->forHumans([
                'syntax' => CarbonInterface::DIFF_RELATIVE_TO_NOW,
                'minimumUnit' => $unit,
                'options' => 0,
            ]);
        }

        if (isset($parts['time']) && preg_match(self::CLOCK_EXPRESSION, $word)) {
            return $parts['time'];
        }

        return $this->formatParts($value, $parts, 'LL', $hasSeconds);
    }

    private function formatParts(CarbonImmutable $value, array $parts, string $dateFormat, bool $hasSeconds): string
    {
        $format = [];
        if (isset($parts['date'])) {
            $format[] = $dateFormat;
        }
        if (isset($parts['time'])) {
            $format[] = $hasSeconds ? 'LTS' : 'LT';
        }

        return $value->isoFormat(implode(' ', $format));
    }

    private function hasInvalidDateOrTime(array $parsed, CarbonImmutable $now): bool
    {
        if (! $parsed['warning_count']) {
            return false;
        }

        // Without a year, timelib can warn even when the anchored date is valid.
        return array_values($parsed['warnings']) !== ['The parsed date was invalid']
            || ! checkdate(
                $parsed['month'] === false ? $now->month : $parsed['month'],
                $parsed['day'] === false ? 1 : $parsed['day'],
                $parsed['year'] === false ? $now->year : $parsed['year'],
            );
    }

    /** @return array{CarbonImmutable, ?CarbonImmutable} */
    private function parse(string $expression, array $parsed, CarbonImmutable $now, bool $timeOnly): array
    {
        if (str_starts_with($expression, '@')) {
            return [CarbonImmutable::parse($expression)->setTimezone($now->getTimezone()), null];
        }

        if ($timeOnly) {
            // A time-only action is usable on other days. Anchor its preview to the
            // first day on which this clock exists in the field timezone.
            $clock = $now->shiftTimezone('UTC')->modify($expression);
            while (true) {
                $local = $clock->shiftTimezone($now->getTimezone());
                if ($local->format('Y-m-d H:i:s') === $clock->format('Y-m-d H:i:s')) {
                    return [$local, null];
                }

                $clock = $clock->addDay();
            }
        }

        // modify() anchors relative and incomplete expressions, but ignores their timezone.
        $zone = match ($parsed['zone_type'] ?? null) {
            1 => CarbonTimeZone::createFromMinuteOffset($parsed['zone'] / 60),
            2 => $parsed['tz_abbr'],
            3 => $parsed['tz_id'],
            default => $now->getTimezone(),
        };
        $base = $now->setTimezone($zone);
        if ($parsed['hour'] === false && ($parsed['month'] !== false || $parsed['day'] !== false)) {
            $base = $base->startOfDay();
        }

        $value = $base->modify($expression);
        $relative = $parsed['relative'] ?? [];
        $hasClockShift = ($relative['hour'] ?? 0) || ($relative['minute'] ?? 0) || ($relative['second'] ?? 0);
        $gap = null;
        if (! $hasClockShift && $this->hasExplicitClock($expression, $parsed)) {
            // Resolve the intended civil time on a clock that never advances for DST.
            $wallTime = $base->shiftTimezone('UTC')->modify($expression);
            if ($value->format('Y-m-d H:i:s') !== $wallTime->format('Y-m-d H:i:s')) {
                $gap = $wallTime;
            }
        }

        return [$value->setTimezone($now->getTimezone()), $gap];
    }

    private function hasExplicitClock(string $expression, array $parsed): bool
    {
        if ($parsed['hour'] === false) {
            return false;
        }

        if ($parsed['hour'] || $parsed['minute'] || $parsed['second'] || $parsed['fraction']
            || preg_match('/\bmidnight\b/i', $expression)) {
            return true;
        }

        // Calendar words can set midnight implicitly. Only an explicit numeric clock
        // conflicts with a second clock, so let timelib distinguish the two.
        $probe = date_parse($expression.' 12:00');

        return $probe['error_count'] || $probe['hour'] !== 12;
    }

    private function isDateOnly(string $expression, array $parsed): bool
    {
        $relative = $parsed['relative'] ?? [];
        if (str_starts_with($expression, '@')
            || ($relative['hour'] ?? 0) || ($relative['minute'] ?? 0) || ($relative['second'] ?? 0)
            || preg_match('/\b(?:now|noon|midnight)\b|(?:\b|(?<=\d))(?:hours?|minutes?|mins?|seconds?|secs?)\b/i', $expression)) {
            return false;
        }

        if ($this->hasExplicitClock($expression, $parsed)) {
            return false;
        }

        return $relative !== [] || $parsed['year'] !== false || $parsed['month'] !== false || $parsed['day'] !== false
            || preg_match('/\b(?:today|tomorrow|yesterday)\b/i', $expression) === 1;
    }
}
