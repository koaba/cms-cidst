<x-layout seo-page="sliders">
    <div class="grid gap-6 p-6">
        @foreach($sliders as $slider)
            <div class="relative rounded-lg overflow-hidden shadow-md">
                @if($slider->link_url)
                    <a href="{{ \App\Support\SafeUrl::sanitize($slider->link_url) }}">
                @endif

                @if($cover = $slider->cover())
                    <x-media-img :media="$cover" :alt="$slider->title" sizes="100vw" class="w-full h-64 object-cover" />
                @else
                    <div class="w-full h-64 bg-cidst-border"></div>
                @endif

                <div class="absolute bottom-0 left-0 right-0 bg-black bg-opacity-50 text-white p-4">
                    <h2 class="text-xl font-bold">{{ $slider->title }}</h2>
                    @if($slider->subtitle)
                        <p>{{ $slider->subtitle }}</p>
                    @endif
                </div>

                @if($slider->link_url)
                    </a>
                @endif
            </div>
        @endforeach
    </div>
</x-layout>