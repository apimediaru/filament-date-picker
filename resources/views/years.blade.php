<div x-bind:hidden="yearCursor === null" x-on:keydown.escape.stop.prevent="cancelYear()">
    <div class="fi-fo-date-time-picker-panel-header">
        <x-filament::icon-button type="button" label="Предыдущие 12 лет" icon="heroicon-m-chevron-left"
            :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
            color="gray" x-bind:disabled="firstYear === 1" x-on:click="focusYear(yearCursor - 12)" />
        <button type="button" class="fi-fo-date-time-picker-month-select"
            style="display:flex;align-items:center;justify-content:center;gap:.5rem"
            x-bind:aria-label="monthCursor ? 'Вернуться к месяцам' : 'Вернуться к дням'" x-on:click="cancelYear()">
            <span aria-live="polite" x-text="firstYear + ' – ' + (firstYear + 11)"></span>
            <x-filament::icon icon="heroicon-m-chevron-up" style="width:1rem;height:1rem" />
        </button>
        <x-filament::icon-button type="button" label="Следующие 12 лет" icon="heroicon-m-chevron-right"
            :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
            color="gray" x-bind:disabled="firstYear === 9988" x-on:click="focusYear(yearCursor + 12)" />
    </div>
    <div x-ref="years" role="group" aria-label="Годы" class="fi-fo-date-time-picker-calendar"
        style="grid-template-columns:repeat(3,1fr);min-height:var(--calendar-grid-height)"
        x-on:keydown.left.prevent="focusYear(yearCursor - 1)"
        x-on:keydown.right.prevent="focusYear(yearCursor + 1)"
        x-on:keydown.up.prevent="focusYear(yearCursor - 3)"
        x-on:keydown.down.prevent="focusYear(yearCursor + 3)"
        x-on:keydown.page-up.prevent="focusYear(yearCursor - 12)"
        x-on:keydown.page-down.prevent="focusYear(yearCursor + 12)">
        <template x-for="year in Array.from({ length: 12 }, (_, i) => firstYear + i)">
            <button type="button" class="fi-fo-date-time-picker-calendar-day"
                x-text="year" x-bind:tabindex="year === yearCursor ? 0 : -1"
                x-bind:aria-pressed="year === (monthCursor?.year() ?? focusedYear)"
                x-bind:class="{ 'fi-selected': year === (monthCursor?.year() ?? focusedYear) }"
                x-on:click="
                    yearCursor = null
                    if (monthCursor) {
                        focusMonth(monthCursor.year(year))
                    } else {
                        focusedDate = focusedDate.year(year)
                        focusCalendarDate()
                    }
                ">
            </button>
        </template>
    </div>
</div>
