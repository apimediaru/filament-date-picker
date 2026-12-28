<main class="picker-demo {{ $wheels ? 'wheel-page' : '' }}">
    @push('styles')
        <style>
            .picker-demo {
                --muted: light-dark(var(--gray-600), var(--gray-400));
                --line: light-dark(var(--gray-200), var(--gray-800));
                max-width: 76rem;
                margin: auto;
                padding: 0 clamp(1rem, 3vw, 2.5rem) 4rem;
                font-size: .875rem;
                line-height: 1.5;
            }
            .picker-demo.wheel-page { max-width: 60rem; }
            .picker-demo .fi-date-editor input::placeholder { color: var(--muted); }
            .picker-demo > header, .demo-brand, .demo-actions, .demo-result div {
                display: flex;
                align-items: center;
                gap: .75rem;
            }
            .picker-demo > header {
                justify-content: space-between;
                min-height: 4.5rem;
                border-bottom: 1px solid var(--line);
            }
            .demo-brand { font-weight: 650; font-size: 1rem; }
            .demo-brand .fi-icon { color: light-dark(var(--primary-700), var(--primary-400)); }
            .demo-brand span { font-size: .875rem; font-weight: 400; color: var(--muted); }
            .demo-nav { display: flex; flex-wrap: wrap; gap: .25rem 1.25rem; margin-top: 1rem; color: var(--muted); }
            .demo-nav a { padding-block: .5rem; border-bottom: 2px solid transparent; font-weight: 500; }
            .demo-nav a:hover, .demo-nav [aria-current] { color: light-dark(var(--primary-800), var(--primary-400)); }
            .demo-nav [aria-current] { border-color: var(--primary-500); }
            .picker-demo h1 { font-size: 1.875rem; font-weight: 700; letter-spacing: -.025em; line-height: 1.2; margin-top: 1.25rem; }
            .picker-demo .demo-note { color: var(--muted); }
            .picker-demo h1 + p { margin: .5rem 0 1.75rem; }
            .demo-actions { margin-top: 1.5rem; flex-wrap: wrap; }
            .demo-result { margin-top: 1.5rem; padding-top: 1.25rem; border-top: 1px solid var(--line); }
            .demo-result h2 { font-size: 1rem; font-weight: 600; margin-bottom: .5rem; }
            .demo-result div { justify-content: space-between; flex-wrap: wrap; padding: .5rem 0; gap: .25rem; }
            .demo-result dd { font-variant-numeric: tabular-nums; font-weight: 600; }
            @media (max-width: 34rem) {
                .demo-brand span { display: none; }
                .demo-brand { gap: .375rem; font-size: .875rem; }
                .picker-demo h1 { margin-top: 1.5rem; font-size: 1.5rem; }
            }
        </style>
    @endpush

    <header>
        <div class="demo-brand">
            <x-filament::icon icon="heroicon-o-calendar-days" />
            Filament Date Picker <span>Workbench</span>
        </div>
        <x-filament-panels::theme-switcher />
    </header>

    <nav class="demo-nav" aria-label="Примеры полей">
        <a href="{{ $this->getUrl() }}" @if (! $wheels) aria-current="page" @endif>Все поля</a>
        <a href="{{ $this->getUrl(['wheels' => 1]) }}" @if ($wheels) aria-current="page" @endif>Барабаны</a>
    </nav>

    @if ($wheels)
        <h1>Выбор времени с прокруткой</h1>
        <p class="demo-note">Откройте часы или календарь. Прокрутите цифры и нажмите «Готово». Время московское (UTC+3).</p>
    @else
        <h1>Дата и время</h1>
        <p class="demo-note">Вводите цифры с клавиатуры или откройте календарь и часы. Время московское (UTC+3).</p>
    @endif

    <form wire:submit="checkValues">
        {{ $this->form }}

        <div class="demo-actions">
            <x-filament::button type="submit">Проверить значения</x-filament::button>
            <x-filament::button type="button" color="gray" wire:click="clearValues">Сбросить</x-filament::button>
            <span class="demo-note">Данные не сохраняются.</span>
        </div>
    </form>

    <div role="status" aria-live="polite">
        @if ($result !== null)
            <section class="demo-result">
                <h2>Последняя проверка</h2>
                @if ($result)
                    <p class="demo-note">Дата со временем переведена в UTC. Отдельные даты и часы остаются без сдвига.</p>
                    <dl>
                        @foreach ($result as $label => $value)
                            <div>
                                <dt>{{ $label }}</dt>
                                <dd>{{ $value }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @else
                    <p class="demo-note">Заполните хотя бы одно поле и повторите проверку.</p>
                @endif
            </section>
        @endif
    </div>
</main>
