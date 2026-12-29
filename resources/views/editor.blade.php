@php
    use Filament\Support\Facades\FilamentAsset;

    $id = $field->getId();
    $path = $field->getStatePath();
    $locked = $field->isDisabled() || $field->isReadOnly();
    $liveShortcuts = ! $locked && $field->hasLiveShortcuts();
    $shortcuts = $locked ? [] : $field->getShortcuts();
    $format = $field->getDisplayFormat();
    $options = [
        'format' => $format,
        'zone' => $timezone,
        'min' => $min,
        'max' => $max,
        'disabledDates' => $field->getDisabledDates(),
        'liveShortcuts' => $liveShortcuts,
        'closeOnDateSelection' => $field->shouldCloseOnDateSelection(),
        'showDaysOutsideCurrentMonth' => $field->shouldShowDaysOutsideCurrentMonth(),
        'fixedWeekNumber' => $field->getFixedWeekNumber(),
        'firstDayOfWeek' => $field->getFirstDayOfWeek(),
        'steps' => ['H' => max(1, $field->getHoursStep()), 'i' => max(1, $field->getMinutesStep()), 's' => max(1, $field->getSecondsStep())],
        'wheelSrc' => $field->hasTime() ? FilamentAsset::getAlpineComponentSrc('time-wheels', 'apimediaru/filament-date-picker') : null,
        'calendarSrc' => $field->hasTime() && $field->hasDate() ? FilamentAsset::getAlpineComponentSrc('date-time-picker', 'filament/forms') : null,
    ];
    // A render caused by a dirty form field can arrive during an open shortcut request.
    // Keep the live editor mounted while its action results are refreshed separately.
    $editorKey = md5(serialize([$options, $locked, $liveShortcuts ? [] : $shortcuts]));
@endphp

<div
    x-load
    x-load-src="{{ FilamentAsset::getAlpineComponentSrc('date-editor', 'apimediaru/filament-date-picker') }}"
    x-data="dateEditor({{ Js::from($options) }}, $wire.{{ $field->applyStateBindingModifiers("\$entangle('{$path}')") }}, {{ Js::from($liveShortcuts ? $shortcuts : []) }})"
    wire:key="{{ $field->getLivewireKey() }}.{{ $editorKey }}"
    {{ $field->getExtraAlpineAttributeBag()->class(['fi-date-editor']) }}
    style="display:flex;align-items:center;width:100%;min-width:0;padding-inline-end:.125rem"
>
    <input
        x-ref="editor"
        id="{{ $id }}"
        type="text"
        inputmode="numeric"
        autocomplete="off"
        spellcheck="false"
        placeholder="{{ $field->getPlaceholder() ?? strtr($format, ['d'=>'ДД', 'm'=>'ММ', 'Y'=>'ГГГГ', 'H'=>'ЧЧ', 'i'=>'ММ', 's'=>'СС']) }}"
        @disabled($field->isDisabled())
        @readonly($field->isReadOnly())
        @if ($field->isRequired()) aria-required="true" @endif
        @if ($field->isAutofocused()) autofocus @endif
        @if (! $locked)
            x-on:focus="focus()"
            x-on:click="place()"
            x-on:keydown="key($event)"
            x-on:beforeinput="beforeInput($event)"
            x-on:input="replace($el.value)"
            x-on:paste.prevent="replace($event.clipboardData.getData('text'))"
            x-on:blur="finish()"
        @endif
        {{ $field->getExtraInputAttributeBag()->merge($field->getAccessibilityAttributes())->class(['fi-fo-date-time-picker-display-text-input']) }}
        style="min-width:0;font-variant-numeric:tabular-nums"
    />
    @if (! $locked)
        <x-filament::icon-button
            style="margin:0;flex:none" type="button" icon="heroicon-m-x-mark" color="gray" label="Очистить"
            x-cloak x-show="value" x-on:click="clear()"
        />
        @if ($field->hasTime())
            @include('filament-date-picker::time')
        @else
            @include('filament-date-picker::calendar')
        @endif
    @endif
</div>
