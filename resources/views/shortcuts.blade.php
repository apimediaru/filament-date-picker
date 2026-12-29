@if ($shortcuts)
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
