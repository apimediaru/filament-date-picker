<?php

namespace ApiMedia\FilamentDatePicker\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonTimeZone;
use DateTimeInterface;
use Exception;
use InvalidArgumentException;

final class ShortcutResolver
{
    /** @return list<array{label: string, parts: array{date?: string, time?: string}}> */
    public function resolve(array $shortcuts, string $field, CarbonImmutable $now, bool $hasDate, bool $hasTime, bool $hasSeconds): array
    {
        $resolved = [];
        foreach ($shortcuts as $key => $shortcut) {
            $error = "Shortcut [{$key}] for field [{$field}]";
            if (is_string($key) && trim($key) === '') {
                throw new InvalidArgumentException("{$error} requires a non-empty label.");
            }
            if ($shortcut === null) {
                continue;
            }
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

                try {
                    $value = $this->parse($expression, $parsed, $now);
                } catch (Exception $exception) {
                    throw new InvalidArgumentException("{$error} has an invalid Carbon expression [{$expression}].", previous: $exception);
                }
            }

            $parts = [];
            if ($hasDate && (! $hasTime || $expression === null || ! preg_match('/^\d{2}:\d{2}(?::\d{2})?$/D', $expression))) {
                $parts['date'] = $value->toDateString();
            }
            if ($hasTime && (! $hasDate || $expression === null || ! $this->isDateOnly($expression, $parsed))) {
                $parts['time'] = $value->format($hasSeconds ? 'H:i:s' : 'H:i');
            }
            $resolved[] = [
                'label' => is_string($key) ? $key : implode(' ', $parts),
                'parts' => $parts,
            ];
        }

        return $resolved;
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

    private function parse(string $expression, array $parsed, CarbonImmutable $now): CarbonImmutable
    {
        if (str_starts_with($expression, '@')) {
            return CarbonImmutable::parse($expression)->setTimezone($now->getTimezone());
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

        return $base->modify($expression)->setTimezone($now->getTimezone());
    }

    private function isDateOnly(string $expression, array $parsed): bool
    {
        $relative = $parsed['relative'] ?? [];
        if (($relative['hour'] ?? 0) || ($relative['minute'] ?? 0) || ($relative['second'] ?? 0)
            || preg_match('/\b(?:now|noon|midnight|hours?|minutes?|mins?|seconds?|secs?)\b/i', $expression)) {
            return false;
        }

        if ($parsed['hour'] !== false) {
            if ($parsed['hour'] || $parsed['minute'] || $parsed['second'] || $parsed['fraction']) {
                return false;
            }

            // Calendar words can set midnight implicitly. Only an explicit clock
            // conflicts with a second clock, so let timelib distinguish the two.
            $probe = date_parse($expression.' 12:00');
            if ($probe['error_count'] || $probe['hour'] !== 12) {
                return false;
            }
        }

        return $relative !== [] || $parsed['year'] !== false || $parsed['month'] !== false || $parsed['day'] !== false
            || preg_match('/\b(?:today|tomorrow|yesterday)\b/i', $expression) === 1;
    }
}
