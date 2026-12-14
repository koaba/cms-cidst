{{--
    resources/views/pages/blocks/_sliders.blade.php

    Bloc « sliders » : affiche les sliders actifs du site (Administration > Sliders).
    Variables : $data (max_slides, autoplay, autoplay_interval, design), $block.
    $sliders : collection chargee une seule fois par page (App\Support\PublicSliders) ; repli sur une
    requete si le bloc est rendu ailleurs. Plusieurs blocs par page : un identifiant unique par bloc.
--}}

@php
    $uid = 'sliders-'.($block->id ?? \Illuminate\Support\Str::random(6));
    $slides = ($sliders ?? \App\Support\PublicSliders::active())->take(max(1, (int) ($data['max_slides'] ?? 5)))->values();
    $count = $slides->count();
    $autoplay = (bool) ($data['autoplay'] ?? true) && $count > 1;
    $interval = max(2, (int) ($data['autoplay_interval'] ?? 5));
@endphp

@if($count > 0)
    <x-block-design class="sliders-block" :design="$data['design'] ?? []">
        <x-section-label :text="$data['etiquette'] ?? ''" />
        <section id="{{ $uid }}" class="relative rounded-lg overflow-hidden border border-cidst-border" aria-roledescription="carousel" aria-label="Diapositives" data-autoplay="{{ $autoplay ? 'true' : 'false' }}" data-interval="{{ $interval }}">
            <div class="relative h-64 sm:h-80">
                @foreach($slides as $index => $slider)
                    <div
                        class="absolute inset-0 transition-opacity duration-700 motion-reduce:transition-none {{ $index === 0 ? 'opacity-100 z-10' : 'opacity-0 z-0' }}"
                        data-slider-slide
                        role="group"
                        aria-roledescription="diapositive"
                        aria-label="{{ $index + 1 }} sur {{ $count }}"
                        @if($index !== 0) aria-hidden="true" inert @endif
                    >
                        @if($slider->link_url)
                            <a href="{{ \App\Support\SafeUrl::sanitize($slider->link_url) }}" class="block w-full h-full">
                        @endif

                        @php $sliderMedia = $slider->media->first(); @endphp
                        @if($sliderMedia)
                            <x-media-img :media="$sliderMedia" :alt="$slider->title" :priority="$index === 0" sizes="100vw" class="w-full h-full object-cover" />
                        @else
                            <img
                                src="{{ Storage::url($slider->image) }}"
                                alt="{{ $slider->title }}"
                                class="w-full h-full object-cover"
                                decoding="async"
                                @if($index === 0) fetchpriority="high" @else loading="lazy" @endif
                            >
                        @endif

                        <div class="absolute inset-x-0 bottom-0 bg-gradient-to-t from-black/70 to-transparent p-6">
                            <p class="font-display text-white text-lg font-semibold">{{ $slider->title }}</p>
                            @if($slider->subtitle)
                                <p class="text-white/80 text-sm mt-1">{{ $slider->subtitle }}</p>
                            @endif
                        </div>

                        @if($slider->link_url)
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($count > 1)
                <div class="absolute bottom-3 right-4 z-20 flex items-center gap-2">
                    @if($autoplay)
                        <button type="button" class="text-white text-xs leading-none px-1" data-slider-toggle aria-label="Mettre en pause le défilement">&#10074;&#10074;</button>
                    @endif
                    @foreach($slides as $index => $slider)
                        <button
                            type="button"
                            class="w-2 h-2 rounded-full transition-colors {{ $index === 0 ? 'bg-white' : 'bg-white/40' }}"
                            data-slider-dot
                            @if($index === 0) aria-current="true" @endif
                            aria-label="Aller à la diapositive {{ $index + 1 }}"
                        ></button>
                    @endforeach
                </div>
            @endif
        </section>
    </x-block-design>

    @if($count > 1)
        <script>
            (function () {
                const root = document.getElementById('{{ $uid }}');
                if (!root) return;

                const slides = root.querySelectorAll('[data-slider-slide]');
                const dots = root.querySelectorAll('[data-slider-dot]');
                const toggle = root.querySelector('[data-slider-toggle]');
                const interval = parseInt(root.dataset.interval, 10) * 1000;
                const reduceMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                let current = 0;
                let timer = null;
                let userPaused = false;

                function show(index) {
                    slides.forEach((slide, i) => {
                        const active = i === index;
                        slide.classList.toggle('opacity-100', active);
                        slide.classList.toggle('z-10', active);
                        slide.classList.toggle('opacity-0', !active);
                        slide.classList.toggle('z-0', !active);
                        slide.toggleAttribute('inert', !active);
                        if (active) slide.removeAttribute('aria-hidden'); else slide.setAttribute('aria-hidden', 'true');
                    });
                    dots.forEach((dot, i) => {
                        dot.classList.toggle('bg-white', i === index);
                        dot.classList.toggle('bg-white/40', i !== index);
                        if (i === index) dot.setAttribute('aria-current', 'true'); else dot.removeAttribute('aria-current');
                    });
                    current = index;
                }

                function start() {
                    if (timer || userPaused || reduceMotion || root.dataset.autoplay !== 'true') return;
                    timer = setInterval(() => show((current + 1) % slides.length), interval);
                }

                function stop() {
                    clearInterval(timer);
                    timer = null;
                }

                function label() {
                    if (!toggle) return;
                    toggle.innerHTML = userPaused ? '&#9654;' : '&#10074;&#10074;';
                    toggle.setAttribute('aria-label', userPaused ? 'Relancer le défilement' : 'Mettre en pause le défilement');
                }

                dots.forEach((dot, i) => dot.addEventListener('click', () => show(i)));

                if (toggle) {
                    toggle.addEventListener('click', () => {
                        userPaused = !userPaused;
                        userPaused ? stop() : start();
                        label();
                    });
                }

                root.addEventListener('mouseenter', stop);
                root.addEventListener('mouseleave', start);
                root.addEventListener('focusin', stop);
                root.addEventListener('focusout', start);

                if (reduceMotion) {
                    userPaused = true;
                    label();
                } else {
                    start();
                }
            })();
        </script>
    @endif
@endif
