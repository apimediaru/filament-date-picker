@include('filament-date-picker::years')
@include('filament-date-picker::months')
{{-- Switch views synchronously so the new grid can receive focus on Alpine's next tick. --}}
<div x-bind:hidden="!!monthCursor || yearCursor !== null" class="fi-fo-date-time-picker-panel-header">
    <x-filament::icon-button type="button" label="Предыдущий месяц" icon="heroicon-m-chevron-left"
        :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
        color="gray" x-on:click="focusedDate = focusedDate.subtract(1, 'month')" />
    <button type="button" x-ref="chooseMonth" class="fi-fo-date-time-picker-month-select"
        style="display:flex;align-items:center;justify-content:center;gap:.5rem"
        x-bind:aria-label="'Выбрать месяц, ' + months[focusedMonth]" x-on:click="focusMonth(focusedDate.date(1))">
        <span x-text="months[focusedMonth]" style="text-transform:capitalize"></span>
        <x-filament::icon icon="heroicon-m-chevron-down" style="width:1rem;height:1rem" />
    </button>
    <button type="button" x-ref="chooseYear" class="fi-fo-date-time-picker-month-select"
        style="display:flex;align-items:center;justify-content:space-between;gap:.5rem;flex:none"
        x-bind:aria-label="'Выбрать год, ' + focusedYear" x-on:click="focusYear(focusedYear)">
        <span x-text="focusedYear"></span>
        <x-filament::icon icon="heroicon-m-chevron-down" style="width:1rem;height:1rem" />
    </button>
    <x-filament::icon-button type="button" label="Следующий месяц" icon="heroicon-m-chevron-right"
        :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
        color="gray" x-on:click="focusedDate = focusedDate.add(1, 'month')" />
</div>
<div aria-live="polite" x-text="getCalendarLabel()" class="fi-fo-date-time-picker-calendar-description"></div>
<div x-bind:hidden="!!monthCursor || yearCursor !== null" role="grid" tabindex="-1" x-ref="calendar" x-bind:aria-label="getCalendarLabel()"
    x-on:keydown="handleCalendarKeydown($event)" class="fi-fo-date-time-picker-calendar">
    <div role="row" class="fi-fo-date-time-picker-calendar-header">
        <template x-for="(name, i) in dayLabels">
            <div role="columnheader" x-text="name" x-bind:aria-label="fullDayLabels[i]"
                class="fi-fo-date-time-picker-calendar-header-day"></div>
        </template>
    </div>
    <template x-for="week in calendarWeeks(weeksInFocusedMonth, focusedDate)">
        <div role="row" class="fi-fo-date-time-picker-calendar-week" style="min-height:1.75rem">
            <template x-for="day in week">
                <div role="gridcell" x-text="day?.number"
                    x-bind:data-date="day?.iso ?? null"
                    x-bind:aria-label="day?.label ?? null"
                    x-bind:aria-selected="!!day?.selected"
                    x-bind:aria-current="day?.today ? 'date' : null"
                    x-bind:aria-disabled="day?.disabled ?? null"
                    x-bind:tabindex="day ? (day.focused ? 0 : -1) : null"
                    x-on:focus="if (day && !day.outside) setFocusedDay(day.number)"
                    x-on:click="if (day && !day.disabled) { focusedDate = day.date; selectDate() }"
                    x-bind:style="{
                        color: day?.outside && !day.selected && !day.today ? 'light-dark(var(--gray-500), var(--gray-400))' : null,
                        textDecoration: day?.disabled ? 'line-through' : null,
                    }"
                    x-bind:class="{
                        'fi-fo-date-time-picker-calendar-day': !!day,
                        'fi-fo-date-time-picker-calendar-day-today': day?.today,
                        'fi-selected': day?.selected,
                        'fi-focused': day?.focused,
                        'fi-disabled': day?.disabled,
                    }"
                ></div>
            </template>
        </div>
    </template>
</div>
