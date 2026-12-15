@props(['options' => []])
@php
    $vertical = $direction === 'vertical';
    $custom = ($options['colors'] ?? null) === 'custom';
    $label = ($options['label_show'] ?? false) ? $options['label_text'] : null;
    $image = ($options['image_show'] ?? false) ? $options['image_path'] : null;
    $button = ($options['button_show'] ?? false) && $options['button_url'] && $options['button_text'];
@endphp
<div class="news-ticker-box news-ticker-size-{{ $options['size'] ?? 'normal' }} font-{{ $options['font'] ?? 'sans' }} relative flex flex-wrap items-stretch sm:flex-nowrap bg-cidst-primary text-cidst-primary-content"
     @if($custom) style="--ticker-bg:{{ $options['background'] }};--ticker-fg:{{ $options['text'] }};background-color:{{ $options['background'] }};color:{{ $options['text'] }}" @endif>
    @if($label || $image)
        <div class="order-1 flex shrink-0 items-center gap-2 pl-3">
            @if($image)
                <img src="{{ asset('storage/'.$image) }}" alt="" width="48" height="32" loading="eager" decoding="async" class="news-ticker-image">
            @endif
            @if($label)
                <span class="news-ticker-label max-w-[30vw] truncate font-semibold uppercase tracking-wide sm:max-w-none">{{ $label }}</span>
            @endif
        </div>
    @endif

    @if($items->isNotEmpty())
        {{-- Pause sans JavaScript : la case precede la zone defilante, le CSS fait le reste. --}}
        <input type="checkbox" id="news-ticker-pause" class="news-ticker-toggle sr-only" autocomplete="off"
               aria-label="Mettre le défilement en pause">
        <label for="news-ticker-pause" title="Pause / reprise" class="news-ticker-button order-3 flex w-11 shrink-0 cursor-pointer items-center justify-center">
            <span class="news-ticker-icon-pause" aria-hidden="true">&#10074;&#10074;</span>
            <span class="news-ticker-icon-play" aria-hidden="true">&#9654;</span>
        </label>

        <div class="news-ticker-window order-2 min-w-0 flex-1 overflow-hidden {{ $vertical ? 'news-ticker-window-vertical relative' : 'whitespace-nowrap' }}">
            <div class="news-ticker-track {{ $vertical ? 'animate-marquee-vertical absolute w-full' : 'inline-block animate-marquee' }}"
                 style="animation-duration: {{ $duration }}s">
                @foreach($items as $item)
                    <{{ $vertical ? 'div' : 'span' }} class="{{ $vertical ? 'news-ticker-row block truncate px-2 text-center' : 'mx-8' }}">
                        @if($item->link_url)
                            <a href="{{ \App\Support\SafeUrl::sanitize($item->link_url) }}" class="hover:underline">{{ $item->content }}</a>
                        @else
                            <span>{{ $item->content }}</span>
                        @endif
                    </{{ $vertical ? 'div' : 'span' }}>
                @endforeach
            </div>
        </div>
    @endif

    @if($button)
        {{-- Mobile : le bouton passe sous les actualites ; a partir de sm, a droite. --}}
        <div class="order-4 ml-auto flex basis-full items-center justify-center px-3 pb-2 sm:basis-auto sm:py-1">
            <a href="{{ \App\Support\SafeUrl::sanitize($options['button_url']) }}"
               class="news-ticker-cta news-ticker-cta-{{ $options['button_style'] }}">{{ $options['button_text'] }}</a>
        </div>
    @endif
</div>
