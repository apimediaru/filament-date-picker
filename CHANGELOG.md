# Changelog

## v0.3.0

- Внутренние трейты `HasDateEditor` и `HasShortcuts` перенесены из `ApiMedia\FilamentDatePicker\Forms\Components` в `ApiMedia\FilamentDatePicker\Forms\Components\Concerns`. Если вы подключали трейты напрямую, обновите импорты. API компонентов не изменился.

## v0.2.1

- Исправлена потеря даты при выборе быстрого действия с `live: true` в модальном окне действия таблицы Filament. Escape и клик вне календаря по-прежнему отменяют выбор до получения ответа.

## v0.2.0

- Несовместимое изменение. `shortcuts()` принимает выражения Carbon, объекты даты и замыкания. Замените `['days' => 7]` на `'+7 days'`, `['time' => '18:00']` на `'18:00'`, а `['days' => 1, 'time' => '09:00']` на `'tomorrow 09:00'`. См. [переход со старых массивов](README.md#переход-со-старых-массивов-days-и-time).
- По умолчанию вычисленные действия действуют до следующего серверного рендера. Включите `live: true`, если давно открытая форма должна пересчитывать относительные даты после полуночи в зоне поля.
- Добавлены локализованные подписи, четыре режима превью, подсветка совпадений, проверка ограничений по текущему черновику и динамический пересчёт через Livewire.

## v0.1.0

- Added keyboard-editable date, time and date-time fields for Filament 5.
- Added month and year grids, adjacent dates, configurable calendar height and shortcuts.
- Added time wheels with keyboard, mouse and touch controls, configurable steps and optional seconds.
- Kept calendar dates and standalone times independent of timezone conversions.
- Included a Workbench with examples and tests for Livewire and Chromium.
