@php
    $hasDate = $field->hasDate();
    $units = ['H' => 'Часы', 'i' => 'Минуты'];
    if ($field->hasSeconds()) {
        $units['s'] = 'Секунды';
    }
    $steps = array_intersect_key($options['steps'], $units);
@endphp
<div
    @if ($hasDate)
        x-load
        x-data="filamentWheelCalendar({{ Js::from($steps) }}, @js($timezone), {
            defaultFocusedDate: @js($field->getDefaultFocusedDate()), displayFormat: 'YYYY-MM-DD', state: null,
            firstDayOfWeek: {{ $options['firstDayOfWeek'] }}, locale: @js($field->getLocale()),
            isAutofocused: false, shouldCloseOnDateSelection: false,
        })"
    @else
        x-load
        x-load-src="{{ $options['wheelSrc'] }}"
        x-data="filamentTimeWheels({{ Js::from($steps) }}, @js($timezone))"
    @endif
    x-on:click.outside="dismiss()"
    x-on:focusout="if ($event.relatedTarget && !$el.contains($event.relatedTarget)) dismiss()"
    x-on:keydown.escape="if (isPanelOpen) { $event.preventDefault(); $event.stopPropagation(); dismiss(true) }"
    x-on:dropdown-escape="if (isPanelOpen) { dismiss(true); $event.preventDefault() }"
    x-on:livewire:navigating.window="dismiss()"
    wire:ignore
>
    @if ($hasDate)
        <input type="hidden" x-ref="minDate" value="{{ $min }}">
        <input type="hidden" x-ref="maxDate" value="{{ $max }}">
        <input type="hidden" x-ref="disabledDates" value="{{ json_encode($options['disabledDates']) }}">
    @endif
    <x-filament::icon-button type="button" style="margin:0" color="gray"
        :icon="$hasDate ? 'heroicon-o-calendar-days' : 'heroicon-o-clock'"
        :label="$hasDate ? 'Открыть календарь' : 'Выбрать время'"
        :attributes="$field->getExtraTriggerAttributeBag()"
        :loading-indicator="false"
        wire:target.except="callSchemaComponentMethod"
        x-ref="button" aria-haspopup="dialog" aria-controls="{{ $id }}-wheels"
        x-bind:aria-expanded="isPanelOpen.toString()" x-on:click="isPanelOpen ? dismiss(true) : begin()"
    />
    <div x-cloak x-bind:hidden="!isPanelOpen" x-ref="panel" id="{{ $id }}-wheels"
        x-anchor.bottom-end.offset.8="$refs.button"
        style="--calendar-grid-height:{{ $options['fixedWeekNumber'] === 6 ? '13.5rem' : '11.5rem' }}"
        role="dialog" aria-label="{{ $field->getLabel() }}" class="fi-fo-date-time-picker-panel wheel-panel">
        @if ($hasDate)
            <div class="wheel-switch" role="group" aria-label="Часть срока">
                <button type="button" x-on:click="showDate()" x-bind:aria-pressed="!onTime">
                    <x-filament::icon icon="heroicon-m-calendar-days" />
                    <span x-text="dayLabel"></span>
                </button>
                <button type="button" x-on:click="showTime()" x-bind:aria-pressed="onTime">
                    <x-filament::icon icon="heroicon-m-clock" />
                    <span x-text="timeChosen ? timeLabel : 'Время'"></span>
                </button>
            </div>
        @endif
        <div class="wheel-faces">
            @if ($hasDate)
                <div x-bind:aria-hidden="onTime" class="wheel-date">
                    @include('filament-date-picker::calendar-grid')
                </div>
            @endif
            <div x-bind:aria-hidden="!onTime" class="wheel-time">
                <div class="wheel-columns" x-on:keydown.enter.prevent.stop="accept()">
                    @foreach ($units as $token => $label)
                        <div class="wheel-column">
                            <span class="wheel-label">{{ $label }}</span>
                            <div role="spinbutton" tabindex="0" aria-label="{{ $label }}"
                                aria-valuemin="0" aria-valuemax="{{ $token === 'H' ? 23 : 59 }}"
                                x-bind:aria-valuenow="digits.{{ $token }}"
                                class="wheel-track" data-token="{{ $token }}"
                                x-on:pointerdown="startDrag($event)"
                                x-on:pointermove="moveDrag($event)"
                                x-on:lostpointercapture="endDrag($event)"
                                x-on:scroll="scrollWheel($el)"
                                x-on:scrollend="settleWheel($el)"
                                x-on:click="pickRow($event)"
                                x-on:keydown="wheelKey($event)"
                                x-on:blur="bufferedDigit = ''"></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        @include('filament-date-picker::shortcuts')
        <div class="wheel-actions">
            @if (max($steps) === 1)
                <button type="button" class="wheel-now" x-show="onTime" x-on:click="useNow()">Сейчас</button>
            @endif
            <button type="button" class="wheel-cancel" x-on:click="dismiss(true)">Отмена</button>
            <x-filament::button type="button" size="sm" :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
                x-bind:disabled="!canApply" x-on:click="accept()">Готово</x-filament::button>
        </div>
    </div>
</div>
