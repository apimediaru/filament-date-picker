@if ($shortcuts)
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
