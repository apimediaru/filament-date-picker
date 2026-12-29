@if ($liveShortcuts ?? false)
    <div x-init="$watch('isPanelOpen ? JSON.stringify(shortcutDraft()) : null', () => shortcutDraftChanged())">
        <div class="fi-date-editor-shortcuts" role="group" aria-label="Быстрый выбор" x-show="shortcuts.length || shortcutPending"
            x-bind:aria-busy="shortcutPending"
            x-bind:style="'--shortcut-columns:' + Math.max(1, Math.min(shortcuts.length, shortcuts.length === 4 || shortcuts.some(shortcut => shortcut.preview?.trim()) ? 2 : 3))">
            <template x-for="(shortcut, index) in shortcuts" x-bind:key="shortcut.id ?? 'unidentified:' + index">
                <x-filament::button size="sm" color="primary" type="button" :loading-indicator="false"
                    wire:target.except="callSchemaComponentMethod"
                    x-bind:aria-disabled="shortcutPending ? 'true' : null"
                    x-bind:disabled="!shortcut.id || (isPanelOpen && shortcutDisabled(shortcut.parts, shortcut.invalidLocalTime))"
                    x-bind:aria-pressed="shortcutMatches(shortcut.parts).toString()"
                    x-bind:aria-label="shortcut.label"
                    x-bind:aria-describedby="shortcut.preview?.trim() ? {{ Js::from($id.'-shortcut-preview-') }} + index : null"
                    x-on:click="chooseShortcut(shortcut)"
                >
                    <span>
                        <span x-text="shortcut.label"></span>
                        <span class="fi-date-editor-shortcut-preview" x-show="shortcut.preview?.trim()"
                            x-bind:id="{{ Js::from($id.'-shortcut-preview-') }} + index" x-text="shortcut.preview"></span>
                    </span>
                </x-filament::button>
            </template>
        </div>
        <div x-cloak x-show="shortcutPending" role="status" aria-label="Обновление быстрых действий">
            <x-filament::loading-indicator class="fi-size-sm" />
        </div>
        <div x-cloak x-show="shortcutRetry !== false">
            <span role="status">Не удалось обновить быстрые действия.</span>
            <x-filament::button type="button" size="sm" color="gray" :loading-indicator="false" wire:target.except="callSchemaComponentMethod"
                x-on:click="!shortcutPending && requestShortcuts(shortcutRetry)">
                Повторить
            </x-filament::button>
        </div>
    </div>
@elseif ($shortcuts)
    @php
        $hasPreview = (bool) array_filter(array_column($shortcuts, 'preview'), 'filled');
        $columns = $hasPreview || count($shortcuts) === 4 ? 2 : 3;
    @endphp
    <div class="fi-date-editor-shortcuts" role="group" aria-label="Быстрый выбор"
        style="--shortcut-columns:{{ min($columns, count($shortcuts)) }}">
        @foreach ($shortcuts as $shortcut)
            <x-filament::button size="sm" color="primary" type="button"
                x-bind:disabled="isPanelOpen && shortcutDisabled({{ Js::from($shortcut['parts']) }}, {{ Js::from($shortcut['invalidLocalTime'] ?? false) }})"
                x-bind:aria-pressed="shortcutMatches({{ Js::from($shortcut['parts']) }}).toString()"
                x-on:click="applyShortcut({{ Js::from($shortcut['parts']) }}, {{ Js::from($shortcut['invalidLocalTime'] ?? false) }})"
                :aria-label="$shortcut['label']"
                :aria-describedby="filled($shortcut['preview']) ? $id.'-shortcut-preview-'.$loop->index : null"
            >
                <span>
                    {{ $shortcut['label'] }}
                    @if (filled($shortcut['preview']))
                        <span class="fi-date-editor-shortcut-preview" id="{{ $id }}-shortcut-preview-{{ $loop->index }}">
                            {{ $shortcut['preview'] }}
                        </span>
                    @endif
                </span>
            </x-filament::button>
        @endforeach
    </div>
@endif
