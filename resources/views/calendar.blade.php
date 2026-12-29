{{-- Filament owns grid navigation, positioning and focus. Only a civil day crosses this boundary. --}}
<div
    x-load
    x-load-src="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc('date-time-picker', 'filament/forms') }}"
    x-data="dateTimePickerFormComponent({
        defaultFocusedDate: @js($field->getDefaultFocusedDate()),
        displayFormat: 'YYYY-MM-DD', firstDayOfWeek: {{ $options['firstDayOfWeek'] }},
        locale: @js($field->getLocale()), state: null, isAutofocused: false,
        shouldCloseOnDateSelection: @js($options['closeOnDateSelection']),
    })"
    x-init="
        getToday = () => window.dayjs.utc(today()).locale(@js($field->getLocale()));
        setState = date => { if (date) pick(date.format('YYYY-MM-DD')) }
    "
    x-effect="state = selectedDay"
    x-on:focusout="handleFocusOut($event)"
    x-on:keydown.escape="if (isOpen()) { $event.preventDefault(); $event.stopPropagation(); closePanel(true) }"
    x-on:dropdown-escape="if (isOpen()) { closePanel(true); $event.preventDefault() }"
    x-on:click.outside="isOpen() && closePanel()"
    x-on:livewire:navigating.window="closePanel()"
    wire:ignore
>
    <input type="hidden" x-ref="minDate" value="{{ $min }}">
    <input type="hidden" x-ref="maxDate" value="{{ $max }}">
    <input type="hidden" x-ref="disabledDates" value="{{ json_encode($options['disabledDates']) }}">
    <x-filament::icon-button
        style="margin:0" type="button" icon="heroicon-o-calendar-days" color="gray" label="Открыть календарь"
        :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
        x-ref="button" aria-haspopup="dialog" aria-controls="{{ $id }}-calendar"
        x-bind:aria-expanded="isPanelOpen.toString()"
        x-on:click="
            if (!isOpen()) {
                yearCursor = monthCursor = null
                focusedDate = getDefaultFocusedDate() ?? getToday()
            }
            togglePanelVisibility()
        "
        :attributes="$field->getExtraTriggerAttributeBag()"
    />
    <div x-cloak x-show="isPanelOpen" x-ref="panel" id="{{ $id }}-calendar"
        style="min-width:16.5rem;max-height:calc(100dvh - 1rem);overflow-y:auto;--calendar-grid-height:{{ $options['fixedWeekNumber'] === 6 ? '13.5rem' : '11.5rem' }}"
        role="dialog" aria-label="{{ $field->getLabel() }}" class="fi-fo-date-time-picker-panel">
        @include('filament-date-picker::calendar-grid')
        @include('filament-date-picker::shortcuts')
    </div>
</div>
