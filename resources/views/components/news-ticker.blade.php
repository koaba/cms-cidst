@php($vertical = $direction === 'vertical')
<div class="news-ticker-box relative flex bg-cidst-primary text-cidst-primary-content {{ $vertical ? 'h-10' : '' }}">
    {{-- Pause sans JavaScript : la case precede la zone defilante, le CSS fait le reste. --}}
    <input type="checkbox" id="news-ticker-pause" class="news-ticker-toggle sr-only" autocomplete="off"
           aria-label="Mettre le défilement en pause">
    <label for="news-ticker-pause" title="Pause / reprise" class="news-ticker-button order-last flex h-10 w-11 shrink-0 cursor-pointer items-center justify-center">
        <span class="news-ticker-icon-pause" aria-hidden="true">&#10074;&#10074;</span>
        <span class="news-ticker-icon-play" aria-hidden="true">&#9654;</span>
    </label>

    <div class="news-ticker-window min-w-0 flex-1 overflow-hidden {{ $vertical ? 'relative' : 'whitespace-nowrap py-2' }}">
        <div class="news-ticker-track {{ $vertical ? 'animate-marquee-vertical absolute w-full' : 'inline-block animate-marquee' }}"
             style="animation-duration: {{ $duration }}s">
            @foreach($items as $item)
                <{{ $vertical ? 'div' : 'span' }} class="{{ $vertical ? 'block py-2 text-center' : 'mx-8' }}">
                    @if($item->link_url)
                        <a href="{{ \App\Support\SafeUrl::sanitize($item->link_url) }}" class="hover:underline">{{ $item->content }}</a>
                    @else
                        <span>{{ $item->content }}</span>
                    @endif
                </{{ $vertical ? 'div' : 'span' }}>
            @endforeach
        </div>
    </div>
</div>
