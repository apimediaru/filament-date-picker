@if ($liveShortcuts ?? false)
    <div x-init="$watch('isPanelOpen', open => shortcutPanelChanged(open))">
        <div role="group" aria-label="Быстрый выбор" x-show="shortcuts.length || shortcutPending"
            x-bind:aria-busy="shortcutPending"
            x-bind:style="'--columns:' + ([2, 4].includes(shortcuts.length) ? 2 : 3)"
            style="display:flex;flex-wrap:wrap;contain:inline-size;margin-top:.75rem;
                --shortcut-gap:.375rem;gap:var(--shortcut-gap)">
            <template x-for="(shortcut, index) in shortcuts" x-bind:key="(shortcut.id ?? '') + ':' + index">
                <x-filament::button size="sm" color="gray" type="button"
                    style="flex:1 1 max-content;max-width:100%;min-height:2.25rem;padding-inline:.25rem;
                        min-width:calc((100% + var(--shortcut-gap)) / var(--columns) - var(--shortcut-gap));
                        white-space:normal;overflow-wrap:anywhere;text-wrap:balance"
                    x-bind:disabled="shortcutPending || !shortcut.id || (isPanelOpen && shortcutDisabled(shortcut.parts, shortcut.invalidLocalTime))"
                    x-on:click="chooseShortcut(shortcut)"
                ><span x-text="shortcut.label"></span></x-filament::button>
            </template>
            @if ($liveShortcuts)
                <x-filament::loading-indicator x-show="shortcutPending" role="status" aria-label="Обновление быстрых действий" class="fi-size-sm" />
            @endif
        </div>
        @if ($liveShortcuts)
            <div x-show="shortcutError" role="status">Не удалось обновить быстрые действия.</div>
        @endif
    </div>
@elseif ($shortcuts)
    <div role="group" aria-label="Быстрый выбор"
        style="display:flex;flex-wrap:wrap;contain:inline-size;margin-top:.75rem;
            --shortcut-gap:.375rem;gap:var(--shortcut-gap);--columns:{{ in_array(count($shortcuts), [2, 4]) ? 2 : 3 }}">
        @foreach ($shortcuts as $shortcut)
            <x-filament::button size="sm" color="gray" type="button"
                style="flex:1 1 max-content;max-width:100%;min-height:2.25rem;padding-inline:.25rem;
                    min-width:calc((100% + var(--shortcut-gap)) / var(--columns) - var(--shortcut-gap));
                    white-space:normal;overflow-wrap:anywhere;text-wrap:balance"
                x-bind:disabled="isPanelOpen && shortcutDisabled({{ Js::from($shortcut['parts']) }}, {{ Js::from($shortcut['invalidLocalTime'] ?? false) }})"
                x-on:click="applyShortcut({{ Js::from($shortcut['parts']) }}, {{ Js::from($shortcut['invalidLocalTime'] ?? false) }})"
            >{{ $shortcut['label'] }}</x-filament::button>
        @endforeach
    </div>
@endif
