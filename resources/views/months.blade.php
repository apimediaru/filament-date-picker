<div x-bind:hidden="!monthCursor || yearCursor !== null"
    x-on:keydown.escape.stop.prevent="monthCursor = null; $nextTick(() => $refs.chooseMonth.focus())">
    <div class="fi-fo-date-time-picker-panel-header">
        <x-filament::icon-button type="button" label="Предыдущий год" icon="heroicon-m-chevron-left"
            :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
            color="gray" x-bind:disabled="monthCursor?.year() === 1" x-on:click="focusMonth(monthCursor.subtract(1, 'year'))" />
        <button type="button" x-ref="monthYear" class="fi-fo-date-time-picker-month-select"
            style="display:flex;align-items:center;justify-content:center;gap:.5rem"
            x-bind:aria-label="'Выбрать год, ' + monthCursor?.year()" x-on:click="focusYear(monthCursor.year())">
            <span aria-live="polite" x-text="monthCursor?.year()"></span>
            <x-filament::icon icon="heroicon-m-chevron-down" style="width:1rem;height:1rem" />
        </button>
        <x-filament::icon-button type="button" label="Следующий год" icon="heroicon-m-chevron-right"
            :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
            color="gray" x-bind:disabled="monthCursor?.year() === 9999" x-on:click="focusMonth(monthCursor.add(1, 'year'))" />
    </div>
    <div x-ref="months" role="group" aria-label="Месяцы" class="fi-fo-date-time-picker-calendar"
        style="grid-template-columns:repeat(3,1fr);min-height:var(--calendar-grid-height)"
        x-on:keydown.left.prevent="focusMonth(monthCursor.subtract(1, 'month'))"
        x-on:keydown.right.prevent="focusMonth(monthCursor.add(1, 'month'))"
        x-on:keydown.up.prevent="focusMonth(monthCursor.subtract(3, 'month'))"
        x-on:keydown.down.prevent="focusMonth(monthCursor.add(3, 'month'))"
        x-on:keydown.page-up.prevent="focusMonth(monthCursor.subtract(1, 'year'))"
        x-on:keydown.page-down.prevent="focusMonth(monthCursor.add(1, 'year'))">
        <template x-for="(month, index) in months">
            <button type="button" class="fi-fo-date-time-picker-calendar-day" style="text-transform:capitalize"
                x-text="month.slice(0, 3)" x-bind:aria-label="month + ' ' + monthCursor?.year()"
                x-bind:tabindex="index === monthCursor?.month() ? 0 : -1"
                x-bind:aria-pressed="index === focusedMonth && monthCursor?.year() === focusedYear"
                x-bind:class="{ 'fi-selected': index === focusedMonth && monthCursor?.year() === focusedYear }"
                x-on:click="focusedDate = chooseMonth(index, focusedDate.date()); focusCalendarDate()">
            </button>
        </template>
    </div>
</div>
